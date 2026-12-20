<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "From the Common of …" is one whole phrase per general common, so that every language writes its own grammar: a
 * glued "From the Common" + "of" + name came out as "Iz Zajedničkog of Mučenici" in Croatian. An alternative common
 * follows a separator and a continuation phrase of its own, because the printed books lowercase it: "De Communi
 * martyrum: pro virgine martyre, vel de Communi virginum: pro una virgine" (Missale Romanum 2002), ", o dal Comune
 * delle vergini" (Messale Romano, 3rd Italian edition), ", or from the Common of Virgins" (The Roman Missal, 2011).
 * The Latin and Italian expectations are the printed forms, never translations of the English.
 */
#[CoversClass(LitCommons::class)]
#[CoversClass(LitCommon::class)]
final class LitCommonsPhrasesTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
    }

    private function translateIn(string $locale, LitCommons $commons): string
    {
        $this->useGettextLocale($locale);
        return $commons->fullTranslate();
    }

    /**
     * @return array<string, array{string, list<string>, string}>
     */
    public static function phrases(): array
    {
        return [
            'en, one common'            => ['en', ['Martyrs:For One Martyr'], 'From the Common of Martyrs: For One Martyr'],
            'en, no specific common'    => ['en', ['Blessed Virgin Mary'], 'From the Common of the Blessed Virgin Mary'],
            'en, Doctors of the Church' => ['en', ['Doctors'], 'From the Common of Doctors of the Church'],
            'en, alternatives'          => [
                'en',
                ['Martyrs:For a Virgin Martyr', 'Virgins:For One Virgin'],
                'From the Common of Martyrs: For a Virgin Martyr, or from the Common of Virgins: For One Virgin',
            ],
            'la, one common'            => ['la', ['Martyrs:For One Martyr'], 'De Communi martyrum: pro uno martyre'],
            'la, alternatives'          => [
                'la',
                ['Martyrs:For a Virgin Martyr', 'Virgins:For One Virgin'],
                'De Communi martyrum: pro virgine martyre, vel de Communi virginum: pro una virgine',
            ],
            'la, Doctors of the Church' => ['la', ['Doctors'], 'De Communi doctorum Ecclesiæ'],
            'it, alternatives'          => [
                'it',
                ['Martyrs:For a Virgin Martyr', 'Virgins:For One Virgin'],
                'Dal Comune dei martiri: per una vergine martire, o dal Comune delle vergini: per una vergine',
            ],
            'it, Holy Men and Women'    => ['it', ['Holy Men and Women:For Religious'], 'Dal Comune dei santi: per i religiosi'],
            'hr, one common'            => ['hr', ['Martyrs'], 'Iz zajedničkog obrasca za mučenike'],
            'hu, one common'            => ['hu', ['Martyrs'], 'A vértanúk közös miséiből'],
            'hr, alternatives'          => [
                'hr',
                ['Martyrs:For a Virgin Martyr', 'Virgins:For One Virgin'],
                'Iz zajedničkog obrasca za mučenike: Za djevicu mučenicu, ili iz zajedničkog obrasca za djevice: Za jednu djevicu',
            ],
            'hu, alternatives'          => [
                'hu',
                ['Martyrs:For a Virgin Martyr', 'Virgins:For One Virgin'],
                'A vértanúk közös miséiből: Egy szűz vértanúért, vagy a szüzek közös miséiből: Egy szűzért',
            ],
        ];
    }

    /**
     * @param list<string> $commons
     */
    #[DataProvider('phrases')]
    public function testTheCommonsReadAsTheirPrintedPhrase(string $locale, array $commons, string $expected): void
    {
        $litCommons = LitCommons::create($commons);
        self::assertNotNull($litCommons);
        $translated = $this->translateIn($locale, $litCommons);
        self::assertSame($expected, $translated);
        if ('en' !== $locale) {
            self::assertStringNotContainsString(' of ', $translated, 'no English glue word');
        }
    }

    public function testOnlyAGeneralCommonHasAPhrase(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('PRO_UNO_MARTYRE');
        LitCommon::PRO_UNO_MARTYRE->fromTheCommon();
    }

    public function testTheProperHasNoCommonPhrase(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LitCommon::PROPRIO->orFromTheCommon();
    }
}
