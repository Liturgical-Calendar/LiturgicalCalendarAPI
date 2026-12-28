<?php

namespace LiturgicalCalendar\Api\Services\SourceData;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\RomanMissal;

/**
 * Finds Roman rite diocesan rows that repeat, under a key of their own, a celebration that the General Roman Calendar,
 * a decree of the Dicastery or the diocese's nation already has on the same day.
 *
 * The same celebration is not a conflict: a diocese whose patron is St Lawrence names the existing `StLawrenceDeacon`
 * with a `makePatron` row. A `createNew` row for the same saint on the same day makes a second celebration instead.
 *
 * For every `createNew` row of a Roman diocesan calendar, the celebrations of its day (or, for a row dated by a
 * `strtotime` string, of every day it can fall on) are gathered from the sanctorale missals of the General Roman
 * Calendar, the nation's own missal, the decrees, the nation's wider regions and the nation itself (a `makePatron` row
 * of the nation is dated by the celebration it names). Only celebrations whose years overlap the row's are compared.
 *
 *  - A failure: the row's key is the key of one of them (a diocese prefix, a lowercase suffix such as `_rotter` and a
 *    `_N` suffix ignored on both sides), or its name in a locale of the diocese is the name of one of them in that
 *    language after {@see self::normaliseName()}.
 *  - A warning: the normalised names are merely similar (one contains the other, or they are at least 70% alike).
 *  - Skipped: a row dated relative to another celebration (a `strtotime` object), whose date is not known here.
 *
 * Run by `scripts/lint-diocesan-duplicates.php` (`composer lint:diocesan-duplicates`) against `Router::$apiFilePath`.
 *
 * @phpstan-type Candidate array{key:string,source:string,since:?int,until:?int,name:\Closure(string):?string}
 * @phpstan-type Report array{failures:list<string>,warnings:list<string>,skipped:list<string>,checked:int}
 */
final class DiocesanDuplicateCheck
{
    /** The sanctorale folders of the General Roman Calendar, each with its edition: it counts from the year it is in force (#1325). */
    private const GENERAL_MISSALS = [
        'propriumdesanctis_1970' => RomanMissal::EDITIO_TYPICA_1970,
        'propriumdesanctis_2002' => RomanMissal::EDITIO_TYPICA_TERTIA_2002,
        'propriumdesanctis_2008' => RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008
    ];

    /**
     * The celebrations of the General Roman Calendar that the engine itself moves, not a source file: the new
     * "month-day", from the year the edition that moves it is in force (CalendarHandler moves St Jane Frances de Chantal
     * from 12 December to 12 August with the 2002 edition, from 2000).
     */
    private const GENERAL_DATE_CHANGES = ['StJaneFrancesDeChantal' => ['8-12', RomanMissal::EDITIO_TYPICA_TERTIA_2002]];

    /** The years a mobile row is dated in, when its own years do not bound them. */
    private const FIRST_YEAR = 1970;
    private const LAST_YEAR  = 2099;
    private const MAX_YEAR   = 9999;

    /** The last year an open-ended mobile row is dated in: LAST_YEAR, or the last year any diocesan row names. */
    private int $horizon = self::LAST_YEAR;

    /** @var array<string,array<mixed>> */
    private array $files = [];

    /**
     * @return Report
     */
    public function run(): array
    {
        $report = ['failures' => [], 'warnings' => [], 'skipped' => [], 'checked' => 0];

        $files = glob(JsonData::DIOCESAN_CALENDARS_FOLDER->path() . '/*/*/*.json') ?: [];
        sort($files);
        $this->horizon = $this->horizonOf($files);

        $general = $this->generalCandidates();
        $dated   = [];
        foreach ($general as $day => $candidates) {
            foreach ($candidates as $candidate) {
                $dated[$candidate['key']] ??= $day;
            }
        }

        foreach ($files as $dioceseFile) {
            $this->checkDiocese($dioceseFile, $general, $dated, $report);
        }

        $report['failures'] = array_values(array_unique($report['failures']));
        $report['warnings'] = array_values(array_unique($report['warnings']));
        return $report;
    }

