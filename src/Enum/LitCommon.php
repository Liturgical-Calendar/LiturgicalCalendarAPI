<?php

namespace LiturgicalCalendar\Api\Enum;

/**
 * An enumeration of possible values for the "Common" field of a liturgical event.
 * The $values array of a "Common" field must contain only values from the $values array
 *  in the current LiturgicalCalendar\Api\Enum\LitCommon class.
 */
enum LitCommon: string
{
    use EnumToArrayTrait;

    case PROPRIO                = 'Proper';
    case DEDICATIONIS_ECCLESIAE = 'Dedication of a Church';
    case BEATAE_MARIAE_VIRGINIS = 'Blessed Virgin Mary';
    case MARTYRUM               = 'Martyrs';
    case PASTORUM               = 'Pastors';
    case DOCTORUM               = 'Doctors';
    case VIRGINUM               = 'Virgins';
    case SANCTORUM_ET_SANCTARUM = 'Holy Men and Women';

    /** MARTYRUM */
    case PRO_UNO_MARTYRE                      = 'For One Martyr';
    case PRO_PLURIBUS_MARTYRIBUS              = 'For Several Martyrs';
    case PRO_MISSIONARIIS_MARTYRIBUS          = 'For Missionary Martyrs';
    case PRO_UNO_MISSIONARIO_MARTYRE          = 'For One Missionary Martyr';
    case PRO_PLURIBUS_MISSIONARIIS_MARTYRIBUS = 'For Several Missionary Martyrs';
    case PRO_VIRGINE_MARTYRE                  = 'For a Virgin Martyr';
    case PRO_SANCTA_MULIERE_MARTYRE           = 'For a Holy Woman Martyr';

    /** PASTORUM */
    case PRO_PAPA                     = 'For a Pope';
    case PRO_EPISCOPO                 = 'For a Bishop';
    case PRO_UNO_PASTORE              = 'For One Pastor';
    case PRO_PLURIBUS_PASTORIBUS      = 'For Several Pastors';
    case PRO_FUNDATORIBUS_ECCLESIARUM = 'For Founders of a Church';
    case PRO_UNO_FUNDATORE            = 'For One Founder';
    case PRO_PLURIBUS_FUNDATORIBUS    = 'For Several Founders';
    case PRO_MISSIONARIIS             = 'For Missionaries';

    /** VIRGINUM */
    case PRO_UNA_VIRGINE         = 'For One Virgin';
    case PRO_PLURIBUS_VIRGINIBUS = 'For Several Virgins';

    /** SANCTORUM_ET_SANCTARUM */
    case PRO_PLURIBUS_SANCTIS                        = 'For Several Saints';
    case PRO_UNO_SANCTO                              = 'For One Saint';
    case PRO_ABBATE                                  = 'For an Abbot';
    case PRO_MONACHO                                 = 'For a Monk';
    case PRO_MONIALI                                 = 'For a Nun';
    case PRO_RELIGIOSIS                              = 'For Religious';
    case PRO_IIS_QUI_OPERA_MISERICORDIAE_EXERCUERUNT = 'For Those Who Practiced Works of Mercy';
    case PRO_EDUCATORIBUS                            = 'For Educators';
    case PRO_SANCTIS_MULIERIBUS                      = 'For Holy Women';

    case NONE = '';

    /** @var LitCommon[] */
    public const COMMUNES_GENERALIS = [
        LitCommon::PROPRIO,
        LitCommon::DEDICATIONIS_ECCLESIAE,
        LitCommon::BEATAE_MARIAE_VIRGINIS,
        LitCommon::MARTYRUM,
        LitCommon::PASTORUM,
        LitCommon::DOCTORUM,
        LitCommon::VIRGINUM,
        LitCommon::SANCTORUM_ET_SANCTARUM
    ];

    /** @var LitCommon[] */
    public const COMMUNE_MARTYRUM = [
        LitCommon::PRO_UNO_MARTYRE,
        LitCommon::PRO_PLURIBUS_MARTYRIBUS,
        LitCommon::PRO_MISSIONARIIS_MARTYRIBUS,
        LitCommon::PRO_UNO_MISSIONARIO_MARTYRE,
        LitCommon::PRO_PLURIBUS_MISSIONARIIS_MARTYRIBUS,
        LitCommon::PRO_VIRGINE_MARTYRE,
        LitCommon::PRO_SANCTA_MULIERE_MARTYRE
    ];

