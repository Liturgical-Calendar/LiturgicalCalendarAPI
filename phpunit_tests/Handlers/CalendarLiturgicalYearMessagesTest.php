<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Enum\YearType;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * A liturgical year is built from two civil years and cropped to the First Sunday of Advent of the first through the
 * day before the First Sunday of Advent of the second. Its messages about one day must be cropped the same way (#1207):
 * liturgical year 2025 runs from 1 December 2024 to 29 November 2025.
 */
final class CalendarLiturgicalYearMessagesTest extends AbstractHandlerTestCase
{
    /**
     * @return list<string>
     */
    private function messages(string $uri, array $pathParts): array
    {
        // Localhost never reads or writes the engine cache, so the calendar is built here and now.
        $serverAddress          = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';
        try {
            $handler = new CalendarHandler($pathParts);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($this->requestFor('GET', $uri, ['Accept' => 'application/json', 'Accept-Language' => 'en']));
        } finally {
            if (null === $serverAddress) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $serverAddress;
            }
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $body);
        self::assertIsArray($body->messages);
        return array_map(static function (mixed $m): string {
            self::assertInstanceOf(\stdClass::class, $m);
            self::assertIsString($m->text);
            return strip_tags($m->text);
        }, $body->messages);
    }

    /**
     * @param list<string> $messages
     * @return list<string>
     */
    private static function about(array $messages, string $celebration): array
    {
        return array_values(array_filter($messages, static fn (string $m): bool => str_contains($m, $celebration)));
    }

    public function testTheGeneralCalendarKeepsOnlyTheMessagesAboutItsOwnDays(): void
    {
        $messages = $this->messages('/calendar/2025?year_type=LITURGICAL', ['2025']);

        // 25 March 2024 fell in Holy Week, so the Annunciation went to 8 April 2024: before this liturgical year began.
        self::assertSame([], array_filter(self::about($messages, 'Annunciation'), static fn (string $m): bool => str_contains($m, '2024')));
        // 8 December 2024 was the Second Sunday of Advent, so the Immaculate Conception went to 9 December 2024: in it.
        self::assertNotSame([], array_filter(self::about($messages, 'Immaculate Conception'), static fn (string $m): bool => str_contains($m, '2024')));
    }

    /**
     * Easter 2057 is on 22 April, so the Sacred Heart is on 29 June and Sts Peter and Paul move to 30 June 2057: before
     * liturgical year 2058, which begins on 2 December 2057.
     */
    public function testTheTransferOfStsPeterAndPaulIsCroppedWithItsDay(): void
    {
        $transfer = static fn (array $messages): array => array_values(array_filter(
            self::about($messages, 'Paul'),
            static fn (string $m): bool => str_contains($m, 'has been transferred to') && str_contains($m, '2057')
        ));
        // Liturgical year 2057 ends on 1 December 2057, so it keeps the notice
        self::assertCount(1, $transfer($this->messages('/calendar/2057?year_type=LITURGICAL', ['2057'])));
        self::assertSame([], $transfer($this->messages('/calendar/2058?year_type=LITURGICAL', ['2058'])));
    }

    public function testANationalCalendarKeepsOnlyTheMessagesAboutItsOwnDays(): void
    {
        $messages = $this->messages('/calendar/nation/US/2025?year_type=LITURGICAL', ['nation', 'US', '2025']);

        self::assertSame([], array_filter(self::about($messages, 'Annunciation'), static fn (string $m): bool => str_contains($m, '2024')));
        self::assertNotSame([], array_filter(self::about($messages, 'Immaculate Conception'), static fn (string $m): bool => str_contains($m, '2024')));
    }

    /**
     * The decoded response of an Ambrosian calendar, built here and now, in Italian (the Ambrosian rite accepts only
     * `it` and `la`).
     *
     * @return array<string,mixed>
     */
    private function ambrosianCalendar(int $year, YearType $yearType): array
    {
        $uri                    = '/calendar/ambrosian/' . $year . '?year_type=' . $yearType->value;
        $serverAddress          = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';
        try {
            $handler = new CalendarHandler([(string) $year], Rite::AMBROSIAN);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle(
                $this->requestFor('GET', $uri, ['Accept' => 'application/json', 'Accept-Language' => 'it'])->withQueryParams(['year_type' => $yearType->value])
            );
        } finally {
            if (null === $serverAddress) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $serverAddress;
            }
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);
        return $body;
    }

    /**
     * @param array<string,mixed> $body
     * @return list<array{kind:string,date:?string,event_keys:list<string>}>
     */
    private static function ambrosianMessages(array $body): array
    {
        self::assertIsArray($body['messages']);
        $messages = [];
        foreach ($body['messages'] as $message) {
            self::assertIsArray($message);
            self::assertIsString($message['kind'] ?? null);
            self::assertIsArray($message['event_keys'] ?? null);
            $date = $message['date'] ?? null;
            self::assertTrue(null === $date || is_string($date));
            $messages[] = ['kind' => $message['kind'], 'date' => $date, 'event_keys' => array_values(array_filter($message['event_keys'], 'is_string'))];
        }
        return $messages;
    }

    /**
     * The dates of the first and last entries of `litcal`.
     *
     * @param array<string,mixed> $body
     * @return array{0:\DateTimeImmutable,1:\DateTimeImmutable}
     */
    private static function firstAndLastDay(array $body): array
    {
        self::assertIsArray($body['litcal']);
        $dates = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['date'] ?? null);
            $dates[] = new \DateTimeImmutable($event['date']);
        }
        if ([] === $dates) {
            self::fail('The calendar has no days');
        }
        return [min($dates), max($dates)];
    }

    /**
     * Ambrosian liturgical year 2025 runs from the First Sunday of Ambrosian Advent 2024 (17 November 2024) to the day
     * before that of 2025 (15 November 2025).
     */
    public function testTheAmbrosianLiturgicalYearKeepsOnlyTheMessagesAboutItsOwnDays(): void
    {
        $body           = $this->ambrosianCalendar(2025, YearType::LITURGICAL);
        [$first, $last] = self::firstAndLastDay($body);

        $dated   = array_values(array_filter(self::ambrosianMessages($body), static fn (array $m): bool => null !== $m['date']));
        $outside = array_values(array_filter($dated, static function (array $m) use ($first, $last): bool {
            $date = new \DateTimeImmutable((string) $m['date']);
            return $date < $first || $date > $last;
        }));
        self::assertNotSame([], $dated, 'Some message is about one day');
        self::assertSame([], $outside, 'Messages about days outside ' . $first->format('Y-m-d') . ' – ' . $last->format('Y-m-d'));
    }

    /**
     * 7 December 2025 is the Fourth Sunday of Ambrosian Advent, so St Ambrose is anticipated to Saturday 6 December
     * 2025: in Ambrosian liturgical year 2026, which begins on 16 November 2025, and not in 2025.
     */
    public function testTheAnticipationOfStAmbroseIsCroppedWithItsDay(): void
    {
        self::assertCount(1, self::anticipationOfStAmbrose($this->ambrosianCalendar(2026, YearType::LITURGICAL)));
        self::assertSame([], self::anticipationOfStAmbrose($this->ambrosianCalendar(2025, YearType::LITURGICAL)));
    }

    public function testTheAnticipationOfStAmbroseNamesTheSolemnityThatKeepsItFromMonday(): void
    {
        $messages = self::anticipationOfStAmbrose($this->ambrosianCalendar(2025, YearType::CIVIL));
        self::assertCount(1, $messages);
        self::assertSame(['StAmbrose', 'Advent4', 'ImmaculateConception'], $messages[0]['event_keys']);
    }

    /**
     * The messages that St Ambrose is moved to Saturday 6 December 2025, matched by key and date rather than by text.
     *
     * @param array<string,mixed> $body
     * @return list<array{kind:string,date:?string,event_keys:list<string>}>
     */
    private static function anticipationOfStAmbrose(array $body): array
    {
        return array_values(array_filter(
            self::ambrosianMessages($body),
            static fn (array $m): bool => MessageKind::MOVED->value === $m['kind'] && 'StAmbrose' === ( $m['event_keys'][0] ?? null )
                && '2025-12-06T00:00:00+00:00' === $m['date']
        ));
    }

    public function testEveryAmbrosianPrecedenceMessageHasADate(): void
    {
        $kinds    = [MessageKind::MOVED->value, MessageKind::SUPPRESSED->value, MessageKind::COINCIDING->value];
        $messages = array_values(array_filter(
            self::ambrosianMessages($this->ambrosianCalendar(2025, YearType::CIVIL)),
            static fn (array $m): bool => in_array($m['kind'], $kinds, true)
        ));
        self::assertNotSame([], $messages);
        self::assertSame([], array_values(array_filter($messages, static fn (array $m): bool => null === $m['date'])));
    }

    /**
     * The decoded response of the liturgical year of a national calendar, built here and now.
     *
     * @return array<string,mixed>
     */
    private function nationalLiturgicalYear(string $nation, int $year): array
    {
        $uri                    = '/calendar/nation/' . $nation . '/' . $year . '?year_type=LITURGICAL';
        $serverAddress          = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';
        try {
            $handler = new CalendarHandler(['nation', $nation, (string) $year]);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle(
                $this->requestFor('GET', $uri, ['Accept' => 'application/json', 'Accept-Language' => 'en'])->withQueryParams(['year_type' => 'LITURGICAL'])
            );
        } finally {
            if (null === $serverAddress) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $serverAddress;
            }
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);
        return $body;
    }

    /**
     * The Netherlands keeps the Feast of Our Lord Jesus Christ the Eternal High Priest (`eternal_high_priest`). Both
     * civil years a liturgical year is built from add it and say so; the message is about its day, so the liturgical
     * year keeps only the one whose day is its own. Matched by the link to the 2012 decree, which no locale translates.
     */
    public function testTheEternalHighPriestIsAnnouncedOnceInALiturgicalYear(): void
    {
        $body           = $this->nationalLiturgicalYear('NL', 2025);
        [$first, $last] = self::firstAndLastDay($body);
        self::assertIsArray($body['messages']);

        $found = [];
        foreach ($body['messages'] as $message) {
            self::assertIsArray($message);
            self::assertIsString($message['text'] ?? null);
            if (str_contains($message['text'], 'notitiae-2012-335-368.pdf')) {
                $found[] = $message;
            }
        }
        self::assertCount(1, $found, 'One message about the Eternal High Priest');
        self::assertIsString($found[0]['date'] ?? null, 'It is dated');
        $date = new \DateTimeImmutable($found[0]['date']);
        self::assertTrue($date >= $first && $date <= $last, $date->format('Y-m-d') . ' is within the liturgical year');
        self::assertSame(['JesusChristEternalHighPriest'], $found[0]['event_keys'] ?? null, 'It names its celebration');
    }
}
