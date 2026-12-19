<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\DiocesanData;

use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Models\AbstractJsonSrcData;

/**
 * @phpstan-import-type LitCalItemCreateNewFixedObject from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed
 * @phpstan-import-type LitCalItemCreateNewFixedArray from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed
 * @phpstan-import-type LitCalItemCreateNewMobileObject from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile
 * @phpstan-import-type LitCalItemCreateNewMobileArray from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile
 * @phpstan-type DiocesanLitCalItemObject \stdClass&object{
 *      liturgical_event:LitCalItemCreateNewFixedObject|LitCalItemCreateNewMobileObject,
 *      metadata:\stdClass&object{action?:string,property?:string,since_year?:int|null,until_year?:int|null}
 * }
 * @phpstan-type DiocesanLitCalItemArray array{
 *      liturgical_event:LitCalItemCreateNewFixedArray|LitCalItemCreateNewMobileArray,
 *      metadata:array{action?:string,property?:string,since_year?:int|null,until_year?:int|null}
 * }
 */
final class DiocesanLitCalItem extends AbstractJsonSrcData
{
    public readonly DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile|DiocesanLitCalItemSetPropertyGrade|DiocesanLitCalItemSetPropertyName|DiocesanLitCalItemSetPropertyCommon|DiocesanLitCalItemMakePatron $liturgical_event;

    public readonly DiocesanLitCalItemMetadata|DiocesanLitCalItemSetPropertyGradeMetadata|DiocesanLitCalItemSetPropertyNameMetadata|DiocesanLitCalItemSetPropertyCommonMetadata|DiocesanLitCalItemMakePatronMetadata $metadata;

    private function __construct(\stdClass $liturgical_event, \stdClass $metadata)
    {
        if (false === property_exists($liturgical_event, 'event_key')) {
            throw new \ValueError('litcalItem.liturgical_event must have an `event_key` property');
        }

        // An absent `action` means `createNew`: every diocesan file shipped before the
        // `setProperty` action existed omits it, and must keep parsing unchanged.
        $action = property_exists($metadata, 'action') ? $metadata->action : CalEventAction::CreateNew->value;

        if ($action === CalEventAction::SetProperty->value) {
            [$this->liturgical_event, $this->metadata] = self::setPropertyParts($liturgical_event, $metadata);
            return;
        }

        if ($action === CalEventAction::MakePatron->value) {
            $this->liturgical_event = DiocesanLitCalItemMakePatron::fromObject($liturgical_event);
            $this->metadata         = DiocesanLitCalItemMakePatronMetadata::fromObject($metadata);
            return;
        }

        if ($action !== CalEventAction::CreateNew->value) {
            $actionLabel = is_string($action) ? $action : get_debug_type($action);
            throw new \ValueError('unsupported `metadata->action` for a diocesan calendar item: ' . $actionLabel . '. Supported actions are `createNew`, `setProperty`, `makePatron`.');
        }

        if (property_exists($liturgical_event, 'strtotime')) {
            $this->liturgical_event = DiocesanLitCalItemCreateNewMobile::fromObject($liturgical_event);
        } else {
            $this->liturgical_event = DiocesanLitCalItemCreateNewFixed::fromObject($liturgical_event);
        }
        $this->metadata = DiocesanLitCalItemMetadata::fromObject($metadata);
    }

    /**
     * The liturgical event and the metadata of a `setProperty` row, by the property it sets: `grade`, `name` or
     * `common`.
     *
     * @param \stdClass $liturgical_event The row's liturgical event.
     * @param \stdClass $metadata The row's metadata.
     * @return array{0:DiocesanLitCalItemSetPropertyGrade,1:DiocesanLitCalItemSetPropertyGradeMetadata}|array{0:DiocesanLitCalItemSetPropertyName,1:DiocesanLitCalItemSetPropertyNameMetadata}|array{0:DiocesanLitCalItemSetPropertyCommon,1:DiocesanLitCalItemSetPropertyCommonMetadata}
     * @throws \ValueError When the metadata names no property, or one a diocese cannot set.
     */
    private static function setPropertyParts(\stdClass $liturgical_event, \stdClass $metadata): array
    {
        if (false === property_exists($metadata, 'property')) {
            throw new \ValueError('`metadata->property` is required for a `metadata->action` of `setProperty`');
        }

        switch ($metadata->property) {
            case 'grade':
                return [DiocesanLitCalItemSetPropertyGrade::fromObject($liturgical_event), DiocesanLitCalItemSetPropertyGradeMetadata::fromObject($metadata)];
            case 'name':
                return [DiocesanLitCalItemSetPropertyName::fromObject($liturgical_event), DiocesanLitCalItemSetPropertyNameMetadata::fromObject($metadata)];
            case 'common':
                return [DiocesanLitCalItemSetPropertyCommon::fromObject($liturgical_event), DiocesanLitCalItemSetPropertyCommonMetadata::fromObject($metadata)];
            default:
                $propertyLabel = is_string($metadata->property) ? $metadata->property : get_debug_type($metadata->property);
                throw new \ValueError('unsupported `metadata->property` for a diocesan `setProperty` action: ' . $propertyLabel . '. Supported properties are `grade`, `name`, `common`.');
        }
    }

    /**
     * Creates an instance of DiocesanLitCalItem from an object containing the required properties.
     *
     * The object must have the following properties:
     * - liturgical_event (object): The liturgical event data.
     * - metadata (object): The metadata for the liturgical event.
     *
     * @param DiocesanLitCalItemObject $data The object containing the properties of the class.
     * @return static A new instance of the class.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'liturgical_event') || false === property_exists($data, 'metadata')) {
            throw new \ValueError('`liturgical_event` and `metadata` parameters are required');
        }

        return new static($data->liturgical_event, $data->metadata);
    }

    /**
     * Creates an instance of DiocesanLitCalItem from an associative array.
     *
     * The array must have the following keys:
     * - liturgical_event (array): The liturgical event data.
     * - metadata (array): The metadata for the liturgical event.
     *
     * @param DiocesanLitCalItemArray $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === array_key_exists('liturgical_event', $data) || false === array_key_exists('metadata', $data)) {
            throw new \ValueError('`liturgical_event` and `metadata` parameters are required');
        }
        $liturgicalEvent = json_encode($data['liturgical_event'], JSON_THROW_ON_ERROR);
        $metadata        = json_encode($data['metadata'], JSON_THROW_ON_ERROR);

        /** @var \stdClass */
        $liturgicalEvent = json_decode($liturgicalEvent, false, 512, JSON_THROW_ON_ERROR);

        /** @var \stdClass */
        $metadata = json_decode($metadata, false, 512, JSON_THROW_ON_ERROR);
        return new static($liturgicalEvent, $metadata);
    }

    /**
     * Set the name of the liturgical event.
     *
     * @param string $name The new name for the liturgical event.
     */
    public function setName(string $name): void
    {
        $this->unlock();
        $this->liturgical_event->name = $name;
        $this->lock();
    }

    /**
     * Return the event_key of the liturgical event.
     *
     * @return string The event_key of the liturgical event.
     */
    public function getEventKey(): string
    {
        return $this->liturgical_event->event_key;
    }

    public function setKey(string $key): void
    {
        if (
            false === $this->liturgical_event instanceof DiocesanLitCalItemCreateNewFixed
            && false === $this->liturgical_event instanceof DiocesanLitCalItemCreateNewMobile
        ) {
            throw new \LogicException('setKey() is only meaningful for a createNew diocesan item; a setProperty item targets an existing event key.');
        }
        $this->unlock();
        $this->liturgical_event->setKey($key);
        $this->lock();
    }
}
