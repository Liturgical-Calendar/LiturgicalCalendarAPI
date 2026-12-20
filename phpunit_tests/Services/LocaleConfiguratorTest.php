<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\LocaleConfigurator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocaleConfigurator::class)]
final class LocaleConfiguratorTest extends TestCase
{
    private string $savedApiFilePath     = '';
    private string|false $savedLanguage  = false;
    private string $savedIcuDefault      = 'en';
    private string|false $savedLocale    = false;
    private string $savedPrimaryLanguage = LitLocale::LATIN_PRIMARY_LANGUAGE;
    private string $savedRuntimeLocale   = 'en_US';
    private string $savedTextDomain      = 'messages';

    protected function setUp(): void
    {
        $this->savedApiFilePath = isset(Router::$apiFilePath) ? Router::$apiFilePath : '';
        $this->savedLanguage    = getenv('LANGUAGE');
        $this->savedIcuDefault  = \Locale::getDefault();
        $this->savedLocale      = setlocale(LC_ALL, 0);
        $this->savedTextDomain  = textdomain(null);
        // configure() now publishes these (#865), so this test mutates them too.
        $this->savedPrimaryLanguage = LitLocale::$PRIMARY_LANGUAGE;
        $this->savedRuntimeLocale   = LitLocale::$RUNTIME_LOCALE;

        // JsonData::FOLDER->path() prefixes Router::$apiFilePath; point it at the repo root.
        Router::$apiFilePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;

        // Start from a clean process-global locale.
        setlocale(LC_ALL, 'C');
        putenv('LANGUAGE');
    }

    protected function tearDown(): void
    {
        Router::$apiFilePath = $this->savedApiFilePath;
        if ($this->savedLocale !== false) {
            setlocale(LC_ALL, $this->savedLocale);
        }
        if ($this->savedLanguage === false) {
            putenv('LANGUAGE');
        } else {
            putenv('LANGUAGE=' . $this->savedLanguage);
        }
        textdomain($this->savedTextDomain);
        \Locale::setDefault($this->savedIcuDefault);
        LitLocale::$PRIMARY_LANGUAGE = $this->savedPrimaryLanguage;
        LitLocale::$RUNTIME_LOCALE   = $this->savedRuntimeLocale;
    }

    public function testRegionlessLanguageResolvesViaLikelySubtags(): void
    {
        $result = LocaleConfigurator::configure('en');
        self::assertSame('en', $result->primaryLanguage);
        self::assertSame('en_US', $result->runtimeLocale);
        self::assertFalse($result->isLatin);
        self::assertStringStartsWith('en_US', (string) getenv('LANGUAGE'));
    }

    public function testFrenchResolvesToInstalledRegionVariant(): void
    {
        $result = LocaleConfigurator::configure('fr');
        self::assertSame('fr', $result->primaryLanguage);
        self::assertSame('fr_FR', $result->runtimeLocale);
        self::assertFalse($result->isLatin);
    }

    public function testRegionBearingLocaleIsPreserved(): void
    {
        $result = LocaleConfigurator::configure('it_IT');
        self::assertSame('it', $result->primaryLanguage);
        self::assertSame('it_IT', $result->runtimeLocale);
    }

    /**
     * Latin has no system locale, and glibc ignores every gettext catalogue while LC_MESSAGES is C (C.UTF-8
     * too). configure() keeps every other category at C and switches only LC_MESSAGES to an installed locale,
     * so that LANGUAGE=la selects the Latin catalogue.
     */
    public function testLatinReadsTheLatinCatalogue(): void
    {
        putenv('LANGUAGE=it_IT.utf8:it_IT:it:en'); // simulate a prior translated request
        foreach ([LitLocale::LATIN_PRIMARY_LANGUAGE, LitLocale::LATIN] as $latin) {
            $result = LocaleConfigurator::configure($latin);
            self::assertTrue($result->isLatin, "{$latin} should take the Latin branch");
            self::assertSame(LitLocale::LATIN_PRIMARY_LANGUAGE, $result->primaryLanguage);
            self::assertSame(LitLocale::LATIN_PRIMARY_LANGUAGE, $result->runtimeLocale);
            self::assertSame('la', getenv('LANGUAGE'), 'Latin must select the Latin catalogue');
            self::assertContains(setlocale(LC_MESSAGES, '0'), LocaleConfigurator::LATIN_MESSAGES_LOCALES);
            self::assertSame('C', setlocale(LC_NUMERIC, '0'), 'numbers must not follow LC_MESSAGES');
            self::assertSame('C', setlocale(LC_TIME, '0'), 'time must not follow LC_MESSAGES');

            $this->bindCatalogue();
            self::assertSame('Missa in Vigilia', _('Vigil Mass'));
            self::assertSame('No such msgid 7f3a', _('No such msgid 7f3a'), 'an untranslated string falls back to English');
        }
    }

