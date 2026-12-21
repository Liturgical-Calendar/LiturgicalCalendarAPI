<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\EngineCache;

/**
 * Whether this PHP process may be translating with an older catalogue than the one on disk (#1227).
 *
 * A worker loads each gettext catalogue (`i18n/<lang>/LC_MESSAGES/litcal.mo`) the first time it needs it and keeps it
 * for the rest of its life: glibc never reads the file again. The engine cache key hashes the files on disk. So during
 * a deploy, from the OPcache reset until php-fpm has recycled its workers, an old worker runs the new code with its old
 * catalogue and would store the calendar under the new release's key, where every worker then serves it, with any
 * string the old catalogue lacks in English, until the entry expires.
 *
 * Which catalogue a worker loaded cannot be asked of glibc, but when it can have loaded it is known: not before the
 * process started. A process that started after the newest catalogue on disk last changed can only have loaded the
 * current files. One that started earlier may hold an old one, so it serves its response but does not cache it; the
 * workers the reload starts cache as before.
 *
 * The start time comes from Linux's `/proc`. Where it cannot be read, nothing is known and caching goes on as before.
 */
final class WorkerCatalogue
{
    /**
     * `/proc` counts a process's start time in USER_HZ ticks, which the kernel fixes at 100 for user space on every
     * architecture (whatever its internal CONFIG_HZ); PHP offers no `sysconf(_SC_CLK_TCK)` to ask.
     */
    private const CLOCK_TICKS_PER_SECOND = 100;

    /** Field 22 of `/proc/<pid>/stat`, counted from field 3, the first after the command name. */
    private const START_TIME_INDEX = 19;

    /**
     * Whether this process may hold a catalogue older than those under `<root>i18n`. False when it started after the
     * newest of them changed, and when its start time cannot be read (no `/proc`: caching goes on as before). True
     * when the catalogues on disk cannot be read: then nothing proves the worker current, and it does not cache.
     */
    public static function mayBeStaleUnder(string $root): bool
    {
        $start = self::processStartTime();
        if (null === $start) {
            return false;
        }
        $changed = self::newestCatalogueChange($root . 'i18n');
        return null === $changed || self::mayBeStale($start, $changed);
    }

    /**
     * For `/health`: true when this process's catalogues are the ones on disk, false when they may be older, null
     * when either its start time or the catalogues on disk cannot be read.
     */
    public static function current(string $root): ?bool
    {
        $start   = self::processStartTime();
        $changed = self::newestCatalogueChange($root . 'i18n');
        if (null === $start || null === $changed) {
            return null;
        }
        return false === self::mayBeStale($start, $changed);
    }

    /**
     * A file time is a whole second and the change happened somewhere within it, so a process that started in that
     * same second may still have loaded the old file.
     */
    public static function mayBeStale(?float $processStart, ?int $newestCatalogueChange): bool
    {
        if (null === $processStart || null === $newestCatalogueChange) {
            return false;
        }
        return $processStart < $newestCatalogueChange + 1;
    }

    /** When this process started, in seconds since the epoch, or null where `/proc` cannot tell. */
    public static function processStartTime(string $selfStat = '/proc/self/stat', string $stat = '/proc/stat'): ?float
    {
        $line = @file_get_contents($selfStat);
        $boot = @file_get_contents($stat);
        if (false === $line || false === $boot) {
            return null;
        }
        // The command name, in parentheses, may itself hold spaces and parentheses: count from after the last ')'.
        $close = strrpos($line, ')');
        if (false === $close) {
            return null;
        }
        $fields = preg_split('/\s+/', trim(substr($line, $close + 1)));
        if (false === $fields || !isset($fields[self::START_TIME_INDEX]) || !ctype_digit($fields[self::START_TIME_INDEX])) {
            return null;
        }
        if (1 !== preg_match('/^btime\s+(\d+)$/m', $boot, $match)) {
            return null;
        }
        return (int) $match[1] + (int) $fields[self::START_TIME_INDEX] / self::CLOCK_TICKS_PER_SECOND;
    }

    /**
     * The latest moment a compiled catalogue under the folder was written, replaced or removed: the newer of the
     * modification and change times of every `.mo` file and of every folder in the tree, the folder itself included. A
     * deploy that preserves modification times still gives a replaced file a new change time, and removing a file
     * leaves no file to look at, only its folder's times. Other files written beside the catalogues touch their folders
     * too, which can only make a worker skip the cache, never cache stale text.
     *
     * Null when it cannot be told: the folder is missing, or the scan fails (a folder that cannot be opened, an entry
     * removed while the scan ran). The scan must not throw: it runs inside a calendar request and `/health`, where the
     * error middleware would turn a warning into a failed response.
     */
    public static function newestCatalogueChange(string $i18nDir): ?int
    {
        try {
            $mtime = @filemtime($i18nDir);
            $ctime = @filectime($i18nDir);
            if (false === $mtime || false === $ctime || !is_dir($i18nDir)) {
                return null;
            }
            $newest = max($mtime, $ctime);
            $tree   = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($i18nDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($tree as $entry) {
                if (!$entry instanceof \SplFileInfo || ( !$entry->isDir() && 'mo' !== $entry->getExtension() )) {
                    continue;
                }
                $mtime = @$entry->getMTime();
                $ctime = @$entry->getCTime();
                if (false === $mtime || false === $ctime) {
                    return null;
                }
                $newest = max($newest, $mtime, $ctime);
            }
            return $newest;
        } catch (\RuntimeException) {
            // UnexpectedValueException (a folder that cannot be opened) and SplFileInfo's RuntimeException (an entry
            // that vanished) are both RuntimeExceptions.
            return null;
        }
    }
}
