<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Dispatch\Ollama;

use RuntimeException;

final class HttpOllamaClient implements OllamaClient
{
    private const TAGS_TIMEOUT_SECONDS = 10;
    private const ERROR_BODY_CHARS = 300;

    public function __construct(private readonly string $baseUrl) {}

    public function chat(array $payload, int $timeoutSeconds): array
    {
        return $this->request('/api/chat', $timeoutSeconds, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public function modelDigest(string $name): ?string
    {
        foreach ((array) ($this->request('/api/tags', self::TAGS_TIMEOUT_SECONDS)['models'] ?? []) as $model) {
            if (($model['name'] ?? '') === $name) {
                return preg_replace('/^sha256:/', '', (string) ($model['digest'] ?? ''));
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $path, int $timeoutSeconds, ?string $jsonBody = null): array
    {
        $curl = curl_init($this->baseUrl . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => self::TAGS_TIMEOUT_SECONDS,
        ]);
        if ($jsonBody !== null) {
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $jsonBody,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
        }

        $body = curl_exec($curl);
        $errno = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            throw new OllamaTimeoutException(sprintf('Ollama call to %s exceeded %d s', $path, $timeoutSeconds));
        }
        if ($errno !== 0) {
            throw new RuntimeException(sprintf('Ollama is not reachable at %s: %s', $this->baseUrl, $error));
        }

        $decoded = json_decode((string) $body, true);
        if ($status >= 400) {
            throw new RuntimeException(sprintf(
                'HTTP %d from Ollama: %s',
                $status,
                is_array($decoded) && isset($decoded['error']) ? (string) $decoded['error'] : substr((string) $body, 0, self::ERROR_BODY_CHARS),
            ));
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('Ollama returned a body that is not a JSON object: ' . substr((string) $body, 0, self::ERROR_BODY_CHARS));
        }
        return $decoded;
    }
}
