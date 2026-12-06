<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Services\Jobs\Catalog\ClientUsageFlushJob;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;
use LiturgicalCalendar\Tests\Services\Jobs\Fixtures\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClientUsageFlushJob::class)]
final class ClientUsageFlushJobTest extends TestCase
{
    public function testWithoutRedisItSaysSo(): void
    {
        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });

        ( new ClientUsageFlushJob(null) )->run($ctx);

        self::assertSame(['client-usage-flush: Redis unavailable, nothing flushed'], $said);
    }
}
