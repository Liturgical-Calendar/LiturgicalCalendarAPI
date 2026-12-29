<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;

/**
 * Deterministically applies the process-global locale state — setlocale(LC_ALL),
 * the LANGUAGE env var (which glibc gettext() reads above LC_MESSAGES), and ICU's
 * default — for a single request, in a leak-free way.
 *
 * Region resolution uses CLDR likely subtags (via {@see LikelySubtags}) so a
 * region-less request locale (e.g. 'en', 'fr') maps to the installed system locale
 * ('en_US', 'fr_FR'). A real language whose system locale is not installed at all
 * throws — it must never silently fall through to English. Latin ('la'/'la_VA') is
 * the sole special case: it has no system locale, so every category stays at C and
 * only LC_MESSAGES is switched to an installed locale ({@see self::LATIN_MESSAGES_LOCALES}),
 * because glibc ignores every gettext catalogue while LC_MESSAGES is C (C.UTF-8 too).
 * LANGUAGE=la then selects the Latin catalogue. With none of those locales installed it
 * throws, as for any other language: the Latin labels live only in the catalogue.
 *
 * Centralizes logic previously duplicated across CalendarHandler::prepareL10N(),
 * EventsHandler::setLocale(), and FerialEventNameGenerator::initializeGettext() (#745).
 * Also publishes the resolved locale to LitLocale::$PRIMARY_LANGUAGE and
 * LitLocale::$RUNTIME_LOCALE, so every route gets them set, not just /calendar (#865).
 */
final class LocaleConfigurator
{
    /**
     * Installed locales tried, in order, for LC_MESSAGES on a Latin request. Which one is chosen does not
     * matter: it only turns gettext catalogues on; LANGUAGE=la picks the catalogue.
     *
     * @var list<string>
     */
    public const LATIN_MESSAGES_LOCALES = ['en_US.UTF-8', 'en_US.utf8', 'en_GB.UTF-8', 'en_GB.utf8'];

    /**
     * The candidates actually tried: {@see self::LATIN_MESSAGES_LOCALES}, read through a property so that a test can
     * name locales no system installs, the one portable way to exercise the fallback.
     *
     * @var list<string>
     */
    private static array $latinMessagesLocales = self::LATIN_MESSAGES_LOCALES;

    /** The API's gettext domain, as every handler binds it. */
    private const TEXT_DOMAIN = 'litcal';

    /**
     * Apply the process-global locale for the given request locale and return the
     * resolved runtime information.
     *
     * @param string $requestLocale The request locale (e.g. 'it_IT', 'en', 'la_VA').
     * @throws ServiceUnavailableException When a non-Latin language has no installed system locale.
     */
    public static function configure(string $requestLocale): ConfiguredLocale
    {
        $canonical       = \Locale::canonicalize($requestLocale);
        $canonical       = ( $canonical === null || $canonical === '' ) ? $requestLocale : $canonical;
        $primaryLanguage = \Locale::getPrimaryLanguage($canonical);
        $primaryLanguage = ( $primaryLanguage === null || $primaryLanguage === '' ) ? $canonical : $primaryLanguage;

        if ($primaryLanguage === LitLocale::LATIN_PRIMARY_LANGUAGE) {
            self::configureLatin();
            return self::publish(new ConfiguredLocale(LitLocale::LATIN_PRIMARY_LANGUAGE, LitLocale::LATIN_PRIMARY_LANGUAGE, true));
        }

        $region = \Locale::getRegion($canonical);
        if ($region === null || $region === '') {
            $region = LikelySubtags::regionFor($primaryLanguage);
        }

        $langRegion = $region !== '' ? $primaryLanguage . '_' . $region : '';
        $candidates = self::systemLocaleCandidates($primaryLanguage, $region);

        $runtimeLocale = setlocale(LC_ALL, $candidates);
        if ($runtimeLocale === false) {
            throw new ServiceUnavailableException('Could not set locale to ' . $requestLocale . '.');
        }

        // Example: "it_IT.UTF-8" → "it_IT"
        $setLocale        = strtok($runtimeLocale, '.') ?: $runtimeLocale;
        $standIn          = $langRegion !== '' && $setLocale !== $langRegion && $setLocale !== 'C' && $setLocale !== 'POSIX';
        $normalizedLocale = ( $setLocale === 'C' || $setLocale === 'POSIX' || $standIn )
            // A stand-in for the region asked for: ICU knows the region, and formats for it
            ? ( $langRegion !== '' ? $langRegion : $primaryLanguage )
            : $setLocale;

        // Pin gettext's catalog for THIS request, overriding any LANGUAGE a prior
        // request in this persistent worker left behind (glibc reads it above LC_MESSAGES).
        // A stand-in comes after the locale asked for and its language: its catalogue is another country's
        $languageEnv = implode(':', array_unique($standIn
            ? [$normalizedLocale, $primaryLanguage, $runtimeLocale, 'en']
            : [$runtimeLocale, $normalizedLocale, $primaryLanguage, 'en']));
        putenv("LANGUAGE={$languageEnv}");
        \Locale::setDefault($normalizedLocale);

        return self::publish(new ConfiguredLocale($primaryLanguage, $normalizedLocale, false));
    }

