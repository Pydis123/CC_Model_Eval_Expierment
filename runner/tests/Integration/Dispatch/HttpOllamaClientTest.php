<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Integration\Dispatch;

use LlmDispatch\Runner\Dispatch\Ollama\HttpOllamaClient;
use LlmDispatch\Runner\Dispatch\Ollama\OllamaTimeoutException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Exercises the real HTTP transport against a local stand-in server
 * (tests/fixtures/ollama/fake-server.php). No model is called.
 */
final class HttpOllamaClientTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        self::$baseUrl = 'http://127.0.0.1:' . $port;
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, dirname(__DIR__, 2) . '/fixtures/ollama/fake-server.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) {
            usleep(100_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    private function client(): HttpOllamaClient
    {
        return new HttpOllamaClient(self::$baseUrl);
    }

    public function testChatPostsThePayloadAndDecodesTheReply(): void
    {
        $reply = $this->client()->chat(['model' => 'tiny:1b', 'messages' => [['role' => 'user', 'content' => 'hello']]], 10);

        $this->assertSame(['tiny:1b', 'echo: hello', 7], [$reply['model'], $reply['message']['content'], $reply['prompt_eval_count']]);
    }

    public function testChatThatOutlivesItsTimeoutThrowsATimeout(): void
    {
        $this->expectException(OllamaTimeoutException::class);

        $this->client()->chat(['model' => 'slow:1b', 'messages' => [['role' => 'user', 'content' => 'hello']]], 1);
    }

    public function testServerErrorCarriesStatusAndMessage(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 500 from Ollama: model runner has unexpectedly stopped');

        $this->client()->chat(['model' => 'broken:1b', 'messages' => [['role' => 'user', 'content' => 'hello']]], 10);
    }

    public function testUnreachableServerIsAnErrorNotATimeout(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^Ollama is not reachable at http:\/\/127\.0\.0\.1:1\b/');

        (new HttpOllamaClient('http://127.0.0.1:1'))->chat(['model' => 'tiny:1b', 'messages' => []], 5);
    }

    public function testModelDigestIsReadFromTheInstalledTags(): void
    {
        $this->assertSame(str_repeat('ab12', 16), $this->client()->modelDigest('tiny:1b'));
    }

    public function testModelDigestIsNullForATagThatIsNotInstalled(): void
    {
        $this->assertNull($this->client()->modelDigest('absent:1b'));
    }
}
