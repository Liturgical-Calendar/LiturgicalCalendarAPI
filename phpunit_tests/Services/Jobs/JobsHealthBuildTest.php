<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\Jobs;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Services\Jobs\Catalog\JobCatalog;
use LiturgicalCalendar\Api\Services\Jobs\JobsHealth;
use LiturgicalCalendar\Tests\Repositories\RepositoryTestCase;
use LiturgicalCalendar\Tests\Support\EnvIsolationTrait;
use PHPUnit\Framework\Attributes\CoversClass;

/** JobsHealth::build(), which reads the real job_schedule table the way GET /health does. */
#[CoversClass(JobsHealth::class)]
final class JobsHealthBuildTest extends RepositoryTestCase
{
    use EnvIsolationTrait;

    protected function tearDown(): void
    {
        Connection::close();
    }

    public function testAnEmptyScheduleReportsEveryJobAndNoSupervisor(): void
    {
        $result = JobsHealth::build();

        self::assertSame('warning', $result['status']);
        self::assertFalse($result['supervisor']['alive']);
        self::assertSame(JobCatalog::default()->names(), array_keys($result['jobs']));
    }

    public function testWithoutADatabaseItSaysSo(): void
    {
        Connection::close();
        $result = $this->withoutEnv(['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'], static fn (): array => JobsHealth::build());

        self::assertSame('not_configured', $result['status']);
        self::assertSame([], $result['jobs']);
    }

    public function testAnUnreadableScheduleIsUnavailableNotAnError(): void
    {
        Connection::close();
        // withoutEnv() restores both DB_HOST and DB_PORT afterwards, whatever they were.
        $result = $this->withoutEnv(['DB_HOST', 'DB_PORT'], static function (): array {
            $_ENV['DB_HOST'] = '127.0.0.1';
            $_ENV['DB_PORT'] = '1';
            return JobsHealth::build();
        });

        self::assertSame('unavailable', $result['status']);
    }

    /**
     * The unreadable-schedule test points DB_PORT at a closed port. It must put the
     * original value back, or every later test in the process connects to 5432.
     */
    public function testTheUnreadableScheduleTestRestoresDbPort(): void
    {
        // A sentinel value, then the original put back, so this test leaks nothing either.
        $this->withoutEnv(['DB_PORT'], function (): void {
            $_ENV['DB_PORT'] = '65000';
            putenv('DB_PORT=65000');

            $this->testAnUnreadableScheduleIsUnavailableNotAnError();

            self::assertSame('65000', $_ENV['DB_PORT'] ?? null);
            self::assertSame('65000', getenv('DB_PORT'));
        });
    }
}