    /** @var LitCommon[] */
    public const COMMUNE_PASTORUM = [
        LitCommon::PRO_PAPA,
        LitCommon::PRO_EPISCOPO,
        LitCommon::PRO_UNO_PASTORE,
        LitCommon::PRO_PLURIBUS_PASTORIBUS,
        LitCommon::PRO_FUNDATORIBUS_ECCLESIARUM,
        LitCommon::PRO_UNO_FUNDATORE,
        LitCommon::PRO_PLURIBUS_FUNDATORIBUS,
        LitCommon::PRO_MISSIONARIIS
    ];

    /** @var LitCommon[] */
    public const COMMUNE_VIRGINUM = [
        LitCommon::PRO_UNA_VIRGINE,
        LitCommon::PRO_PLURIBUS_VIRGINIBUS
    ];

    /** @var LitCommon[] */
    public const COMMUNE_SANCTORUM = [
        LitCommon::PRO_PLURIBUS_SANCTIS,
        LitCommon::PRO_UNO_SANCTO,
        LitCommon::PRO_ABBATE,
        LitCommon::PRO_MONACHO,
        LitCommon::PRO_MONIALI,
        LitCommon::PRO_RELIGIOSIS,
        LitCommon::PRO_IIS_QUI_OPERA_MISERICORDIAE_EXERCUERUNT,
        LitCommon::PRO_EDUCATORIBUS,
        LitCommon::PRO_SANCTIS_MULIERIBUS
    ];

