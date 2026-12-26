<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\MissalEditions;

use LiturgicalCalendar\Api\Enum\EventNoteKind;
use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Models\Calendar\EventNote;

/**
 * The national Missal editions of one calendar, in the order its `metadata.missals` lists them, and what each edition
 * carries besides its sanctorale (#1262, #1270):
 *
 * - `name_overrides/<locale>.json`: the names a previous edition prints differently from the current wording, which
 *   Weblate holds. The last listed edition is the current one and has none.
 * - `notes/<locale>.json`: the curator notes of an edition, explaining where the API departs from it as printed.
 *
 * An edition is in use from {@see RomanMissal::getInUseFrom()} until the next listed edition is; the first listed one
 * also covers the years before it. Neither file is in Weblate: a nation's Missal in one period concerns no other
 * language.
 *
 * @phpstan-type MissalNoteRow array{event_key:string,kind:string,printed:string,text:string,source:array{label:string,register_id?:string}}
 */
final class MissalEditionData
{
    public const string NAME_OVERRIDES_FOLDER = 'name_overrides';
    public const string NOTES_FOLDER          = 'notes';

    /** @var list<array{missal:string,from:\DateTimeImmutable}> */
    private array $periods = [];

    /** @var array<string,array<string,string|array{name:string,until:string}>> */
    private array $overrides = [];

    /** @var array<string,array<string,list<MissalNoteRow>>> */
    private array $notes = [];

    /**
     * @param list<string> $missals The national calendar's editions, oldest first.
     * @param string $locale The calendar's locale, e.g. `it_IT`.
     * @param string|null $baseFolder The folder holding the editions' folders; the API's missals folder by default.
     */
    public function __construct(array $missals, private readonly string $locale, private readonly ?string $baseFolder = null)
    {
        foreach ($missals as $missal) {
            if (str_starts_with($missal, 'EDITIO_TYPICA_')) {
                continue;
            }
            $this->periods[] = ['missal' => $missal, 'from' => RomanMissal::getInUseFrom($missal)];
        }
        usort($this->periods, static fn (array $a, array $b): int => $a['from'] <=> $b['from']);
    }

    /**
     * The edition in use on a date, or null when the calendar lists none.
     */
    public function editionOn(\DateTimeImmutable $date): ?string
    {
        $edition = null;
        foreach ($this->periods as $index => $period) {
            if ($index === 0 || $date >= $period['from']) {
                $edition = $period['missal'];
            }
        }
        return $edition;
    }

    /**
     * The name the edition in use on a date prints for an event, where it differs from the current wording.
     */
    public function overrideName(string $eventKey, \DateTimeImmutable $date): ?string
    {
        $edition = $this->editionOn($date);
        if ($edition === null || $edition === $this->currentEdition()) {
            return null;
        }
        $entry = $this->overridesOf($edition)[$eventKey] ?? null;
        if (is_string($entry)) {
            return $entry;
        }
        if ($entry === null || $date >= new \DateTimeImmutable($entry['until'], new \DateTimeZone('UTC'))) {
            return null;
        }
        return $entry['name'];
    }

    /**
     * The curator notes of the edition in use on a date, for an event.
     *
     * @return list<EventNote>
     */
    public function notes(string $eventKey, \DateTimeImmutable $date): array
    {
        $edition = $this->editionOn($date);
        if ($edition === null) {
            return [];
        }
        return array_map(
            static fn (array $row): EventNote => new EventNote(
                EventNoteKind::from($row['kind']),
                $row['text'],
                $row['source']['label'],
                $row['source']['register_id'] ?? null,
                $edition
            ),
            $this->notesOf($edition)[$eventKey] ?? []
        );
    }

    private function currentEdition(): ?string
    {
        $last = end($this->periods);
        return $last === false ? null : $last['missal'];
    }

    private function editionFolder(string $missal): string
    {
        return $this->baseFolder === null
            ? RomanMissal::getEditionFolder($missal)
            : $this->baseFolder . '/propriumdesanctis_' . $missal;
    }

    /**
     * @return array<string,string|array{name:string,until:string}>
     */
    private function overridesOf(string $missal): array
    {
        if (false === array_key_exists($missal, $this->overrides)) {
            $data    = self::readJson($this->editionFolder($missal) . '/' . self::NAME_OVERRIDES_FOLDER . '/' . $this->locale . '.json');
            $entries = [];
            if (null !== $data) {
                foreach ($data as $key => $entry) {
                    if (is_string($entry)) {
                        $entries[(string) $key] = $entry;
                    } elseif (is_array($entry) && is_string($entry['name'] ?? null) && is_string($entry['until'] ?? null)) {
                        $entries[(string) $key] = ['name' => $entry['name'], 'until' => $entry['until']];
                    } else {
                        throw new \UnexpectedValueException(sprintf('Malformed name override for %s in edition %s.', $key, $missal));
                    }
                }
            }
            $this->overrides[$missal] = $entries;
        }
        return $this->overrides[$missal];
    }

    /**
     * @return array<string,list<MissalNoteRow>>
     */
    private function notesOf(string $missal): array
    {
        if (false === array_key_exists($missal, $this->notes)) {
            $data  = self::readJson($this->editionFolder($missal) . '/' . self::NOTES_FOLDER . '/' . $this->locale . '.json');
            $byKey = [];
            if (null !== $data) {
                foreach ($data as $row) {
                    $note                        = self::noteRow($row, $missal);
                    $byKey[$note['event_key']][] = $note;
                }
            }
            $this->notes[$missal] = $byKey;
        }
        return $this->notes[$missal];
    }

    /**
     * @return MissalNoteRow
     */
    private static function noteRow(mixed $row, string $missal): array
    {
        if (
            false === is_array($row)
            || false === is_string($row['event_key'] ?? null)
            || false === is_string($row['kind'] ?? null)
            || false === is_string($row['printed'] ?? null)
            || false === is_string($row['text'] ?? null)
            || false === is_array($row['source'] ?? null)
            || false === is_string($row['source']['label'] ?? null)
        ) {
            throw new \UnexpectedValueException(sprintf('Malformed curator note in edition %s.', $missal));
        }
        $source = ['label' => $row['source']['label']];
        if (is_string($row['source']['register_id'] ?? null)) {
            $source['register_id'] = $row['source']['register_id'];
        }
        return [
            'event_key' => $row['event_key'],
            'kind'      => $row['kind'],
            'printed'   => $row['printed'],
            'text'      => $row['text'],
            'source'    => $source,
        ];
    }

    /**
     * A file's decoded JSON object or array, or null when there is no such file: an edition need not have one. A file
     * holding anything else (`null`, `false`, a string) is refused, so that it cannot pass for an edition without data.
     *
     * @return array<mixed>|null
     */
    private static function readJson(string $file): ?array
    {
        if (false === is_file($file)) {
            return null;
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException('Could not read ' . $file);
        }
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (false === is_array($data)) {
            throw new \UnexpectedValueException('Neither a JSON object nor an array: ' . $file);
        }
        return $data;
    }
}