    /**
     * The system locales to try for a language and region, most specific first. glibc has no locale for some regions of
     * a language, such as English in Eswatini: the language's likely region stands in, then the bare language.
     *
     * @param string $primaryLanguage The language, e.g. 'en'.
     * @param string $region The region, e.g. 'SZ', or '' when there is none.
     * @return list<string>
     */
    private static function systemLocaleCandidates(string $primaryLanguage, string $region): array
    {
        $candidates = [];
        if ($region !== '') {
            $langRegion = $primaryLanguage . '_' . $region;
            $candidates = [$langRegion . '.utf8', $langRegion . '.UTF-8', $langRegion];
        }
        $likelyRegion = LikelySubtags::regionFor($primaryLanguage);
        if ($likelyRegion !== '' && $likelyRegion !== $region) {
            $likely     = $primaryLanguage . '_' . $likelyRegion;
            $candidates = array_merge($candidates, [$likely . '.utf8', $likely . '.UTF-8', $likely]);
        }
        return array_merge($candidates, [$primaryLanguage . '.utf8', $primaryLanguage . '.UTF-8', $primaryLanguage]);
    }

    /**
     * Publish the resolved locale to the LitLocale statics that downstream code reads,
     * then return it.
     *
     * Done here rather than in each caller so that no caller can forget: CalendarHandler
     * set them by hand while EventsHandler and the temporale path did not, leaving those
     * routes reading whatever a previous request in the same persistent worker left
     * behind — or the mutually inconsistent class defaults ('la' and 'en_US') on a cold
     * worker (#865).
     */
    private static function publish(ConfiguredLocale $configured): ConfiguredLocale
    {
        LitLocale::$PRIMARY_LANGUAGE = $configured->primaryLanguage;
        LitLocale::$RUNTIME_LOCALE   = $configured->runtimeLocale;

        return $configured;
    }

    /**
     * Latin: keep every category at C (numbers, time and character classes behave as before), switch only
     * LC_MESSAGES to an installed locale so that glibc reads catalogues, and select the Latin one through
     * LANGUAGE. ICU's default becomes 'la' (ICU has no Latin data; Latin dates come from LatinUtils).
     */
    private static function configureLatin(): void
    {
        setlocale(LC_ALL, 'C');
        \Locale::setDefault(LitLocale::LATIN_PRIMARY_LANGUAGE);

        if (setlocale(LC_MESSAGES, self::$latinMessagesLocales) !== false) {
            putenv('LANGUAGE=' . LitLocale::LATIN_PRIMARY_LANGUAGE);
            // LC_CTYPE stays C, whose codeset is ASCII: without this, glibc transliterates the catalogue
            // ("Beatæ" → "Beatae") wherever the handler binds the domain without a codeset of its own.
            bind_textdomain_codeset(self::TEXT_DOMAIN, 'UTF-8');
            return;
        }

        // The Latin labels live only in the Latin catalogue: an English fallback would turn a Latin response
        // English without a word, so Latin fails like any other language whose system locale is missing.
        throw new ServiceUnavailableException(
            'Could not set LC_MESSAGES to any of ' . implode(', ', self::$latinMessagesLocales)
            . ', so the Latin catalogue cannot be read.'
        );
    }
}
