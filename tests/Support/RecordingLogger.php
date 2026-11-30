<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

use function json_encode;

use const JSON_THROW_ON_ERROR;

/**
 * Collects every log record (level, message, context) to assert on them, e.g. that no secret is ever logged.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }

    /**
     * Every record serialized, to search for a value anywhere in messages and contexts.
     */
    public function dump(): string
    {
        return json_encode($this->records, JSON_THROW_ON_ERROR);
    }
}
