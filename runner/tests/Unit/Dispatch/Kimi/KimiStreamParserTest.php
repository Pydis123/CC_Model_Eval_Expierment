<?php

declare(strict_types=1);

namespace LlmDispatch\Runner\Tests\Unit\Dispatch\Kimi;

use LlmDispatch\Runner\Dispatch\Kimi\KimiStreamParser;
use LlmDispatch\Runner\Dispatch\Kimi\KimiStreamSummary;
use PHPUnit\Framework\TestCase;

/**
 * The fixtures are hand-written from the documentation, not captured from the
 * CLI; see tests/fixtures/kimi/README.md.
 */
final class KimiStreamParserTest extends TestCase
{
    private function parseFixture(string $name): KimiStreamSummary
    {
        return (new KimiStreamParser())->parse((string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/kimi/' . $name));
    }

    public function testResultTextIsTheLastAssistantMessage(): void
    {
        $this->assertSame(
            'Review complete. No findings were written to findings.json.',
            $this->parseFixture('review-with-tools.jsonl')->resultText,
        );
    }

    public function testToolCallsAreCountedAcrossAssistantMessages(): void
    {
        $this->assertSame(3, $this->parseFixture('review-with-tools.jsonl')->toolCalls);
    }

    public function testAssistantMessagesAreCounted(): void
    {
        $this->assertSame(3, $this->parseFixture('review-with-tools.jsonl')->assistantMessages);
    }

    public function testContentGivenAsTextPartsIsJoined(): void
    {
        $this->assertSame('Done: two findings.', $this->parseFixture('with-model-and-usage.jsonl')->resultText);
    }

    public function testModelIsReadWhenTheStreamCarriesIt(): void
    {
        $this->assertSame('k3', $this->parseFixture('with-model-and-usage.jsonl')->model);
    }

    public function testModelIsEmptyWhenTheStreamDoesNotCarryIt(): void
    {
        $this->assertSame('', $this->parseFixture('review-with-tools.jsonl')->model);
    }

    public function testUsageIsSummedUnderEitherNaming(): void
    {
        $summary = $this->parseFixture('with-model-and-usage.jsonl');

        $this->assertSame([2700, 100], [$summary->tokensIn, $summary->tokensOut]);
    }

    public function testUsageIsZeroWhenTheStreamDoesNotCarryIt(): void
    {
        $summary = $this->parseFixture('review-with-tools.jsonl');

        $this->assertSame([0, 0], [$summary->tokensIn, $summary->tokensOut]);
    }

    public function testLinesThatAreNotJsonAreCountedNotFatal(): void
    {
        $this->assertSame(1, $this->parseFixture('with-model-and-usage.jsonl')->unparsedLines);
    }

    public function testEmptyStreamHasNoAssistantMessage(): void
    {
        $this->assertSame(0, (new KimiStreamParser())->parse('')->assistantMessages);
    }
}
