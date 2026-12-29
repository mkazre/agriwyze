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
    /** @return array decoded JSON matching $schema */
    public function json(string $feature, string $system, array $content, array $schema): array
    {
        $text = $this->ask($feature, $system, $content, ['type' => 'json_schema', 'schema' => $schema]);
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new RuntimeException('The AI returned an unreadable answer. Please try again.');
        }

        return $data;
    }

    public function text(string $feature, string $system, string $prompt): string
    {
        return $this->ask($feature, $system, [['type' => 'text', 'text' => $prompt]]);
    }

    protected function ask(string $feature, string $system, array $content, ?array $format = null): string
    {
        $used = AiUsage::where('created_at', '>=', now()->startOfMonth())->selectRaw('COALESCE(SUM(input_tokens + output_tokens), 0) AS t')->value('t');
        if ($used >= config('farm.ai.monthly_token_limit')) {
            throw new RuntimeException('This farm has used its AI allowance for the month.');
        }

        try {
            // "fallbacks" lets the API retry a wrongly refused question on another model.
            $message = $this->client()->beta->messages->create(
                maxTokens: 16000,
                messages: [['role' => 'user', 'content' => $content]],
                model: config('farm.ai.model'),
                fallbacks: 'default',
                outputConfig: ['effort' => config('farm.ai.effort')] + ($format ? ['format' => $format] : []),
                system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (APIConnectionException $e) {
            report($e);
            throw new RuntimeException('Could not reach the AI service. Check the connection and try again.');
        } catch (APIStatusException $e) {
            report($e);
            throw new RuntimeException(match ($e->getType()) {
                'authentication_error', 'permission_error' => 'The AI service is not set up yet. Ask the administrator to add an Anthropic API key.',
                'rate_limit_error', 'overloaded_error' => 'The AI service is busy. Please try again in a minute.',
                default => 'The AI service could not process this request.',
            });
        }

        AiUsage::create(['feature' => $feature, 'model' => config('farm.ai.model'), 'input_tokens' => $message->usage->inputTokens, 'output_tokens' => $message->usage->outputTokens]);
        if ($message->stopReason !== 'end_turn') {
            throw new RuntimeException($message->stopReason === 'refusal'
                ? 'The AI declined this request. Try describing it differently, or call your vet or agronomist.'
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

        return $key ? new Client(apiKey: $key) : throw new RuntimeException('The AI service is not set up yet. Ask the administrator to add an Anthropic API key.');
    }
}
