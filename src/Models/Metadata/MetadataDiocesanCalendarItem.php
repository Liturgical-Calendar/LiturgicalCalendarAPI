<?php

namespace LiturgicalCalendar\Api\Models\Metadata;

use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Models\AbstractJsonRepresentation;

/**
 * @phpstan-import-type DiocesanCalendarSettingsObject from MetadataDiocesanCalendarSettings
 * @phpstan-import-type DiocesanCalendarSettingsArray from MetadataDiocesanCalendarSettings
 * @phpstan-type DiocesanCalendarMetadataObject \stdClass&object{
 *      calendar_id:string,
 *      diocese:string,
 *      nation:string,
 *      locales:string[],
 *      timezone:string,
 *      group?:string,
 *      group_id?:string,
 *      settings?:DiocesanCalendarSettingsObject,
 *      rite?:string
 * }
 *
 * @phpstan-type DiocesanCalendarMetadataArray array{
 *      calendar_id:string,
 *      diocese:string,
 *      nation:string,
 *      locales:string[],
 *      timezone:string,
 *      group?:string,
 *      group_id?:string,
 *      settings?:DiocesanCalendarSettingsArray,
 *      rite?:string
 * }
 */
final class MetadataDiocesanCalendarItem extends AbstractJsonRepresentation
{
    public string $calendar_id;

    public string $diocese;

    public string $nation;

    /** @var string[] */
    public array $locales;

    public string $timezone;

    public ?string $group;

    public ?string $group_id;

    public ?MetadataDiocesanCalendarSettings $settings;

    public readonly Rite $rite;

    /**
     * Constructor for DiocesanCalendarMetadataItem.
     *
     * @param string $calendar_id The unique identifier for the Diocesan Calendar.
     * @param string $diocese The diocese name.
     * @param string $nation The nation name.
     * @param string[] $locales The locales supported by the Diocesan Calendar.
     * @param string $timezone The timezone for the Diocesan Calendar.
     * @param string|null $group The label of the group of dioceses the Diocesan Calendar belongs to, in the negotiated locale, or null if none (deprecated: read `group_id`).
     * @param MetadataDiocesanCalendarSettings|null $settings The settings for the Diocesan Calendar, or null if none.
     * @param Rite $rite The liturgical rite of the Diocesan Calendar (defaults to Rite::ROMAN).
     * @param string|null $group_id The id of the group of dioceses the Diocesan Calendar belongs to, or null if none.
     */
    public function __construct(
        string $calendar_id,
        string $diocese,
        string $nation,
        array $locales,
        string $timezone,
        ?string $group = null,
        ?MetadataDiocesanCalendarSettings $settings = null,
        Rite $rite = Rite::ROMAN,
        ?string $group_id = null
    ) {
        $this->calendar_id = $calendar_id;
        $this->diocese     = $diocese;
        $this->nation      = $nation;
        $this->locales     = $locales;
        $this->timezone    = $timezone;
        $this->group       = $group;
        $this->group_id    = $group_id;
        $this->settings    = $settings;
        $this->rite        = $rite;
    }

    /**
     * {@inheritDoc}
     *
     * Converts the object to an array that can be json encoded,
     * containing the following keys:
     * - calendar_id: The unique identifier for the Diocesan Calendar.
     * - diocese: The diocese name.
     * - nation: The nation name.
     * - locales: The locales supported by the Diocesan Calendar.
     * - timezone: The timezone for the Diocesan Calendar.
     * - group: The label of the group of dioceses, in the negotiated locale, if applicable (deprecated).
     * - group_id: The id of the group of dioceses, if applicable.
     * - settings: The settings for the Diocesan Calendar, if applicable.
     * - rite: The liturgical rite of the Diocesan Calendar.
     *
     * @return array{calendar_id:string,diocese:string,nation:string,locales:string[],timezone:string,group?:string,group_id?:string,settings?:array{epiphany?:string,ascension?:string,corpus_christi?:string,eternal_high_priest?:bool},rite:string} The associative array containing the Diocesan Calendar's metadata.
     */
    public function jsonSerialize(): array
    {
        $retArr = [
            'calendar_id' => $this->calendar_id,
            'diocese'     => $this->diocese,
            'nation'      => $this->nation,
            'locales'     => $this->locales,
            'timezone'    => $this->timezone
        ];
        if (null !== $this->group) {
            $retArr['group'] = $this->group;
        }
        if (null !== $this->group_id) {
            $retArr['group_id'] = $this->group_id;
        }
        if (null !== $this->settings) {
            $retArr['settings'] = $this->settings->jsonSerialize();
        }
        $retArr['rite'] = $this->rite->value;
        return $retArr;
    }

    /**
     * Creates an instance of DiocesanCalendarMetadataItem from an associative array.
     *
     * The array should have the following keys:
     * - calendar_id (string): The unique identifier for the Diocesan Calendar.
     * - diocese (string): The diocese name.
     * - nation (string): The nation name.
     * - locales (string[]): The locales supported by the Diocesan Calendar.
     * - timezone (string): The timezone for the Diocesan Calendar.
     *
     * The array may also have the following optional keys:
     * - group (string|null): The group name for the Diocesan Calendar, if applicable.
     * - settings (string[]|null): The settings for the Diocesan Calendar, if applicable.
     * - rite (string, optional): The liturgical rite of the Diocesan Calendar ("roman"|"ambrosian"), defaults to "roman".
     *
     * @param DiocesanCalendarMetadataArray $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (array_key_exists('diocese_id', $data)) {
            throw new \RuntimeException('Perhaps you meant to use \LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanMetadata::fromArray?');
        }

        $settings = null;
        if (isset($data['settings'])) {
            $settings = MetadataDiocesanCalendarSettings::fromArray($data['settings']);
        }

        $rite = isset($data['rite']) && is_string($data['rite']) ? Rite::from($data['rite']) : Rite::ROMAN;

        return new static(
            $data['calendar_id'],
            $data['diocese'],
            $data['nation'],
            $data['locales'],
            $data['timezone'],
            $data['group'] ?? null,
            $settings,
            $rite,
            $data['group_id'] ?? null
        );
    }

    /**
     * Creates an instance of DiocesanCalendarMetadataItem from a stdClass object.
     *
     * The object should have the following properties:
     * - calendar_id (string): The unique identifier for the Diocesan Calendar.
     * - diocese (string): The diocese name.
     * - nation (string): The nation name.
     * - locales (string[]): The locales supported by the Diocesan Calendar.
     * - timezone (string): The timezone for the Diocesan Calendar.
     *
     * The object may also have the following optional properties:
     * - group (string|null): The group name for the Diocesan Calendar, if applicable.
     * - settings (string[]|null): The settings for the Diocesan Calendar, if applicable.
     * - rite (string, optional): The liturgical rite of the Diocesan Calendar ("roman"|"ambrosian"), defaults to "roman".
     *
     * @param DiocesanCalendarMetadataObject $data
     * @return static
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (property_exists($data, 'diocese_id')) {
            throw new \RuntimeException('Perhaps you meant to use \LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanMetadata::fromObject?');
        }

        $settings = null;
        if (isset($data->settings)) {
            $settings = MetadataDiocesanCalendarSettings::fromObject($data->settings);
        }

        $rite = isset($data->rite) && is_string($data->rite) ? Rite::from($data->rite) : Rite::ROMAN;

        return new static(
            $data->calendar_id,
            $data->diocese,
            $data->nation,
            $data->locales,
            $data->timezone,
            $data->group ?? null,
            $settings,
            $rite,
            $data->group_id ?? null
        );
    }
}
