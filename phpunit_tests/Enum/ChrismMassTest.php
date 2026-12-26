<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Enum;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChrismMass::class)]
final class ChrismMassTest extends TestCase
{
    public function testOnlyTheDaysOfHolyWeekFromMondayToThursdayAreOffered(): void
    {
        self::assertSame(['HOLY_THURSDAY', 'HOLY_WEDNESDAY', 'HOLY_TUESDAY', 'HOLY_MONDAY'], ChrismMass::values());
        self::assertFalse(ChrismMass::isValid('HOLY_FRIDAY'));
        self::assertFalse(ChrismMass::isValid('PALM_SUNDAY'));
    }

    /** @return array<string,array{ChrismMass,string}> */
    public static function days(): array
    {
        return [
            'Holy Thursday'  => [ChrismMass::HOLY_THURSDAY, '2026-04-02'],
            'Holy Wednesday' => [ChrismMass::HOLY_WEDNESDAY, '2026-04-01'],
            'Holy Tuesday'   => [ChrismMass::HOLY_TUESDAY, '2026-03-31'],
            'Holy Monday'    => [ChrismMass::HOLY_MONDAY, '2026-03-30']
        ];
    }

    #[DataProvider('days')]
    public function testTheDayIsCountedBackFromEaster(ChrismMass $chrismMass, string $date): void
    {
        $easter = DateTime::fromFormat('05-04-2026');
        self::assertSame($date, $chrismMass->dateFor($easter)->format('Y-m-d'));
        self::assertSame('2026-04-05', $easter->format('Y-m-d'), 'Easter itself is left as it was');
    }
}
