<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\RegionalData;

/**
 * A group of dioceses of one nation that share a calendar layer: the source file `diocesan_groups/{group_id}.json`.
 *
 * Each member names the group in its own `metadata.group`; `DiocesanGroupRepository::consistencyErrors()` checks
 * that the two sides agree. The labels are keyed like a wider region's (`en` plus the languages of the locales every
 * member shares); which keys are allowed depends on the members, so that is checked by the repository, not here.
 *
 * @phpstan-type DiocesanGroupObject \stdClass&object{id:string,nation:string,labels:\stdClass,dioceses:string[]}
 */
final class DiocesanGroupData
{
    public const ID_PATTERN = '/^[a-z]{2}(-[a-z0-9]+)+$/D';

    /**
     * @param array<string, string> $labels
     * @param list<string> $dioceses
     */
    public function __construct(
        public readonly string $id,
        public readonly string $nation,
        public readonly array $labels,
        public readonly array $dioceses
    ) {
    }

    /**
     * @param \stdClass $data The decoded source file.
     * @throws \ValueError When the data is not a well-formed group.
     */
    public static function fromObject(\stdClass $data): self
    {
        $id = $data->id ?? null;
        if (!is_string($id) || 1 !== preg_match(self::ID_PATTERN, $id)) {
            throw new \ValueError('A diocesan group `id` must be a lowercase nation code followed by a kebab-case name (e.g. `it-lazio`)');
        }

        $nation = $data->nation ?? null;
        if (!is_string($nation) || 1 !== preg_match('/^[A-Z]{2}$/D', $nation)) {
            throw new \ValueError("Diocesan group `{$id}`: `nation` must be an ISO 3166-1 alpha-2 code");
        }
        if (!str_starts_with($id, strtolower($nation) . '-')) {
            throw new \ValueError("Diocesan group `{$id}`: the id must begin with the lowercase nation code `" . strtolower($nation) . '-`');
        }

        return new self($id, $nation, self::labelsOf($id, $data->labels ?? null), self::diocesesOf($id, $data->dioceses ?? null));
    }

    /**
     * @return array<string,string>
     * @throws \ValueError When the labels are not an object of non-empty labels, keyed by language, with an `en` label.
     */
    private static function labelsOf(string $id, mixed $rawLabels): array
    {
        if (!$rawLabels instanceof \stdClass) {
            throw new \ValueError("Diocesan group `{$id}`: `labels` must be an object mapping a language to a label");
        }
        $labels = [];
        foreach (get_object_vars($rawLabels) as $key => $label) {
            $key = (string) $key;
            if (1 !== preg_match(WiderRegionLabels::KEY_PATTERN, $key)) {
                throw new \ValueError("Diocesan group `{$id}`: label key `{$key}` is not a language (e.g. `it`, `zh_Hans`)");
            }
            if (!is_string($label) || trim($label) === '') {
                throw new \ValueError("Diocesan group `{$id}`: `labels.{$key}` must be a non-empty string");
            }
            $labels[$key] = trim($label);
        }
        if (!isset($labels['en'])) {
            throw new \ValueError("Diocesan group `{$id}`: `labels` must have an `en` label");
        }
        return $labels;
    }

    /**
     * @return list<string>
     * @throws \ValueError When the dioceses are not a non-empty list of distinct, non-empty ids.
     */
    private static function diocesesOf(string $id, mixed $rawDioceses): array
    {
        if (!is_array($rawDioceses) || $rawDioceses === []) {
            throw new \ValueError("Diocesan group `{$id}`: `dioceses` must be a non-empty list of diocese ids");
        }
        $dioceses = [];
        foreach ($rawDioceses as $diocese) {
            if (!is_string($diocese) || $diocese === '' || in_array($diocese, $dioceses, true)) {
                throw new \ValueError("Diocesan group `{$id}`: `dioceses` must hold distinct, non-empty diocese ids");
            }
            $dioceses[] = $diocese;
        }
        return $dioceses;
    }
}
