<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\I18n;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\WeekdayNameBuilder;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The calendar's labels and weekday frames read their Latin from the Latin catalogue, in the wording of the Missale
 * Romanum (2002): "Hebdomadæ II Paschæ" (the old hard-coded "Temporis Paschali" was not Latin), "Feria V post Cineres",
 * "De V die infra octavam Nativitatis Domini", "memoria sanctæ Mariæ in sabbato" (n. 378), "Dominica II Paschæ seu de
 * divina Misericordia". No branch hard-codes them any more.
 */
#[CoversClass(CalendarHandler::class)]
final class LatinCalendarLabelsTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
        parent::tearDown();
    }

    public function testLatinFramesFollowTheMissal(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        $la = new WeekdayNameBuilder(LitLocale::LATIN_PRIMARY_LANGUAGE);
        self::assertSame('Feria II hebdomadæ secundæ Paschæ', $la->easterWeekday(2, 1));
        self::assertSame('Feria II hebdomadæ tertiæ per annum', $la->ordinaryTimeWeekday(3, 1));
        self::assertSame('Feria II hebdomadæ primæ Adventus', $la->adventWeekday(1, 1));
        self::assertSame('Feria II hebdomadæ primæ Quadragesimæ', $la->lentWeekday(1, 1));
        self::assertSame('Dies quintus infra octavam Nativitatis Domini', $la->christmasOctaveDay(5));
        self::assertSame('Feria V post Cineres', $la->afterAshWednesday(4));
        self::assertSame('Memoria sanctæ Mariæ in sabbato', _('Saturday Memorial of the Blessed Virgin Mary'));
        self::assertSame(
            'Dominica II Paschæ seu de divina Misericordia',
            sprintf(_('%s or Divine Mercy Sunday'), 'Dominica II Paschæ')
        );
        self::assertSame('Domini nostri Iesu Christi summi et æterni Sacerdotis', _('Our Lord Jesus Christ, The Eternal High Priest'));
        self::assertSame('ANNUM', _('YEAR'));
        self::assertSame('Missa in Vigilia', _('Vigil Mass'));
        self::assertSame('vel', _('or'));
    }

    /**
     * Every language renders the new whole phrase exactly as the old "%s or Divine Mercy Sunday" glue did.
     *
     * @return array<string, array{string, string}>
     */
    public static function divineMercyAsBefore(): array
    {
        return [
            'en'    => ['en', 'X or Divine Mercy Sunday'],
            'de'    => ['de', 'X oder Barmherzigkeitssonntag'],
            'es'    => ['es', 'X o domingo de la Misericordia divina'],
            'fr'    => ['fr', 'X ou Dimanche de la divine Miséricorde'],
            'hr'    => ['hr', 'X ili Nedjelja Božjeg milosrđa'],
            'hu'    => ['hu', 'X vagy Az Isteni Irgalmasság vasárnapja'],
            'id'    => ['id', 'X atau Minggu Kerahiman Ilahi'],
            'it'    => ['it', 'X o della Divina Misericordia'],
            'nl'    => ['nl', 'X of Barmhartige zondag'],
            'pl'    => ['pl', 'X lub Niedziela Miłosierdzia Bożego'],
            'pt'    => ['pt', 'X ou Domingo da Divina Misericórdia'],
            'pt_BR' => ['pt_BR', 'X ou Domingo da Divina Misericórdia'],
            'sk'    => ['sk', 'X alebo Nedeľa Božieho milosrdenstva'],
            'vi'    => ['vi', 'X hoặc Chúa Nhật Lòng Chúa Thương Xót'],
        ];
    }

    #[DataProvider('divineMercyAsBefore')]
    public function testDivineMercyPhraseMatchesTheOldGlueInEveryLanguage(string $locale, string $expected): void
    {
        $this->useGettextLocale($locale);
        self::assertSame($expected, sprintf(_('%s or Divine Mercy Sunday'), 'X'));
    }

    public function testDivineMercyPhraseAfterLatinReadsItsOwnLanguage(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        self::assertSame('X seu de divina Misericordia', sprintf(_('%s or Divine Mercy Sunday'), 'X'));
        $this->useGettextLocale('it');
        self::assertSame('X o della Divina Misericordia', sprintf(_('%s or Divine Mercy Sunday'), 'X'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hardCodedLatin(): array
    {
        return [
            'Temporis Paschali'               => ['Temporis Paschali'],
            'post Feria IV Cinerum'           => ['post Feria IV Cinerum'],
            'Octavæ Nativitatis'              => ['Octavæ Nativitatis'],
            'Die Domini'                      => ['Die Domini'],
            'Memoria Sanctæ Mariæ in Sabbato' => ['Memoria Sanctæ Mariæ in Sabbato'],
            'Dominica Divinæ Misericordiæ'    => ['Dominica Divinæ Misericordiæ'],
            'Summi et Aeterni Sacerdotis'     => ['Summi et Aeterni Sacerdotis'],
            'et Ecclesiæ doctoris'            => ['et Ecclesiæ doctoris'],
            'Missa in Vigilia'                => ['Missa in Vigilia'],
            'Hebdomadæ %s'                    => ['Hebdomadæ %s'],
        ];
    }

    #[DataProvider('hardCodedLatin')]
    public function testNoLatinLabelBranchesRemain(string $literal): void
    {
        $root = dirname(__DIR__, 2) . '/src/';
        foreach (
            [
                'Handlers/CalendarHandler.php',
                'Models/Calendar/LiturgicalEventCollection.php',
                'Models/Calendar/Temporale/RomanTemporale.php',
            ] as $file
        ) {
            $source = file_get_contents($root . $file);
            self::assertIsString($source);
            self::assertStringNotContainsString($literal, $source, $file . ' still hard-codes Latin');
        }
    }
}
