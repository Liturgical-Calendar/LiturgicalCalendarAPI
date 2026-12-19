<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Models\CatholicDiocesesLatinRite\CatholicDiocesesMap;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanGroupData;
use LiturgicalCalendar\Api\Models\RegionalData\WiderRegionLabels;
use LiturgicalCalendar\Api\Utilities;

/**
 * Reads the diocesan group source files (`diocesan_groups/{group_id}.json`) and checks them against their members.
 *
 * The truth is held on both sides: a group lists its dioceses, and each diocese's `metadata.group` names the group.
 * {@see self::consistencyErrors()} reports every way the two can disagree, so a group is never served half-formed.
 * Paths resolve through `JsonData` at call time, so a test may repoint `Router::$apiFilePath` at a shadow root.
 */
final class DiocesanGroupRepository
{
    /** @var array<string, DiocesanGroupData|null> Lookups of this instance, so one index build reads each file once. */
    private array $found = [];

    private ?CatholicDiocesesMap $worldDioceses = null;

    public function find(string $id): ?DiocesanGroupData
    {
        if (1 !== preg_match(DiocesanGroupData::ID_PATTERN, $id)) {
            return null;
        }
        if (array_key_exists($id, $this->found)) {
            return $this->found[$id];
        }
        $file = $this->fileFor($id);

        return $this->found[$id] = is_file($file) ? $this->load($file, $id) : null;
    }

    /**
     * The ids of the group files on disk, whether or not they are well-formed.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        $files = glob(JsonData::DIOCESAN_GROUPS_FOLDER->path() . '/*.json');
        if ($files === false) {
            throw new \RuntimeException('Could not read the diocesan groups folder');
        }
        sort($files);

        return array_map(static fn (string $file): string => basename($file, '.json'), $files);
    }

    /**
     * @return array<string, DiocesanGroupData> Every group, keyed by id.
     * @throws \ValueError When a group file is malformed or does not carry its own id as its name.
     */
    public function all(): array
    {
        $groups = [];
        foreach ($this->ids() as $id) {
            $groups[$id] = $this->load($this->fileFor($id), $id);
        }

        return $groups;
    }

    /**
     * The locales a group calendar can be served in: those every member that has a calendar declares and that the
     * nation declares too, since a group calendar is the national calendar with the members' celebrations beside it.
     * They follow the order of the first such member's `locales`. A member without a calendar is left out, as the group
     * calendar leaves it out, and reported by {@see self::consistencyErrors()}. When the nation's calendar cannot be
     * read, the members' shared locales are returned unfiltered: the group request fails on the national calendar itself.
     *
     * @return list<string> Empty when no member has a calendar, or when the members share no locale the nation declares.
     */
    public function sharedLocales(DiocesanGroupData $group): array
    {
        $national = $this->nationalLocales($group->nation);
        $shared   = $this->memberLocales($group);

        return null === $national ? $shared : array_values(array_filter($shared, static fn (string $l): bool => in_array($l, $national, true)));
    }

    /**
     * The locales every member that has a calendar declares, in the order of the first such member's `locales`.
     *
     * @return list<string>
     */
    private function memberLocales(DiocesanGroupData $group): array
    {
        $shared = null;
        foreach ($group->dioceses as $member) {
            $metadata = $this->memberMetadata($member);
            if ($metadata === null) {
                continue;
            }
            $locales = $this->localesOf($metadata);
            $shared  = $shared === null ? $locales : array_values(array_filter($shared, static fn (string $l): bool => in_array($l, $locales, true)));
        }

        return $shared ?? [];
    }

    /**
     * The members the group file lists that have no diocesan calendar, in the order of the file.
     *
     * @return list<string>
     */
    public function missingMembers(DiocesanGroupData $group): array
    {
        return array_values(array_filter($group->dioceses, fn (string $member): bool => $this->memberMetadata($member) === null));
    }

    /**
     * @return list<string> One message per fault; empty when the group is sound.
     */
    public function consistencyErrors(DiocesanGroupData $group): array
    {
        $errors   = [];
        $complete = true;
        foreach ($group->dioceses as $member) {
            $metadata = $this->memberMetadata($member);
            $complete = $complete && null !== $metadata;
            array_push($errors, ...( null === $metadata
                ? ["Member `{$member}` of group `{$group->id}` has no diocesan calendar"]
                : $this->memberErrors($group, $member, $metadata) ));
        }

        // The locales and labels can only be judged once every member's calendar has been read
        return $complete ? [...$errors, ...$this->localeErrors($group)] : $errors;
    }

    /**
     * @return list<string> What a member's own metadata says that disagrees with the group file.
     */
    private function memberErrors(DiocesanGroupData $group, string $member, \stdClass $metadata): array
    {
        $errors      = [];
        $memberGroup = $metadata->group ?? null;
        if ($memberGroup !== $group->id) {
            $errors[] = sprintf(
                'Member `%s` of group `%s` names %s in `metadata.group`',
                $member,
                $group->id,
                is_string($memberGroup) ? "group `{$memberGroup}`" : 'no group'
            );
        }
        $memberNation = $metadata->nation ?? null;
        if ($memberNation !== $group->nation) {
            $errors[] = sprintf(
                'Member `%s` of group `%s` belongs to nation `%s`, not `%s`',
                $member,
                $group->id,
                is_string($memberNation) ? $memberNation : '?',
                $group->nation
            );
        }
        return $errors;
    }

