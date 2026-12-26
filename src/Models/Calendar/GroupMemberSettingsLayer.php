<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar;

use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Models\Metadata\MetadataDiocesanCalendarSettings;
use LiturgicalCalendar\Api\Params\CalendarParams;

/**
 * The celebrations of the Proper of Time that a member of a group of dioceses keeps on another day than its nation.
 *
 * A group calendar is calculated with the nation's settings, so that one member's settings never change what the
 * others see. A member whose own `epiphany`, `ascension`, `corpus_christi` or `chrism_mass` differs from the nation's has its calendar
 * calculated on its own, and every celebration of the Proper of Time whose day differs from the national calculation,
 * or which the national calculation does not have, is shown beside the others: keyed `{diocese_id}_{event_key}` and
 * named "[ Diocese ] " + name, as the member's other celebrations are. This catches the celebrations that move with a
 * setting (the Baptism of the Lord with Epiphany, the Seventh Sunday of Easter with the Ascension), not only the one
 * the setting names. Such a celebration's Vigil Mass comes with it, under the same prefix.
 */
final class GroupMemberSettingsLayer
{
    /**
     * @param string $dioceseId The id of the member, which prefixes the keys.
     * @param string $dioceseName The name of the member, which labels the names.
     * @param list<string> $temporaleKeys The keys declared in the Proprium de Tempore.
     */
    public function __construct(
        public readonly string $dioceseId,
        public readonly string $dioceseName,
        private readonly array $temporaleKeys
    ) {
    }

    /**
     * Whether a member's own settings move a celebration of the Proper of Time away from its national day.
     *
     * @param CalendarParams $national The params of the group calendar, which carry the nation's settings.
     * @param MetadataDiocesanCalendarSettings|null $member The member's settings for the year, null when it has none.
     */
    public static function settingsDiffer(CalendarParams $national, ?MetadataDiocesanCalendarSettings $member): bool
    {
        if (null === $member) {
            return false;
        }

        return ( null !== $member->epiphany && $member->epiphany !== $national->Epiphany )
            || ( null !== $member->ascension && $member->ascension !== $national->Ascension )
            || ( null !== $member->corpus_christi && $member->corpus_christi !== $national->CorpusChristi )
            || ( null !== $member->chrism_mass && $member->chrism_mass !== ( $national->ChrismMass ?? ChrismMass::HOLY_THURSDAY ) );
    }

    /**
     * The holy days of obligation on which a member's calendar and the nation's disagree.
     *
     * @param array<string,bool> $national
     * @param array<string,bool> $member
     * @return list<string> The keys whose value differs, or which only one of the two has, in the national order.
     */
    public static function differingHolyDays(array $national, array $member): array
    {
        $differing = [];
        foreach (array_unique(array_merge(array_keys($national), array_keys($member))) as $key) {
            if (( $national[$key] ?? null ) !== ( $member[$key] ?? null )) {
                $differing[] = $key;
            }
        }

        return $differing;
    }

    /**
     * The member's celebrations of the Proper of Time whose day differs from the national calculation, or which the
     * national calculation does not have, labelled and keyed for the member, with their Vigil Masses.
     *
     * The events are copies, each with an index of its own: their readings, cycle, season and psalter week are those of
     * the member's own calendar.
     *
     * @param LiturgicalEventCollection $national The national calculation (the group calendar before these are added).
     * @param array<LiturgicalEvent> $memberLitcal The member's calendar, calculated with its own settings.
     * @return array<string,LiturgicalEvent> Keyed `{diocese_id}_{event_key}`.
     */
    public function differingTemporale(LiturgicalEventCollection $national, array $memberLitcal): array
    {
        $memberByKey = [];
        foreach ($memberLitcal as $event) {
            $memberByKey[$event->event_key] = $event;
        }

        $differing = [];
        foreach ($memberLitcal as $event) {
            $key = $event->event_key;
            if (false === in_array($key, $this->temporaleKeys, true)) {
                continue;
            }
            $nationalEvent = $national->getLiturgicalEvent($key);
            if (null !== $nationalEvent && $nationalEvent->date == $event->date) {
                continue;
            }

            $differing[$this->dioceseId . '_' . $key] = $this->labelled($event, $key);

            $vigil = $memberByKey[$key . '_vigil'] ?? null;
            if (null !== $vigil && $vigil->is_vigil_for === $key) {
                $vigilCopy                                           = $this->labelled($vigil, $key . '_vigil');
                $vigilCopy->is_vigil_for                             = $this->dioceseId . '_' . $key;
                $differing[$this->dioceseId . '_' . $key . '_vigil'] = $vigilCopy;
            }
        }

        return $differing;
    }

    private function labelled(LiturgicalEvent $event, string $key): LiturgicalEvent
    {
        $copy                      = $event->copyAs($this->dioceseId . '_' . $key, '[ ' . $this->dioceseName . ' ] ' . $event->name);
        $copy->beside_group_member = true;
        return $copy;
    }
}
