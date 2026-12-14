<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Every Roman `makeDoctor` decree has a Doctor name in every language, and the Missal names it replaces do not
 * already carry the title (#1083).
 *
 * A Doctor declared after the 1970 Missal takes the title through the decree, from its `since_year`, so a 1970
 * name that already says "Doctor" shows the title for years in which the saint was not yet one, and only in the
 * languages that made the slip. That is how Catherine of Siena and Teresa of Jesus came to be Doctors in English
 * and Italian but not in Latin, Spanish or French.
 */
#[CoversNothing]
final class DoctorDecreeNamesTest extends TestCase
{
    /**
     * "Doctor of the Church" in the languages of the corpus.
     *
     * @var list<string>
     */
    private const array DOCTOR_WORDS = [
        'doctor',
        'doctoris',
        'doctora',
        'docteur',
        'dottore',
        'doutora',
        'doutor',
        'doktor',
        'kirchenlehrer',
        'kirchenlehrerin',
        'kerkleraar',
        'kerklerares',
        'naučiteljica',
        'naučitelj',
        'egyháztanító',
        'pujangga',
        'tiến sĩ',
        'učiteľka',
        'učiteľky',
        'učiteľ',
    ];

    private const string ROMAN = '/jsondata/sourcedata/rite/roman';

    /** @return array<string,mixed> */
    private static function readJson(string $path): array
    {
        $raw = file_get_contents($path);
        self::assertIsString($raw, "Cannot read {$path}");
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        /** @var array<string,mixed> $decoded */
        return $decoded;
    }

    /** @return list<string> event_keys of the Roman makeDoctor decrees */
    private static function doctorEventKeys(): array
    {
        $decrees = self::readJson(dirname(__DIR__) . self::ROMAN . '/decrees/decrees.json');
        $keys    = [];
        foreach ($decrees as $decree) {
            self::assertIsArray($decree);
            $metadata = $decree['metadata'] ?? null;
            $event    = $decree['liturgical_event'] ?? null;
            if (is_array($metadata) && ( $metadata['action'] ?? null ) === 'makeDoctor' && is_array($event) && is_string($event['event_key'] ?? null)) {
                $keys[] = $event['event_key'];
            }
        }
        return $keys;
    }

    public function testEveryDoctorDecreeHasANameInEveryLanguage(): void
    {
        $keys = self::doctorEventKeys();
        self::assertContains('StCatherineSiena', $keys);
        self::assertContains('StTeresaJesus', $keys);

        $files = glob(dirname(__DIR__) . self::ROMAN . '/decrees/i18n/*.json');
        self::assertIsArray($files);
        self::assertNotEmpty($files);

        $missing = [];
        foreach ($files as $file) {
            $names = self::readJson($file);
            foreach ($keys as $key) {
                if (!is_string($names[$key] ?? null) || $names[$key] === '') {
                    $missing[] = basename($file) . ": {$key}";
                }
            }
        }
        self::assertSame([], $missing, 'A makeDoctor decree needs its "… and Doctor of the Church" name in every decrees/i18n language.');
    }

    public function testTheMissalNamesADecreeReplacesCarryNoDoctorTitle(): void
    {
        $keys    = self::doctorEventKeys();
        $pattern = '/(?<![\p{L}])(' . implode('|', array_map(static fn (string $w): string => preg_quote($w, '/'), self::DOCTOR_WORDS)) . ')(?![\p{L}])/iu';

        $files = glob(dirname(__DIR__) . self::ROMAN . '/missals/*/i18n/*.json');
        self::assertIsArray($files);

        $checked    = 0;
        $violations = [];
        foreach ($files as $file) {
            $names = self::readJson($file);
            foreach ($keys as $key) {
                $name = $names[$key] ?? null;
                if (!is_string($name) || $name === '') {
                    continue;
                }
                $checked++;
                if (preg_match($pattern, $name) === 1) {
                    $violations[] = substr($file, strlen(dirname(__DIR__)) + 1) . ": {$key} \"{$name}\"";
                }
            }
        }

        // Guard against a vacuous pass: renamed folders would otherwise check nothing.
        self::assertGreaterThan(30, $checked, "Expected the Doctors' Missal names in many languages, checked {$checked}.");
        self::assertSame([], $violations, 'These Missal names already say "Doctor"; the title belongs only to the makeDoctor decree\'s name, from its since_year.');
    }

    /**
     * Each `makeDoctor` decree's `gender` agrees with the saint's Latin name (#1109): "Sanctæ …" is a woman,
     * "Sancti …" a man. The gender chooses the grammar of the Doctor message in every gendered language, so a wrong
     * value in the decree, or in the Latin name, fails here naming both, instead of silently misgendering the saint.
     */
    public function testEveryDoctorDecreeGenderAgreesWithTheLatinName(): void
    {
        $decrees = self::readJson(dirname(__DIR__) . self::ROMAN . '/decrees/decrees.json');
        $latin   = [];
        $files   = glob(dirname(__DIR__) . self::ROMAN . '/missals/*/i18n/la.json');
        self::assertIsArray($files);
        sort($files);
        foreach ($files as $file) {
            foreach (self::readJson($file) as $key => $name) {
                if (is_string($name) && $name !== '') {
                    $latin[$key] ??= [$name, substr($file, strlen(dirname(__DIR__)) + 1)];
                }
            }
        }

        $checked    = 0;
        $violations = [];
        foreach ($decrees as $decree) {
            self::assertIsArray($decree);
            $metadata = $decree['metadata'] ?? null;
            $event    = $decree['liturgical_event'] ?? null;
            if (false === is_array($metadata) || ( $metadata['action'] ?? null ) !== 'makeDoctor' || false === is_array($event)) {
                continue;
            }
            $key    = $event['event_key'] ?? null;
            $gender = $event['gender'] ?? null;
            self::assertIsString($key);
            if (false === array_key_exists($key, $latin)) {
                $violations[] = "{$key}: no Latin name in any missal's la.json";
                continue;
            }
            [$name, $file] = $latin[$key];
            $expected      = match (true) {
                str_starts_with($name, 'Sanctæ ') => 'feminine',
                str_starts_with($name, 'Sancti ') => 'masculine',
                default                           => null,
            };
            $checked++;
            if (null === $expected || $gender !== $expected) {
                $violations[] = sprintf(
                    '%s: decree gender %s, but %s names it "%s"',
                    $key,
                    var_export($gender, true),
                    $file,
                    $name
                );
            }
        }

        self::assertGreaterThanOrEqual(4, $checked, "Expected the four Doctor decrees, checked {$checked}.");
        self::assertSame([], $violations, 'A makeDoctor decree\'s gender must agree with its Latin name: "Sanctæ" is feminine, "Sancti" masculine.');
    }
}