    /**
     * @return list<string> The group's members share no locale (that the nation declares), or it has a label in a
     *                      language other than `en` and those of the shared locales.
     */
    private function localeErrors(DiocesanGroupData $group): array
    {
        $shared = $this->sharedLocales($group);
        if ($this->memberLocales($group) === []) {
            return ["The members of group `{$group->id}` share no locale"];
        }
        if ($shared === []) {
            return ["The members of group `{$group->id}` share no locale that nation `{$group->nation}` declares"];
        }
        $allowed = WiderRegionLabels::allowedKeys($shared);
        return array_values(array_map(
            static fn (string $key): string => sprintf(
                'Group `%s` has a label for `%s`, which is neither `en` nor a language of the shared locales (%s)',
                $group->id,
                $key,
                implode(', ', $allowed)
            ),
            array_filter(array_keys($group->labels), static fn (string $key): bool => !in_array($key, $allowed, true))
        ));
    }

    /**
     * Every diocese the group shares with another group, and every other group file that cannot be read to tell. This
     * reads every group file, so it is for `/validations`, never for a group request: {@see self::consistencyErrors()}
     * reads only the group's own members.
     *
     * @return list<string> One message per fault; empty when no other group lists a member of this one.
     */
    public function crossGroupErrors(DiocesanGroupData $group): array
    {
        $errors = [];
        foreach ($this->ids() as $otherId) {
            if ($otherId === $group->id) {
                continue;
            }
            try {
                $other = $this->load($this->fileFor($otherId), $otherId);
            } catch (\ValueError | \Exception) {
                // Its own /validations item reports why
                $errors[] = "Group file `{$otherId}.json` could not be read, so its members could not be compared";
                continue;
            }
            foreach (array_intersect($group->dioceses, $other->dioceses) as $member) {
                $errors[] = "Diocese `{$member}` is a member of both group `{$group->id}` and group `{$other->id}`";
            }
        }

        return $errors;
    }

    /**
     * Every Roman-rite diocese that names the group in its `metadata.group` without being listed by it, and every diocesan
     * calendar file that cannot be read to tell. This reads every diocesan calendar, so it is for `/validations`, never
     * for a group request: {@see self::consistencyErrors()} reads only the members.
     *
     * @return list<string> One message per fault; empty when no diocese claims the group unlisted.
     */
    public function unlistedClaimantErrors(DiocesanGroupData $group): array
    {
        $files = glob(JsonData::DIOCESAN_CALENDARS_FOLDER->path() . '/*/*/*.json');
        if ($files === false) {
            return ['The diocesan calendars folder could not be read'];
        }
        $errors = [];
        foreach ($files as $file) {
            try {
                $metadata = Utilities::jsonFileToObject($file)->metadata ?? null;
            } catch (\JsonException | \RuntimeException $e) {
                $errors[] = sprintf('Diocesan calendar `%s` could not be read: %s', basename(dirname($file)), $e->getMessage());
                continue;
            }
            if (
                $metadata instanceof \stdClass
                && ( $metadata->group ?? null ) === $group->id
                && is_string($metadata->diocese_id ?? null)
                && !in_array($metadata->diocese_id, $group->dioceses, true)
            ) {
                $errors[] = "Diocese `{$metadata->diocese_id}` names group `{$group->id}` in `metadata.group`, but the group does not list it";
            }
        }

        return $errors;
    }

    private function fileFor(string $id): string
    {
        return strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => $id]);
    }

    private function load(string $file, string $id): DiocesanGroupData
    {
        $group = DiocesanGroupData::fromObject(Utilities::jsonFileToObject($file));
        if ($group->id !== $id) {
            throw new \ValueError("Diocesan group file `{$id}.json` declares the id `{$group->id}`");
        }

        return $group;
    }

    /**
     * The `metadata` of a Roman-rite diocesan calendar, whichever nation's folder it is in.
     */
    private function memberMetadata(string $dioceseId): ?\stdClass
    {
        if (1 !== preg_match('/^[a-z0-9_]+$/D', $dioceseId)) {
            return null;
        }
        // The diocese's own calendar file, named after the diocese as the calendar reads it, never another file beside it
        $folders = glob(JsonData::DIOCESAN_CALENDARS_FOLDER->path() . "/*/{$dioceseId}", GLOB_ONLYDIR);
        if ($folders === false || $folders === []) {
            return null;
        }
        $name = $this->worldDioceses()->dioceseNameFromId(basename(dirname($folders[0])), $dioceseId);
        $file = null === $name ? null : "{$folders[0]}/{$name}.json";
        if (null === $file || !is_file($file)) {
            return null;
        }
        $data = Utilities::jsonFileToObject($file);

        return ( $data->metadata ?? null ) instanceof \stdClass ? $data->metadata : null;
    }

    private function worldDioceses(): CatholicDiocesesMap
    {
        return $this->worldDioceses ??= CatholicDiocesesMap::fromObject(Utilities::jsonFileToObject(JsonData::FOLDER->path() . '/world_dioceses.json'));
    }

    /**
     * @return list<string>|null The locales the nation's calendar declares; null when it cannot be read.
     */
    private function nationalLocales(string $nation): ?array
    {
        $file = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => strtoupper($nation)]);
        if (!is_file($file)) {
            return null;
        }
        try {
            $data = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!$data instanceof \stdClass || !( $data->metadata ?? null ) instanceof \stdClass) {
            return null;
        }

        return $this->localesOf($data->metadata);
    }

    /** @return list<string> */
    private function localesOf(\stdClass $metadata): array
    {
        $locales = $metadata->locales ?? [];

        return is_array($locales) ? array_values(array_filter($locales, 'is_string')) : [];
    }
}
