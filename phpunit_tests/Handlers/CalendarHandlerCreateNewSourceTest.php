<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use LiturgicalCalendar\Tests\Support\MessageTexts;

/**
 * When a wider region creates a celebration, the message that reports it names the source the row gives, a link to
 * the document or the decree, rather than an unknown source.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerCreateNewSourceTest extends AbstractHandlerTestCase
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
        parent::tearDown();
    }

    /** @return array<string, array{string, int, string, string}> */
    public static function rows(): array
    {
        return [
            'the Americas create Our Lady of Guadalupe' => ['CA', 2000, 'en', 'hf_jp-ii_hom_19990123_mexico-guadalupe.html'],
            'Europe creates St Edith Stein'             => ['IT', 2000, 'it', 'co-patronesses-europe.html'],
        ];
    }

    #[DataProvider('rows')]
    public function testTheMessageForACreatedCelebrationLinksToTheSourceOfTheRow(string $nation, int $year, string $locale, string $document): void
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/nation/$nation/$year?year_type=CIVIL", ['Accept' => 'application/json', 'Accept-Language' => $locale])->withQueryParams(['year_type' => 'CIVIL']));
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['messages'] ?? null);

        $citing = array_filter(
            MessageTexts::of($body['messages']),
            static fn (mixed $m): bool => is_string($m) && str_contains($m, $document)
        );
        self::assertNotEmpty($citing, "the message that reports the celebration should link to $document");
        foreach ($citing as $message) {
            self::assertIsString($message);
            self::assertStringNotContainsString('unknown', $message);
        }
    }
}
