<?php

/**
 * In a process where no text domain codeset has been bound yet, as on a fresh worker, configures Latin, binds the
 * catalogue the way EventsHandler does (no codeset of its own), and prints a Latin translation with non-ASCII
 * letters as JSON.
 *
 * Run as its own OS process by
 * {@see \LiturgicalCalendar\Tests\Services\LocaleConfiguratorTest::testLatinCatalogueIsReadAsUtf8InAFreshProcess()}:
 * a codeset bound by an earlier test would hide the defect.
 */

declare(strict_types=1);

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\LocaleConfigurator;

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';

Router::$apiFilePath = $projectRoot . DIRECTORY_SEPARATOR;
LocaleConfigurator::configure(LitLocale::LATIN_PRIMARY_LANGUAGE);
bindtextdomain('litcal', $projectRoot . DIRECTORY_SEPARATOR . 'i18n');
textdomain('litcal');

echo json_encode(_('From the Common of the Blessed Virgin Mary'), JSON_THROW_ON_ERROR);