    /**
     * Translates a LitCommon enumeration value to its corresponding localized string representation.
     *
     * @return string The translated string representation of the given LitCommon case.
     */
    public function translate(): string
    {
        return match ($this) {
            /**translators: context = from the Proper of the festivity (as opposed to a Common) */
            LitCommon::PROPRIO => _('Proper'),
            // A general common reads as its whole phrase, which is translated in fromTheCommon().
            LitCommon::DEDICATIONIS_ECCLESIAE,
            LitCommon::BEATAE_MARIAE_VIRGINIS,
            LitCommon::MARTYRUM,
            LitCommon::PASTORUM,
            LitCommon::DOCTORUM,
            LitCommon::VIRGINUM,
            LitCommon::SANCTORUM_ET_SANCTARUM => $this->fromTheCommon(),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_UNO_MARTYRE => _('For One Martyr'),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PLURIBUS_MARTYRIBUS => _('For Several Martyrs'),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_MISSIONARIIS_MARTYRIBUS => _('For Missionary Martyrs'),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_UNO_MISSIONARIO_MARTYRE => _('For One Missionary Martyr'),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PLURIBUS_MISSIONARIIS_MARTYRIBUS => _('For Several Missionary Martyrs'),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_VIRGINE_MARTYRE => _('For a Virgin Martyr'),
            /**translators: after "From the Common of Martyrs: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_SANCTA_MULIERE_MARTYRE => _('For a Holy Woman Martyr'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PAPA => _('For a Pope'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_EPISCOPO => _('For a Bishop'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_UNO_PASTORE => _('For One Pastor'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PLURIBUS_PASTORIBUS => _('For Several Pastors'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_FUNDATORIBUS_ECCLESIARUM => _('For Founders of a Church'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_UNO_FUNDATORE => _('For One Founder'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PLURIBUS_FUNDATORIBUS => _('For Several Founders'),
            /**translators: after "From the Common of Pastors: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_MISSIONARIIS => _('For Missionaries'),
            /**translators: after "From the Common of Virgins: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_UNA_VIRGINE => _('For One Virgin'),
            /**translators: after "From the Common of Virgins: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PLURIBUS_VIRGINIBUS => _('For Several Virgins'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_PLURIBUS_SANCTIS => _('For Several Saints'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_UNO_SANCTO => _('For One Saint'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_ABBATE => _('For an Abbot'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_MONACHO => _('For a Monk'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_MONIALI => _('For a Nun'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it. Its own context because the Mass for Religious shares the English, and a Missal may write the two differently (Latin and Italian lowercase this one). */
            LitCommon::PRO_RELIGIOSIS => pgettext('Common of Holy Men and Women', 'For Religious'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_IIS_QUI_OPERA_MISERICORDIAE_EXERCUERUNT => _('For Those Who Practiced Works of Mercy'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_EDUCATORIBUS => _('For Educators'),
            /**translators: after "From the Common of Holy Men and Women: ", as the Roman Missal in your language prints it (the Latin and Italian Missals lowercase it: "pro uno martyre", "per un martire") */
            LitCommon::PRO_SANCTIS_MULIERIBUS => _('For Holy Women'),
            LitCommon::NONE => LitCommon::NONE->value
        };
    }

    /**
     * The whole phrase that introduces a general common, as the printed Missals give it: "From the Common of Martyrs"
     * (The Roman Missal, 2011), "De Communi martyrum" (Missale Romanum, 2002), "Dal Comune dei martiri" (Messale
     * Romano, 2020). Whole phrases rather than "From the Common" + "of" + name, so that each language writes its own
     * grammar (Croatian and Hungarian decline the name, Latin has no preposition at all).
     *
     * @throws \InvalidArgumentException for the Proper, NONE, or a specific common
     */
    public function fromTheCommon(): string
    {
        return match ($this) {
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::DEDICATIONIS_ECCLESIAE => _('From the Common of the Dedication of a Church'),
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::BEATAE_MARIAE_VIRGINIS => _('From the Common of the Blessed Virgin Mary'),
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::MARTYRUM => _('From the Common of Martyrs'),
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::PASTORUM => _('From the Common of Pastors'),
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::DOCTORUM => _('From the Common of Doctors of the Church'),
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::VIRGINUM => _('From the Common of Virgins'),
            /**translators: introduces the texts of a Mass: copy the wording of the Roman Missal in your language */
            LitCommon::SANCTORUM_ET_SANCTARUM => _('From the Common of Holy Men and Women'),
            default => throw self::notAGeneralCommon($this),
        };
    }

    /**
     * The phrase for a general common offered as an alternative to the one before it, which the Missals lowercase after
     * a separator: "…: For a Virgin Martyr, or from the Common of Virgins: For One Virgin" (The Roman Missal, 2011),
     * "…: pro virgine martyre, vel de Communi virginum: pro una virgine" (Missale Romanum, 2002).
     *
     * @throws \InvalidArgumentException for the Proper, NONE, or a specific common
     */
    public function orFromTheCommon(): string
    {
        return match ($this) {
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Martyrs: For a Virgin Martyr, or from the Common of the Dedication of a Church": copy the wording of the Roman Missal in your language */
            LitCommon::DEDICATIONIS_ECCLESIAE => _('or from the Common of the Dedication of a Church'),
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Virgins: For One Virgin, or from the Common of the Blessed Virgin Mary": copy the wording of the Roman Missal in your language */
            LitCommon::BEATAE_MARIAE_VIRGINIS => _('or from the Common of the Blessed Virgin Mary'),
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Pastors: For a Bishop, or from the Common of Martyrs": copy the wording of the Roman Missal in your language */
            LitCommon::MARTYRUM => _('or from the Common of Martyrs'),
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Martyrs: For One Martyr, or from the Common of Pastors": copy the wording of the Roman Missal in your language */
            LitCommon::PASTORUM => _('or from the Common of Pastors'),
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Pastors: For a Bishop, or from the Common of Doctors of the Church": copy the wording of the Roman Missal in your language */
            LitCommon::DOCTORUM => _('or from the Common of Doctors of the Church'),
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Martyrs: For a Virgin Martyr, or from the Common of Virgins": copy the wording of the Roman Missal in your language */
            LitCommon::VIRGINUM => _('or from the Common of Virgins'),
            /**translators: an alternative to the Common named before it, e.g. "From the Common of Pastors: For One Pastor, or from the Common of Holy Men and Women": copy the wording of the Roman Missal in your language */
            LitCommon::SANCTORUM_ET_SANCTARUM => _('or from the Common of Holy Men and Women'),
            default => throw self::notAGeneralCommon($this),
        };
    }

    private static function notAGeneralCommon(LitCommon $litCommon): \InvalidArgumentException
    {
        return new \InvalidArgumentException('LitCommon::' . $litCommon->name . ' has no "From the Common of …" phrase: only the general Commons other than the Proper do');
    }
}
