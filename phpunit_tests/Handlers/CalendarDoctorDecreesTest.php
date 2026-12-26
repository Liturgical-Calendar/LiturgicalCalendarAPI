<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;
use LiturgicalCalendar\Tests\Support\MessageTexts;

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
    private function decodedFor(int $year, string $language, string $nation = ''): array
    {
        $segments = '' === $nation ? [(string) $year] : ['nation', $nation, (string) $year];
        $handler  = new CalendarHandler($segments);
        $handler->setAllowedReturnTypes([
            ReturnTypeParam::JSON,
            ReturnTypeParam::YAML,
            ReturnTypeParam::XML,
            ReturnTypeParam::ICS,
        ]);
        $response = $handler->handle(
            $this->requestFor('GET', '/calendar/' . implode('/', $segments), ['Accept' => 'application/json', 'Accept-Language' => $language])
        );
        self::assertSame(200, $response->getStatusCode());

        return $this->decodeJsonBody($response);
    }

    private function nameOf(int $year, string $language, string $eventKey, string $nation = ''): string
    {
        $decoded = $this->decodedFor($year, $language, $nation);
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

    /**
     * Italy makes Catherine its patron from 1939, with a name of its own that overrides the Missal's. Its row for
     * 1970 names her without the title (`name_key`), so the national calendar does not grant it a year early.
     *
     * @return array<string,array{int,string}>
     */
    public static function italianPatronNames(): array
    {
        return [
            '1970' => [1970, "Santa Caterina da Siena, vergine, patrona d'Italia"],
            '1971' => [1971, "Santa Caterina da Siena, vergine e dottore della Chiesa, patrona d'Italia"],
        ];
    }

    #[DataProvider('italianPatronNames')]
    public function testItalysPatronNameFollowsTheDoctorDecree(int $year, string $expected): void
    {
        self::assertSame($expected, $this->nameOf($year, 'it', 'StCatherineSiena', 'IT'));
    }

    /**
     * The Doctor message about a woman is translated under the `(SING_FEMM)` context (#1109). Until a language
     * translates that entry, the message falls back to the language's existing (masculine) translation, never to
     * English: an Italian calendar must not say "has been declared a Doctor of the Church".
     *
     * Irenaeus's 28 June falls on a Sunday in 2026, which suppresses his memorial and its message, so he is checked in 2027.
     * The Italian check is "della Chiesa", which the English fallback lacks and both "Dottore della Chiesa" and a
     * feminine translation's "Dottoressa della Chiesa" share.
     *
     * @return array<string,array{string,int,string,string}>
     */
    public static function doctorMessages(): array
    {
        return [
            'Catherine, it' => ['it', 2026, 'Santa Caterina da Siena', 'della Chiesa'],
            'Catherine, en' => ['en', 2026, 'Saint Catherine of Siena', 'has been declared a Doctor of the Church'],
            'Irenaeus, it'  => ['it', 2027, 'Sant\'Ireneo', 'della Chiesa'],
        ];
    }

    #[DataProvider('doctorMessages')]
    public function testTheDoctorMessageIsInTheRequestedLanguage(string $language, int $year, string $saint, string $expected): void
    {
        $decoded = $this->decodedFor($year, $language);
        self::assertIsArray($decoded['messages'] ?? null);
        $found = array_values(array_filter(
            MessageTexts::of($decoded['messages']),
            static fn (mixed $m): bool => is_string($m) && str_contains($m, $saint) && str_contains($m, (string) $year)
                && ( str_contains($m, 'Doctor') || str_contains($m, 'Dottore') )
        ));
        self::assertCount(1, $found, "Expected one Doctor message about {$saint} in the {$language} {$year} calendar.");
        self::assertIsString($found[0]);
        self::assertStringContainsString($expected, $found[0]);
    }
}
