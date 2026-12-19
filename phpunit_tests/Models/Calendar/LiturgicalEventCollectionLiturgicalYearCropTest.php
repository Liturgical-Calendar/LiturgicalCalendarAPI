<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsCommons;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A liturgical year is built from two civil years, each cropped to its part of the liturgical year and then merged. The
 * suppressed and reinstated celebrations are cropped by their own dates, like the celebrations of the calendar: a record
 * outside the liturgical year never survives, and never overwrites, on the merge by key, a record inside it.
 *
 * The liturgical year 2025 runs from the First Sunday of Advent, 1 December 2024, to 29 November 2025.
 */
#[CoversClass(LiturgicalEventCollection::class)]
final class LiturgicalEventCollectionLiturgicalYearCropTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    private function makeCollection(int $year, string $advent1): LiturgicalEventCollection
    {
        $params = new CalendarParams();
        $params->setParams(['year' => $year, 'locale' => 'en']);

        $cal = new LiturgicalEventCollection($params);
        $this->add($cal, 'Advent1', $advent1, LitGrade::HIGHER_SOLEMNITY);
        return $cal;
    }

    private function add(LiturgicalEventCollection $cal, string $key, string $date, LitGrade $grade): void
    {
        $common = LitCommons::create(['Martyrs:For Several Martyrs']);
        self::assertNotNull($common);

        $event = new LiturgicalEvent($key, new DateTime($date), LitColor::RED, LitEventType::FIXED, $grade, $common);
        $event->setReadings(new ReadingsCommons(LitCommons::create([LitCommon::NONE])));
        $cal->addLiturgicalEvent($key, $event);
    }

    private function suppress(LiturgicalEventCollection $cal, string $key, string $date): void
    {
        $this->add($cal, $key, $date, LitGrade::WEEKDAY);
        $cal->removeLiturgicalEvent($key);
    }

    /** The civil year before keeps only what follows the First Sunday of Advent. */
    public function testTheYearBeforeKeepsOnlyTheSuppressedEventsFromAdvent(): void
    {
        $before = $this->makeCollection(2024, '2024-12-01');
        $this->suppress($before, 'AdventWeekday2Friday', '2024-12-13');
        $this->suppress($before, 'OrdWeekday10Monday', '2024-06-10');
        $this->suppress($before, 'Reinstated', '2024-06-11');
        $before->reinstateEvent('Reinstated');

        $before->purgeDataBeforeAdvent();

        self::assertSame(['AdventWeekday2Friday'], $before->getSuppressedKeys());
        self::assertSame([], $before->getReinstatedKeys());
    }

    /** The civil year itself keeps only what precedes the First Sunday of Advent. */
    public function testTheYearItselfKeepsOnlyTheSuppressedEventsBeforeAdvent(): void
    {
        $year = $this->makeCollection(2025, '2025-11-30');
        $this->suppress($year, 'AdventWeekday2Friday', '2025-12-12');
        $this->suppress($year, 'OrdWeekday10Monday', '2025-06-09');
        $this->suppress($year, 'Reinstated', '2025-12-15');
        $year->reinstateEvent('Reinstated');

        $year->purgeDataAdventChristmas();

        self::assertSame(['OrdWeekday10Monday'], $year->getSuppressedKeys());
        self::assertSame([], $year->getReinstatedKeys());
    }

    /** A suppressed record inside the liturgical year stays, even when the same key is active outside it. */
    public function testAnInRangeRecordStaysWhenItsKeyIsActiveOutOfRange(): void
    {
        $before = $this->makeCollection(2024, '2024-12-01');
        $this->suppress($before, 'SomeSaint', '2024-12-20');
        $this->add($before, 'SomeSaint', '2024-03-01', LitGrade::MEMORIAL);

        $before->purgeDataBeforeAdvent();

        self::assertSame(['SomeSaint'], $before->getSuppressedKeys());
        self::assertSame('2024-12-20', $before->getSuppressedEventByKey('SomeSaint')?->date->format('Y-m-d'));
    }

    /** On the merge by key, the occurrence of December 2025 no longer overwrites that of December 2024. */
    public function testTheMergeKeepsTheOccurrenceInsideTheLiturgicalYear(): void
    {
        $before = $this->makeCollection(2024, '2024-12-01');
        $this->suppress($before, 'AdventWeekday2Friday', '2024-12-13');
        $year = $this->makeCollection(2025, '2025-11-30');
        $this->suppress($year, 'AdventWeekday2Friday', '2025-12-12');

        $before->purgeDataBeforeAdvent();
        $year->purgeDataAdventChristmas();
        $before->merge($year);

        self::assertSame('2024-12-13', $before->getSuppressedEventByKey('AdventWeekday2Friday')?->date->format('Y-m-d'));
    }
}
