<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;
use LiturgicalCalendar\Api\Router;

/**
 * Every grade row and every patron row in a source calendar, of any rite, says why it exists (#1256).
 *
 * This pins the data independently of the schema: the schema requires `reason` on these rows, and this test names
 * the row that lacks one even if the schema were relaxed.
 */
#[Group('Schemas')]
class RowReasonCoverageTest extends TestCase
{
    public function testEveryGradeAndPatronRowSaysWhy(): void
    {
        Router::getApiPaths();
        $root  = dirname(__DIR__, 2) . '/jsondata/sourcedata/rite';
        $files = glob($root . '/*/calendars/{nations,dioceses,wider_regions}/{*.json,*/*.json,*/*/*.json,*/*/*/*.json}', GLOB_BRACE);
        $this->assertNotEmpty($files, 'No calendar source files were found');

        $checked = 0;
        $missing = [];
        foreach ($files as $file) {
            if (str_contains($file, '/i18n/') || str_contains($file, '/lectionary/')) {
                continue;
            }
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data) || !isset($data['litcal']) || !is_array($data['litcal'])) {
                continue;
            }
            foreach ($data['litcal'] as $row) {
                $meta   = $row['metadata'] ?? [];
                $action = $meta['action'] ?? null;
                if ($action !== 'makePatron' && !( $action === 'setProperty' && ( $meta['property'] ?? null ) === 'grade' )) {
                    continue;
                }
                ++$checked;
                $reason = $meta['reason'] ?? null;
                if (!is_string($reason) || trim($reason) === '') {
                    $missing[] = substr($file, strlen($root) + 1) . '#' . ( $row['liturgical_event']['event_key'] ?? '?' );
                }
            }
        }

        $this->assertGreaterThan(50, $checked, 'Far fewer grade and patron rows than expected were found');
        $this->assertSame([], $missing, 'Rows without a reason');
    }
}
