<?php

/**
 * Configures Latin twice with none of LocaleConfigurator::LATIN_MESSAGES_LOCALES available, and prints what it
 * observed as JSON.
 *
 * Run as its own OS process by
 * {@see \LiturgicalCalendar\Tests\Services\LocaleConfiguratorTest::testLatinWithoutACandidateLocaleFallsBackToEnglishAndWarnsOnce()},
 * which passes an empty LOCPATH in the environment: glibc then finds no named locale, but only if the process has not
 * loaded one yet, which no test process can promise.
 */

declare(strict_types=1);

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\LocaleConfigurator;

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';

Router::$apiFilePath = $projectRoot . DIRECTORY_SEPARATOR;
putenv('LANGUAGE=it_IT.utf8:it_IT:it:en'); // a leaked translated request must not survive either

$first  = LocaleConfigurator::configure(LitLocale::LATIN_PRIMARY_LANGUAGE);
$second = LocaleConfigurator::configure(LitLocale::LATIN);

bindtextdomain('litcal', $projectRoot . DIRECTORY_SEPARATOR . 'i18n');
bind_textdomain_codeset('litcal', 'UTF-8');
textdomain('litcal');

echo json_encode([
    'isLatin'    => $first->isLatin && $second->isLatin,
    'language'   => getenv('LANGUAGE'),
    'lcMessages' => setlocale(LC_MESSAGES, '0'),
    'vigilMass'  => _('Vigil Mass'),
], JSON_THROW_ON_ERROR);
