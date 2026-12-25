<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Tests\Support\GoldenMaster;

/**
 * Regression for issue #739: CalendarHandler::prepareL10N() leaks LANGUAGE across
 * requests. A Latin (default) calendar request that follows a translated request in
 * the same process must still emit Latin/English message templates, not the previous
 * request's language — the situation a persistent PHP_CLI_SERVER worker creates when
 * two consecutive requests both miss the response cache.
 */
final class CalendarHandlerLocaleLeakTest extends AbstractHandlerTestCase
{
    private string $savedLocale;
    private ?string $savedLanguageEnv;
    private string $savedIcuDefault;
    private string $savedPrimaryLanguage;
    private string $savedRuntimeLocale;
    private bool $hadServerName;
    private ?string $savedServerName;

    protected function setUp(): void
    {
        // Snapshot every process-global bit of state this test (and the handlers it
        // invokes) will mutate, so tearDown() can restore the world exactly as it was
        // found rather than unconditionally clobbering values another test may rely on.
        //
        // Taken before parent::setUp() so the snapshot always happens: PHPUnit runs
        // tearDown() after a skip raised inside setUp(), and these properties are typed
        // with no defaults, so a snapshot taken after a skipping parent would leave
        // tearDown() fatally reading uninitialized state (#868).
        $this->savedLocale          = setlocale(LC_ALL, 0) ?: 'C';
        $languageEnv                = getenv('LANGUAGE');
        $this->savedLanguageEnv     = false === $languageEnv ? null : $languageEnv;
        $this->savedIcuDefault      = \Locale::getDefault();
        $this->savedPrimaryLanguage = LitLocale::$PRIMARY_LANGUAGE;
        $this->savedRuntimeLocale   = LitLocale::$RUNTIME_LOCALE;
        $this->hadServerName        = array_key_exists('SERVER_NAME', $_SERVER);
        $this->savedServerName      = $this->hadServerName ? (string) $_SERVER['SERVER_NAME'] : null;

        parent::setUp();

        // Force Router::isLocalhost() true so handle() bypasses the response cache and
        // actually runs prepareL10N() for every request (the leak is invisible when a
        // request is served from ServerCache).
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        // Restore the snapshot taken in setUp() so this test's deliberate locale
        // pollution can never leak into later tests.
        if ($this->hadServerName) {
            $_SERVER['SERVER_NAME'] = $this->savedServerName;
        } else {
            unset($_SERVER['SERVER_NAME']);
        }
        setlocale(LC_ALL, $this->savedLocale);
        putenv(null === $this->savedLanguageEnv ? 'LANGUAGE' : 'LANGUAGE=' . $this->savedLanguageEnv);
        \Locale::setDefault($this->savedIcuDefault);
        LitLocale::$PRIMARY_LANGUAGE = $this->savedPrimaryLanguage;
        LitLocale::$RUNTIME_LOCALE   = $this->savedRuntimeLocale;

        parent::tearDown();
    }

    public function testLatinCalendarAfterItalianRequestKeepsLatinMessages(): void
    {
        $returnTypes = [ReturnTypeParam::JSON, ReturnTypeParam::YAML, ReturnTypeParam::XML, ReturnTypeParam::ICS];

        // 0) The General (Latin) calendar on its own, for its messages: the golden
        //    master leaves `messages` out of every non-English calendar, so the
        //    comparison in step 3 cannot see a leak by itself.
        $baselineHandler = new CalendarHandler(['2024']);
        $baselineHandler->setAllowedReturnTypes($returnTypes);
        $baselineResponse = $baselineHandler->handle($this->requestFor('GET', '/calendar/2024', ['Accept' => 'application/json']));
        self::assertSame(200, $baselineResponse->getStatusCode());
        $baselineMessages = $this->decodeJsonBody($baselineResponse)['messages'] ?? null;
        self::assertIsArray($baselineMessages);
        self::assertNotEmpty($baselineMessages);

        // 1) A translated (Italian) request first — prepareL10N sets setlocale(it_IT)
        //    and putenv(LANGUAGE=it_IT:...).
        $itHandler = new CalendarHandler(['nation', 'IT', '2024']);
        $itHandler->setAllowedReturnTypes($returnTypes);
        $itResponse = $itHandler->handle($this->requestFor('GET', '/calendar/nation/IT/2024', ['Accept' => 'application/json', 'Accept-Language' => 'it']));
        self::assertSame(200, $itResponse->getStatusCode());

        // 2) Then the General (Latin) calendar in the SAME process.
        $latinHandler = new CalendarHandler(['2024']);
        $latinHandler->setAllowedReturnTypes($returnTypes);
        $latinResponse = $latinHandler->handle($this->requestFor('GET', '/calendar/2024', ['Accept' => 'application/json']));
        self::assertSame(200, $latinResponse->getStatusCode());

        // 3) The messages must equal those of the Latin calendar requested alone: if
        // LANGUAGE leaked from the Italian request, the gettext-translated message
        // templates come back Italian. The rest must match its golden master.
        $latinBody = $this->decodeJsonBody($latinResponse);
        self::assertSame($baselineMessages, $latinBody['messages'] ?? null, 'Latin calendar messages leaked the previous request language (#739).');

        $actual   = GoldenMaster::normalize($latinBody);
        $expected = json_decode((string) file_get_contents(GoldenMaster::fixturePath('general-2024')), true, 512, JSON_THROW_ON_ERROR);
        self::assertEquals($expected, $actual, 'Latin calendar leaked the previous request language (#739).');
    }
}
