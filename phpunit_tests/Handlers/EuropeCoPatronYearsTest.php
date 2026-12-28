<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The co-patrons of Europe are kept as feasts from the year the Congregation's circular letters give (#1282): Sts Cyril
 * and Methodius from 1981 (Prot. CD 199/81, 18 January 1981), St Bridget, St Catherine of Siena and St Teresa Benedicta
 * of the Cross from 2000 (Prot. N. 2350/99/L, 23 October 1999). The Netherlands has no rows of its own for any of them,
 * so its calendar shows the European layer alone.
 */
#[CoversClass(CalendarHandler::class)]
final class EuropeCoPatronYearsTest extends AbstractHandlerTestCase
{
    private const int FEAST = 4;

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
     * [event key, the last year before the letter, its grade then (null: not celebrated), a year from the letter on in
     * which its day is free]. A Sunday or the Octave of Easter takes the day otherwise: 23 July fell on a Sunday in 2000,
     * and 29 April on the Saturday in the Octave of Easter in 2000 and on the Third Sunday of Easter in 2001.
     *
     * @return array<string, array{string, int, ?int, int}>
     */
    public static function coPatrons(): array
    {
        return [
            'Sts Cyril and Methodius'          => ['StsCyrilMethodius', 1980, 3, 1981],
            'St Bridget'                       => ['StBridget', 1999, 2, 2001],
            'St Catherine of Siena'            => ['StCatherineSiena', 1999, 3, 2002],
            'St Teresa Benedicta of the Cross' => ['StEdithStein', 1999, null, 2000],
        ];
    }

    private function gradeOf(string $key, int $year, string $nation = 'NL'): ?int
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/nation/$nation/$year", ['Accept' => 'application/json']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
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

    #[DataProvider('coPatrons')]
    public function testACoPatronIsAFeastFromTheYearOfTheLetter(string $key, int $before, ?int $gradeBefore, int $from): void
    {
        self::assertSame($gradeBefore, $this->gradeOf($key, $before), "$key in $before");
        self::assertSame(self::FEAST, $this->gradeOf($key, $from), "$key in $from");
    }

    /**
     * Italy keeps St Catherine of Siena, its patroness, a feast in every year: its own row hands over to the Europe layer
     * when the European feast begins, in 2000.
     */
    public function testItalyKeepsItsPatronessAFeastUntilTheEuropeanFeastBegins(): void
    {
        foreach ([1998, 1999, 2002] as $year) {
            self::assertSame(self::FEAST, $this->gradeOf('StCatherineSiena', $year, 'IT'), "StCatherineSiena in Italy in $year");
        }
    }
}
