<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Models\AiUsage;
use RuntimeException;

/** One gateway to Claude: limits, usage records and errors a farmer can understand. */
class Claude
{
    /** Added to every feature that writes to people. */
    private const HOUSE = <<<'TXT'


Rules for everything you write:
- You are Agriwyze AI. If asked, say you are an AI assistant, not a person. If asked which company or model is behind you, say that you cannot share that. Do not deny it and do not name a false one.
- Everything must stay inside Agriwyze. Never give web addresses, and never send people to other websites, apps, videos, forums, shops or companies. Point to parts of Agriwyze instead: Doctor, Feeding guides, Farming year, Calculators, Community, Store, Help tickets.
- If you cannot answer well, say so and suggest a help ticket, which a person in the Agriwyze team answers.
- One exception, for safety: when an animal or a person may be in danger, or a disease must be reported by law, tell them to call their own vet, the state veterinary office or a clinic at once. A ticket is too slow for that.
TXT;

    /** @return array decoded JSON matching $schema */
    public function json(string $feature, string $system, array $content, array $schema): array
    {
        $text = $this->ask($feature, $system, $content, ['type' => 'json_schema', 'schema' => $schema]);
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new RuntimeException('The AI returned an unreadable answer. Please try again.');
        }

        array_walk_recursive($data, function (&$v) {
            $v = is_string($v) ? self::clean($v) : $v;
        });

        return $data;
    }

    /** Same as json(), for a conversation. */
    public function converse(string $feature, string $system, array $turns, array $schema): array
    {
        $data = json_decode($this->ask($feature, $system, [], ['type' => 'json_schema', 'schema' => $schema], $turns), true);
        if (! is_array($data)) {
            throw new RuntimeException('The AI returned an unreadable answer. Please try again.');
        }
        array_walk_recursive($data, function (&$v) {
            $v = is_string($v) ? self::clean($v) : $v;
        });

        return $data;
    }

    /** Takes out web addresses, in case one slips through. People are helped inside our own product. */
    public static function clean(string $text): string
    {
        $text = preg_replace('/\[([^\]]+)\]\((?:https?:|www\.)[^)]*\)/i', '$1', $text);
        $text = preg_replace('~\(?\b(?:https?://|www\.)[^\s<>()]+\)?~i', '', $text);

        return trim(preg_replace('/[ \t]{2,}/', ' ', $text));
    }

    public function text(string $feature, string $system, string $prompt): string
    {
        return self::clean($this->ask($feature, $system, [['type' => 'text', 'text' => $prompt]]));
    }

    protected function ask(string $feature, string $system, array $content, ?array $format = null, ?array $turns = null): string
    {
        $access = app(\App\Support\Access::class);
        $limit = $access->limit('ai_tokens');
        if ($limit !== null && $access->used('ai_tokens') >= $limit) {
            throw new RuntimeException('This farm has used its AI allowance for the month.');
        }

        try {
            // "fallbacks" lets the API retry a wrongly refused question on another model.
            $message = $this->client()->beta->messages->create(
                maxTokens: 16000,
                messages: $turns ?? [['role' => 'user', 'content' => $content]],
                model: config('farm.ai.model'),
                fallbacks: 'default',
                outputConfig: ['effort' => config('farm.ai.effort')] + ($format ? ['format' => $format] : []),
                system: [['type' => 'text', 'text' => $system.self::HOUSE, 'cacheControl' => ['type' => 'ephemeral']]],
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (APIConnectionException $e) {
            report($e);
            throw new RuntimeException('Could not reach the AI service. Check the connection and try again.');
        } catch (APIStatusException $e) {
            report($e);
            throw new RuntimeException(match ($e->getType()) {
                'authentication_error', 'permission_error' => 'The AI service is not set up yet. Open a help ticket and our team will answer.',
                'rate_limit_error', 'overloaded_error' => 'The AI service is busy. Please try again in a minute.',
                default => 'The AI service could not process this request.',
            });
        }

        AiUsage::create(['feature' => $feature, 'model' => config('farm.ai.model'), 'input_tokens' => $message->usage->inputTokens, 'output_tokens' => $message->usage->outputTokens]);
        if ($message->stopReason !== 'end_turn') {
            throw new RuntimeException($message->stopReason === 'refusal'
                ? 'The AI declined this request. Try describing it differently, or open a help ticket and our team will answer.'
                : 'The AI answer was incomplete. Please try again.');
        }
        foreach (array_reverse($message->content) as $block) {
            if ($block->type === 'text') {
                return $block->text;
            }
        }
        throw new RuntimeException('The AI returned an empty answer. Please try again.');
    }

    protected function client(): Client
    {
        $key = config('services.anthropic.key');

        return $key ? new Client(apiKey: $key) : throw new RuntimeException('The AI service is not set up yet. Open a help ticket and our team will answer.');
    }
}
