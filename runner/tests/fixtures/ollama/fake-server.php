<?php

declare(strict_types=1);

// A stand-in for the Ollama HTTP API, served by `php -S` in HttpOllamaClientTest.
// It never runs a model: /api/tags lists one fixed tag and /api/chat echoes the request back.

$path = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if ($path === '/api/tags') {
    echo json_encode(['models' => [
        ['name' => 'tiny:1b', 'model' => 'tiny:1b', 'digest' => 'sha256:' . str_repeat('ab12', 16)],
    ]]);
    return;
}

if ($path === '/api/chat') {
    $payload = json_decode((string) file_get_contents('php://input'), true);
    if (($payload['model'] ?? '') === 'slow:1b') {
        sleep(3);
    }
    if (($payload['model'] ?? '') === 'broken:1b') {
        http_response_code(500);
        echo json_encode(['error' => 'model runner has unexpectedly stopped']);
        return;
    }
    echo json_encode([
        'model' => $payload['model'],
        'message' => ['role' => 'assistant', 'content' => 'echo: ' . $payload['messages'][0]['content']],
        'prompt_eval_count' => 7,
        'eval_count' => 3,
        'done' => true,
    ]);
    return;
}

http_response_code(404);
echo json_encode(['error' => 'not found']);
