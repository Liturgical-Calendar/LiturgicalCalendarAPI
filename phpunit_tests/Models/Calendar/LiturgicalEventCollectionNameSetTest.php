<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The collection remembers which celebrations a decree or a calendar layer has named (#1309), so that the Missal
 * edition's name is chosen again by the settled date only for the others. A name restated as it already reads is still
 * a choice: a layer that restores the edition's earlier wording must keep it.
 */
#[CoversClass(LiturgicalEventCollection::class)]
final class LiturgicalEventCollectionNameSetTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    private function collectionWith(string $name): LiturgicalEventCollection
    {
        $params = new CalendarParams();
        $params->setParams(['year' => 2016, 'locale' => 'it']);
        $cal          = new LiturgicalEventCollection($params);
        $event        = new LiturgicalEvent($name, new DateTime('2016-04-04'));
        $event->grade = LitGrade::SOLEMNITY;
        $cal->addLiturgicalEvent('Annunciation', $event);
        return $cal;
    }

    public function testANameNobodySetIsNotReported(): void
    {
        self::assertFalse($this->collectionWith('EARLIER')->nameWasSet('Annunciation'));
    }

    public function testANameChangedAndRestoredIsReported(): void
    {
        $cal = $this->collectionWith('EARLIER');
        $cal->setProperty('Annunciation', 'name', 'REGIONAL');
        $cal->setProperty('Annunciation', 'name', 'EARLIER');
        self::assertSame('EARLIER', $cal->getLiturgicalEvent('Annunciation')?->name);
        self::assertTrue($cal->nameWasSet('Annunciation'));
    }

    public function testANameRestatedAsItReadsIsReported(): void
    {
        $cal = $this->collectionWith('EARLIER');
        self::assertFalse($cal->setProperty('Annunciation', 'name', 'EARLIER'), 'nothing changes');
        self::assertTrue($cal->nameWasSet('Annunciation'));
    }

    public function testAnotherPropertyIsNotANameChoice(): void
    {
        $cal = $this->collectionWith('EARLIER');
        $cal->setProperty('Annunciation', 'grade', LitGrade::FEAST);
        self::assertFalse($cal->nameWasSet('Annunciation'));
    }

    public function testAnUnknownKeyIsNotReported(): void
    {
        $cal = $this->collectionWith('EARLIER');
        $cal->setProperty('StJoseph', 'name', 'X');
        self::assertFalse($cal->nameWasSet('StJoseph'));
    }
}
