<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\EngineCache;

use LiturgicalCalendar\Api\Services\EngineCache\WorkerCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A worker loads each gettext catalogue once and keeps it for its whole life, so a worker that started before the
 * catalogues on disk last changed may render a calendar with the old ones. Such a worker must not write the engine
 * cache: the entry would be served by every worker under the new release's key (#1227).
 */
#[CoversClass(WorkerCatalogue::class)]
final class WorkerCatalogueTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/worker-catalogue-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/i18n/it/LC_MESSAGES', 0777, true);
        mkdir($this->dir . '/i18n/la/LC_MESSAGES', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (['i18n/it/LC_MESSAGES/litcal.mo', 'i18n/la/LC_MESSAGES/litcal.mo', 'i18n/it/LC_MESSAGES/litcal.po', 'self-stat', 'stat'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        foreach (['i18n/it/LC_MESSAGES', 'i18n/la/LC_MESSAGES', 'i18n/it', 'i18n/la', 'i18n', ''] as $folder) {
            @rmdir($this->dir . '/' . $folder);
        }
    }

    public function testProcessStartIsBootTimePlusTheStartTicks(): void
    {
        // The command name may hold spaces and parentheses: fields are counted from after its last ')'.
        $fields     = array_fill(0, 19, '0');
        $fields[0]  = 'S';
        $fields[19] = '12345'; // field 22: start time in clock ticks after boot
        file_put_contents($this->dir . '/self-stat', '4242 (php-fpm: pool (www) x) ' . implode(' ', $fields) . " 0 0\n");
        file_put_contents($this->dir . '/stat', "cpu  1 2 3\nbtime 1700000000\nprocesses 9\n");

        self::assertSame(1700000123.45, WorkerCatalogue::processStartTime($this->dir . '/self-stat', $this->dir . '/stat'));
    }

    public function testProcessStartIsUnknownWithoutProc(): void
    {
        self::assertNull(WorkerCatalogue::processStartTime($this->dir . '/missing', $this->dir . '/missing'));
        file_put_contents($this->dir . '/self-stat', "garbage\n");
        file_put_contents($this->dir . '/stat', "btime 1700000000\n");
        self::assertNull(WorkerCatalogue::processStartTime($this->dir . '/self-stat', $this->dir . '/stat'));
    }

    public function testThisProcessStartedInThePast(): void
    {
        $start = WorkerCatalogue::processStartTime();
        if (null === $start) {
            self::markTestSkipped('This process cannot read its start time from /proc.');
        }
        self::assertLessThanOrEqual(microtime(true) + 1, $start);
        self::assertGreaterThan(microtime(true) - 86400 * 365, $start);
    }

    public function testNewestCatalogueChangeIsUnknownWithoutTheFolder(): void
    {
        self::assertNull(WorkerCatalogue::newestCatalogueChange($this->dir . '/no-such-folder'));
    }

    public function testNewestCatalogueChangeCountsCataloguesAndTheirFolders(): void
    {

        $it = $this->dir . '/i18n/it/LC_MESSAGES/litcal.mo';
        $la = $this->dir . '/i18n/la/LC_MESSAGES/litcal.mo';
        $po = $this->dir . '/i18n/it/LC_MESSAGES/litcal.po';
        file_put_contents($it, 'it');
        file_put_contents($la, 'la');
        file_put_contents($po, 'po');
        touch($it, 1000);
        touch($la, 2000);
        touch($po, 3000);

        // A catalogue rewritten in place a second later changes no folder: only the file itself records it.
        sleep(1);
        file_put_contents($it, 'it, edited');

        // A catalogue replaced by a deploy that preserves modification times: only its change time moves on.
        sleep(1);
        file_put_contents($la, 'la, edited');
        touch($la, 2000);

        // A .po rewritten in place a second later changes neither a catalogue nor a folder: it must not count.
        sleep(1);
        file_put_contents($po, 'po, edited');
        clearstatcache();

        // The newer of a file's mtime and ctime counts, and the ctime of a file just written is now.
        $newest = WorkerCatalogue::newestCatalogueChange($this->dir . '/i18n');
        self::assertNotNull($newest);
        self::assertGreaterThanOrEqual(max(filemtime($la), filectime($la), filemtime($it), filectime($it)), $newest);
        self::assertGreaterThanOrEqual(filectime($la), $newest);
        self::assertLessThan(filectime($po), $newest);
    }

    /**
     * A catalogue whose modification time is later than every change time (rsync copying a file the build stamped
     * ahead of this clock) must count by its modification time.
     */
    public function testACatalogueModificationTimeCounts(): void
    {
        $it = $this->dir . '/i18n/it/LC_MESSAGES/litcal.mo';
        file_put_contents($it, 'it');
        touch($it, time() + 3600);
        clearstatcache();

        self::assertSame(filemtime($it), WorkerCatalogue::newestCatalogueChange($this->dir . '/i18n'));
    }

    /**
     * A deploy whose only catalogue change removes one leaves the surviving files as old as before; the folder the
     * file was removed from records the change, and must count.
     */
    public function testADeletedCatalogueCountsAsAChange(): void
    {
        $it = $this->dir . '/i18n/it/LC_MESSAGES/litcal.mo';
        $la = $this->dir . '/i18n/la/LC_MESSAGES/litcal.mo';
        file_put_contents($it, 'it');
        file_put_contents($la, 'la');
        clearstatcache();
        $before = WorkerCatalogue::newestCatalogueChange($this->dir . '/i18n');
        self::assertNotNull($before);

        sleep(1); // file times are whole seconds
        unlink($la);
        clearstatcache();

        self::assertGreaterThan($before, WorkerCatalogue::newestCatalogueChange($this->dir . '/i18n'));
    }

    /**
     * A folder the scan cannot open must not fail the request that asked: the change time is unknown, so the worker
     * does not cache and /health cannot tell, instead of an exception reaching the error middleware.
     */
    public function testAScanThatFailsIsUnknownNotAnError(): void
    {
        if (null === WorkerCatalogue::processStartTime()) {
            self::markTestSkipped('This process cannot read its start time from /proc.');
        }
        file_put_contents($this->dir . '/i18n/it/LC_MESSAGES/litcal.mo', 'it');
        touch($this->dir . '/i18n/it/LC_MESSAGES/litcal.mo', 1000);
        chmod($this->dir . '/i18n/la', 0);
        clearstatcache();
        try {
            if (is_readable($this->dir . '/i18n/la')) {
                // root reads a folder at mode 0, so there is no failure to provoke.
                self::markTestSkipped('This user reads folders whatever their permissions.');
            }
            self::assertNull(WorkerCatalogue::newestCatalogueChange($this->dir . '/i18n'));
            self::assertTrue(WorkerCatalogue::mayBeStaleUnder($this->dir . '/'));
            self::assertNull(WorkerCatalogue::current($this->dir . '/'));
        } finally {
            chmod($this->dir . '/i18n/la', 0777);
        }
    }

    public function testAWorkerThatStartedBeforeTheCataloguesChangedMayBeStale(): void
    {
        self::assertTrue(WorkerCatalogue::mayBeStale(999.5, 1000));
        // The change happened at some moment within its second: starting in that same second is not proof enough.
        self::assertTrue(WorkerCatalogue::mayBeStale(1000.9, 1000));
        self::assertFalse(WorkerCatalogue::mayBeStale(1001.0, 1000));
        // Unknown either way: keep caching, as before this check existed.
        self::assertFalse(WorkerCatalogue::mayBeStale(null, 1000));
        self::assertFalse(WorkerCatalogue::mayBeStale(1000.0, null));
    }

    public function testCurrentComparesThisProcessWithTheCataloguesOfTheRoot(): void
    {
        if (null === WorkerCatalogue::processStartTime()) {
            self::markTestSkipped('This process cannot read its start time from /proc.');
        }
        $mo = $this->dir . '/i18n/it/LC_MESSAGES/litcal.mo';
        file_put_contents($mo, 'it');

        // Catalogues written now, after this process started: it may hold the old ones.
        self::assertFalse(WorkerCatalogue::current($this->dir . '/'));
        self::assertTrue(WorkerCatalogue::mayBeStaleUnder($this->dir . '/'));

        // No i18n folder at all: the catalogues on disk cannot be known, so nothing is cached and /health cannot tell.
        unlink($mo);
        foreach (['i18n/it/LC_MESSAGES', 'i18n/la/LC_MESSAGES', 'i18n/it', 'i18n/la', 'i18n'] as $folder) {
            rmdir($this->dir . '/' . $folder);
        }
        self::assertNull(WorkerCatalogue::current($this->dir . '/'));
        self::assertTrue(WorkerCatalogue::mayBeStaleUnder($this->dir . '/'));
    }
}
