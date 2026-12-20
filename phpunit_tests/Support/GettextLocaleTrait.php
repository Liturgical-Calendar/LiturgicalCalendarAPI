<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\LocaleConfigurator;

/**
 * Runs code under a request's gettext locale, the way a handler does: {@see LocaleConfigurator::configure()}, then
 * the `litcal` catalogue bound as UTF-8. Every piece of process-global state that changes is saved first and restored
 * by {@see self::restoreGettextLocale()}, which the using class calls from `tearDown()`.
 */
trait GettextLocaleTrait
{
    private string|false $gettextSavedLanguage  = false;
    private string|false $gettextSavedLocale    = false;
    private string $gettextSavedIcuDefault      = 'en';
    private string $gettextSavedTextDomain      = 'messages';
    private ?string $gettextSavedApiFilePath    = null;
    private string $gettextSavedPrimaryLanguage = LitLocale::LATIN_PRIMARY_LANGUAGE;
    private string $gettextSavedRuntimeLocale   = 'en_US';
    private bool $gettextSaved                  = false;

    private function useGettextLocale(string $locale): void
    {
        if (false === $this->gettextSaved) {
            $this->gettextSavedApiFilePath     = isset(Router::$apiFilePath) ? Router::$apiFilePath : null;
            $this->gettextSavedLanguage        = getenv('LANGUAGE');
            $this->gettextSavedLocale          = setlocale(LC_ALL, '0');
            $this->gettextSavedIcuDefault      = \Locale::getDefault();
            $this->gettextSavedTextDomain      = textdomain(null);
            $this->gettextSavedPrimaryLanguage = LitLocale::$PRIMARY_LANGUAGE;
            $this->gettextSavedRuntimeLocale   = LitLocale::$RUNTIME_LOCALE;
            $this->gettextSaved                = true;
        }
        Router::$apiFilePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
        LocaleConfigurator::configure($locale);
        bindtextdomain('litcal', Router::$apiFilePath . 'i18n');
        bind_textdomain_codeset('litcal', 'UTF-8');
        textdomain('litcal');
    }

    private function restoreGettextLocale(): void
    {
        if (false === $this->gettextSaved) {
            return;
        }
        // A typed static cannot be made uninitialised again: one that started unset keeps the project root, which is
        // what Router would have resolved, rather than an empty path that would resolve against the working directory.
        if ($this->gettextSavedApiFilePath !== null) {
            Router::$apiFilePath = $this->gettextSavedApiFilePath;
        }
        if ($this->gettextSavedLocale !== false) {
            setlocale(LC_ALL, $this->gettextSavedLocale);
        }
        if ($this->gettextSavedLanguage === false) {
            putenv('LANGUAGE');
        } else {
            putenv('LANGUAGE=' . $this->gettextSavedLanguage);
        }
        textdomain($this->gettextSavedTextDomain);
        \Locale::setDefault($this->gettextSavedIcuDefault);
        LitLocale::$PRIMARY_LANGUAGE = $this->gettextSavedPrimaryLanguage;
        LitLocale::$RUNTIME_LOCALE   = $this->gettextSavedRuntimeLocale;
        $this->gettextSaved          = false;
    }
}