    /**
     * An open-ended mobile row, diocesan or not, is dated through the last year any diocesan row names, so that the two
     * sides of a comparison are always dated over the same years.
     *
     * @param list<string> $files
     */
    private function horizonOf(array $files): int
    {
        $horizon = self::LAST_YEAR;
        foreach ($files as $dioceseFile) {
            foreach (self::arr($this->read($dioceseFile)['litcal'] ?? null) as $row) {
                $meta = self::arr(self::arr($row)['metadata'] ?? null);
                foreach (['since_year' => 0, 'until_year' => 1] as $field => $exclusive) {
                    $year    = self::year($meta[$field] ?? null);
                    $horizon = null === $year ? $horizon : min(max($horizon, $year - $exclusive), self::MAX_YEAR);
                }
            }
        }
        return $horizon;
    }

    /**
     * Compares every `createNew` row of one diocesan calendar with the celebrations of its days.
     *
     * @param array<string,list<Candidate>> $general
     * @param array<string,string> $dated
     * @param Report $report
     */
    private function checkDiocese(string $dioceseFile, array $general, array $dated, array &$report): void
    {
        $diocese  = $this->read($dioceseFile);
        $metadata = self::arr($diocese['metadata'] ?? null);
        $nation   = self::str($metadata['nation'] ?? null);
        if (null === $nation) {
            return;
        }
        $id            = self::str($metadata['diocese_id'] ?? null) ?? basename(dirname($dioceseFile));
        $byDay         = $this->candidatesByDay($nation, $general, $dated);
        $diocesanNames = $this->diocesanNames($nation, $id, $metadata);

        foreach ($this->rows($diocese) as [$event, $meta]) {
            $key = self::str($event['event_key'] ?? null);
            if (null === $key || 'createNew' !== ( self::str($meta['action'] ?? null) ?? 'createNew' )) {
                continue;
            }
            // until_year is exclusive, as in every layer; the years compared are inclusive, as the candidates' are
            $days = $this->daysOf($event, self::year($meta['since_year'] ?? null), self::lastYear($meta['until_year'] ?? null));
            if (null === $days) {
                $report['skipped'][] = "{$id}: createNew row `{$key}` is dated relative to another celebration, and was not compared.";
                continue;
            }
            ++$report['checked'];

            foreach ($this->strongestFindings("{$id}: createNew row `{$key}`", $key, $days, $byDay, $diocesanNames) as [$kind, $message]) {
                $report['failure' === $kind ? 'failures' : 'warnings'][] = $message;
            }
        }
    }

