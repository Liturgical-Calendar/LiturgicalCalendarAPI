<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\NationalData;

use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Models\ConditionalRule;
use LiturgicalCalendar\Api\Models\LiturgicalEventMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\LinksToSourceDocument;
use LiturgicalCalendar\Api\Models\RegionalData\RowDecree;
use LiturgicalCalendar\Api\Models\RegionalData\UrlLangMap;

/**
 * @phpstan-import-type ConditionalRuleObject from \LiturgicalCalendar\Api\Models\ConditionalRule
 * @phpstan-import-type ConditionalRuleArray from \LiturgicalCalendar\Api\Models\ConditionalRule
 */
final class LitCalItemCreateNewMetadata extends LiturgicalEventMetadata
{
    use LinksToSourceDocument;

    public readonly CalEventAction $action;

    /** @var ConditionalRule[] */
    public readonly array $rules;

    public readonly ?RowDecree $decree;

    /**
     * Creates a new LitCalItemCreateNewMetadata object.
     *
     * @param int $since_year The year from which the liturgical event is celebrated.
     * @param int|null $until_year The year until which the liturgical event is celebrated, or null if there is no end year.
     * @param ConditionalRule[] $rules An array of ConditionalRule instances that define conditions for the event.
     * @param ?string $url The document the row rests on, if it gives one.
     * @param ?UrlLangMap $url_lang_map The language map for that document's URL.
     * @param ?RowDecree $decree The decree the row rests on, if it gives one.
     */
    private function __construct(
        int $since_year,
        ?int $until_year = null,
        array $rules = [],
        ?string $url = null,
        ?UrlLangMap $url_lang_map = null,
        ?RowDecree $decree = null
    ) {
        parent::__construct($since_year, $until_year ?? null);
        $this->action       = CalEventAction::CreateNew;
        $this->rules        = $rules;
        $this->url          = $url;
        $this->url_lang_map = $url_lang_map;
        $this->decree       = $decree;
    }

    /**
     * What a message names as the source of the celebration the row creates: a link to the document the row gives,
     * otherwise the decree the row gives, otherwise null.
     *
     * @param string $lang The ISO 639-1 language code, for the document's language.
     */
    public function source(string $lang): ?string
    {
        if ($this->url !== null) {
            return $this->getUrl($lang);
        }

        return $this->decree?->citation();
    }

    /**
     * Creates an instance from a StdClass object.
     *
     * @param \stdClass&object{since_year:int,until_year?:int,rules?:ConditionalRuleObject[],url?:string,url_lang_map?:\stdClass&object<string,string>,decree?:\stdClass} $data The StdClass object to create an instance from.
     * It must have the following property:
     * - since_year (int): The year from which the liturgical event is celebrated.
     *
     * Optional properties:
     * - until_year (int|null): The year until which the liturgical event is celebrated.
     * - rules (ConditionalRuleObject[]): An array of ConditionalRule objects defining conditions for the event.
     * - url (string), url_lang_map (object): The document the row rests on.
     * - decree (object): The decree the row rests on.
     *
     * @return static A new instance created from the given data.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        $rules = [];
        if (property_exists($data, 'rules')) {
            if (!is_array($data->rules)) {
                throw new \InvalidArgumentException('`rules` property must be an array if provided, received ' . gettype($data->rules));
            }
            foreach ($data->rules as $ruleData) {
                if (!( $ruleData instanceof \stdClass )) {
                    throw new \InvalidArgumentException('Each item in `rules` property must be an object, received ' . gettype($ruleData));
                }
                $rules[] = ConditionalRule::fromObject($ruleData);
            }
        }

        return new static(
            $data->since_year,
            $data->until_year ?? null,
            $rules,
            self::urlFrom(property_exists($data, 'url'), $data->url ?? null),
            isset($data->url_lang_map) ? UrlLangMap::fromObject($data->url_lang_map) : null,
            isset($data->decree) ? RowDecree::fromObject($data->decree) : null
        );
    }

    /**
     * Creates an instance from an associative array.
     *
     * The array must have the following key:
     * - since_year (int): The year since when the liturgical event was added.
     *
     * Optional keys:
     * - until_year (int|null): The year until when the liturgical event was added.
     * - rules (ConditionalRuleArray[]): An array of ConditionalRule associative arrays defining conditions for the event.
     * - url (string), url_lang_map (array): The document the row rests on.
     * - decree (array): The decree the row rests on.
     *
     * @param array{since_year:int,until_year?:int,rules?:ConditionalRuleArray[],url?:string,url_lang_map?:array<string,string>,decree?:array<string,mixed>} $data The associative array containing the properties of the class.
     * @return static A new instance of the class.
     */
    protected static function fromArrayInternal(array $data): static
    {
        $rules = [];
        if (array_key_exists('rules', $data)) {
            if (!is_array($data['rules'])) {
                throw new \InvalidArgumentException('`rules` property must be an array if provided, received ' . gettype($data['rules']));
            }
            foreach ($data['rules'] as $ruleData) {
                $rules[] = ConditionalRule::fromArray($ruleData);
            }
        }

        return new static(
            $data['since_year'],
            $data['until_year'] ?? null,
            $rules,
            self::urlFrom(array_key_exists('url', $data), $data['url'] ?? null),
            array_key_exists('url_lang_map', $data) ? UrlLangMap::fromArray($data['url_lang_map']) : null,
            array_key_exists('decree', $data) ? RowDecree::fromArray($data['decree']) : null
        );
    }
}
