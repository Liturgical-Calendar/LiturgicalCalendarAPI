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
     * Whether this process may hold a catalogue older than those under `<root>i18n`: false when it started after the
     * newest of them changed, or when either moment is unknown.
     */
    public static function mayBeStaleUnder(string $root): bool
    {
        return self::mayBeStale(self::processStartTime(), self::newestCatalogueChange($root . 'i18n'));
    }

    /**
     * For `/health`: true when this process's catalogues are the ones on disk, false when they may be older, null
     * when its start time cannot be read.
     */
    public static function current(string $root): ?bool
    {
        $start = self::processStartTime();
        if (null === $start) {
            return null;
        }
        return false === self::mayBeStale($start, self::newestCatalogueChange($root . 'i18n'));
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
     * The latest moment any compiled catalogue under the folder was written or replaced: the newer of each file's
     * modification and change times, since a deploy that preserves modification times still gives a replaced file a
     * new change time. Null when there is none.
     */
    public static function newestCatalogueChange(string $i18nDir): ?int
    {
        if (!is_dir($i18nDir)) {
            return null;
        }
        $newest = null;
        $files  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($i18nDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || 'mo' !== $file->getExtension()) {
                continue;
            }
            $changed = max((int) $file->getMTime(), (int) $file->getCTime());
            $newest  = null === $newest ? $changed : max($newest, $changed);
        }
        return $newest;
    }
}
