<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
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
     * Every RFC 3339 spelling of a date-time, and the UTC instant it names.
     *
     * @return array<string, array{string, string}>
     */
    public static function validDates(): array
    {
        return [
            'numeric offset'       => ['2026-05-21T00:00:00+00:00', '2026-05-21T00:00:00+00:00'],
            'Z'                    => ['2026-05-21T00:00:00Z', '2026-05-21T00:00:00+00:00'],
            'lowercase t and z'    => ['2026-05-21t00:00:00z', '2026-05-21T00:00:00+00:00'],
            'fraction of seconds'  => ['2026-05-21T00:00:00.000Z', '2026-05-21T00:00:00+00:00'],
            'non-UTC offset'       => ['2026-05-21T00:00:00+02:00', '2026-05-20T22:00:00+00:00'],
            'unknown local offset' => ['2026-05-21T00:00:00-00:00', '2026-05-21T00:00:00+00:00'],
        ];
    }

    #[DataProvider('validDates')]
    public function testEveryRfc3339SpellingIsReadAsAUtcDateTime(string $date, string $utc): void
    {
        $fromObject = LiturgicalEvent::fromObject((object) ['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value]);
        $fromArray  = LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value]);

        foreach ([$fromObject, $fromArray] as $event) {
            self::assertInstanceOf(DateTime::class, $event->date);
            self::assertSame($utc, $event->date->format(\DateTime::ATOM));
        }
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
            'no such hour'        => ['2026-05-21T24:00:00+00:00'],
            'no such offset'      => ['2026-05-21T00:00:00+24:00'],
            'no offset'           => ['2026-05-21T00:00:00'],
            'trailing newline'    => ["2026-05-21T00:00:00Z\n"],
        ];
    }

    /**
     * Colors as either factory accepts them, and the list they become.
     *
     * @return array<string, array{mixed, LitColor[]}>
     */
    public static function validColors(): array
    {
        return [
            'a single case'      => [LitColor::RED, [LitColor::RED]],
            'a list of cases'    => [[LitColor::RED], [LitColor::RED]],
            'a name'             => ['red', [LitColor::RED]],
            'a list of names'    => [['red', 'white'], [LitColor::RED, LitColor::WHITE]],
            'sparse keys, cases' => [[0 => LitColor::RED, 2 => LitColor::WHITE], [LitColor::RED, LitColor::WHITE]],
            'sparse keys, names' => [[0 => 'red', 2 => 'white'], [LitColor::RED, LitColor::WHITE]],
        ];
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidColors(): array
    {
        return [
            'an empty list'           => [[]],
            'a case of another enum'  => [[LitColor::RED, LitGrade::MEMORIAL]],
            'names and cases mixed'   => [['red', LitColor::WHITE]],
            'an unknown name'         => ['plaid'],
            'an unknown name in list' => [['red', 'plaid']],
            'a number'                => [3],
        ];
    }

    /**
     * @param LitColor[] $expected
     */
    #[DataProvider('validColors')]
    public function testEitherFactoryReadsTheColorsAsAList(mixed $color, array $expected): void
    {
        $fromArray  = LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => '2026-05-21T00:00:00Z', 'grade' => LitGrade::MEMORIAL->value, 'color' => $color]);
        $fromObject = LiturgicalEvent::fromObject((object) ['name' => 'Saint Testius', 'date' => '2026-05-21T00:00:00Z', 'grade' => LitGrade::MEMORIAL->value, 'color' => $color]);

        self::assertSame($expected, $fromArray->color);
        self::assertSame($expected, $fromObject->color);
        // A list, so that it is serialized as a JSON array rather than an object
        self::assertTrue(array_is_list($fromArray->color));
        self::assertTrue(array_is_list($fromObject->color));
    }

    #[DataProvider('invalidColors')]
    public function testFromArrayRefusesAnInvalidColor(mixed $color): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => '2026-05-21T00:00:00Z', 'grade' => LitGrade::MEMORIAL->value, 'color' => $color]);
    }

    #[DataProvider('invalidColors')]
    public function testFromObjectRefusesAnInvalidColor(mixed $color): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LiturgicalEvent::fromObject((object) ['name' => 'Saint Testius', 'date' => '2026-05-21T00:00:00Z', 'grade' => LitGrade::MEMORIAL->value, 'color' => $color]);
    }

    public function testEitherFactoryRefusesAnUnknownType(): void
    {
        foreach (
            [
                static fn () => LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => '2026-05-21T00:00:00Z', 'grade' => 3, 'type' => 'sometimes']),
                static fn () => LiturgicalEvent::fromObject((object) ['name' => 'Saint Testius', 'date' => '2026-05-21T00:00:00Z', 'grade' => 3, 'type' => 'sometimes']),
            ] as $factory
        ) {
            try {
                $factory();
                self::fail('An unknown type was accepted');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testADateTimeInAZoneWithAZeroOffsetIsStillReadInUtc(): void
    {
        $date  = new DateTime('2026-01-15 00:00:00', new \DateTimeZone('Europe/London'));
        $event = LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value]);

        self::assertSame('UTC', $event->date->getTimezone()->getName());
        self::assertSame('Europe/London', $date->getTimezone()->getName());
    }

    public function testADateTimeAlreadyInUtcIsKeptAsItIs(): void
    {
        $date = new DateTime('2026-05-21 00:00:00', new \DateTimeZone('UTC'));
        self::assertSame($date, LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value])->date);
    }

    public function testADateTimeGivenInAnotherTimezoneIsReadInUtcWithoutChangingTheCallersObject(): void
    {
        $date  = new DateTime('2026-05-21T00:00:00+02:00');
        $event = LiturgicalEvent::fromArray(['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value]);

        self::assertSame('2026-05-20T22:00:00+00:00', $event->date->format(\DateTime::ATOM));
        self::assertSame('2026-05-21T00:00:00+02:00', $date->format(\DateTime::ATOM));

        $object = (object) ['name' => 'Saint Testius', 'date' => $date, 'grade' => LitGrade::MEMORIAL->value];
        self::assertSame('2026-05-20T22:00:00+00:00', LiturgicalEvent::fromObject($object)->date->format(\DateTime::ATOM));
        self::assertSame('2026-05-21T00:00:00+02:00', $date->format(\DateTime::ATOM));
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
