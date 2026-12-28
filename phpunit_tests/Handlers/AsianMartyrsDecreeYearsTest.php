<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Three celebrations were inserted into the General Roman Calendar by decree before the 2002 Missal printed them
 * (#1306): Sts Andrew Kim Taegon, Paul Chong Hasang and companions on 20 September, an obligatory memorial, from 1985
 * (Prot. N. 570/85, 12 March 1985); Sts Lawrence Ruiz and companions on 28 September, an optional memorial, from 1988
 * (Prot. N. 1215/87, 22 March 1988); Sts Andrew Dung-Lac and companions on 24 November, an obligatory memorial, from
 * 1989 (Prot. N. CD 154/89, 1 June 1989). From 2002 the Missal carries them, so the decree no longer adds them. Italy
 * keeps them with the names of its 1983 Missal, from the same years.
 */
#[CoversClass(CalendarHandler::class)]
final class AsianMartyrsDecreeYearsTest extends AbstractHandlerTestCase
{
    /** @var array<mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        setlocale(LC_ALL, 'C');
        parent::tearDown();
    }

    /**
     * [event key, grade, the year before the decree, the year of the decree, in which its day is a free weekday].
     *
     * @return array<string, array{string, int, int, int}>
     */
    public static function martyrs(): array
    {
        return [
            'Korean martyrs'     => ['StAndrewKimTaegon', 3, 1984, 1985],
            'Philippine martyrs' => ['StsLawrenceRuiz', 2, 1987, 1988],
            'Vietnamese martyrs' => ['StAndrewDungLac', 3, 1988, 1989],
        ];
    }

    /**
     * @param string[] $path
     * @return array<string, mixed>
     */
    private function calendar(array $path, string $uri): array
    {
        $handler = new CalendarHandler($path);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', $uri, ['Accept' => 'application/json']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal']);
        self::assertIsArray($body['messages']);
        return $body;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function gradeIn(array $body, string $key): ?int
    {
        self::assertIsArray($body['litcal']);
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            if (( $event['event_key'] ?? null ) === $key) {
                self::assertIsInt($event['grade']);
                return $event['grade'];
            }
        }
        return null;
    }

    /**
     * The texts of the messages that add the celebration.
     *
     * @param array<string, mixed> $body
     * @return string[]
     */
    private static function addedMessages(array $body, string $key): array
    {
        self::assertIsArray($body['messages']);
        $texts = [];
        foreach ($body['messages'] as $message) {
            self::assertIsArray($message);
            self::assertIsArray($message['event_keys']);
            if ($message['kind'] === 'added' && in_array($key, $message['event_keys'], true)) {
                self::assertIsString($message['text']);
                $texts[] = $message['text'];
            }
        }
        return $texts;
    }

    /**
     * @return array<string, mixed>
     */
    private function general(int $year): array
    {
        return $this->calendar([(string) $year], "/calendar/$year");
    }

    /**
     * @return array<string, mixed>
     */
    private function italy(int $year): array
    {
        return $this->calendar(['nation', 'IT', (string) $year], "/calendar/nation/IT/$year");
    }

    #[DataProvider('martyrs')]
    public function testTheGeneralCalendarKeepsTheMartyrsFromTheYearOfTheDecree(string $key, int $grade, int $before, int $from): void
    {
        self::assertNull(self::gradeIn($this->general($before), $key), "$key in $before");

        $body = $this->general($from);
        self::assertSame($grade, self::gradeIn($body, $key), "$key in $from");
        $added = self::addedMessages($body, $key);
        self::assertCount(1, $added, "$key in $from");
        self::assertStringContainsString((string) $from, $added[0], 'the message gives the year of the decree');
        self::assertStringContainsString('cultodivino.va', $added[0], 'the message cites the decree in Notitiae');
    }

    #[DataProvider('martyrs')]
    public function testTheGeneralCalendarKeepsThemUntilTheMissalOf2002(string $key, int $grade, int $before, int $from): void
    {
        self::assertLessThan(2002, $from);
        self::assertNull(self::gradeIn($this->general($before), $key), "$key in $before");
        self::assertSame($grade, self::gradeIn($this->general(2001), $key), "$key in 2001");
    }

    public function testFrom2002TheMissalAloneAddsThem(): void
    {
        // 24 November 2002 was a Sunday: only the two September memorials are on free days
        $body = $this->general(2002);
        foreach (['StAndrewKimTaegon', 'StsLawrenceRuiz'] as $key) {
            $added = self::addedMessages($body, $key);
            self::assertCount(1, $added, "$key in 2002");
            self::assertStringNotContainsString('cultodivino.va', $added[0], "$key in 2002 comes from the Missal");
        }
    }

    #[DataProvider('martyrs')]
    public function testItalyKeepsTheMartyrsFromTheYearOfTheDecree(string $key, int $grade, int $before, int $from): void
    {
        self::assertNull(self::gradeIn($this->italy($before), $key), "$key in Italy in $before");
        self::assertSame($grade, self::gradeIn($this->italy($from), $key), "$key in Italy in $from");
    }
}
