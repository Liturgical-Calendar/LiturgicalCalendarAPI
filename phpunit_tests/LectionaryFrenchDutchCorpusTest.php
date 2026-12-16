<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The French and Dutch lectionaries hold the citations of the Ordo Lectionum Missae (editio typica altera, 1981),
 * like `it.json`: the same books, chapters and verses, with the language's own book names and psalm numbering.
 *
 * The exceptions are the celebrations that came after 1981, whose Italian readings are the CEI's own.
 */
#[CoversNothing]
final class LectionaryFrenchDutchCorpusTest extends TestCase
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

    /** Every book the corpus cites: the Italian name => the French and Dutch ones. */
    private const array BOOKS = [
        'Abacuc'        => ['Habacuc', 'Habakuk'],
        'Aggeo'         => ['Aggée', 'Haggai'],
        'Amos'          => ['Amos', 'Amos'],
        'Apocalisse'    => ['Apocalypse', 'Openbaring'],
        'Atti'          => ['Actes', 'Handelingen'],
        'Baruc'         => ['Baruch', 'Baruch'],
        'Cantico'       => ['Cantique', 'Hooglied'],
        'Colossesi'     => ['Colossiens', 'Kolossenzen'],
        'Corinzi'       => ['Corinthiens', 'Korintiërs'],
        'Cronache'      => ['Chroniques', 'Kronieken'],
        'Daniele'       => ['Daniel', 'Daniël'],
        'Deuteronomio'  => ['Deutéronome', 'Deuteronomium'],
        'Ebrei'         => ['Hébreux', 'Hebreeën'],
        'Efesini'       => ['Éphésiens', 'Efeziërs'],
        'Esdra'         => ['Esdras', 'Ezra'],
        'Esodo'         => ['Exode', 'Exodus'],
        'Ester'         => ['Esther', 'Ester'],
        'Ezechiele'     => ['Ézéchiel', 'Ezechiël'],
        'Filemone'      => ['Philémon', 'Filemon'],
        'Filippesi'     => ['Philippiens', 'Filippenzen'],
        'Galati'        => ['Galates', 'Galaten'],
        'Genesi'        => ['Genèse', 'Genesis'],
        'Geremia'       => ['Jérémie', 'Jeremia'],
        'Giacomo'       => ['Jacques', 'Jakobus'],
        'Giobbe'        => ['Job', 'Job'],
        'Gioele'        => ['Joël', 'Joël'],
        'Giona'         => ['Jonas', 'Jona'],
        'Giosuè'        => ['Josué', 'Jozua'],
        'Giovanni'      => ['Jean', 'Johannes'],
        'Giuda'         => ['Jude', 'Judas'],
        'Giudici'       => ['Juges', 'Rechters'],
        'Giuditta'      => ['Judith', 'Judit'],
        'Isaia'         => ['Isaïe', 'Jesaja'],
        'Lamentazioni'  => ['Lamentations', 'Klaagliederen'],
        'Levitico'      => ['Lévitique', 'Leviticus'],
        'Luca'          => ['Luc', 'Lucas'],
        'Maccabei'      => ['Maccabées', 'Makkabeeën'],
        'Malachia'      => ['Malachie', 'Maleachi'],
        'Marco'         => ['Marc', 'Marcus'],
        'Matteo'        => ['Matthieu', 'Matteüs'],
        'Michea'        => ['Michée', 'Micha'],
        'Naum'          => ['Nahum', 'Nahum'],
        'Neemia'        => ['Néhémie', 'Nehemia'],
        'Numeri'        => ['Nombres', 'Numeri'],
        'Osea'          => ['Osée', 'Hosea'],
        'Pietro'        => ['Pierre', 'Petrus'],
        'Proverbi'      => ['Proverbes', 'Spreuken'],
        'Qoèlet'        => ['Qohèleth', 'Prediker'],
        'Re'            => ['Rois', 'Koningen'],
        'Romani'        => ['Romains', 'Romeinen'],
        'Rut'           => ['Ruth', 'Ruth'],
        'Salmo'         => ['Psaume', 'Psalm'],
        'Samuele'       => ['Samuel', 'Samuël'],
        'Sapienza'      => ['Sagesse', 'Wijsheid'],
        'Siracide'      => ['Siracide', 'Sirach'],
        'Sofonia'       => ['Sophonie', 'Sefanja'],
        'Tessalonicesi' => ['Thessaloniciens', 'Tessalonicenzen'],
        'Timoteo'       => ['Timothée', 'Timoteüs'],
        'Tito'          => ['Tite', 'Titus'],
        'Tobia'         => ['Tobie', 'Tobit'],
        'Zaccaria'      => ['Zacharie', 'Zacharia']
    ];

    /** @return array<string, array{0: 'fr'|'nl'}> */
    public static function localeProvider(): array
    {
        return ['French' => ['fr'], 'Dutch' => ['nl']];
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

    /**
     * The citation as the locale writes the Italian one.
     *
     * @param 'fr'|'nl' $locale
     */
    private static function expected(string $locale, string $leaf, string $italian): string
    {
        if (str_ends_with($leaf, 'OrdWeekday10Monday/gospel')) {
            return 'fr' === $locale ? 'Matthieu 5, 1-12' : 'Matteüs 5, 1-12'; // `it` has 1-12a
        }
        $index    = 'fr' === $locale ? 0 : 1;
        $citation = preg_replace_callback(
            '/\p{Lu}\p{L}+(?= \d)/u',
            static fn (array $m): string => self::BOOKS[$m[0]][$index],
            $italian
        );
        self::assertIsString($citation);
        if ('nl' === $locale) {
            $citation = preg_replace('/(\d+[AB]?) \((\d+)\)/', '$2 ($1)', $citation);
            self::assertIsString($citation);
        }
        // `it` never gives a psalm's verses. Dutch needs them to say which half of the Hebrew psalm 147 is meant.
        $isJanuary = 1 === preg_match('#/(ChristmasWeekdayJan6|DayAfterEpiphanyJan11|DayAfterEpiphanyFriday)/#', $leaf);
        if ('Psalm 147' === $citation || ( 'Psaume 147' === $citation && $isJanuary )) {
            $citation .= ', 12-13.14-15.19-20';
        }
        return $citation;
    }

    /** @param 'fr'|'nl' $locale */
    #[DataProvider('localeProvider')]
    public function testEveryCitationIsThatOfTheOlm(string $locale): void
    {
        $corpus   = self::corpus($locale);
        $failures = [];
        $checked  = 0;
        foreach (self::corpus('it') as $leaf => $italian) {
            if (in_array(explode('/', $leaf)[1], self::LATER_THAN_THE_OLM, true)) {
                continue;
            }
            $checked++;
            $expected = '' === $italian ? '' : self::expected($locale, $leaf, $italian);
            if ($expected !== $corpus[$leaf]) {
                $failures[] = "$leaf: '{$corpus[$leaf]}', expected '$expected'";
            }
        }
        $this->assertGreaterThan(3500, $checked);
        $this->assertSame([], $failures);
    }

    /**
     * Dutch was copied from Latin and kept its book names for years (#1117).
     *
     * @param 'fr'|'nl' $locale
     */
    #[DataProvider('localeProvider')]
    public function testEveryBookIsNamedInTheLanguage(string $locale): void
    {
        $names = array_column(self::BOOKS, 'fr' === $locale ? 0 : 1);
        $file  = dirname(self::FOLDER) . "/decrees/lectionary/$locale.json";
        $data  = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $foreign = [];
        foreach (self::corpus($locale) + iterator_to_array(self::leaves($data, 'decrees/')) as $leaf => $citation) {
            preg_match_all('/\p{L}{3,}/u', str_replace('Cf.', '', $citation), $words);
            // A run of three or more letters may also be verse parts, such as the `abcd` of `9abcd`.
            $unknown = array_filter($words[0], static fn (string $w): bool => !in_array($w, $names, true) && 1 !== preg_match('/^[a-f]+$/', $w));
            if ([] !== $unknown) {
                $foreign[] = "$leaf: $citation";
            }
        }
        $this->assertSame([], $foreign);
    }
}
