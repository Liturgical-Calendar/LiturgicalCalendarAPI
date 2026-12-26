<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A calendar row may cite the act it follows in `metadata.decree`. A cited register act must be one the review
 * marks `applied` (docs/decrees/notitiae-review.json), and a cited decree must be one decrees.json holds.
 */
#[CoversNothing]
final class RowCitationsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../';

    public function testEveryCitedActIsMarkedFollowed(): void
    {
        $registerIds = array_column(self::readJson('docs/decrees/notitiae-register.json'), 'id');
        $review      = self::readJson('docs/decrees/notitiae-review.json');
        $citations   = self::citations('register_id');
        $this->assertNotSame([], $citations, 'no calendar row cites a register act: the rows are not being read');

        $bad = [];
        foreach ($citations as [$row, $id]) {
            if (!in_array($id, $registerIds, true)) {
                $bad[] = $row . ' → ' . $id . ' (not in the register)';
                continue;
            }
            $decision = $review[$id] ?? null;
            $status   = is_array($decision) && is_string($decision['status'] ?? null) ? $decision['status'] : 'no decision';
            if ($status !== 'applied') {
                $bad[] = $row . ' → ' . $id . ' (' . $status . ')';
            }
        }
        $this->assertSame([], $bad, 'a row that cites an act needs an `applied` decision for it in notitiae-review.json');
    }

    public function testEveryCitedDecreeExists(): void
    {
        $decreeIds = array_column(self::readJson('jsondata/sourcedata/rite/roman/decrees/decrees.json'), 'decree_id');
        $this->assertNotSame([], $decreeIds);

        $bad = [];
        foreach (self::citations('decree_id') as [$row, $id]) {
            if (!in_array($id, $decreeIds, true)) {
                $bad[] = $row . ' → ' . $id;
            }
        }
        $this->assertSame([], $bad, 'a row cites a decree_id that decrees.json does not hold');
    }

    /**
     * Every national, diocesan and wider region row, of every rite, whose `metadata.decree` has the given field.
     *
     * @return list<array{string, string}> `file#event_key` and the cited id
     */
    private static function citations(string $field): array
    {
        $files = array_merge(
            glob(self::ROOT . 'jsondata/sourcedata/rite/*/calendars/{nations,wider_regions}/*/*.json', GLOB_BRACE) ?: [],
            glob(self::ROOT . 'jsondata/sourcedata/rite/*/calendars/dioceses/*/*/*.json') ?: []
        );
        sort($files);

        $citations = [];
        foreach ($files as $file) {
            $path = substr($file, strlen(self::ROOT));
            $rows = self::readJson($path)['litcal'] ?? [];
            assert(is_array($rows));
            foreach ($rows as $row) {
                assert(is_array($row) && is_array($row['liturgical_event']) && is_array($row['metadata']));
                $decree = $row['metadata']['decree'] ?? null;
                if (!is_array($decree) || !isset($decree[$field])) {
                    continue;
                }
                $eventKey = $row['liturgical_event']['event_key'];
                assert(is_string($eventKey) && is_string($decree[$field]));
                $citations[] = [$path . '#' . $eventKey, $decree[$field]];
            }
        }
        return $citations;
    }

    /**
     * @return array<mixed>
     */
    private static function readJson(string $path): array
    {
        $data = json_decode((string) file_get_contents(self::ROOT . $path), true, 512, JSON_THROW_ON_ERROR);
        assert(is_array($data));
        return $data;
    }
}
