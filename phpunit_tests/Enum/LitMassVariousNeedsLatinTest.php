<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Enum;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitMassVariousNeeds;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Masses for various needs read their Latin from the Latin catalogue, in the titles of the Missale Romanum
 * (2002, "Missæ et orationes pro variis necessitatibus vel ad diversa"). The expected values are the Missal's: the
 * catalogue used to hold retranslations from the English ("Post Messis" for "Post collectos fructus terræ").
 */
#[CoversClass(LitMassVariousNeeds::class)]
final class LitMassVariousNeedsLatinTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
        parent::tearDown();
    }

    /**
     * @return array<string, array{LitMassVariousNeeds, string}>
     */
    public static function missalTitles(): array
    {
        return [
            'PRO_ECCLESIA'                                        => [LitMassVariousNeeds::PRO_ECCLESIA, 'Pro Ecclesia'],
            'PRO_PAPA'                                            => [LitMassVariousNeeds::PRO_PAPA, 'Pro Papa'],
            'PRO_EPISCOPO'                                        => [LitMassVariousNeeds::PRO_EPISCOPO, 'Pro Episcopo'],
            'PRO_ELIGENDO_PAPA_VEL_EPISCOPO'                      => [LitMassVariousNeeds::PRO_ELIGENDO_PAPA_VEL_EPISCOPO, 'Pro eligendo Papa vel Episcopo'],
            'PRO_CONCILIO_VEL_SYNODO'                             => [LitMassVariousNeeds::PRO_CONCILIO_VEL_SYNODO, 'Pro Concilio vel Synodo'],
            'PRO_SACERDOTIBUS'                                    => [LitMassVariousNeeds::PRO_SACERDOTIBUS, 'Pro sacerdotibus'],
            'PRO_SEIPSO_SACERDOTE'                                => [LitMassVariousNeeds::PRO_SEIPSO_SACERDOTE, 'Pro seipso sacerdote'],
            'IN_ANNIVERSARIO_PROPRIAE_ORDINATIONIS'               => [LitMassVariousNeeds::IN_ANNIVERSARIO_PROPRIAE_ORDINATIONIS, 'In anniversario propriæ ordinationis'],
            'PRO_MINISTRIS_ECCLESIAE'                             => [LitMassVariousNeeds::PRO_MINISTRIS_ECCLESIAE, 'Pro ministris Ecclesiæ'],
            'PRO_VOCATIONIBUS_AD_SACROS_ORDINES'                  => [LitMassVariousNeeds::PRO_VOCATIONIBUS_AD_SACROS_ORDINES, 'Pro vocationibus ad sacros Ordines'],
            'PRO_LAICIS'                                          => [LitMassVariousNeeds::PRO_LAICIS, 'Pro laicis'],
            'IN_ANNIVERSARIIS_MATRIMONII_IN_ANNIVERSARIO'         => [LitMassVariousNeeds::IN_ANNIVERSARIIS_MATRIMONII_IN_ANNIVERSARIO, 'In anniversariis matrimonii: In anniversario'],
            'IN_ANNIVERSARIIS_MATRIMONII_IN_XXV_ANNIVERSARIO'     => [LitMassVariousNeeds::IN_ANNIVERSARIIS_MATRIMONII_IN_XXV_ANNIVERSARIO, 'In anniversariis matrimonii: In XXV anniversario'],
            'IN_ANNIVERSARIIS_MATRIMONII_IN_L_ANNIVERSARIO'       => [LitMassVariousNeeds::IN_ANNIVERSARIIS_MATRIMONII_IN_L_ANNIVERSARIO, 'In anniversariis matrimonii: In L anniversario'],
            'PRO_FAMILIA'                                         => [LitMassVariousNeeds::PRO_FAMILIA, 'Pro familia'],
            'PRO_RELIGIOSIS'                                      => [LitMassVariousNeeds::PRO_RELIGIOSIS, 'Pro religiosis'],
            'IN_XXV_VEL_L_ANNIVERSARIO_PROFESSIONIS_RELIGIOSAE'   => [LitMassVariousNeeds::IN_XXV_VEL_L_ANNIVERSARIO_PROFESSIONIS_RELIGIOSAE, 'In XXV vel L anniversario professionis religiosae'],
            'PRO_VOCATIONIBUS_AD_VITAM_RELIGIOSAM'                => [LitMassVariousNeeds::PRO_VOCATIONIBUS_AD_VITAM_RELIGIOSAM, 'Pro vocationibus ad vitam religiosam'],
            'PRO_CONCORDIA_FOVENDA'                               => [LitMassVariousNeeds::PRO_CONCORDIA_FOVENDA, 'Pro concordia fovenda'],
            'PRO_RECONCILIATIONE'                                 => [LitMassVariousNeeds::PRO_RECONCILIATIONE, 'Pro reconciliatione'],
            'PRO_UNITATE_CHRISTIANORUM'                           => [LitMassVariousNeeds::PRO_UNITATE_CHRISTIANORUM, 'Pro unitate christianorum'],
            'PRO_EVANGELIZATIONE_POPULORUM'                       => [LitMassVariousNeeds::PRO_EVANGELIZATIONE_POPULORUM, 'Pro evangelizatione populorum'],
            'PRO_CHRISTIANIS_PERSECUTIONE_VEXATIS'                => [LitMassVariousNeeds::PRO_CHRISTIANIS_PERSECUTIONE_VEXATIS, 'Pro christianis persecutione vexatis'],
            'IN_CONVENTU_SPIRITUALI_VEL_PASTORALI'                => [LitMassVariousNeeds::IN_CONVENTU_SPIRITUALI_VEL_PASTORALI, 'In conventu spirituali vel pastorali'],
            'PRO_PATRIA_VEL_CIVITATE'                             => [LitMassVariousNeeds::PRO_PATRIA_VEL_CIVITATE, 'Pro patria vel civitate'],
            'PRO_REM_PUBLICAM_MODERANTIBUS'                       => [LitMassVariousNeeds::PRO_REM_PUBLICAM_MODERANTIBUS, 'Pro rem publicam moderantibus'],
            'PRO_COETU_MODERATORUM_NATIONUM'                      => [LitMassVariousNeeds::PRO_COETU_MODERATORUM_NATIONUM, 'Pro cœtu moderatorum nationum'],
            'PRO_SUPREMO_NATIONIS_MODERATORE_VEL_REGE'            => [LitMassVariousNeeds::PRO_SUPREMO_NATIONIS_MODERATORE_VEL_REGE, 'Pro supremo nationis moderatore vel rege'],
            'INITIO_ANNI_CIVILIS'                                 => [LitMassVariousNeeds::INITIO_ANNI_CIVILIS, 'Initio anni civilis'],
            'PRO_HUMANO_LABORE_SANCTIFICANDO'                     => [LitMassVariousNeeds::PRO_HUMANO_LABORE_SANCTIFICANDO, 'Pro humano labore sanctificando'],
            'IN_AGRIS_CONSERENDIS'                                => [LitMassVariousNeeds::IN_AGRIS_CONSERENDIS, 'In agris conserendis'],
            'POST_COLLECTOS_FRUCTUS_TERRÆ'                        => [LitMassVariousNeeds::POST_COLLECTOS_FRUCTUS_TERRÆ, 'Post collectos fructus terræ'],
            'PRO_POPULORUM_PROGRESSIONE'                          => [LitMassVariousNeeds::PRO_POPULORUM_PROGRESSIONE, 'Pro populorum progressione'],
            'PRO_PACE_ET_IUSTITIA_SERVANDA'                       => [LitMassVariousNeeds::PRO_PACE_ET_IUSTITIA_SERVANDA, 'Pro pace et iustitia servanda'],
            'TEMPORE_BELLI_VEL_EVERSIONIS'                        => [LitMassVariousNeeds::TEMPORE_BELLI_VEL_EVERSIONIS, 'Tempore belli vel eversionis'],
            'PRO_PROFUGIS_ET_EXSULIBUS'                           => [LitMassVariousNeeds::PRO_PROFUGIS_ET_EXSULIBUS, 'Pro profugis et exsulibus'],
            'TEMPORE_FAMIS_VEL_PRO_FAME_LABORANTIBUS'             => [LitMassVariousNeeds::TEMPORE_FAMIS_VEL_PRO_FAME_LABORANTIBUS, 'Tempore famis, vel pro fame laborantibus'],
            'TEMPORE_TERRAEMOTUS'                                 => [LitMassVariousNeeds::TEMPORE_TERRAEMOTUS, 'Tempore terræmotus'],
            'AD_PETENDAM_PLUVIAM'                                 => [LitMassVariousNeeds::AD_PETENDAM_PLUVIAM, 'Ad petendam pluviam'],
            'AD_POSTULANDAM_AERIS_SERENITATEM'                    => [LitMassVariousNeeds::AD_POSTULANDAM_AERIS_SERENITATEM, 'Ad postulandam aeris serenitatem'],
            'AD_REPELLENDAS_TEMPESTATES'                          => [LitMassVariousNeeds::AD_REPELLENDAS_TEMPESTATES, 'Ad repellendas tempestates'],
            'PRO_REMISSIONE_PECCATORUM'                           => [LitMassVariousNeeds::PRO_REMISSIONE_PECCATORUM, 'Pro remissione peccatorum'],
            'AD_POSTULANDAM_CONTINENTIAM'                         => [LitMassVariousNeeds::AD_POSTULANDAM_CONTINENTIAM, 'Ad postulandam continentiam'],
            'AD_POSTULANDAM_CARITATEM'                            => [LitMassVariousNeeds::AD_POSTULANDAM_CARITATEM, 'Ad postulandam caritatem'],
            'PRO_FAMILIARIBUS_ET_AMICIS'                          => [LitMassVariousNeeds::PRO_FAMILIARIBUS_ET_AMICIS, 'Pro familiaribus et amicis'],
            'PRO_AFFLIGENTIBUS_NOS'                               => [LitMassVariousNeeds::PRO_AFFLIGENTIBUS_NOS, 'Pro affligentibus nos'],
            'PRO_CAPTIVITATE_DETENTIS'                            => [LitMassVariousNeeds::PRO_CAPTIVITATE_DETENTIS, 'Pro captivitate detentis'],
            'PRO_DETENTIS_IN_CARCERE'                             => [LitMassVariousNeeds::PRO_DETENTIS_IN_CARCERE, 'Pro detentis in carcere'],
            'PRO_INFIRMIS'                                        => [LitMassVariousNeeds::PRO_INFIRMIS, 'Pro infirmis'],
            'PRO_MORIENTIBUS'                                     => [LitMassVariousNeeds::PRO_MORIENTIBUS, 'Pro morientibus'],
            'AD_POSTULANDAM_GRATIAM_BENE_MORIENDI'                => [LitMassVariousNeeds::AD_POSTULANDAM_GRATIAM_BENE_MORIENDI, 'Ad postulandam gratiam bene moriendi'],
            'IN_QUACUMQUE_NECESSITATE'                            => [LitMassVariousNeeds::IN_QUACUMQUE_NECESSITATE, 'In quacumque necessitate'],
            'GIVING_THANKS_TO_GOD_FOR_THE_GIFT_OF_HUMAN_LIFE_USA' => [LitMassVariousNeeds::GIVING_THANKS_TO_GOD_FOR_THE_GIFT_OF_HUMAN_LIFE_USA, 'For Giving Thanks to God for the Gift of Human Life [USA]'],
            'PRO_GRATIIS_DEO_REDDENDIS'                           => [LitMassVariousNeeds::PRO_GRATIIS_DEO_REDDENDIS, 'Pro gratiis Deo reddendis'],
        ];
    }

    public function testEveryMassHasAMissalTitle(): void
    {
        self::assertSame(
            array_map(static fn (LitMassVariousNeeds $case): string => $case->name, LitMassVariousNeeds::cases()),
            array_keys(self::missalTitles())
        );
    }

    #[DataProvider('missalTitles')]
    public function testEveryMassReadsTheMissalTitleFromTheCatalogue(LitMassVariousNeeds $mass, string $latin): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        self::assertSame($latin, $mass->translate());
    }

    public function testTheHeadingIsTheMissalSection(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        self::assertSame(
            'MISSÆ ET ORATIONES PRO VARIIS NECESSITATIBUS VEL AD DIVERSA: Pro Ecclesia',
            LitMassVariousNeeds::PRO_ECCLESIA->fullTranslate()
        );
    }

    public function testEnglishIsUnchanged(): void
    {
        $this->useGettextLocale('en');
        self::assertSame(
            'Masses and Prayers for Various Needs and Occasions: For the Church',
            LitMassVariousNeeds::PRO_ECCLESIA->fullTranslate()
        );
    }
}
