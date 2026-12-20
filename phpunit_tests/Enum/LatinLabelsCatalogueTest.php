<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Enum;

use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitSeason;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Grade, colour and season labels read their Latin from the Latin catalogue, like every other language. A msgid with
 * no Latin entry falls through to English without a word, so each label must come out different from its English.
 * The values follow the Missale Romanum (2002) and, for the Ambrosian rite, the Missale Ambrosianum (1981).
 */
#[CoversClass(LitGrade::class)]
#[CoversClass(LitColor::class)]
#[CoversClass(LitSeason::class)]
final class LatinLabelsCatalogueTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function latinForms(): array
    {
        return [
            'la'    => [LitLocale::LATIN_PRIMARY_LANGUAGE],
            'la_VA' => [LitLocale::LATIN],
        ];
    }

    /**
     * @return array<string, string> English label => Latin label, for every case of the three enums
     */
    private function labels(string $locale): array
    {
        $labels = [];
        foreach (LitGrade::cases() as $grade) {
            if (LitGrade::INVALID === $grade) {
                continue;
            }
            $labels['grade ' . $grade->name]      = $grade->i18n($locale, false);
            $labels['grade abbr ' . $grade->name] = $grade->i18n($locale, false, true);
        }
        foreach (LitColor::cases() as $color) {
            $labels['color ' . $color->name] = $color->i18n($locale);
        }
        foreach (LitSeason::cases() as $season) {
            $labels['season ' . $season->name] = $season->i18n($locale);
        }
        return $labels;
    }

    #[DataProvider('latinForms')]
    public function testEveryLatinLabelComesFromTheCatalogue(string $latin): void
    {
        $this->useGettextLocale('en_US');
        $english = $this->labels('en_US');
        $this->useGettextLocale($latin);
        $latinLabels = $this->labels($latin);

        // Symbols and one-letter abbreviations are the same in both languages: only words must differ.
        $sameInBoth = ['m', 'M', 'F', 'F✝', 'S', 'S✝', 'm*'];
        foreach ($latinLabels as $key => $label) {
            if (in_array($english[$key], $sameInBoth, true)) {
                continue;
            }
            self::assertNotSame($english[$key], $label, "{$key} has no Latin entry in the catalogue");
        }
    }

    public function testTheMissalsWordingForTheLabelsTheTablesGotWrong(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        self::assertSame('violaceus', LitColor::PURPLE->i18n(LitLocale::LATIN), 'IGMR n. 346 d');
        self::assertSame('rosaceus', LitColor::ROSE->i18n(LitLocale::LATIN), 'IGMR n. 346 f');
        self::assertSame('violaceus', LitColor::MORELLO->i18n(LitLocale::LATIN), 'Missale Ambrosianum 1981, n. 321 d');
        self::assertSame('Tempus Quadragesimæ', LitSeason::LENT->i18n(LitLocale::LATIN));
        self::assertSame('Sacrum Triduum paschale', LitSeason::EASTER_TRIDUUM->i18n(LitLocale::LATIN));
        self::assertSame('Tempus paschale', LitSeason::EASTER->i18n(LitLocale::LATIN));
        self::assertSame('Tempus post Epiphaniam', LitSeason::AFTER_EPIPHANY->i18n(LitLocale::LATIN));
        self::assertSame('Tempus post Pentecosten', LitSeason::AFTER_PENTECOST->i18n(LitLocale::LATIN));
        self::assertSame('memoria ad libitum', LitGrade::MEMORIAL_OPT->i18n(LitLocale::LATIN, false));
        self::assertSame('f', LitGrade::WEEKDAY->i18n(LitLocale::LATIN, false, true));
        self::assertSame('m*', LitGrade::COMMEMORATION->i18n(LitLocale::LATIN, false, true));
        self::assertSame('celebratio altioris ordinis quam sollemnitatis', LitGrade::HIGHER_SOLEMNITY->i18n(LitLocale::LATIN, false));
    }

    /**
     * The complement: after Latin, a request in another language reads its own catalogue.
     */
    public function testANonLatinRequestAfterALatinOneReadsItsOwnLanguage(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        LitSeason::LENT->i18n(LitLocale::LATIN);
        $this->useGettextLocale('it_IT');
        self::assertSame('Quaresima', LitSeason::LENT->i18n('it_IT'));
    }
}
