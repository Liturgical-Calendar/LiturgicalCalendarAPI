<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UsageRepository::class)]
final class UsageRepositoryTest extends RepositoryTestCase
{
    private const DAY = '2026-12-17';

    private UsageRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new UsageRepository(self::$pdo);
    }

    /** @return array<string, int> route => requests */
    private function rows(): array
    {
        $stmt = self::$pdo->query('SELECT route, requests FROM usage_daily ORDER BY route');
        self::assertNotFalse($stmt);
        $out = [];
        /** @var array{route: string, requests: int|string} $row */
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['route']] = (int) $row['requests'];
        }

        return $out;
    }

    public function testAddAccumulates(): void
    {
        $this->repo->add(self::DAY, UsageSource::PROJECT, '11111111-1111-4111-8111-111111111111', 'calendar', 2);
        $this->repo->add(self::DAY, UsageSource::PROJECT, '11111111-1111-4111-8111-111111111111', 'calendar', 3);

        self::assertSame(['calendar' => 5], $this->rows());
    }

    public function testDifferentRoutesAreSeparateRows(): void
    {
        $this->repo->add(self::DAY, UsageSource::ANONYMOUS, '', 'calendar', 1);
        $this->repo->add(self::DAY, UsageSource::ANONYMOUS, '', 'events', 4);

        self::assertSame(['calendar' => 1, 'events' => 4], $this->rows());
    }
}
