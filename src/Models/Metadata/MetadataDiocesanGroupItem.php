<?php

namespace LiturgicalCalendar\Api\Models\Metadata;

use LiturgicalCalendar\Api\Models\AbstractJsonRepresentation;

/**
 * A group of dioceses as `/calendars` announces it: by id, with its label in the negotiated locale.
 */
final class MetadataDiocesanGroupItem extends AbstractJsonRepresentation
{
    /** The id of the group, e.g. `it-lazio`: the key of `/calendar/group/{group_id}`. */
    public string $id;

    /** The ISO code of the nation the group belongs to. */
    public string $nation;

    /** The label of the group in the negotiated locale (falling back to English, then to the id). */
    public string $label;

    /** Deprecated: equal to `label`. Read `id` and `label`. */
    public string $group_name;

    /** @var string[] */
    public array $dioceses;

    /**
     * Initializes a MetadataDiocesanGroupItem object.
     *
     * @param string $id The id of the group of dioceses.
     * @param string $nation The nation the group belongs to.
     * @param string $label The label of the group in the negotiated locale.
     * @param string[] $dioceses The dioceses that belong to the group.
     */
    public function __construct(
        string $id,
        string $nation,
        string $label,
        array $dioceses
    ) {
        $this->id         = $id;
        $this->nation     = $nation;
        $this->label      = $label;
        $this->group_name = $label;
        $this->dioceses   = $dioceses;
    }

    /**
     * {@inheritDoc}
     *
     * Converts the object to an array that can be json encoded,
     * containing the following keys:
     * - id: The id of the group of dioceses.
     * - nation: The nation the group belongs to.
     * - label: The label of the group in the negotiated locale.
     * - group_name: Deprecated, equal to `label`.
     * - dioceses: The dioceses that belong to the group.
     *
     * @return array{id:string,nation:string,label:string,group_name:string,dioceses:string[]} The associative array containing the metadata about a group of dioceses.
     */
    public function jsonSerialize(): array
    {
        return [
            'id'         => $this->id,
            'nation'     => $this->nation,
            'label'      => $this->label,
            'group_name' => $this->group_name,
            'dioceses'   => $this->dioceses
        ];
    }

    /**
     * Creates an instance of MetadataDiocesanGroupItem from an associative array.
     *
     * The array should have the keys `id`, `nation`, `label` and `dioceses`; `group_name` is derived from `label`.
     *
     * @param array{id:string,nation:string,label:string,group_name?:string,dioceses:string[]} $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        return new static(
            $data['id'],
            $data['nation'],
            $data['label'],
            $data['dioceses']
        );
    }

    /**
     * Creates an instance of MetadataDiocesanGroupItem from a stdClass object.
     *
     * The object should have the properties `id`, `nation`, `label` and `dioceses`; `group_name` is derived from `label`.
     *
     * @param \stdClass&object{id:string,nation:string,label:string,group_name?:string,dioceses:string[]} $data
     * @return static
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        return new static(
            $data->id,
            $data->nation,
            $data->label,
            $data->dioceses
        );
    }
}
