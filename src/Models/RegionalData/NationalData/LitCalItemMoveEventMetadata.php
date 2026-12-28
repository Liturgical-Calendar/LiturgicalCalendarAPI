<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\NationalData;

use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Models\LiturgicalEventMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\RowDecree;
use stdClass;

final class LitCalItemMoveEventMetadata extends LiturgicalEventMetadata
{
    public readonly CalEventAction $action;

    public readonly ?string $missal;

    public readonly ?RowDecree $decree;

    public readonly string $reason;

    /** The event key of the celebration the move makes room for, when it makes room for a single one (#1312). */
    public readonly ?string $makes_room_for;

    /**
     * Constructor for LitCalItemMoveEventMetadata.
     *
     * The authority for moving a liturgical event established in the General Roman Calendar,
     * is a language edition of the Roman Missal published by the local Bishops Conference
     * in coordination with the Dicastery for Divine Worship. Therefore, we include the
     * authority (the language edition of the Roman Missal) in the metadata, along with
     * the reason for the move (which can be simply the event_key of the liturgical event
     * that motivated the move).
     *
     * @param int $since_year The year from which the event is moved
     * @param ?int $until_year The year until which the event is moved
     * @param ?string $missal The name of the missal
     * @param string $reason The reason for the move
     * @param ?RowDecree $decree The decree on which the move rests, when it is not a Missal
     * @param ?string $makes_room_for The event key of the celebration the move makes room for
     *
     * @throws \ValueError If neither a missal nor a decree is given
     */
    private function __construct(int $since_year, ?int $until_year, ?string $missal, string $reason, ?RowDecree $decree = null, ?string $makes_room_for = null)
    {
        parent::__construct($since_year, $until_year);
        if ($missal === null && $decree === null) {
            throw new \ValueError('a moveEvent row needs a missal or a decree');
        }
        $this->decree = $decree;
        $this->action = CalEventAction::MoveEvent;
        $this->missal = $missal;
        $this->reason = $reason;

        $this->makes_room_for = $makes_room_for;
    }

    /**
     * Creates an instance of LitCalItemMoveEventMetadata from a stdClass object.
     *
     * The stdClass object must have the following properties:
     * - since_year (int): the year from which the event is moved
     * - until_year (int|null): the year until which the event is moved
     * - missal (string, optional when a decree is given): the name of the missal
     * - decree (object, optional when a missal is given): the decree on which the move rests
     * - reason (string): the reason for the move
     * - makes_room_for (string, optional): the event key of the celebration the move makes room for
     *
     * @param \stdClass&object{since_year:int,until_year:int|null,missal?:string,reason:string,decree?:\stdClass,makes_room_for?:string} $data The stdClass object containing the properties of the class.
     * @return static The newly created instance.
     * @throws \ValueError if the required properties are not present in the stdClass object or if the properties have invalid types.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'since_year') || false === property_exists($data, 'reason')) {
            throw new \ValueError('since_year and reason parameters are required');
        }

        return new static(
            $data->since_year,
            $data->until_year ?? null,
            $data->missal ?? null,
            $data->reason,
            isset($data->decree) ? RowDecree::fromObject($data->decree) : null,
            $data->makes_room_for ?? null
        );
    }

    /**
     * Creates an instance of LitCalItemMoveEventMetadata from an associative array.
     *
     * The array must have the following keys:
     * - since_year (int): The year since when the metadata is applied.
     * - missal (string, optional when a decree is given): The identifier for the language edition of the Roman Missal.
     * - decree (array, optional when a missal is given): The decree on which the move rests.
     * - reason (string): The reason for moving the liturgical event.
     *
     * Optional keys:
     * - until_year (int|null): The year until when the metadata is applied.
     * - makes_room_for (string): The event key of the celebration the move makes room for.
     *
     * @param array{since_year:int,until_year:int|null,missal?:string,reason:string,decree?:array<string,mixed>|\stdClass,makes_room_for?:string} $data The associative array containing the properties of the class.
     * @return static A new instance of the class.
     * @throws \ValueError If the required keys are not present in the array.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === array_key_exists('since_year', $data) || false === array_key_exists('reason', $data)) {
            throw new \ValueError('since_year and reason parameters are required');
        }

        return new static(
            $data['since_year'],
            $data['until_year'] ?? null,
            $data['missal'] ?? null,
            $data['reason'],
            self::decreeFromArray($data['decree'] ?? null),
            $data['makes_room_for'] ?? null
        );
    }

    /**
     * The keys a message about the move names: the celebration moved, then the one it makes room for, if the row names
     * it, then any others the message is about.
     *
     * @param string $eventKey The key of the celebration moved.
     * @param string ...$others The keys of the other celebrations the message is about.
     * @return list<string>
     */
    public function eventKeys(string $eventKey, string ...$others): array
    {
        $keys = [$eventKey];
        if (null !== $this->makes_room_for) {
            $keys[] = $this->makes_room_for;
        }
        return array_values(array_unique([...$keys, ...array_values($others)]));
    }

    /**
     * What a message names as the authority for the move: the Roman Missal when the row gives one, otherwise the decree.
     *
     * @return string
     */
    public function citation(): string
    {
        if ($this->missal !== null) {
            return RomanMissal::getName($this->missal);
        }

        return $this->decree?->citation() ?? '';
    }

    /**
     * @param array<string,mixed>|\stdClass|null $decree The row's decree, as an array or an object, if it has one.
     * @return ?RowDecree
     */
    private static function decreeFromArray(array|\stdClass|null $decree): ?RowDecree
    {
        return match (true) {
            $decree instanceof \stdClass => RowDecree::fromObject($decree),
            is_array($decree)            => RowDecree::fromArray($decree),
            default                      => null,
        };
    }
}
