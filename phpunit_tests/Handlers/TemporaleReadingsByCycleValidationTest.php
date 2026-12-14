<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\ReadingsType;
use LiturgicalCalendar\Api\Handlers\TemporaleHandler;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A temporale write carries a weekday's readings back as `GET /temporale` served them, which for a weekday whose
 * readings depend on the Sunday cycle is `year_a`, `year_b` and `year_c` (CommonDef.json `ReadingsByCycle`).
 * The write must accept that round trip, and still hold each year to the event's shape.
 */
#[CoversClass(TemporaleHandler::class)]
final class TemporaleReadingsByCycleValidationTest extends TestCase
{
    private static function validate(\stdClass $readings): void
    {
        $method = new \ReflectionMethod(TemporaleHandler::class, 'validateReadingsShape');
        $method->invoke(null, ReadingsType::FERIAL, $readings, "event 'OrdWeekday18Monday' readings.en.annum_I");
    }

    private static function ferial(string $gospel): \stdClass
    {
        return (object) ['first_reading' => 'Numbers 11:4b-15', 'responsorial_psalm' => 'Psalm 81:12-13, 14-15, 16-17', 'gospel_acclamation' => 'Matthew 4:4b', 'gospel' => $gospel];
    }

    public function testAFlatSetIsStillAccepted(): void
    {
        self::validate(self::ferial('Matthew 14:13-21'));
        $this->addToAssertionCount(1);
    }

    public function testOneSetPerYearIsAccepted(): void
    {
        self::validate((object) ['year_a' => self::ferial('Matthew 14:22-36'), 'year_b' => self::ferial('Matthew 14:13-21'), 'year_c' => self::ferial('Matthew 14:13-21')]);
        $this->addToAssertionCount(1);
    }

    public function testEachYearIsHeldToTheEventsShape(): void
    {
        $festive                 = self::ferial('Matthew 14:22-36');
        $festive->second_reading = 'Romans 8:35, 37-39';

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('readings.en.annum_I.year_a');
        self::validate((object) ['year_a' => $festive, 'year_b' => self::ferial('Matthew 14:13-21'), 'year_c' => self::ferial('Matthew 14:13-21')]);
    }

    public function testAMissingYearIsNotMistakenForTheWrapper(): void
    {
        $this->expectException(ValidationException::class);
        self::validate((object) ['year_a' => self::ferial('Matthew 14:22-36'), 'year_b' => self::ferial('Matthew 14:13-21')]);
    }
}
