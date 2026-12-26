<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Models\Calendar\CalendarMessage;
use LiturgicalCalendar\Api\Utilities;
use PHPUnit\Framework\TestCase;

final class CalendarMessageTest extends TestCase
{
    private static function utc(string $date): DateTime
    {
        return new DateTime($date, new \DateTimeZone('UTC'));
    }

    public function testKindValues(): void
    {
        $this->assertSame(
            ['added', 'moved', 'suppressed', 'reinstated', 'coinciding', 'grade_changed', 'renamed', 'not_applied', 'settings', 'data_issue', 'info'],
            MessageKind::values()
        );
    }

    public function testSerializesWithoutDate(): void
    {
        $message = new CalendarMessage(MessageKind::INFO, 'x');

        $this->assertSame('{"text":"x","kind":"info","event_keys":[]}', json_encode($message, JSON_THROW_ON_ERROR));
    }

    public function testSerializesDateInUtcRfc3339(): void
    {
        $message = new CalendarMessage(MessageKind::MOVED, 'x', self::utc('2027-03-22'));

        $this->assertSame('2027-03-22T00:00:00+00:00', $message->jsonSerialize()['date'] ?? null);
    }

    public function testANonUtcDateIsSerializedInUtc(): void
    {
        $date    = new DateTime('2027-03-22T02:00:00', new \DateTimeZone('Europe/Vatican'));
        $message = new CalendarMessage(MessageKind::MOVED, 'x', $date);

        $this->assertSame('2027-03-22T01:00:00+00:00', $message->jsonSerialize()['date'] ?? null);
        $this->assertSame('Europe/Vatican', $date->getTimezone()->getName());
    }

    public function testTheDateIsAClone(): void
    {
        $date    = self::utc('2027-03-22');
        $message = new CalendarMessage(MessageKind::MOVED, 'x', $date);
        $date->modify('+1 day');

        $this->assertSame('2027-03-22', $message->date?->format('Y-m-d'));
    }

    public function testEventKeysAreDeduplicatedInOrder(): void
    {
        $message = new CalendarMessage(MessageKind::MOVED, 'x', null, ['StJoseph', 'Lent4', 'StJoseph']);

        $this->assertSame(['StJoseph', 'Lent4'], $message->eventKeys);
        $this->assertSame(['StJoseph', 'Lent4'], $message->jsonSerialize()['event_keys']);
    }

    public function testTheAddedKeyIsNotSerialized(): void
    {
        $message = new CalendarMessage(MessageKind::ADDED, 'x', self::utc('2027-03-22'), [], 'SomeAddedKey');

        $this->assertSame('SomeAddedKey', $message->appliesWhile);
        $this->assertStringNotContainsString('SomeAddedKey', json_encode($message, JSON_THROW_ON_ERROR));
    }

    public function testXmlMessageElement(): void
    {
        $text = '<a href="u?a=1&b=2">"q"</a>';
        $data = Utilities::objectToArray((object) [
            'messages' => [
                new CalendarMessage(MessageKind::MOVED, $text, self::utc('2027-03-22'), ['A', 'B']),
                new CalendarMessage(MessageKind::INFO, 'y'),
                new CalendarMessage(MessageKind::ADDED, 'z', null, ['C']),
            ],
        ]);
        $xml  = new \SimpleXMLElement('<LiturgicalCalendar/>');
        Utilities::convertArray2XML($data, $xml);

        $messages = $xml->Messages->Message;
        $this->assertCount(3, $messages);
        $this->assertCount(0, $xml->xpath('//LitCalEvent') ?: []);

        $this->assertSame('0', (string) $messages[0]['idx']);
        $this->assertSame('moved', (string) $messages[0]['kind']);
        $this->assertSame('2027-03-22T00:00:00+00:00', (string) $messages[0]['date']);
        $this->assertSame($text, (string) $messages[0]->Text);
        $this->assertSame('A', (string) $messages[0]->EventKeys->Key[0]);
        $this->assertSame('1', (string) $messages[0]->EventKeys->Key[1]['idx']);
        $this->assertSame('B', (string) $messages[0]->EventKeys->Key[1]);

        $this->assertSame('1', (string) $messages[1]['idx']);
        $this->assertNull($messages[1]['date']);
        $this->assertCount(1, $messages[1]->EventKeys);
        $this->assertCount(0, $messages[1]->EventKeys->children());

        $this->assertSame('2', (string) $messages[2]['idx']);
        $this->assertSame('C', (string) $messages[2]->EventKeys->Key[0]);
    }

    public function testXmlStillAcceptsStringMessages(): void
    {
        $xml = new \SimpleXMLElement('<LiturgicalCalendar/>');
        Utilities::convertArray2XML(['messages' => ['a & <b>']], $xml);

        $this->assertSame('a & <b>', (string) $xml->Messages->Message[0]);
        $this->assertSame('0', (string) $xml->Messages->Message[0]['idx']);
    }
}
