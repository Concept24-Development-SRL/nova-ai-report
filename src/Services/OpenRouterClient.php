<?php

namespace Concept24\NovaAiReport\Services;

use Closure;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

class OpenRouterClient
{
    /**
     * Stream a chat completion. Calls $onEvent for each parsed event.
     *
     * Event shapes:
     *   ['type' => 'token',   'data' => ['text' => string]]
     *   ['type' => 'usage',   'data' => ['prompt_tokens' => int, 'completion_tokens' => int, 'total_tokens' => int, 'cost' => float]]
     *   ['type' => 'finish',  'data' => ['reason' => 'stop'|'tool_calls'|..., 'tool_calls' => array]]
     *   ['type' => 'error',   'data' => ['message' => string]]
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @param  array<int,array<string,mixed>>  $tools
     */
    public function stream(
        string $model,
        array $messages,
        array $tools,
        int $timeout,
        Closure $onEvent,
        float $temperature = 0.1,
        int $maxTokens = 4096,
        string $toolChoice = 'auto',
        ?string $reasoningEffort = null,
    ): void {
        $apiKey = config('nova-ai-report.openrouter.api_key');
        if (empty($apiKey)) {
            throw new RuntimeException('OPENROUTER_API_KEY is not configured.');
        }

        $payload = [
            'model'    => $model,
            'messages' => $messages,
            'stream'   => true,
            'usage'    => ['include' => true],
        ];

        // OpenAI reasoning models (o1, o3) only accept temperature=1 and use
        // max_completion_tokens instead of max_tokens. Skip temperature entirely
        // so OpenRouter forwards the request without a 400 parameter error.
        if ($this->isReasoningModel($model)) {
            $payload['max_completion_tokens'] = $maxTokens;
        } else {
            $payload['temperature'] = $temperature;
            $payload['max_tokens']  = $maxTokens;
        }

        // Reasoning counts against max_tokens: on high effort a model can spend the
        // whole budget thinking and return finish_reason=length with no text at all.
        // Effort is the one control every current reasoning model honours (Claude
        // Sonnet/Opus 5.x ignore a reasoning token budget). Models without reasoning
        // ignore it.
        $effort = $reasoningEffort ?? config('nova-ai-report.reasoning_effort', 'medium');
        if (is_string($effort) && $effort !== '') {
            $payload['reasoning'] = ['effort' => $effort];
        }

        if (! empty($tools)) {
            $payload['tools']       = $tools;
            $payload['tool_choice'] = $toolChoice;
        }

        // When Http is faked (tests), fall back to the buffered Guzzle path.
        if ($this->isHttpFaked()) {
            $this->streamViaGuzzle($apiKey, $payload, $onEvent, $timeout);

            return;
        }

        // Production: use native cURL for true chunk-by-chunk SSE streaming.
        $this->streamViaCurl($apiKey, $payload, $onEvent, $timeout);
    }

    /** @var array<int,array<string,mixed>> Buffer for assembling tool calls across chunks. */
    private array $toolCallBuffer = [];