    /**
     * A persistent worker serves requests in turn: no request may inherit the previous one's catalogue.
     */
    public function testLatinThenFrenchThenLatinDoNotLeak(): void
    {
        LocaleConfigurator::configure(LitLocale::LATIN_PRIMARY_LANGUAGE);
        LocaleConfigurator::configure('fr');
        self::assertStringStartsWith('fr', (string) getenv('LANGUAGE'));
        self::assertStringStartsWith('fr_FR', (string) setlocale(LC_MESSAGES, '0'));
        $this->bindCatalogue();
        self::assertSame('Messe de la Veille', _('Vigil Mass'), 'French must read the French catalogue');

        LocaleConfigurator::configure(LitLocale::LATIN_PRIMARY_LANGUAGE);
        self::assertSame('la', getenv('LANGUAGE'));
        self::assertContains(setlocale(LC_MESSAGES, '0'), LocaleConfigurator::LATIN_MESSAGES_LOCALES);
        self::assertSame('Missa in Vigilia', _('Vigil Mass'));
    }

    /**
     * With none of the candidate LC_MESSAGES locales installed, Latin falls back to the untranslated (English)
     * messages, as before the Latin catalogue was read, and says so once per process. A name no system installs
     * stands in for "none installed": an empty LOCPATH does not, because glibc still searches /usr/lib/locale.
     */
    public function testLatinWithoutACandidateLocaleFallsBackToEnglishAndWarnsOnce(): void
    {
        $candidates  = new \ReflectionProperty(LocaleConfigurator::class, 'latinMessagesLocales');
        $warned      = new \ReflectionProperty(LocaleConfigurator::class, 'latinFallbackWarned');
        $savedWarned = $warned->getValue();
        $errorLog    = tempnam(sys_get_temp_dir(), 'litcal-latin-fallback-');
        self::assertIsString($errorLog);
        $savedErrorLog = ini_set('error_log', $errorLog);
        $candidates->setValue(null, ['xx_NOWHERE.UTF-8']);
        $warned->setValue(null, false);
        try {
            putenv('LANGUAGE=it_IT.utf8:it_IT:it:en'); // a leaked translated request must not survive either
            self::assertTrue(LocaleConfigurator::configure(LitLocale::LATIN_PRIMARY_LANGUAGE)->isLatin);
            self::assertTrue(LocaleConfigurator::configure(LitLocale::LATIN)->isLatin);
            self::assertFalse(getenv('LANGUAGE'), 'no Latin catalogue can be read, so none is selected');
            self::assertSame('C', setlocale(LC_MESSAGES, '0'));
            $this->bindCatalogue();
            self::assertSame('Vigil Mass', _('Vigil Mass'), 'messages stay English');
            $log = (string) file_get_contents($errorLog);
            self::assertSame(1, substr_count($log, 'Latin responses fall back to untranslated (English) messages'), 'the fallback is reported once per process');
        } finally {
            $candidates->setValue(null, LocaleConfigurator::LATIN_MESSAGES_LOCALES);
            $warned->setValue(null, $savedWarned);
            ini_set('error_log', false === $savedErrorLog ? '' : $savedErrorLog);
            unlink($errorLog);
        }
    }

    /**
     * With LC_CTYPE at C, glibc converts translations to ASCII unless the domain's codeset is bound: on a fresh
     * worker a Latin /events request read "Beatae Mariae Virginis" for "Beatæ Mariæ Virginis". configure() binds
     * UTF-8 itself, so no handler depends on an earlier request having done it.
     */
    public function testLatinCatalogueIsReadAsUtf8InAFreshProcess(): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $process     = proc_open(
            [PHP_BINARY, $projectRoot . '/phpunit_tests/fixtures/latin-codeset-fresh-process.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $projectRoot
        );
        self::assertIsResource($process, 'could not start the subprocess');
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr);

        self::assertSame('Beatæ Mariæ Virginis', json_decode($stdout, true, 512, JSON_THROW_ON_ERROR));
    }

    private function bindCatalogue(): void
    {
        bindtextdomain('litcal', Router::$apiFilePath . 'i18n');
        bind_textdomain_codeset('litcal', 'UTF-8');
        textdomain('litcal');
    }

    public function testOverridesLeakedLanguageFromPriorRequest(): void
    {
        putenv('LANGUAGE=it_IT.utf8:it_IT:it:en');
        LocaleConfigurator::configure('fr');
        self::assertStringStartsWith('fr', (string) getenv('LANGUAGE'));
    }

    public function testThrowsWhenNoInstalledLocaleForLanguage(): void
    {
        $this->expectException(ServiceUnavailableException::class);
        LocaleConfigurator::configure('zz');
    }

    public function testConfigurePublishesTheLitLocaleStatics(): void
    {
        LocaleConfigurator::configure('fr');

        self::assertSame('fr', LitLocale::$PRIMARY_LANGUAGE, 'configure() must publish the primary language (#865).');
        self::assertStringStartsWith('fr', LitLocale::$RUNTIME_LOCALE, 'configure() must publish the runtime locale (#865).');
    }

    public function testConfigurePublishesTheLitLocaleStaticsForLatin(): void
    {
        // Latin takes the reset branch, which must publish just the same — otherwise a
        // Latin request inherits the previous request's language.
        LocaleConfigurator::configure('en');
        LocaleConfigurator::configure(LitLocale::LATIN);

        self::assertSame(LitLocale::LATIN_PRIMARY_LANGUAGE, LitLocale::$PRIMARY_LANGUAGE);
        self::assertSame(LitLocale::LATIN_PRIMARY_LANGUAGE, LitLocale::$RUNTIME_LOCALE);
    }
}
