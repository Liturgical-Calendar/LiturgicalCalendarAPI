<?php

namespace LiturgicalCalendar\Api\Models\Decrees;

use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Models\RegionalData\UrlLangMap;
use LiturgicalCalendar\Api\Models\Decrees\UrlsLangs;

/**
 * @phpstan-import-type DecreeItemMetadataObject from DecreeItem
 * @phpstan-import-type DecreeItemMetadataArray from DecreeItem
 */
final class DecreeItemCreateNewMetadata extends DecreeEventMetadata
{
    /**
     * The first year the decree no longer adds the celebration (exclusive), because a later book carries it: the
     * celebrations inserted in the 1980s are printed in the 2002 Missal, which adds them from 2002 (#1306).
     */
    public readonly ?int $until_year;

    private function __construct(int $since_year, string $url, ?UrlLangMap $url_lang_map, ?UrlsLangs $urls_langs, ?int $until_year = null)
    {
        parent::__construct($since_year, CalEventAction::CreateNew, $url, $url_lang_map, $urls_langs);
        if (null !== $until_year && $until_year <= $since_year) {
            throw new \ValueError('`until_year` must be later than `since_year`');
        }
        $this->until_year = $until_year;
    }

    /**
     * Whether the decree adds the celebration in the given year.
     */
    public function appliesTo(int $year): bool
    {
        return $year >= $this->since_year && ( null === $this->until_year || $year < $this->until_year );
    }

    /**
     * @return array<string,string|int|array<string,string>>
     */
    public function jsonSerialize(): array
    {
        $returnArray = parent::jsonSerialize();
        if (null !== $this->until_year) {
            $returnArray['until_year'] = $this->until_year;
        }
        return $returnArray;
    }

    /**
     * Creates an instance from a StdClass object.
     *
     * @param DecreeItemMetadataObject $data The StdClass object(s) to create an instance from.
     * It (they) must have the following properties:
     * - since_year (int): The year since when the liturgical event was added.
     * - url (string): The URL of the liturgical event.
     *
     * Optional properties:
     * - url_lang_map (object): Maps ISO 639-1 language codes to Vatican website language codes.
     * - until_year (int): The first year the decree no longer adds the celebration.
     *
     * @return static A new instance created from the given data.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === isset($data->since_year) || false === isset($data->url)) {
            throw new \ValueError('`since_year` and `url` parameters are required');
        }

        $url_lang_map = null;
        if (isset($data->url_lang_map)) {
            $url_lang_map = UrlLangMap::fromObject($data->url_lang_map);
        }

        $urls_langs = null;
        if (isset($data->urls_langs)) {
            $urls_langs = UrlsLangs::fromObject($data->urls_langs);
        }

        return new static(
            $data->since_year,
            $data->url,
            $url_lang_map,
            $urls_langs,
            isset($data->until_year) ? $data->until_year : null
        );
    }

    /**
     * Creates an instance from an associative array.
     *
     * The array must have the following key:
     * - since_year (int): The year from which the Decree is enforced.
     * - url (string): The URL of the decree.
     *
     * Optional keys:
     * - url_lang_map (array): Maps ISO 639-1 language codes to Vatican website language codes.
     * - until_year (int): The first year the decree no longer adds the celebration.
     *
     * @param DecreeItemMetadataArray $data The associative array containing the properties of the class.
     * @return static A new instance of the class.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === isset($data['since_year']) || false === isset($data['url'])) {
            throw new \ValueError('`since_year` and `url` parameters are required');
        }

        $url_lang_map = null;
        if (isset($data['url_lang_map'])) {
            $urlLangMap   = $data['url_lang_map'];
            $url_lang_map = UrlLangMap::fromArray($urlLangMap);
        }

        $urls_langs = null;
        if (isset($data['urls_langs'])) {
            $urls_langs = UrlsLangs::fromArray($data['urls_langs']);
        }

        return new static(
            $data['since_year'],
            $data['url'],
            $url_lang_map,
            $urls_langs,
            $data['until_year'] ?? null
        );
    }
}
