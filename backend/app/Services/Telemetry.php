<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Device;
use App\Models\Reading;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Turns device payloads into checked readings and raises alerts. */
class Telemetry
{
    /** Decodes raw bytes for a profile. RS485 probes are expected as the register data only, in order. */
    public function decode(string $profile, string $bytes): array
    {
        $u16 = fn (int $at) => unpack('n', substr($bytes, $at, 2))[1];
        $s16 = fn (int $at) => ($v = $u16($at)) >= 0x8000 ? $v - 0x10000 : $v;
        $need = ['dragino_lse01' => 11, 'zoko_soil7' => 14, 'dfrobot_soil4' => 8, 'seeed_nh3' => 14][$profile]
            ?? throw new InvalidArgumentException("Profile {$profile} has no binary decoder.");
        if (strlen($bytes) < $need) {
            throw new InvalidArgumentException("Payload is too short: expected {$need} bytes, got ".strlen($bytes).'.');
        }

        return match ($profile) {
            // MOD bit set means raw calibration values, which are not readings.
            'dragino_lse01' => (ord($bytes[10]) >> 7) & 1 ? ['battery' => $u16(0) / 1000] : [
                'battery' => $u16(0) / 1000, 'soil_moisture' => $u16(4) / 100, 'soil_temperature' => $s16(6) / 100, 'ec' => $u16(8),
            ],
            'zoko_soil7' => [
                'soil_temperature' => $s16(0) / 10, 'soil_moisture' => $u16(2) / 10, 'ec' => $u16(4),
                'nitrogen' => $u16(8), 'phosphorus' => $u16(10), 'potassium' => $u16(12),
            ] + ($u16(6) === 0x7FFF ? [] : ['ph' => $u16(6) / 100]),
            'dfrobot_soil4' => ['soil_moisture' => $u16(0) / 10, 'soil_temperature' => $s16(2) / 10, 'ec' => $u16(4), 'ph' => $u16(6) / 10],
            // Registers 0x2000 to 0x2006: float32, gap, int16, gap, uint16.
            'seeed_nh3' => ['ammonia' => round(unpack('G', substr($bytes, 0, 4))[1], 2), 'temperature' => $s16(8) / 100, 'humidity' => $u16(12) / 100],
        };
    }

    /** Reads The Things Stack v3 and ChirpStack v4 webhook bodies. */
    public function parseNetworkServer(array $body): array
    {
        $tts = isset($body['uplink_message']);
        $raw = $tts ? ($body['uplink_message']['frm_payload'] ?? null) : ($body['data'] ?? null);

        return [
            'dev_eui' => strtoupper((string) ($tts ? data_get($body, 'end_device_ids.dev_eui') : data_get($body, 'deviceInfo.devEui'))),
            'bytes' => is_string($raw) ? (base64_decode($raw, true) ?: '') : '',
            'values' => (array) ($tts ? ($body['uplink_message']['decoded_payload'] ?? []) : ($body['object'] ?? [])),
            'at' => $tts ? data_get($body, 'uplink_message.received_at') : ($body['time'] ?? null),
            'key' => $tts
                ? data_get($body, 'uplink_message.session_key_id', '').':'.data_get($body, 'uplink_message.f_cnt', '')
                : ($body['deduplicationId'] ?? null),
        ];
    }

    /** Stores known metrics once per client key, flags implausible values and checks alert rules. */
    public function store(Device $device, array $values, ?string $at = null, ?string $clientKey = null, ?int $animalId = null): array
    {
        $at = $at ? Carbon::parse($at)->utc() : now();
        if ($at->isAfter(now()->addMinutes(10))) {
            $at = now(); // device clock is wrong
        }
        $metrics = config('devices.metrics');
        $saved = [];
        foreach ($values as $metric => $value) {
            if (! isset($metrics[$metric]) || ! is_numeric($value)) {
                continue;
            }
            [, , $low, $high] = $metrics[$metric];
            $quality = $value < $low || $value > $high ? 'suspect'
                : (in_array($metric, config('devices.indicative'), true) ? 'indicative' : 'measured');
            $data = ['cycle_id' => $device->cycle_id, 'animal_id' => $animalId, 'value' => $value, 'quality' => $quality, 'recorded_at' => $at];
            $reading = $clientKey
                ? Reading::firstOrCreate(['device_id' => $device->id, 'client_key' => substr($clientKey, 0, 80), 'metric' => $metric], $data)
                : Reading::create($data + ['device_id' => $device->id, 'metric' => $metric]);
            $saved[] = $reading;
            if ($reading->wasRecentlyCreated && $quality !== 'suspect') {
                $this->checkRules($device, $reading);
            }
        }
        $device->update(['last_seen_at' => now()] + (is_numeric($values['battery'] ?? null) ? ['battery' => $values['battery']] : []));

        return $saved;
    }

    private function checkRules(Device $device, Reading $reading): void
    {
        [$label, $unit] = config("devices.metrics.{$reading->metric}");
        foreach (AlertRule::where('device_id', $device->id)->where('metric', $reading->metric)->where('active', true)->get() as $rule) {
            $hit = $rule->operator === 'gt' ? $reading->value > $rule->threshold : $reading->value < $rule->threshold;
            $recent = Alert::where('alert_rule_id', $rule->id)->where('created_at', '>', now()->subMinutes($rule->cooldown_minutes))->exists();
            if ($hit && ! $recent) {
                Alert::create([
                    'alert_rule_id' => $rule->id, 'cycle_id' => $device->cycle_id, 'level' => 'critical',
                    'title' => "{$device->name}: {$label} is ".round($reading->value, 1).$unit,
                    'body' => $rule->action ?: 'Limit: '.($rule->operator === 'gt' ? 'above ' : 'below ').round($rule->threshold, 1).$unit,
                ]);
            }
        }
    }
}