    /**
     * The diocese's translations, by locale.
     *
     * @param array<mixed> $metadata
     * @return array<string,array<mixed>>
     */
    private function diocesanNames(string $nation, string $id, array $metadata): array
    {
        $names = [];
        foreach (array_filter(self::arr($metadata['locales'] ?? null), 'is_string') as $locale) {
            $names[$locale] = $this->read(strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => $nation, '{diocese}' => $id, '{locale}' => $locale]));
        }
        return $names;
    }

    /**
     * The celebrations of the General Roman Calendar and of the decrees, with those of the nation and its wider regions
     * added and the nation's moves applied.
     *
     * @param array<string,list<Candidate>> $general
     * @param array<string,string> $dated
     * @return array<string,list<Candidate>>
     */
    private function candidatesByDay(string $nation, array $general, array $dated): array
    {
        $byDay = $general;
        $moves = [];
        foreach ($this->nationalCandidates($nation, $dated, $moves) as $day => $candidates) {
            foreach ($candidates as $candidate) {
                $byDay[$day][] = $candidate;
            }
        }
        foreach ($moves as [$movedKey, $newDay, $movedSince, $movedUntil]) {
            self::move($byDay, $movedKey, $newDay, $movedSince, $movedUntil);
        }
        return $byDay;
    }

    /**
     * A mobile row can meet one celebration on several days, and one celebration can have several dated names
     * (`name_key`): each celebration is reported once, with its strongest finding (a failure over a warning).
     *
     * @param list<array{0:string,1:?int,2:?int}> $days
     * @param array<string,list<Candidate>> $byDay
     * @param array<string,array<mixed>> $diocesanNames
     * @return array<string,array{0:'failure'|'warning',1:string}>
     */
    private function strongestFindings(string $where, string $key, array $days, array $byDay, array $diocesanNames): array
    {
        $strongest = [];
        foreach ($days as [$day, $daySince, $dayUntil]) {
            foreach ($byDay[$day] ?? [] as $candidate) {
                $identity = $candidate['source'] . '|' . $candidate['key'];
                if ('failure' === ( $strongest[$identity][0] ?? null ) || false === self::overlap($daySince, $dayUntil, $candidate['since'], $candidate['until'])) {
                    continue;
                }
                $finding = $this->compare($key, $diocesanNames, $candidate);
                if (null === $finding || ( isset($strongest[$identity]) && 'failure' !== $finding[0] )) {
                    continue;
                }
                $subject              = "{$where} ({$day}) {$finding[1]} `{$candidate['key']}` of the {$candidate['source']}";
                $advice               = 'failure' === $finding[0] ? '' : 'if it is the same celebration, ';
                $strongest[$identity] = [$finding[0], "{$subject}: {$advice}make it a `makePatron` row of `{$candidate['key']}`."];
            }
        }
        return $strongest;
    }

    /**
     * @param array<string,array<mixed>> $diocesanNames
     * @param Candidate $candidate
     * @return array{0:'failure'|'warning',1:string}|null
     */
    private function compare(string $key, array $diocesanNames, array $candidate): ?array
    {
        if (self::normaliseKey($key) === self::normaliseKey($candidate['key'])) {
            return ['failure', 'has the key of'];
        }
        // A resemblance is only a warning: an exact match in a later locale must still be found and fail
        $warning = null;
        foreach ($diocesanNames as $locale => $names) {
            $ownName   = self::str($names[$key] ?? null);
            $otherName = ( $candidate['name'] )($locale);
            $finding   = null === $ownName || null === $otherName ? null : self::compareNames($ownName, $otherName, $locale);
            if (null !== $finding && 'failure' === $finding[0]) {
                return $finding;
            }
            $warning ??= $finding;
        }
        return $warning;
    }

    /**
     * @return array{0:'failure'|'warning',1:string}|null
     */
    private static function compareNames(string $ownName, string $otherName, string $locale): ?array
    {
        $own   = self::normaliseName($ownName);
        $other = self::normaliseName($otherName);
        if ('' === $own || '' === $other) {
            return null;
        }
        if ($own === $other) {
            return ['failure', "is named '{$ownName}' ({$locale}), as is '{$otherName}'"];
        }
        similar_text($own, $other, $percent);
        return str_contains($own, $other) || str_contains($other, $own) || $percent >= 70.0
            ? ['warning', "'{$ownName}' ({$locale}) resembles '{$otherName}'"]
            : null;
    }

    /**
     * The celebrations of the General Roman Calendar and of the decrees, by "month-day".
     *
     * @return array<string,list<Candidate>>
     */
    private function generalCandidates(): array
    {
        $byDay = [];
        $seen  = [];
        foreach (self::GENERAL_MISSALS as $folder => $missal) {
            foreach ($this->rows($this->read(strtr(JsonData::MISSAL_FILE->path(), ['{missal_folder}' => $folder]))) as [$event]) {
                $key = self::str($event['event_key'] ?? null);
                $day = self::monthDay($event);
                if (null === $key || null === $day || isset($seen[$key])) {
                    continue;
                }
                $seen[$key]    = true;
                $byDay[$day][] = ['key' => $key, 'source' => "General Roman Calendar ({$folder})", 'since' => self::inForceYears($missal, $day)[0], 'until' => null, 'name' => $this->generalName($key)];
            }
        }

        $this->addDecrees($byDay);

        foreach (self::GENERAL_DATE_CHANGES as $key => [$newDay, $missal]) {
            self::move($byDay, $key, $newDay, self::inForceYears($missal, $newDay)[0]);
        }

        return $byDay;
    }

    /**
     * Adds the celebrations the decrees create.
     *
     * @param array<string,list<Candidate>> $byDay
     */
    private function addDecrees(array &$byDay): void
    {
        foreach ($this->rows($this->read(JsonData::DECREES_FILE->path())) as [$event, $meta]) {
            $key = self::str($event['event_key'] ?? null);
            $day = self::monthDay($event);
            if (null === $key || null === $day || 'createNew' !== self::str($meta['action'] ?? null)) {
                continue;
            }
            $byDay[$day][] = [
                'key'    => $key,
                'source' => 'decrees',
                'since'  => self::year($meta['since_year'] ?? null),
                'until'  => self::lastYear($meta['until_year'] ?? null),
                'name'   => fn (string $locale): ?string => self::str(
                    $this->read(strtr(JsonData::DECREES_I18N_FILE->path(), ['{locale}' => explode('_', $locale)[0]]))[$key] ?? null
                )
            ];
        }
    }

    /**
     * The name of a celebration of the General Roman Calendar in a language, from the latest edition that has one.
     *
     * @return \Closure(string):?string
     */
    private function generalName(string $key): \Closure
    {
        $missalsFolder = JsonData::MISSALS_FOLDER->path();
        return function (string $locale) use ($key, $missalsFolder): ?string {
            foreach (array_reverse(array_keys(self::GENERAL_MISSALS)) as $edition) {
                $name = self::str($this->read("{$missalsFolder}/{$edition}/i18n/" . explode('_', $locale)[0] . '.json')[$key] ?? null);
                if (null !== $name) {
                    return $name;
                }
            }
            return null;
        };
    }

    /**
     * Moves a celebration to another "month-day" for the years of the move (`$toYear`, inclusive, when it ends): its
     * candidates keep the old day for the years before and after it, and are added on the new day for the years of it.
     *
     * @param array<string,list<Candidate>> $byDay
     */
    private static function move(array &$byDay, string $key, string $newDay, ?int $fromYear, ?int $toYear = null): void
    {
        $moved = [];
        foreach ($byDay as $day => $candidates) {
            if ($day === $newDay) {
                continue;
            }
            $kept = [];
            foreach ($candidates as $candidate) {
                if ($candidate['key'] !== $key || false === self::overlap($candidate['since'], $candidate['until'], $fromYear, $toYear)) {
                    $kept[] = $candidate;
                    continue;
                }
                [$moved[], $stays] = self::splitByMove($candidate, $fromYear, $toYear);
                array_push($kept, ...$stays);
            }
            $byDay[$day] = $kept;
        }
        foreach ($moved as $candidate) {
            $byDay[$newDay][] = $candidate;
        }
    }

    /**
     * The years of a move fall on the new day; the years before and after it stay on the old one.
     *
     * @param Candidate $candidate
     * @return array{0:Candidate,1:list<Candidate>} The candidate on the new day, and what stays on the old one.
     */
    private static function splitByMove(array $candidate, ?int $fromYear, ?int $toYear): array
    {
        $moved = [
            'since' => null === $fromYear ? $candidate['since'] : max($fromYear, $candidate['since'] ?? $fromYear),
            'until' => null === $toYear ? $candidate['until'] : min($toYear, $candidate['until'] ?? $toYear),
        ] + $candidate;
        $stays = [];
        if (null !== $fromYear && ( null === $candidate['since'] || $candidate['since'] < $fromYear )) {
            $stays[] = ['until' => $fromYear - 1] + $candidate;
        }
        if (null !== $toYear && ( null === $candidate['until'] || $candidate['until'] > $toYear )) {
            $stays[] = ['since' => $toYear + 1] + $candidate;
        }
        return [$moved, $stays];
    }

    /**
     * The celebrations of a nation's missal, wider regions and own calendar, by "month-day".
     *
     * @param array<string,string> $dated The "month-day" of each general celebration, by key.
     * @param list<array{0:string,1:string,2:?int,3:?int}> $moves Filled with the layers' `moveEvent` rows: key, new "month-day", first and last year (inclusive).
     * @return array<string,list<Candidate>>
     */
    private function nationalCandidates(string $nation, array $dated, array &$moves): array
    {
        $byDay    = [];
        $national = $this->read(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => $nation]));
        $metadata = self::arr($national['metadata'] ?? null);

        foreach (self::arr($metadata['missals'] ?? null) as $missal) {
            $this->addMissalLayer($byDay, self::str($missal), $dated, $moves);
        }

        foreach (self::arr($metadata['wider_regions'] ?? null) as $region) {
            $region = self::str($region);
            if (null === $region) {
                continue;
            }
            $this->addLayer(
                $byDay,
                $this->read(strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => $region])),
                "wider region {$region}",
                fn (string $locale): array => $this->read(strtr(JsonData::WIDER_REGION_I18N_FILE->path(), ['{wider_region}' => $region, '{locale}' => $locale])),
                $dated,
                null,
                $moves
            );
        }

        $this->addLayer(
            $byDay,
            $national,
            "national calendar {$nation}",
            fn (string $locale): array => $this->read(strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => $nation, '{locale}' => $locale])),
            $dated,
            null,
            $moves
        );

        return $byDay;
    }

    /**
     * Adds the rows of a nation's missal, when the missal has a sanctorale of its own.
     *
     * @param array<string,list<Candidate>> $byDay
     * @param array<string,string> $dated
     * @param list<array{0:string,1:string,2:?int,3:?int}> $moves
     */
    private function addMissalLayer(array &$byDay, ?string $missal, array $dated, array &$moves): void
    {
        $missalsFolder = JsonData::MISSALS_FOLDER->path();
        $folder        = "propriumdesanctis_{$missal}";
        if (null === $missal || false === is_dir("{$missalsFolder}/{$folder}")) {
            return;
        }
        $this->addLayer(
            $byDay,
            $this->read(strtr(JsonData::MISSAL_FILE->path(), ['{missal_folder}' => $folder])),
            $folder,
            fn (string $locale): array => $this->read("{$missalsFolder}/{$folder}/i18n/{$locale}.json"),
            $dated,
            $missal,
            $moves
        );
    }

    /**
     * Adds the dated rows of a layer: its `createNew` rows (every row of a missal), and its `makePatron` rows on the day
     * of the celebration they name, and records its `moveEvent` rows in `$moves`. A layer's `until_year` is exclusive.
     *
     * @param array<string,list<Candidate>> $byDay
     * @param array<mixed> $source
     * @param \Closure(string):array<mixed> $i18n
     * @param array<string,string> $dated
     * @param list<array{0:string,1:string,2:?int,3:?int}> $moves
     */
    private function addLayer(array &$byDay, array $source, string $label, \Closure $i18n, array $dated, ?string $missal, array &$moves): void
    {
        foreach ($this->rows($source) as [$event, $meta]) {
            $key    = self::str($event['event_key'] ?? null);
            $action = null === $missal ? ( self::str($meta['action'] ?? null) ?? 'createNew' ) : 'createNew';
            if (null === $key) {
                continue;
            }
            if ('moveEvent' === $action) {
                $newDay = self::monthDay($event);
                if (null !== $newDay) {
                    $moves[] = [$key, $newDay, self::year($meta['since_year'] ?? null), self::lastYear($meta['until_year'] ?? null)];
                }
                continue;
            }
            $nameKey = self::str($event['name_key'] ?? null) ?? $key;
            foreach ($this->layerDays($key, $action, $event, $meta, $dated, $missal) as [$date, $from, $to]) {
                $byDay[$date][] = [
                    'key'    => $key,
                    'source' => $label,
                    'since'  => $from,
                    'until'  => $to,
                    'name'   => static fn (string $locale): ?string => self::str($i18n($locale)[$nameKey] ?? null)
                ];
            }
        }
    }

    /**
     * The days a row of a layer falls on, each with its years. A makePatron row falls on the day of the celebration it
     * names; any other row on its own day, a row dated by strtotime on each of its days in the year it falls there, as a
     * diocesan row is. Rows of other actions fall on no day.
     *
     * @param array<mixed> $event
     * @param array<mixed> $meta
     * @param array<string,string> $dated
     * @return list<array{0:string,1:?int,2:?int}>
     */
    private function layerDays(string $key, string $action, array $event, array $meta, array $dated, ?string $missal): array
    {
        $since = self::year($meta['since_year'] ?? null);
        $until = self::lastYear($meta['until_year'] ?? null);
        if (null !== $missal) {
            // A missal's row applies in the years its edition is in force on the row's day (#1325), and from its own
            // since_year where it has one (a celebration a decree added later, e.g. St Andrew Dung-Lac in IT_1983)
            [$first, $last] = self::inForceYears($missal, self::monthDay($event));
            $since          = max($first, self::year($event['since_year'] ?? null) ?? $first);
            $until          = null === $last ? $until : min($last, $until ?? $last);
            // and until its own until_year where it has one (Our Lady of Guadalupe in US_1985, until 1999) (#1331)
            $rowLast = self::lastYear($event['until_year'] ?? null);
            $until   = null === $rowLast ? $until : min($rowLast, $until ?? $rowLast);
        }
        return match (true) {
            'makePatron' === $action && null === self::year($event['month'] ?? null) => isset($dated[$key]) ? [[$dated[$key], $since, $until]] : [],
            'makePatron' === $action, 'createNew' === $action                     => $this->daysOf($event, $since, $until) ?? [],
            default                                                                  => [],
        };
    }

    /**
     * The "month-day" keys a diocesan row can fall on, each with the years it falls there: a fixed row, its own years;
     * a row dated by strtotime, the one year of each day it has. Null when it is dated relative to another celebration.
     *
     * @param array<mixed> $event
     * @return list<array{0:string,1:?int,2:?int}>|null
     */
    private function daysOf(array $event, ?int $since, ?int $until): ?array
    {
        $day = self::monthDay($event);
        if (null !== $day) {
            return [[$day, $since, $until]];
        }
        $strtotime = $event['strtotime'] ?? null;
        if (false === is_string($strtotime)) {
            return null;
        }

        $days = [];
        // An open-ended row is followed to the horizon (or its first year); explicit years are kept as the API supports them
        $from = max($since ?? self::FIRST_YEAR, self::FIRST_YEAR);
        $to   = min($until ?? max($this->horizon, $from), self::MAX_YEAR);
        for ($year = $from; $year <= $to; $year++) {
            $date = self::dateIn($strtotime, $year);
            if (null === $date) {
                return null;
            }
            $days[] = [$date->format('n-j'), $year, $year];
        }
        return $days;
    }

    /**
     * The date of a strtotime string in a year, as CalendarHandler::handleMobileEventRelativeToCalendarDate() dates it.
     */
    private static function dateIn(string $strtotime, int $year): ?\DateTimeImmutable
    {
        try {
            if (preg_match('/^(.+?)\s+(before|after)\s+(.+)$/', $strtotime, $parts)) {
                $date = new \DateTimeImmutable($parts[3] . ' ' . $year, new \DateTimeZone('UTC'));
                return $date->modify(( 'before' === $parts[2] ? 'previous ' : 'next ' ) . $parts[1]);
            }
            return new \DateTimeImmutable($strtotime . ' ' . $year, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * The rows of a source file, each as its event and its metadata: a missal is a bare list of events, a calendar or
     * the decrees a list of rows with `liturgical_event` and `metadata`.
     *
     * @param array<mixed> $data
     * @return list<array{0:array<mixed>,1:array<mixed>}>
     */
    private function rows(array $data): array
    {
        $rows = array_is_list($data) ? $data : self::arr($data['litcal'] ?? null);
        $out  = [];
        foreach ($rows as $row) {
            $row = self::arr($row);
            if (array_key_exists('liturgical_event', $row)) {
                $out[] = [self::arr($row['liturgical_event']), self::arr($row['metadata'] ?? null)];
            } else {
                $out[] = [$row, []];
            }
        }
        return $out;
    }

    /**
     * @return array<mixed>
     */
    private function read(string $file): array
    {
        if (false === array_key_exists($file, $this->files)) {
            $data               = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $this->files[$file] = is_array($data) ? $data : [];
        }
        return $this->files[$file];
    }

    /**
     * The "month-day" key of an event dated by month and day; null for any other.
     *
     * @param array<mixed> $event
     */
    private static function monthDay(array $event): ?string
    {
        $month = self::year($event['month'] ?? null);
        $day   = self::year($event['day'] ?? null);
        return null === $month || null === $day ? null : "{$month}-{$day}";
    }

    /**
     * The first and last years (inclusive; null when open) that a celebration of an edition applies in (#1325): the
     * years the edition is in force on its "month-day". The first is the next year when the day falls before the
     * in-force day; the last is the year before the end when the day falls on or after the end day. Without a
     * "month-day" (a row dated by strtotime), the years of the in-force days themselves.
     *
     * @return array{0:int,1:?int}
     */
    private static function inForceYears(string $missal, ?string $monthDay): array
    {
        $from  = RomanMissal::getInUseFrom($missal);
        $until = RomanMissal::getInUseUntil($missal);
        $first = (int) $from->format('Y');
        $last  = null === $until ? null : (int) $until->format('Y');
        if (null === $monthDay) {
            return [$first, null === $until || '01-01' !== $until->format('m-d') ? $last : $last - 1];
        }
        [$m, $d] = array_map('intval', explode('-', $monthDay));
        $on      = static fn (int $year): \DateTimeImmutable => new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $m, $d), new \DateTimeZone('UTC'));
        if ($on($first) < $from) {
            ++$first;
        }
        if (null !== $until && null !== $last && $on($last) >= $until) {
            --$last;
        }
        return [$first, $last];
    }

    /**
     * The last year, inclusive, of an exclusive `until_year`.
     */
    private static function lastYear(mixed $untilYear): ?int
    {
        $until = self::year($untilYear);
        return null === $until ? null : $until - 1;
    }

    /**
     * Whether two ranges of years, each bounded or not, share a year. Both ends are inclusive.
     */
    private static function overlap(?int $sinceA, ?int $untilA, ?int $sinceB, ?int $untilB): bool
    {
        return max($sinceA ?? PHP_INT_MIN, $sinceB ?? PHP_INT_MIN) <= min($untilA ?? PHP_INT_MAX, $untilB ?? PHP_INT_MAX);
    }

    /**
     * A key without a diocese prefix (`romamo_it_`), a lowercase suffix (`_rotter`, `_vigil`) or a number suffix (`_2`).
     */
    public static function normaliseKey(string $key): string
    {
        $key = preg_replace('/^[a-z]{6}_[a-z]{2}_/', '', $key) ?? $key;
        return preg_replace('/(?:_[a-z]+|_\d+)+$/', '', $key) ?? $key;
    }

    /**
     * The name of a person or mystery without its titles (what follows the first comma, and any parenthesis), a leading
     * honorific ("St", "San", "H.", ...), case, accents or punctuation.
     */
    public static function normaliseName(string $name): string
    {
        $name       = preg_replace('/\([^)]*\)/u', '', $name) ?? $name;
        $name       = explode(',', $name)[0];
        $decomposed = \Normalizer::normalize($name, \Normalizer::FORM_D);
        $name       = is_string($decomposed) ? $decomposed : $name;
        $name       = preg_replace('/\p{Mn}+/u', '', $name) ?? $name;
        $name       = mb_strtolower($name);
        $name       = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? $name;
        $name       = preg_replace('/^(?:(?:h|hh|z|zz|st|sts|s|ss|saint|saints|sainte|san|santo|santa|sant|santi|sante|beato|beata|beati|bl|blessed|heilige|o)\s+)+/u', '', trim($name)) ?? $name;
        return trim($name);
    }

    /**
     * @return array<mixed>
     */
    private static function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function str(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function year(mixed $value): ?int
    {
        return is_int($value) && 0 !== $value ? $value : null;
    }
}
