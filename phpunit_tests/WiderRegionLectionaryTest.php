<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Enum\JsonDataConstants;
use PHPUnit\Framework\TestCase;

/**
 * A wider region's lectionary replaces the general one for its calendars, so an empty reading there hides the
 * reading the general lectionary has. Europe's files used to hold only empty strings for St Teresa Benedicta of
 * the Cross, and Italy, France and the Netherlands showed her with no readings.
 */
final class WiderRegionLectionaryTest extends TestCase
{
    public function testNoReadingIsLeftEmptyWhereTheGeneralLectionaryHasOne(): void
    {
        $regions = glob(dirname(__DIR__) . '/' . strtr(JsonDataConstants::WIDER_REGION_LECTIONARY_FILE, ['{wider_region}' => '*', '{locale}' => '*']));
        self::assertNotEmpty($regions, 'no wider region lectionary file was found');

        foreach ((array) $regions as $file) {
            $language = strtok(basename($file, '.json'), '_');
            $general  = dirname(__DIR__) . '/' . JsonDataConstants::LECTIONARY_SAINTS_FOLDER . "/{$language}.json";
            self::assertFileExists($general, "{$file} is in a language with no lectionary");
            $generalReadings = json_decode((string) file_get_contents($general), true, 512, JSON_THROW_ON_ERROR);
            $regionReadings  = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($generalReadings);
            self::assertIsArray($regionReadings);

            foreach ($regionReadings as $eventKey => $readings) {
                self::assertIsArray($readings);
                foreach ($readings as $part => $citation) {
                    $fallback = $generalReadings[$eventKey][$part] ?? '';
                    if ($citation === '' && $fallback !== '') {
                        self::fail("{$file}: {$eventKey}.{$part} is empty, and hides \"{$fallback}\"");
                    }
                }
            }
        }
    }
}
