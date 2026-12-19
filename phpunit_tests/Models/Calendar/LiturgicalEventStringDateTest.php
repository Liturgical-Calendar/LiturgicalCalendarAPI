<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `fromObject()` and `fromArray()` accept the date as an RFC 3339 string as well as a DateTime. The string must
 * become the API's own DateTime, the type the constructor and the serializers expect: parsed as PHP's plain
 * \DateTime it failed the type check in `fromObject()` and could never be used.
 */
#[CoversClass(LiturgicalEvent::class)]
final class LiturgicalEventStringDateTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    public function testFromObjectAcceptsAnRfc3339StringDate(): void
    {
        $event = LiturgicalEvent::fromObject((object) [
            'name'  => 'Saint Testius',
            'date'  => '2026-05-21T00:00:00+00:00',
            'grade' => LitGrade::MEMORIAL->value,
        ]);

        self::assertInstanceOf(DateTime::class, $event->date);
        self::assertSame('2026-05-21T00:00:00+00:00', $event->date->format(\DateTime::ATOM));
    }

    public function testFromArrayAcceptsAnRfc3339StringDate(): void
    {
        $event = LiturgicalEvent::fromArray([
            'name'  => 'Saint Testius',
            'date'  => '2026-05-21T00:00:00+00:00',
            'grade' => LitGrade::MEMORIAL->value,
        ]);

        self::assertInstanceOf(DateTime::class, $event->date);
        self::assertSame('2026-05-21T00:00:00+00:00', $event->date->format(\DateTime::ATOM));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDates(): array
    {
        return [
            'not a date'          => ['tomorrow'],
            'date without a time' => ['2026-05-21'],
            'no such day'         => ['2026-02-30T00:00:00+00:00'],
        ];
    }

    #[DataProvider('invalidDates')]
    public function testFromObjectRefusesAStringThatIsNotRfc3339(string $date): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LiturgicalEvent::fromObject((object) ['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value]);
    }

    #[DataProvider('invalidDates')]
    public function testFromArrayRefusesAStringThatIsNotRfc3339(string $date): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value]);
    }
}
