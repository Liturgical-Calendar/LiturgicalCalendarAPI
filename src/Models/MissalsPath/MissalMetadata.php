<?php

namespace LiturgicalCalendar\Api\Models\MissalsPath;

use LiturgicalCalendar\Api\Models\AbstractJsonRepresentation;

final class MissalMetadata extends AbstractJsonRepresentation
{
    public readonly string $missal_id;
    public readonly string $name;
    public readonly string $region;
    /** @var string[] */
    public readonly array $locales;
    public readonly ?string $api_path;
    public readonly int $year_published;
    public readonly MissalYearLimits $year_limits;
    /** The day the edition is in force from, as Y-m-d; null for an edition that does not report it (#1325). */
    public readonly ?string $in_force_from;
    /** The day the edition is no longer in force from (exclusive), as Y-m-d; null while it is still in force. */
    public readonly ?string $in_force_until;

    /**
     * Creates an instance of Missal from the given parameters.
     *
     * @param string $missal_id The identifier of the missal.
     * @param string $name The name of the missal.
     * @param string $region The region of the missal.
     * @param string[] $locales The locales supported by the missal.
     * @param string|null $api_path The API path for the missal.
     * @param int $year_published The year the missal was published.
     * @param MissalYearLimits $year_limits The year limits for the missal.
     * @param string|null $in_force_from The day the edition is in force from (Y-m-d).
     * @param string|null $in_force_until The day the edition is no longer in force from, exclusive (Y-m-d).
     */
    private function __construct(
        string $missal_id,
        string $name,
        string $region,
        array $locales,
        ?string $api_path,
        int $year_published,
        MissalYearLimits $year_limits,
        ?string $in_force_from = null,
        ?string $in_force_until = null
    ) {
        $this->missal_id      = $missal_id;
        $this->name           = $name;
        $this->region         = $region;
        $this->locales        = $locales;
        $this->api_path       = $api_path;
        $this->year_published = $year_published;
        $this->year_limits    = $year_limits;
        $this->in_force_from  = $in_force_from;
        $this->in_force_until = $in_force_until;
    }

    /**
     * Whether every property is initialized: false for an instance unserialized from a cache entry written by an
     * earlier revision of this class, which lacks the properties added since (#1325), and which reading would fail on.
     */
    public function isComplete(): bool
    {
        foreach (( new \ReflectionObject($this) )->getProperties() as $property) {
            if (false === $property->isInitialized($this)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Creates an instance of Missal from a stdClass object.
     *
     * The object must have the following properties:
     * - missal_id (string): The identifier of the missal.
     * - name (string): The name of the missal.
     * - region (string): The region of the missal.
     * - locales (string[]): The locales supported by the missal.
     * - api_path (string): The API path for the missal.
     * - year_published (int): The year the missal was published.
     * - year_limits (MissalYearLimits): The year limits for the missal.
     *
     * @param \stdClass&object{missal_id:string,name:string,region:string,locales:string[],api_path:?string,year_published:int,year_limits:\stdClass&object{since_year:int,until_year:?int},in_force_from?:string,in_force_until?:string} $data The object containing the properties of the Missal.
     * @return static A new instance of Missal initialized with the provided data.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        return new static(
            $data->missal_id,
            $data->name,
            $data->region,
            $data->locales,
            $data->api_path,
            $data->year_published,
            MissalYearLimits::fromObject($data->year_limits),
            $data->in_force_from ?? null,
            $data->in_force_until ?? null
        );
    }

    /**
     * Creates an instance of Missal from an associative array.
     *
     * The array must have the following keys:
     * - missal_id (string): The identifier of the missal.
     * - name (string): The name of the missal.
     * - region (string): The region of the missal.
     * - locales (string[]): The locales supported by the missal.
     * - api_path (string): The API path for the missal.
     * - year_published (int): The year the missal was published.
     * - year_limits (array{since_year:int,until_year:?int}): The year limits for the missal.
     *
     * @param array{missal_id:string,name:string,region:string,locales:string[],api_path:?string,year_published:int,year_limits:array{since_year:int,until_year:?int},in_force_from?:string,in_force_until?:string} $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        return new static(
            $data['missal_id'],
            $data['name'],
            $data['region'],
            $data['locales'],
            $data['api_path'],
            $data['year_published'],
            MissalYearLimits::fromArray($data['year_limits']),
            $data['in_force_from'] ?? null,
            $data['in_force_until'] ?? null
        );
    }

    /**
     * Returns an associative array of properties of the Missal object.
     *
     * The returned array will have the following keys:
     * - missal_id (string): The identifier of the missal.
     * - name (string): The name of the missal.
     * - region (string): The region of the missal.
     * - locales (string[]): The locales supported by the missal.
     * - api_path (string): The API path for the missal.
     * - year_published (int): The year the missal was published.
     *
     * - in_force_from (string, Y-m-d), and in_force_until (string, Y-m-d) once it has an end: Roman editions only.
     *
     * @return array{missal_id:string,name:string,region:string,locales:string[],api_path:?string,year_published:int,year_limits:array{since_year:int,until_year?:int},in_force_from?:string,in_force_until?:string}
     */
    public function jsonSerialize(): array
    {
        $json = [
            'missal_id'      => $this->missal_id,
            'name'           => $this->name,
            'region'         => $this->region,
            'locales'        => $this->locales,
            'api_path'       => $this->api_path,
            'year_published' => $this->year_published,
            'year_limits'    => $this->year_limits->jsonSerialize()
        ];
        if ($this->in_force_from !== null) {
            $json['in_force_from'] = $this->in_force_from;
        }
        if ($this->in_force_until !== null) {
            $json['in_force_until'] = $this->in_force_until;
        }
        return $json;
    }
}
