<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\DiocesanData;

use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Models\LiturgicalEventMetadata;

final class DiocesanLitCalItemMakePatronMetadata extends LiturgicalEventMetadata
{
    public readonly CalEventAction $action;

    private function __construct(int $since_year, ?int $until_year = null)
    {
        parent::__construct($since_year, $until_year);
        $this->action = CalEventAction::MakePatron;
    }

    /**
     * @param \stdClass&object{since_year:int,until_year?:int} $data
     * @return static
     * @throws \ValueError if `since_year` is missing.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'since_year')) {
            throw new \ValueError('`since_year` is required for an `action` of `makePatron`');
        }
        return new static(
            $data->since_year,
            isset($data->until_year) && is_int($data->until_year) ? $data->until_year : null
        );
    }

    /**
     * @param array{since_year:int,until_year?:int} $data
     * @return static
     * @throws \ValueError if `since_year` is missing.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === isset($data['since_year'])) {
            throw new \ValueError('`since_year` is required for an `action` of `makePatron`');
        }
        return new static(
            $data['since_year'],
            isset($data['until_year']) && is_int($data['until_year']) ? $data['until_year'] : null
        );
    }
}
