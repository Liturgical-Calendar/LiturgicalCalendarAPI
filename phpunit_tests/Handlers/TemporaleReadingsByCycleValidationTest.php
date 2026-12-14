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
    private static function validate(\stdClass $readings, ReadingsType $type = ReadingsType::FERIAL, bool $cycleAllowed = true): void
    {
        $method = new \ReflectionMethod(TemporaleHandler::class, 'validateReadingsShape');
        $method->invoke(null, $type, $readings, "event 'OrdWeekday18Monday' readings.en.annum_I", $cycleAllowed);
    }

    private static function wrap(\stdClass $a, \stdClass $b, \stdClass $c): \stdClass
    {
        return (object) ['year_a' => $a, 'year_b' => $b, 'year_c' => $c];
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

    public function testAWrapperInsideAYearIsRefused(): void
    {
        $nested = self::wrap(self::ferial('Matthew 14:22-36'), self::ferial('Matthew 14:13-21'), self::ferial('Matthew 14:13-21'));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('readings.en.annum_I.year_a');
        self::validate(self::wrap($nested, self::ferial('Matthew 14:13-21'), self::ferial('Matthew 14:13-21')));
    }

    public function testAWrapperIsRefusedWhereTheSectionIsAlreadyDividedByCycle(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('already divided by Sunday cycle');
        self::validate(self::wrap(self::ferial('Matthew 14:22-36'), self::ferial('Matthew 14:13-21'), self::ferial('Matthew 14:13-21')), ReadingsType::FERIAL, false);
    }

    public function testAWrapperIsRefusedAroundReadingsOtherThanFerialOrFestive(): void
    {
        $day       = (object) ['first_reading' => 'Isaiah 52:7-10', 'responsorial_psalm' => 'Psalm 98:1, 2-3a, 3b-4, 5-6', 'second_reading' => 'Hebrews 1:1-6', 'gospel_acclamation' => '', 'gospel' => 'John 1:1-18'];
        $christmas = (object) ['vigil' => $day, 'night' => $day, 'dawn' => $day, 'day' => $day];

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('only around ferial or festive readings');
        self::validate(self::wrap($christmas, $christmas, $christmas), ReadingsType::CHRISTMAS);
    }
}
