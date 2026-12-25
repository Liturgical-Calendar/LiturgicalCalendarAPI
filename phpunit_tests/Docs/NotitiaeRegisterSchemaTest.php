<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Docs;

use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

/**
 * docs/decrees/notitiae-register.json is a hand-maintained register; this pins it to its schema so a
 * malformed entry (bad ISO code, unknown kind, missing citation) fails CI rather than rotting silently.
 */
final class NotitiaeRegisterSchemaTest extends TestCase
{
    private const string DOCS = __DIR__ . '/../../docs/decrees/';

    public function testRegisterValidatesAgainstSchema(): void
    {
        $schema = Schema::import(self::DOCS . 'notitiae-register.schema.json');
        $data   = json_decode((string) file_get_contents(self::DOCS . 'notitiae-register.json'));
        $schema->in($data);
        $this->addToAssertionCount(1);
    }

    public function testIdsAreUniqueAndSortedByDateThenId(): void
    {
        $entries = json_decode((string) file_get_contents(self::DOCS . 'notitiae-register.json'), true);
        assert(is_array($entries));
        $ids = array_column($entries, 'id');
        $this->assertSame($ids, array_values(array_unique($ids)), 'duplicate id');
        $keys   = array_map(static fn(array $e): string => ( $e['date'] ?? '9999-99-99' ) . ' ' . $e['id'], $entries);
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $keys, 'register must be sorted by date then id (run scripts/notitiae/merge.py)');
    }

    public function testEntryWithUnknownKindIsRejected(): void
    {
        $schema = Schema::import(self::DOCS . 'notitiae-register.schema.json');
        $entry  = json_decode('{"id":"N1976-CD-1-76","source":{"volume":12,"year":1976,"issue":"116","pdf":"Notitiae-116-1976.pdf",'
            . '"pdf_pages":[5,5],"printed_pages":[93,93],"url":"https://www.cultodivino.va/x.pdf"},"protocol":"CD 1/76",'
            . '"date":"1976-01-01","kind":"bogus","target":{"level":"national","nation":"IT","diocese":null,"diocese_id":null,'
            . '"institute":null},"celebration":null,"summary_en":"x","excerpt":"x",'
            . '"api":{"calendar_implemented":true,"status":"recorded","applied_in":null},"needs_review":false}');
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        $schema->in([$entry]);
    }

    /**
     * @return \stdClass An otherwise valid entry with the given `api` block.
     */
    private static function entryWithApi(string $api): \stdClass
    {
        $entry = json_decode('{"id":"N1976-CD-1-76","source":{"volume":12,"year":1976,"issue":"116","pdf":"Notitiae-116-1976.pdf",'
            . '"pdf_pages":[5,5],"printed_pages":[93,93],"url":"https://www.cultodivino.va/x.pdf"},"protocol":"CD 1/76",'
            . '"date":"1976-01-01","kind":"other","target":{"level":"national","nation":"IT","diocese":null,"diocese_id":null,'
            . '"institute":null},"celebration":null,"summary_en":"x","excerpt":"x","api":' . $api . ',"needs_review":false}');
        assert($entry instanceof \stdClass);
        return $entry;
    }

    public function testANotApplicableEntryWithItsReasonIsAccepted(): void
    {
        $schema = Schema::import(self::DOCS . 'notitiae-register.schema.json');
        $schema->in([self::entryWithApi('{"calendar_implemented":true,"status":"not_applicable","applied_in":null,"note":"before 1970"}')]);
        $this->addToAssertionCount(1);
    }

    public function testANotApplicableEntryWithoutAReasonIsRejected(): void
    {
        $schema = Schema::import(self::DOCS . 'notitiae-register.schema.json');
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        $schema->in([self::entryWithApi('{"calendar_implemented":true,"status":"not_applicable","applied_in":null}')]);
    }

    public function testAnAppliedEntryThatDoesNotSayWhereIsRejected(): void
    {
        $schema = Schema::import(self::DOCS . 'notitiae-register.schema.json');
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        $schema->in([self::entryWithApi('{"calendar_implemented":true,"status":"applied","applied_in":null}')]);
    }

    /**
     * `source.issue` (and every `also_in[].issue`) is the token from the PDF file name, zero-padded exactly as
     * the file spells it (`Notitiae-085-1973.pdf` → "085", `Notitiae-593-NS-001-2016.pdf` → "593-NS-001"). The
     * protocol-less ids are built from that token, so a drifted token silently renames entries.
     */
    public function testIssueTokenMatchesPdfFileName(): void
    {
        $entries = json_decode((string) file_get_contents(self::DOCS . 'notitiae-register.json'), true);
        assert(is_array($entries));
        $bad = [];
        foreach ($entries as $entry) {
            assert(is_array($entry));
            $citations = [ $entry['source'], ...( $entry['also_in'] ?? [] ) ];
            foreach ($citations as $citation) {
                assert(is_array($citation));
                if (!str_starts_with((string) $citation['pdf'], 'Notitiae-' . $citation['issue'] . '-')) {
                    $bad[] = $entry['id'] . ': issue ' . $citation['issue'] . ' vs ' . $citation['pdf'];
                }
            }
        }
        $this->assertSame([], $bad, 'source.issue must be the token spelled in the pdf file name (run scripts/notitiae/issue_tokens.py)');
    }
}