    /**
     * True streaming via native cURL CURLOPT_WRITEFUNCTION.
     * Delivers chunks to the SSE parser as they arrive from the network.
     *
     * @param  array<string,mixed>  $payload
     */
    private function streamViaCurl(string $apiKey, array $payload, Closure $onEvent, int $timeout): void
    {
        $this->toolCallBuffer = [];
        $lastFinishReason     = null;
        $buffer               = '';
        $headersDone          = false;
        $statusCode           = 0;
        $responseHeaders      = '';
        $lastHeartbeat        = time();

        $url = rtrim(config('nova-ai-report.openrouter.base_url'), '/').'/chat/completions';

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer {$apiKey}",
                'Content-Type: application/json',
                'Accept: text/event-stream',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            // $timeout is an inactivity limit: a long answer that keeps streaming must
            // not be cut. The whole call is still bounded by the agent run budget.
            CURLOPT_CONNECTTIMEOUT  => 15,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME  => $timeout,
            CURLOPT_TIMEOUT         => (int) config('nova-ai-report.max_run_seconds', 1800),
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADERFUNCTION => function ($ch, string $header) use (&$statusCode, &$responseHeaders): int {
                $responseHeaders .= $header;
                if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $m)) {
                    $statusCode = (int) $m[1];
                }

                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION  => function ($ch, string $data) use (
                &$buffer,
                &$headersDone,
                &$statusCode,
                &$lastFinishReason,
                &$lastHeartbeat,
                $onEvent
            ): int {
                $headersDone = true;

                // A reasoning model can think for minutes before its first token; only
                // reasoning deltas and keep-alive comments arrive meanwhile. Surface them
                // so the caller can keep its own client connection alive.
                if (time() - $lastHeartbeat >= 10) {
                    $lastHeartbeat = time();
                    $onEvent(['type' => 'heartbeat', 'data' => []]);
                }

                if ($statusCode >= 400) {
                    // Collect error body and continue (we'll emit after curl finishes).
                    $buffer .= $data;

                    return strlen($data);
                }

                $buffer .= $data;

                // Process every complete SSE block (terminated by \n\n).
                while (($idx = strpos($buffer, "\n\n")) !== false) {
                    $block  = substr($buffer, 0, $idx);
                    $buffer = substr($buffer, $idx + 2);

                    $jsonLines = [];
                    foreach (preg_split('/\r\n|\n|\r/', $block) ?: [] as $line) {
                        if (str_starts_with($line, 'data: ')) {
                            $jsonLines[] = substr($line, 6);
                        }
                    }

                    foreach ($jsonLines as $json) {
                        if ($json === '[DONE]') {
                            if ($lastFinishReason !== null) {
                                $onEvent(['type' => 'finish', 'data' => [
                                    'reason'     => $lastFinishReason,
                                    'tool_calls' => array_values($this->toolCallBuffer),
                                ]]);
                            }

                            // Signal early exit by returning a size mismatch.
                            return -1;
                        }

                        $parsed = json_decode($json, true);
                        if (is_array($parsed)) {
                            $this->handlePayload($parsed, $onEvent, $lastFinishReason);
                        }
                    }
                }

                return strlen($data);
            },
        ]);

        curl_exec($ch);
        $curlError  = curl_error($ch);
        $curlErrno  = curl_errno($ch);
        curl_close($ch);

        // errno 23 = CURLE_WRITE_ERROR — happens when our WRITEFUNCTION returns -1 to abort.
        // This is intentional (we signal [DONE] by returning -1), so it is not a real error.
        $isIntentionalAbort = $curlErrno === CURLE_WRITE_ERROR
            || str_contains($curlError, 'transfer closed')
            || str_contains($curlError, 'Failure writing output');

        if (! empty($curlError) && ! $isIntentionalAbort) {
            $onEvent(['type' => 'error', 'data' => ['message' => "cURL error: {$curlError}"]]);

            return;
        }

        if ($statusCode >= 400) {
            $onEvent(['type' => 'error', 'data' => ['message' => "OpenRouter HTTP {$statusCode}: ".trim($buffer)]]);

            return;
        }

        // EOF without [DONE] — emit final finish if accumulated.
        if ($lastFinishReason !== null) {
            $onEvent(['type' => 'finish', 'data' => [
                'reason'     => $lastFinishReason,
                'tool_calls' => array_values($this->toolCallBuffer),
            ]]);
        }
    }

    /**
     * Buffered path used in tests (when Http is faked).
     *
     * @param  array<string,mixed>  $payload
     */
    private function streamViaGuzzle(string $apiKey, array $payload, Closure $onEvent, int $timeout): void
    {
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$apiKey}",
            'Content-Type'  => 'application/json',
            'Accept'        => 'text/event-stream',
        ])
            ->timeout($timeout)
            ->withOptions(['stream' => true])
            ->post(rtrim(config('nova-ai-report.openrouter.base_url'), '/').'/chat/completions', $payload);

        if (! $response->successful()) {
            $onEvent(['type' => 'error', 'data' => ['message' => "OpenRouter HTTP {$response->status()}: ".$response->body()]]);

            return;
        }

        $this->streamSse($response->toPsrResponse()->getBody(), $onEvent);
    }

    /**
     * Detect whether we should use the Guzzle buffered path (test environment).
     * In tests, Http::fake() is active and cURL would bypass the fake.
     */
    private function isHttpFaked(): bool
    {
        return app()->runningUnitTests();
    }

    /**
     * OpenAI o1/o3 reasoning models reject temperature != 1 and use
     * max_completion_tokens instead of max_tokens.
     */
    private function isReasoningModel(string $model): bool
    {
        return (bool) preg_match('#^openai/(o1|o3)#i', $model);
    }

    private function streamSse(StreamInterface $body, Closure $onEvent): void
    {
        $this->toolCallBuffer = [];
        $lastFinishReason     = null;
        $buffer               = '';

        while (! $body->eof()) {
            $chunk = $body->read(4096);
            if ($chunk === '') {
                // Stream not closed but no data — small wait, continue.
                usleep(10_000);

                continue;
            }
            $buffer .= $chunk;

            // Process every complete SSE block (terminated by \n\n).
            while (($idx = strpos($buffer, "\n\n")) !== false) {
                $block  = substr($buffer, 0, $idx);
                $buffer = substr($buffer, $idx + 2);

                $jsonLines = [];
                foreach (preg_split('/\r\n|\n|\r/', $block) ?: [] as $line) {
                    if (str_starts_with($line, 'data: ')) {
                        $jsonLines[] = substr($line, 6);
                    }
                }

                foreach ($jsonLines as $json) {
                    if ($json === '[DONE]') {
                        if ($lastFinishReason !== null) {
                            $onEvent(['type' => 'finish', 'data' => [
                                'reason'     => $lastFinishReason,
                                'tool_calls' => array_values($this->toolCallBuffer),
                            ]]);
                        }

                        return;
                    }

                    $payload = json_decode($json, true);
                    if (! is_array($payload)) {
                        continue;
                    }

                    $this->handlePayload($payload, $onEvent, $lastFinishReason);
                }
            }
        }

        // EOF without [DONE] — still emit final finish if we have one.
        if ($lastFinishReason !== null) {
            $onEvent(['type' => 'finish', 'data' => [
                'reason'     => $lastFinishReason,
                'tool_calls' => array_values($this->toolCallBuffer),
            ]]);
        }
    }

    /**
     * @param  array<string,mixed>  $payload
     */
    private function handlePayload(array $payload, Closure $onEvent, ?string &$lastFinishReason): void
    {
        $choice = $payload['choices'][0] ?? null;
        if ($choice === null) {
            // Some OpenRouter chunks are usage-only with no choices array — still capture usage.
            if (isset($payload['usage'])) {
                $u = $payload['usage'];
                $onEvent(['type' => 'usage', 'data' => [
                    'prompt_tokens'     => (int) ($u['prompt_tokens'] ?? 0),
                    'completion_tokens' => (int) ($u['completion_tokens'] ?? 0),
                    'total_tokens'      => (int) ($u['total_tokens'] ?? 0),
                    'cost'              => (float) ($u['cost'] ?? 0),
                ]]);
            }

            return;
        }

        $delta = $choice['delta'] ?? [];

        if (isset($delta['content']) && $delta['content'] !== '') {
            $onEvent(['type' => 'token', 'data' => ['text' => (string) $delta['content']]]);
        }

        if (! empty($delta['tool_calls'])) {
            foreach ($delta['tool_calls'] as $tc) {
                $idx = $tc['index'] ?? 0;

                if (! isset($this->toolCallBuffer[$idx])) {
                    $this->toolCallBuffer[$idx] = [
                        'id'       => $tc['id']   ?? '',
                        'type'     => $tc['type'] ?? 'function',
                        'function' => ['name' => '', 'arguments' => ''],
                    ];
                }

                if (! empty($tc['id'])) {
                    $this->toolCallBuffer[$idx]['id'] = $tc['id'];
                }
                if (! empty($tc['function']['name'])) {
                    $this->toolCallBuffer[$idx]['function']['name'] = $tc['function']['name'];
                }
                if (isset($tc['function']['arguments'])) {
                    $this->toolCallBuffer[$idx]['function']['arguments'] .= $tc['function']['arguments'];
                }
            }
        }

        if (isset($payload['usage'])) {
            $u = $payload['usage'];
            $onEvent(['type' => 'usage', 'data' => [
                'prompt_tokens'     => (int) ($u['prompt_tokens'] ?? 0),
                'completion_tokens' => (int) ($u['completion_tokens'] ?? 0),
                'total_tokens'      => (int) ($u['total_tokens'] ?? 0),
                'cost'              => (float) ($u['cost'] ?? 0),
            ]]);
        }

        // Track last finish reason but do NOT emit yet — emit once at end.
        if (! empty($choice['finish_reason'])) {
            $lastFinishReason = $choice['finish_reason'];
        }
    }
}
