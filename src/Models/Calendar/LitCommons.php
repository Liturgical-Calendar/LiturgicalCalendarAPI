<?php

namespace LiturgicalCalendar\Api\Models\Calendar;

use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitMassVariousNeeds;

final class LitCommons implements \JsonSerializable
{
    /** @var LitCommonItem[] */
    public array $commons = [];

    /**
     * LitCommons collection constructor.
     *
     * @param LitCommonItem[] $litCommonItems
     */
    private function __construct(array $litCommonItems)
    {
        foreach ($litCommonItems as $litCommonItem) {
            if ($this->hasNoneOrProper()) {
                throw new \ValueError('`common` array cannot contain any other values when either `Proper` or `None` (empty string) is set');
            }
            $this->commons[] = $litCommonItem;
        }
    }

    /**
     * Creates a new LitCommons collection.
     *
     * When we read liturgical event data from a JSON file,
     * we will always have an array of strings.
     *
     * When we generate a LiturgicalEvent directly in our calendar calculation,
     * without reading from a JSON file, we will have a LitCommon enum case or an array of LitCommon enum cases.
     * We should never have a LitMassVariousNeeds enum case when generating a LiturgicalEvent directly in our calendar calculation.
     *
     * @throws \ValueError
     * @param array<string|LitCommon|LitMassVariousNeeds> $litCommons
     * @return ?LitCommons
     */
    public static function create(array $litCommons): ?static
    {
        if (count($litCommons) === 0) {
            return new static([new LitCommonItem(LitCommon::NONE)]);
        }

        if (count($litCommons) === 1) {
            if ($litCommons[0] === LitCommon::NONE || $litCommons[0] === LitCommon::NONE->value) {
                return new static([new LitCommonItem(LitCommon::NONE)]);
            }

            if ($litCommons[0] === LitCommon::PROPRIO || $litCommons[0] === LitCommon::PROPRIO->value) {
                return new static([new LitCommonItem(LitCommon::PROPRIO)]);
            }
        }

        $valueTypes = array_values(array_unique(array_map('gettype', $litCommons)));
        if (count($valueTypes) !== 1) {
            throw new \ValueError('`common` array must contain values of the same type, instead you passed types ' . implode(', ', $valueTypes));
        }

        if ($litCommons[0] instanceof LitMassVariousNeeds) {
            return null;
        }

        if ($litCommons[0] instanceof LitCommon) {
            /**
             * @var LitCommon[] $litCommons
             */
            $commons = array_map(
                function (LitCommon $litCommon): LitCommonItem {
                    return new LitCommonItem($litCommon);
                },
                $litCommons
            );
            return new static($commons);
        }

        if ($valueTypes[0] === 'string') {
            /**
             * @var string[] $litCommons
             */
            // We try to cast the values to LitCommonItems, and if that fails,
            // we may be dealing with LitMassVariousNeeds cases so we return null
            // to allow for a null coalescent operation
            $commons = [];
            foreach ($litCommons as $litCommon) {
                $litCommonItem = self::splitGeneralSpecific($litCommon);
                if ($litCommonItem === null) {
                    return null;
                }
                $commons[] = $litCommonItem;
            }
            return new static($commons);
        } else {
            throw new \ValueError('`common` array must contain values of type string or LitCommon, instead you passed types ' . implode(', ', $valueTypes));
        }
    }


    /**
     * Attempt to cast a string value to a LitCommon case or cases, and return a new LitCommonItem object.
     *
     * If the string contains a colon (:), it is split on the colon,
     * and attempts are made to cast the resulting values to General and Specific LitCommon cases.
     * If the casts succeed, a new LitCommonItem object is created with those values and returned.
     *
     * If the value does not contain a colon (:), it is taken as a General LitCommon value,
     * and an attempt to cast it to a LitCommon case is made.
     * If the cast succeeds, a new LitCommonItem object is created with that value and returned.
     *
     * If any cast fails, we return null.
     *
     * @param string $litCommon The value to split and cast.
     * @return LitCommonItem|null
     */
    private static function splitGeneralSpecific(string $litCommon): ?LitCommonItem
    {
        if (strpos($litCommon, ':') !== false) {
            /**
             * @var string $litCommonGeneral
             * @var string $litCommonSpecific
             */
            [$litCommonGeneral, $litCommonSpecific] = explode(':', $litCommon);

            $commonGeneral  = LitCommon::tryFrom($litCommonGeneral);
            $commonSpecific = LitCommon::tryFrom($litCommonSpecific);
            if ($commonGeneral === null || $commonSpecific === null) {
                return null;
            }
            return new LitCommonItem($commonGeneral, $commonSpecific);
        } else {
            $commonGeneral = LitCommon::tryFrom($litCommon);
            if ($commonGeneral === null) {
                return null;
            }
            return new LitCommonItem($commonGeneral);
        }
    }

    /**
     * Checks if either LitCommon::PROPRIO or LitCommon::NONE is in the internal array.
     *
     * @return bool True if either LitCommon::PROPRIO or LitCommon::NONE is in the internal array, false otherwise.
     */
    private function hasNoneOrProper(): bool
    {
        return $this->has(LitCommon::PROPRIO) || $this->has(LitCommon::NONE);
    }

    /**
     * @param LitCommon $litCommon
     * @return bool
     */
    public function has(LitCommon $litCommon): bool
    {
        foreach ($this->commons as $litCommonItem) {
            if ($litCommonItem->commonGeneral === $litCommon) {
                return true;
            }
            if ($litCommonItem->commonSpecific === $litCommon) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns a translated human readable string of the Commons (or the Proper), in the language gettext was set to
     * by {@see \LiturgicalCalendar\Api\Services\LocaleConfigurator::configure()}, Latin included.
     *
     * @param string $locale unused since Latin reads the Latin catalogue; kept for the callers
     * @return string the translated human readable string
     */
    public function fullTranslate(string $locale = LitLocale::LATIN_PRIMARY_LANGUAGE): string
    {
        if (count($this->commons) === 0) {
            return '';
        }

        if (count($this->commons) === 1 && $this->commons[0]->commonGeneral === LitCommon::NONE) {
            return '';
        }

        if (count($this->commons) === 1 && $this->commons[0]->commonGeneral === LitCommon::PROPRIO) {
            return LitCommon::PROPRIO->translate();
        }

        $phrases = [];
        foreach ($this->commons as $i => $litCommonItem) {
            $phrase = 0 === $i
                ? $litCommonItem->commonGeneral->fromTheCommon()
                : $litCommonItem->commonGeneral->orFromTheCommon();
            if (null !== $litCommonItem->commonSpecific) {
                $phrase .= ': ' . $litCommonItem->commonSpecific->translate();
            }
            $phrases[] = $phrase;
        }

        /**translators: between two alternative Commons, before "or from the Common of …"; a comma in the Roman Missal */
        return implode(pgettext('separator before an alternative Common', ', '), $phrases);
    }

    /**
     * Converts the LitCommons object to an array of json serialized LitCommonItem objects.
     *
     * @return string[] An array of json serialized LitCommonItem objects
     */
    public function jsonSerialize(): array
    {
        if (
            count($this->commons) === 0
            || ( count($this->commons) === 1 && $this->commons[0]->commonGeneral === LitCommon::NONE )
        ) {
            return [];
        }
        return array_map(fn (LitCommonItem $litCommonItem) => $litCommonItem->jsonSerialize(), $this->commons);
    }
}
