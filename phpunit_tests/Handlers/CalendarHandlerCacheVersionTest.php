<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the engine-cache data-version digest that keys the calendar
 * cache path. It must be deterministic, change when the source JSON or a
 * compiled translation (.mo) changes, ignore unrelated files, and be stable
 * across deploy locations (it is keyed by path-relative-to-root).
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerCacheVersionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'litcal-cacheversion-' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        $this->seed($this->root);
    }

    protected function tearDown(): void
    {
        $this->removeTree(rtrim($this->root, DIRECTORY_SEPARATOR));
    }

    /**
     * Lay down a representative source-data + i18n tree under $root.
     */
    private function seed(string $root): void
    {
        mkdir($root . 'jsondata/sourcedata/nested', 0777, true);
        mkdir($root . 'i18n/it/LC_MESSAGES', 0777, true);
        file_put_contents($root . 'jsondata/sourcedata/calendar.json', '{"a":1}');
        file_put_contents($root . 'jsondata/sourcedata/nested/missal.json', '{"b":2}');
        file_put_contents($root . 'i18n/it/LC_MESSAGES/litcal.mo', 'MO-IT-v1');
        mkdir($root . 'src/Handlers', 0777, true);
        file_put_contents($root . 'src/Handlers/CalendarHandler.php', '<?php // v1');
        file_put_contents($root . 'composer.lock', '{"packages":[]}');
    }

    private function versionFor(string $root): string
    {
        return CalendarHandler::computeEngineCacheDataVersion(CalendarHandler::engineCacheInputs($root), $root);
    }

    private function version(): string
    {
        return $this->versionFor($this->root);
    }

    public function testReturnsTwelveHexAndIsDeterministic(): void
    {
        $version = $this->version();
        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $version);
        self::assertSame($version, $this->version());
    }

    /**
     * #1074: `lectionary_sources.json` holds each readings site's published range. A deploy that
     * moves a range must rebuild the cached calendars, or they keep serving the old links with
     * nothing to say so. That holds only while the file is a `.json` under `jsondata/sourcedata`.
     */
    public function testLectionarySourcesFileIsCoveredByTheDigest(): void
    {
        Router::getApiPaths();
        $real   = JsonData::LECTIONARY_SOURCES_FILE->path();
        $prefix = Router::$apiFilePath . 'jsondata/sourcedata/';
        self::assertStringStartsWith($prefix, $real);
        self::assertStringEndsWith('.json', $real);
        self::assertFileExists($real);

        $copy = $this->root . 'jsondata/sourcedata/' . substr($real, strlen($prefix));
        if (!is_dir(dirname($copy))) {
            mkdir(dirname($copy), 0777, true);
        }
        copy($real, $copy);
        $before = $this->version();
        file_put_contents($copy, str_replace('"last_date": "', '"last_date": "x', (string) file_get_contents($copy)));
        self::assertNotSame($before, $this->version());
    }

    public function testChangesWhenSourceJsonChanges(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'jsondata/sourcedata/calendar.json', '{"a":999}');
        self::assertNotSame($before, $this->version());
    }

    /**
     * The digest is not only a data digest: a code-only change (a precedence fix, a serialization
     * change) must not keep serving the calendars the old code cached.
     */
    public function testChangesWhenSourceCodeChanges(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'src/Handlers/CalendarHandler.php', '<?php // v2');
        self::assertNotSame($before, $this->version());
    }

    public function testChangesWhenADependencyChanges(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'composer.lock', '{"packages":[{"name":"a/b","version":"2.0.0"}]}');
        self::assertNotSame($before, $this->version());
    }

    public function testIgnoresFilesOtherThanPhpUnderSrc(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'src/Handlers/README.md', 'notes');
        self::assertSame($before, $this->version());
    }

    /**
     * The production inputs reach the real calendar code and lock file, so the cases above hold
     * for the deployed tree and not only for the seeded one.
     */
    public function testProductionInputsCoverTheCalendarCode(): void
    {
        Router::getApiPaths();
        $inputs = CalendarHandler::engineCacheInputs(Router::$apiFilePath);
        self::assertSame('php', $inputs[Router::$apiFilePath . 'src'] ?? null);
        self::assertFileExists(Router::$apiFilePath . 'src/Handlers/CalendarHandler.php');
        self::assertSame('lock', $inputs[Router::$apiFilePath . 'composer.lock'] ?? null);
        self::assertFileExists(Router::$apiFilePath . 'composer.lock');
    }

    /**
     * The sweep of stale versions runs on the response path, so a stale tree it cannot read must
     * not throw: the request that created the new version directory still gets its answer.
     */
    public function testCreatingAVersionDirectorySurvivesAnUnreadableStaleTree(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('root reads a mode-000 folder anyway');
        }
        $locked = $this->root . 'engineCache/v0_0-stale/locked';
        mkdir($locked, 0777, true);
        file_put_contents($locked . '/a.json', 'x');
        chmod($locked, 0000);
        try {
            self::assertTrue(CalendarHandler::createEngineCacheVersionDirectory($this->root . 'engineCache/v9_9-current'));
            self::assertDirectoryExists($this->root . 'engineCache/v9_9-current');
        } finally {
            chmod($locked, 0777);
        }
    }

    public function testChangesWhenTranslationChanges(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'i18n/it/LC_MESSAGES/litcal.mo', 'MO-IT-v2');
        self::assertNotSame($before, $this->version());
    }

    public function testChangesWhenFileAddedThenRestoredWhenRemoved(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'jsondata/sourcedata/extra.json', '{}');
        self::assertNotSame($before, $this->version());

        unlink($this->root . 'jsondata/sourcedata/extra.json');
        self::assertSame($before, $this->version());
    }

    public function testIgnoresUnrelatedExtensions(): void
    {
        $before = $this->version();
        file_put_contents($this->root . 'jsondata/sourcedata/notes.txt', 'ignored');
        file_put_contents($this->root . 'i18n/it/LC_MESSAGES/litcal.po', 'ignored source catalog');
        self::assertSame($before, $this->version());
    }

    public function testStableAcrossRootRelocation(): void
    {
        $other = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'litcal-cacheversion-' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        $this->seed($other);
        try {
            self::assertSame($this->version(), $this->versionFor($other));
        } finally {
            $this->removeTree(rtrim($other, DIRECTORY_SEPARATOR));
        }
    }

    public function testPruneRemovesStaleVersionDirsKeepingCurrentAndNonVersioned(): void
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'litcal-prune-' . bin2hex(random_bytes(6));
        mkdir($base . '/v5_7-aaaaaaaaaaaa/sub', 0777, true);
        mkdir($base . '/v5_7-bbbbbbbbbbbb', 0777, true);
        mkdir($base . '/v5_7-cccccccccccc', 0777, true);
        mkdir($base . '/easter', 0777, true);
        file_put_contents($base . '/v5_7-aaaaaaaaaaaa/sub/calendar.json', '{}');
        file_put_contents($base . '/easter/it.json', '{}');

        $current = $base . '/v5_7-bbbbbbbbbbbb';
        $prune   = new \ReflectionMethod(CalendarHandler::class, 'pruneStaleEngineCacheVersions');
        try {
            $prune->invoke(null, $current);
            self::assertDirectoryExists($current, 'current version dir is kept');
            self::assertDirectoryExists($base . '/easter', 'non-versioned sibling is kept');
            self::assertDirectoryDoesNotExist($base . '/v5_7-aaaaaaaaaaaa', 'stale version dir is pruned recursively');
            self::assertDirectoryDoesNotExist($base . '/v5_7-cccccccccccc', 'stale version dir is pruned');
        } finally {
            $this->removeTree($base);
        }
    }

    private function removeTree(string $dir): void
    {
        if (false === is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $fileInfo) {
            if (false === ( $fileInfo instanceof \SplFileInfo )) {
                continue;
            }
            if ($fileInfo->isDir()) {
                rmdir($fileInfo->getPathname());
            } else {
                unlink($fileInfo->getPathname());
            }
        }
        rmdir($dir);
    }
}
