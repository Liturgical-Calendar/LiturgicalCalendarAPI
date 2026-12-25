<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\NationalData;

use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Models\LiturgicalEventMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\LinksToSourceDocument;
use LiturgicalCalendar\Api\Models\RegionalData\UrlLangMap;

final class LitCalItemMakePatronMetadata extends LiturgicalEventMetadata
{
    use LinksToSourceDocument;

    public readonly CalEventAction $action;

    private function __construct(int $since_year, ?int $until_year, ?string $url, ?UrlLangMap $url_lang_map)
    {
        parent::__construct($since_year, $until_year ?? null);

        $this->action       = CalEventAction::MakePatron;
        $this->url          = $url;
        $this->url_lang_map = $url_lang_map;
    }

    /**
     * Creates a new instance from an associative array.
     *
     * @param \stdClass&object{since_year:int,url?:string,url_lang_map?:\stdClass&object<string,string>,until_year?:int} $data The data to use to create the new instance.
     *
     * @throws \ValueError If `metadata.since_year` parameter is missing.
     * @throws \ValueError If `data.url` parameter is not a string or is not a valid url.
     * @return static The new instance(s).
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'since_year')) {
            throw new \ValueError('`metadata.since_year` parameter is required');
        }

        $url = self::urlFrom(property_exists($data, 'url'), $data->url ?? null);

        $url_lang_map = null;
        if (isset($data->url_lang_map)) {
            $url_lang_map = UrlLangMap::fromObject($data->url_lang_map);
        }

        return new static(
            $data->since_year,
            $data->until_year ?? null,
            $url,
            $url_lang_map
        );
    }

    /**
     * Creates a new instance from an associative array.
     *
     * @param array{since_year:int,url?:string,url_lang_map?:array<string,string>,until_year?:int} $data The data to use to create the new instance.
     *                      Must have the following key:
     *                          - `since_year`: The year since when the liturgical event was added.
     *                      May have the following keys:
     *                          - `url`: The URL of the decree document.
     *                          - `url_lang_map`: The language map for the decree URL.
     *                          - `until_year`: The year until when the liturgical event was added.
     * @return static A new instance.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === array_key_exists('since_year', $data)) {
            throw new \ValueError('`metadata.since_year` parameter is required');
        }

        $url = self::urlFrom(array_key_exists('url', $data), $data['url'] ?? null);

        $url_lang_map = null;
        if (array_key_exists('url_lang_map', $data)) {
            $url_lang_map = UrlLangMap::fromArray($data['url_lang_map']);
        }

        return new static(
            $data['since_year'],
            $data['until_year'] ?? null,
            $url,
            $url_lang_map
        );
    }
}
