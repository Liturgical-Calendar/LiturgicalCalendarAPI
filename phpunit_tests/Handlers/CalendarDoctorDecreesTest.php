<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A saint declared a Doctor of the Church after the 1970 Missal is "virgin" until the year after the declaration,
 * and "virgin and Doctor of the Church" from then on, through a `makeDoctor` decree (#1083).
 *
 * Teresa of Jesus (27 September 1970) and Catherine of Siena (4 October 1970) were proclaimed months after the
 * Missal was printed, so 1970 is the last year without the title.
 */
final class CalendarDoctorDecreesTest extends AbstractHandlerTestCase
{
    /** @var array<mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache, so each assertion sees a freshly computed calendar.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @return array<string,mixed>
     */
    private function decodedFor(int $year, string $language): array
    {
        $handler = new CalendarHandler([(string) $year]);
        $handler->setAllowedReturnTypes([
            ReturnTypeParam::JSON,
            ReturnTypeParam::YAML,
            ReturnTypeParam::XML,
            ReturnTypeParam::ICS,
        ]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/{$year}", ['Accept' => 'application/json', 'Accept-Language' => $language])
        );
        self::assertSame(200, $response->getStatusCode());

        return $this->decodeJsonBody($response);
    }

    private function nameOf(int $year, string $language, string $eventKey): string
    {
        $decoded = $this->decodedFor($year, $language);
        self::assertIsArray($decoded['litcal'] ?? null);
        foreach ($decoded['litcal'] as $event) {
            if (is_array($event) && ( $event['event_key'] ?? null ) === $eventKey) {
                self::assertIsString($event['name'] ?? null);
                return $event['name'];
            }
        }
        self::fail("No liturgical event with event_key '{$eventKey}' in the {$year} calendar.");
    }

    /** @return array<string,array{string,string,int,string}> */
    public static function names(): array
    {
        return [
            'Catherine, en, 1970' => ['StCatherineSiena', 'en', 1970, 'Saint Catherine of Siena, Virgin'],
            'Catherine, en, 1971' => ['StCatherineSiena', 'en', 1971, 'Saint Catherine of Siena, Virgin and Doctor of the Church'],
            'Catherine, la, 1970' => ['StCatherineSiena', 'la', 1970, 'Sanctæ Catharinæ Senensis, virginis'],
            'Catherine, la, 1971' => ['StCatherineSiena', 'la', 1971, 'Sanctæ Catharinæ Senensis, virginis et Ecclesiæ doctoris'],
            'Teresa, en, 1970'    => ['StTeresaJesus', 'en', 1970, 'Saint Teresa of Jesus, Virgin'],
            'Teresa, en, 1971'    => ['StTeresaJesus', 'en', 1971, 'Saint Teresa of Jesus, Virgin and Doctor of the Church'],
            'Teresa, la, 1971'    => ['StTeresaJesus', 'la', 1971, 'Sanctæ Teresiæ a Iesu, virginis et Ecclesiæ doctoris'],
            'Teresa, it, 2026'    => ['StTeresaJesus', 'it', 2026, 'Santa Teresa di Gesù, vergine e dottore della Chiesa'],
        ];
    }

    #[DataProvider('names')]
    public function testTheDoctorTitleStartsTheYearAfterTheDeclaration(string $eventKey, string $language, int $year, string $expected): void
    {
        self::assertSame($expected, $this->nameOf($year, $language, $eventKey));
    }
}
