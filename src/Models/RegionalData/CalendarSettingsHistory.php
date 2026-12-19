<?php

namespace LiturgicalCalendar\Api\Models\RegionalData;

use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\ImpededSolemnityTransfer;
use LiturgicalCalendar\Api\Enum\SundayTransfer;

/**
 * The settings a national or diocesan calendar had in the past (`settings_history` in its source file, #1153).
 *
 * A calendar's `settings` are its current ones. Each entry of the history gives the values that some of them had in
 * every liturgical year before its `until_year`, which is exclusive as it is for celebrations. An entry only names the
 * settings that were different, and each setting is looked up on its own: for a given year, a setting has the value of
 * the entry with the nearest later `until_year` that names it, or its current value when there is none. The holy days
 * of obligation are likewise looked up one by one.
 *
 * Years are liturgical: `until_year: 2004` ends with the Saturday before the First Sunday of Advent of 2003.
 *
 * @phpstan-type PartialCalendarSettings array{
 *      epiphany?:string,
 *      ascension?:string,
 *      corpus_christi?:string,
 *      assumption?:string,
 *      all_saints?:string,
 *      impeded_solemnity_transfer?:string,
 *      eternal_high_priest?:bool,
 *      holydays_of_obligation?:array<string,bool>
 * }
 */
final class CalendarSettingsHistory
{
    /** The settings a diocesan calendar can set for itself. */
    public const array DIOCESAN_SETTINGS = ['epiphany', 'ascension', 'corpus_christi', 'assumption', 'all_saints'];

    public const array NATIONAL_SETTINGS = [...self::DIOCESAN_SETTINGS, 'impeded_solemnity_transfer', 'eternal_high_priest', 'holydays_of_obligation'];

    /** @param array<int,PartialCalendarSettings> $periods Past settings by the year they end, latest first. */
    private function __construct(private readonly array $periods)
    {
    }

    /**
     * @param mixed $entries The decoded `settings_history`, as associative arrays or as objects.
     * @param string[] $allowedSettings The settings that this kind of calendar can have.
     * @throws \ValueError If an entry is malformed, or if two entries have the same `until_year`.
     */
    public static function fromSource(mixed $entries, array $allowedSettings): self
    {
        if (false === is_array($entries) || false === array_is_list($entries)) {
            throw new \ValueError('settings_history must be a list');
        }

        $periods = [];
        foreach ($entries as $entry) {
            $entry = $entry instanceof \stdClass ? get_object_vars($entry) : $entry;
            if (false === is_array($entry) || false === is_int($entry['until_year'] ?? null)) {
                throw new \ValueError('each entry of settings_history must have an integer until_year');
            }
            $untilYear = $entry['until_year'];
            unset($entry['until_year']);
            if (array_key_exists($untilYear, $periods)) {
                throw new \ValueError("settings_history has more than one entry with until_year {$untilYear}");
            }
            if ([] === $entry) {
                throw new \ValueError("the settings_history entry with until_year {$untilYear} does not give any setting");
            }
            $periods[$untilYear] = self::partialSettings($entry, $untilYear, $allowedSettings);
        }

        krsort($periods);
        return new self($periods);
    }

    /**
     * The settings that were different in a liturgical year, with the values they had then.
     *
     * @return PartialCalendarSettings
     */
    public function settingsIn(int $liturgicalYear): array
    {
        $settings = [];
        foreach ($this->periods as $untilYear => $period) {
            if ($untilYear <= $liturgicalYear) {
                break;
            }
            // From the latest period to the earliest, so that the one nearest to the year has the last word
            if (isset($settings['holydays_of_obligation'], $period['holydays_of_obligation'])) {
                $period['holydays_of_obligation'] = array_replace($settings['holydays_of_obligation'], $period['holydays_of_obligation']);
            }
            $settings = array_replace($settings, $period);
        }
        return $settings;
    }

    /**
     * @param array<mixed> $entry
     * @param string[] $allowedSettings
     * @return PartialCalendarSettings
     */
    private static function partialSettings(array $entry, int $untilYear, array $allowedSettings): array
    {
        $settings = [];
        foreach ($entry as $name => $value) {
            $isValid = in_array($name, $allowedSettings, true);
            if ($name === 'epiphany' && is_string($value) && Epiphany::tryFrom($value) !== null) {
                $settings['epiphany'] = $value;
            } elseif ($name === 'ascension' && is_string($value) && Ascension::tryFrom($value) !== null) {
                $settings['ascension'] = $value;
            } elseif ($name === 'corpus_christi' && is_string($value) && CorpusChristi::tryFrom($value) !== null) {
                $settings['corpus_christi'] = $value;
            } elseif (( $name === 'assumption' || $name === 'all_saints' ) && is_string($value) && SundayTransfer::tryFrom($value) !== null) {
                $settings[$name] = $value;
            } elseif ($name === 'impeded_solemnity_transfer' && is_string($value) && ImpededSolemnityTransfer::tryFrom($value) !== null) {
                $settings['impeded_solemnity_transfer'] = $value;
            } elseif ($name === 'eternal_high_priest' && is_bool($value)) {
                $settings['eternal_high_priest'] = $value;
            } elseif ($name === 'holydays_of_obligation' && ( is_array($value) || $value instanceof \stdClass )) {
                $settings['holydays_of_obligation'] = [];
                foreach ((array) $value as $eventKey => $isObserved) {
                    if (is_string($eventKey) && is_bool($isObserved)) {
                        $settings['holydays_of_obligation'][$eventKey] = $isObserved;
                    } else {
                        $isValid = false;
                    }
                }
            } else {
                $isValid = false;
            }
            if (false === $isValid) {
                throw new \ValueError("invalid setting {$name} in the settings_history entry with until_year {$untilYear}");
            }
        }
        return $settings;
    }
}
