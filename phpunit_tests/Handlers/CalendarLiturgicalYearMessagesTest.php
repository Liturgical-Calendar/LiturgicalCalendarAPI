<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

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
}
