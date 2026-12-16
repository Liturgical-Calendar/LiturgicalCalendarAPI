<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The Latin lectionary holds the citations of the Ordo Lectionum Missae (editio typica altera, 1981), written
 * as the OLM writes them, for every celebration the OLM has.
 *
 * `it.json` holds the OLM's citations too, so wherever Italian has one Latin must have one. The exceptions are
 * the celebrations that came after 1981: the Italian readings for those come from the CEI's own lectionaries,
 * and no Latin source for them has been consulted yet.
 */
#[CoversNothing]
final class LectionaryLatinCorpusTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../jsondata/sourcedata/rite/roman/lectionary/';

    /** Celebrations added to the General Roman Calendar by the Missal of 2002 and its 2008 reprint. */
    private const array LATER_THAN_THE_OLM = [
        'HolyNameMary',
        'JuanDiego',
        'NameJesus',
        'OurLadyOfFatima',
        'OurLadyOfGuadalupe',
        'StAdalbert',
        'StAndrewDungLac',
        'StAndrewKimTaegon',
        'StApollinaris',
        'StAugustineZhaoRong',
        'StCatherineAlexandria',
        'StChristopherMagallanes',
        'StEdithStein',
        'StJosephineBakhita',
        'StLouisGrignionMontfort',
        'StMaximilianKolbe',
        'StPeterClaver',
        'StPeterJulianEymard',
        'StPioPietrelcina',
        'StRitaCascia',
        'StSharbelMakhluf',
        'StsLawrenceRuiz'
    ];

    /** Book names as the Latin lectionary announces them: the letters and gospels in the accusative. */
    private const string BOOKS = 'Genesis|Exodus|Leviticus|Numeri|Deuteronomium|Iosue|Iudicum|Ruth|I{1,2} Samuelis|I{1,2} Regum'
        . '|I{1,2} Chronicorum|Esdræ|Nehemiæ|Thobis|Iudith|Esther|I{1,2} Maccabæorum|Iob|Proverbiorum|Qohelet|Canticum|Sapientiæ'
        . '|Siracidæ|Isaiæ|Ieremiæ|Lamentationes|Baruch|Ezechielis|Danielis|Osee|Ioel|Amos|Abdiæ|Ionæ|Michææ|Nahum|Habacuc'
        . '|Sophoniæ|Aggæi|Zachariæ|Malachiæ|Matthæum|Marcum|Lucam|Ioannem|Actus|Romanos|I{1,2} Corinthios|Galatas|Ephesios'
        . '|Philippenses|Colossenses|I{1,2} Thessalonicenses|I{1,2} Timotheum|Titum|Hebræos|Iacobi|I{1,2} Petri|I Ioannis|Apocalypsis';

    private const string ONE_CHAPTER_BOOKS = 'Philemonem|I{2,3} Ioannis|Iudæ';

    private static function pattern(): string
    {
        $verses = '\d+[a-z]*(?:[.\-](?:\d+[a-z]*|[a-z]+))*';
        $span   = '\d+, ' . $verses . '(?: - \d+, ' . $verses . ')?';
        $books  = '(?:' . self::BOOKS . ')';

        return '/^(?:Cf\. )?(?:'
            . "$books $span(?:; (?:$books )?$span)*"
            . '|(?:' . self::ONE_CHAPTER_BOOKS . ") $verses"
            . "|$books \d+"
            . "|Psalmo \d+[AB]?(?: \(\d+[AB]?\))?(?:, $verses)?(?:;\d+ \(\d+\)(?:, $verses)?)?"
            . ')$/u';
    }

    /**
     * @param array<mixed> $node
     * @return \Generator<string, string>
     */
    private static function leaves(array $node, string $path = ''): \Generator
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                yield from self::leaves($value, "$path$key/");
            } elseif (is_string($value)) {
                yield "$path$key" => $value;
            }
        }
    }

    /**
     * @return array<string, string> `section/event_key/field` => citation
     */
    private static function corpus(string $locale): array
    {
        $files = glob(self::FOLDER . "*/$locale.json");
        self::assertNotEmpty($files);
        $corpus = [];
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            $corpus += iterator_to_array(self::leaves($data, basename(dirname($file)) . '/'));
        }
        return $corpus;
    }

    public function testEveryCelebrationOfTheOlmHasItsCitationsInLatin(): void
    {
        $latin   = self::corpus('la');
        $missing = [];
        $checked = 0;
        foreach (self::corpus('it') as $leaf => $citation) {
            if ('' === $citation || in_array(explode('/', $leaf)[1], self::LATER_THAN_THE_OLM, true)) {
                continue;
            }
            $checked++;
            if ('' === $latin[$leaf]) {
                $missing[] = $leaf;
            }
        }
        $this->assertGreaterThan(3500, $checked);
        $this->assertSame([], $missing, 'Citations Italian has and Latin lacks');
    }

    public function testEveryLatinCitationHasTheFormOfTheOlm(): void
    {
        $failures = [];
        foreach (self::corpus('la') as $leaf => $value) {
            foreach ('' === $value ? [] : explode('|', $value) as $citation) {
                if (1 !== preg_match(self::pattern(), $citation)) {
                    $failures[] = "$leaf: $citation";
                }
            }
        }
        $this->assertSame([], $failures);
    }

    /**
     * Where the Vulgate numbers the verses differently, Latin follows the number the OLM prints first.
     */
    public function testLatinFollowsTheVerseNumbersOfTheOlm(): void
    {
        $latin = self::corpus('la');
        $this->assertSame('Genesis 32, 22-32', $latin['feriale_per_annum_I/OrdWeekday14Tuesday/first_reading']);
        $this->assertSame('Siracidæ 48, 1-15', $latin['feriale_per_annum_II/OrdWeekday11Thursday/first_reading']);
        $this->assertSame('Sapientiæ 9, 13-19', $latin['dominicale_et_festivum_C/OrdSunday23/first_reading']);
        // Vulgate 147 is only the second half of the Hebrew psalm, so its verses are kept (see the README).
        foreach (['ChristmasWeekdayJan6', 'DayAfterEpiphanyJan11', 'DayAfterEpiphanyFriday'] as $day) {
            $this->assertSame('Psalmo 147, 12-13.14-15.19-20', $latin["feriale_tempus_nativitatis/$day/responsorial_psalm"]);
        }
        $this->assertSame('Cf. Marcum 9, 6', $latin['dominicale_et_festivum_A/BaptismLord/gospel_acclamation']);
    }

    /**
     * The pattern must reject the forms the Latin files were written in before, or the test above proves nothing.
     */
    public function testThePatternRejectsTheEarlierForms(): void
    {
        foreach (['Matthæum 4:23', '1 Ioannem 3:22–4:6', 'Sagesse 7, 7-10.15-16', 'I Ioannis 1, 5 – 2, 2', 'Ieremíæ 31, 31-34', 'II Timotheo 4, 1-5'] as $bad) {
            $this->assertSame(0, preg_match(self::pattern(), $bad), "should be rejected: $bad");
        }
    }
}
