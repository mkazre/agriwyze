<?php

namespace App\Support;

use App\Models\PlatformSetting;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Storage outside the server that speaks the S3 language, such as Backblaze B2, Cloudflare R2, Wasabi or Amazon S3. */
class Bucket
{
    public function __construct(private string $endpoint, private string $region, private string $bucket, private string $id, private string $secret) {}

    public static function make(): ?self
    {
        $set = PlatformSetting::whereIn('key', ['s3_endpoint', 's3_region', 's3_bucket', 's3_id'])->pluck('value', 'key');
        $secret = PlatformSetting::secret('s3_secret');

        return ! empty($set['s3_endpoint']) && ! empty($set['s3_bucket']) && ! empty($set['s3_id']) && $secret
            ? new self(rtrim($set['s3_endpoint'], '/'), ($set['s3_region'] ?? null) ?: 'auto', $set['s3_bucket'], $set['s3_id'], $secret) : null;
    }

    public function put(string $key, string $file): void
    {
        $this->call('PUT', $key, hash: hash_file('sha256', $file), body: $file);
    }

    public function get(string $key, string $to): void
    {
        $this->call('GET', $key, to: $to);
    }

    public function delete(string $key): void
    {
        $this->call('DELETE', $key);
    }

    /** @return array<string, int> name => when it was stored */
    public function list(string $prefix): array
    {
        $out = [];
        $next = null;
        do {
            $xml = simplexml_load_string($this->call('GET', '', array_filter(['list-type' => '2', 'prefix' => $prefix, 'continuation-token' => $next]))->body());
            foreach ($xml->Contents ?? [] as $c) {
                $out[(string) $c->Key] = (int) strtotime((string) $c->LastModified);
            }
            $next = (string) ($xml->NextContinuationToken ?? '');
        } while ($next !== '');

        return $out;
    }

    /** Signed the way every such service expects (AWS signature, version 4). */
    private function call(string $method, string $key, array $query = [], ?string $hash = null, ?string $body = null, ?string $to = null): Response
    {
        $hash ??= hash('sha256', '');
        $path = parse_url($this->endpoint, PHP_URL_PATH).'/'.rawurlencode($this->bucket).($key === '' ? '' : '/'.implode('/', array_map('rawurlencode', explode('/', $key))));
        $port = parse_url($this->endpoint, PHP_URL_PORT);
        $host = parse_url($this->endpoint, PHP_URL_HOST).($port ? ":$port" : '');
        ksort($query);
        $q = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        [$at, $day] = [gmdate('Ymd\THis\Z'), gmdate('Ymd')];
        $signed = 'host;x-amz-content-sha256;x-amz-date';
        $ask = implode("\n", [$method, $path, $q, "host:$host", "x-amz-content-sha256:$hash", "x-amz-date:$at", '', $signed, $hash]);
        $scope = "$day/{$this->region}/s3/aws4_request";
        $k = 'AWS4'.$this->secret;
        foreach ([$day, $this->region, 's3', 'aws4_request'] as $part) {
            $k = hash_hmac('sha256', $part, $k, true);
        }
        $sign = hash_hmac('sha256', implode("\n", ['AWS4-HMAC-SHA256', $at, $scope, hash('sha256', $ask)]), $k);
        $http = Http::withHeaders(['x-amz-content-sha256' => $hash, 'x-amz-date' => $at, 'Authorization' => "AWS4-HMAC-SHA256 Credential={$this->id}/$scope, SignedHeaders=$signed, Signature=$sign"])
            ->withUserAgent('Agriwyze/1.0')->connectTimeout(15)->timeout(300)->withoutRedirecting();
        if ($body) {
            $http = $http->withBody(Utils::streamFor(fopen($body, 'rb')), 'application/octet-stream');
        }
        if ($to) {
            $http = $http->sink($to);
        }
        $r = $http->send($method, parse_url($this->endpoint, PHP_URL_SCHEME)."://$host$path".($q ? "?$q" : ''));
        if (! $r->successful()) {
            // Only the short code: the full answer can repeat the key.
            $code = $to ? '' : (preg_match('~<Code>(\w+)</Code>~', $r->body(), $m) ? ' '.$m[1] : '');
            throw new RuntimeException("The storage answered {$r->status()}{$code}.");
        }

        return $r;
    }
}
