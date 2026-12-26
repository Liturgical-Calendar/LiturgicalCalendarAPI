<?php

namespace LiturgicalCalendar\Api\Models\Metadata;

use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\ImpededSolemnityTransfer;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Models\AbstractJsonRepresentation;

/**
 * @phpstan-type NationalCalendarSettingsObject \stdClass&object{
 *      epiphany:string,
 *      ascension:string,
 *      corpus_christi:string,
 *      assumption?:string,
 *      all_saints?:string,
 *      impeded_solemnity_transfer?:string,
 *      chrism_mass?:string,
 *      eternal_high_priest:bool,
 *      holydays_of_obligation:\stdClass
 * }
 * @phpstan-type NationalCalendarSettingsArray array{
 *      epiphany:string,
 *      ascension:string,
 *      corpus_christi:string,
 *      assumption?:string,
 *      all_saints?:string,
 *      impeded_solemnity_transfer?:string,
 *      chrism_mass?:string,
 *      eternal_high_priest:bool,
 *      holydays_of_obligation:array<string,bool>
 * }
 */
final class MetadataNationalCalendarSettings extends AbstractJsonRepresentation
{
    public Epiphany $epiphany;

    public Ascension $ascension;

    public CorpusChristi $corpus_christi;

    /** null when the calendar does not say, which is the same as the fixed date. */
    public ?SundayTransfer $assumption;

    /** null when the calendar does not say, which is the same as the fixed date. */
    public ?SundayTransfer $all_saints;

    /** null when the calendar does not say, which is the same as the Monday after. */
    public ?ImpededSolemnityTransfer $impeded_solemnity_transfer;

    /** null when the calendar does not say, which is the same as Holy Thursday. A diocesan calendar may set its own. */
    public ?ChrismMass $chrism_mass;

    public bool $eternal_high_priest;

    /** @var array<string,bool> */
    public array $holydays_of_obligation = [
        'Christmas'            => true,
        'Epiphany'             => true,
        'Ascension'            => true,
        'CorpusChristi'        => true,
        'MaryMotherOfGod'      => true,
        'ImmaculateConception' => true,
        'Assumption'           => true,
        'StJoseph'             => true,
        'StsPeterPaulAp'       => true,
        'AllSaints'            => true
    ];

    /**
     * Creates a new MetadataNationalCalendarSettings object.
     *
     * The provided arguments must be valid. The object will be created with the provided values.
     *
     * @param string $epiphany When Epiphany is celebrated
     * @param string $ascension When Ascension is celebrated
     * @param string $corpus_christi When Corpus Christi is celebrated
     * @param bool $eternal_high_priest Whether the Eternal High Priest is celebrated
     * @param array<string,bool> $holydays_of_obligation An array of holydays of obligation, where the keys are the `event_key`s of the holydays and the values are booleans indicating whether they are observed as holydays of obligation.
     * @param string|null $assumption When the Assumption is celebrated
     * @param string|null $all_saints When All Saints is celebrated
     * @param string|null $impeded_solemnity_transfer Where a proper Solemnity on a Sunday of Advent, Lent or Easter is transferred
     * @param string|null $chrism_mass The day of Holy Week on which the Chrism Mass is celebrated
     */
    private function __construct(
        string $epiphany,
        string $ascension,
        string $corpus_christi,
        bool $eternal_high_priest,
        array $holydays_of_obligation,
        ?string $assumption,
        ?string $all_saints,
        ?string $impeded_solemnity_transfer = null,
        ?string $chrism_mass = null
    ) {
        $this->epiphany                   = Epiphany::from($epiphany);
        $this->ascension                  = Ascension::from($ascension);
        $this->corpus_christi             = CorpusChristi::from($corpus_christi);
        $this->assumption                 = null === $assumption ? null : SundayTransfer::from($assumption);
        $this->all_saints                 = null === $all_saints ? null : SundayTransfer::from($all_saints);
        $this->impeded_solemnity_transfer = null === $impeded_solemnity_transfer ? null : ImpededSolemnityTransfer::from($impeded_solemnity_transfer);
        $this->chrism_mass                = null === $chrism_mass ? null : ChrismMass::from($chrism_mass);
        $this->eternal_high_priest        = $eternal_high_priest;
        $this->holydays_of_obligation     = array_merge($this->holydays_of_obligation, $holydays_of_obligation);
    }

    /**
     * {@inheritDoc}
     *
     * @return array{epiphany:string,ascension:string,corpus_christi:string,assumption?:string,all_saints?:string,impeded_solemnity_transfer?:string,chrism_mass?:string,eternal_high_priest:bool,holydays_of_obligation:array<string,bool>}
     */
    public function jsonSerialize(): array
    {
        return [
            'epiphany'               => $this->epiphany->value,
            'ascension'              => $this->ascension->value,
            'corpus_christi'         => $this->corpus_christi->value,
            ...( null === $this->assumption ? [] : ['assumption' => $this->assumption->value] ),
            ...( null === $this->all_saints ? [] : ['all_saints' => $this->all_saints->value] ),
            ...( null === $this->impeded_solemnity_transfer ? [] : ['impeded_solemnity_transfer' => $this->impeded_solemnity_transfer->value] ),
            ...( null === $this->chrism_mass ? [] : ['chrism_mass' => $this->chrism_mass->value] ),
            'eternal_high_priest'    => $this->eternal_high_priest,
            'holydays_of_obligation' => $this->holydays_of_obligation
        ];
    }

    /**
     * Creates an instance of NationalCalendarSettings from an associative array.
     *
     * The array should have the following keys:
     * - epiphany (string): when Epiphany is celebrated
     * - ascension (string): when Ascension is celebrated
     * - corpus_christi (string): when Corpus Christi is celebrated
     * - eternal_high_priest (bool): whether the Eternal High Priest is celebrated
     * - holydays_of_obligation (array): an array of holydays of obligation
     *
     * @param NationalCalendarSettingsArray $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        /** @var array<string,bool> $holydays_of_obligation */
        $holydays_of_obligation = [];
        if (array_key_exists('holydays_of_obligation', $data)) {
            if (!is_array($data['holydays_of_obligation'])) {
                throw new \ValueError('Invalid type for holydays_of_obligation: expected an array of event_key strings, got ' . gettype($data['holydays_of_obligation']));
            }

            foreach ($data['holydays_of_obligation'] as $key => $value) {
                if (!is_string($key) || $key === '') {
                    throw new \ValueError('Invalid key in holydays_of_obligation: expected a non-empty string');
                }
                if (!is_bool($value)) {
                    throw new \ValueError('Invalid value for holydays_of_obligation[' . $key . ']: expected a boolean');
                }
                $holydays_of_obligation[$key] = $value;
            }
        }

        return new static(
            $data['epiphany'],
            $data['ascension'],
            $data['corpus_christi'],
            $data['eternal_high_priest'],
            $holydays_of_obligation,
            $data['assumption'] ?? null,
            $data['all_saints'] ?? null,
            $data['impeded_solemnity_transfer'] ?? null,
            $data['chrism_mass'] ?? null
        );
    }

    /**
     * Creates an instance of NationalCalendarSettings from a stdClass object.
     *
     * The object should have the following properties:
     * - epiphany (string): when Epiphany is celebrated
     * - ascension (string): when Ascension is celebrated
     * - corpus_christi (string): when Corpus Christi is celebrated
     * - eternal_high_priest (bool): whether the Eternal High Priest is celebrated
     * - holydays_of_obligation (object): an object where keys are the `event_key`s of the holy days and values are booleans indicating whether they are observed as holy days of obligation.
     *
     * @param NationalCalendarSettingsObject $data
     * @return static
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        /** @var array<string,bool> $holydays_of_obligation */
        $holydays_of_obligation = [];
        if (property_exists($data, 'holydays_of_obligation')) {
            if (!is_object($data->holydays_of_obligation)) {
                throw new \ValueError('Invalid type for holydays_of_obligation: expected an object, got ' . gettype($data->holydays_of_obligation));
            }

            foreach ((array) $data->holydays_of_obligation as $key => $value) {
                if (!is_string($key) || $key === '') {
                    throw new \ValueError('Invalid key in holydays_of_obligation: expected a non-empty string');
                }
                if (!is_bool($value)) {
                    throw new \ValueError('Invalid value for holydays_of_obligation[' . $key . ']: expected a boolean');
                }
                $holydays_of_obligation[$key] = $value;
            }
        }

        return new static(
            $data->epiphany,
            $data->ascension,
            $data->corpus_christi,
            $data->eternal_high_priest,
            $holydays_of_obligation,
            $data->assumption ?? null,
            $data->all_saints ?? null,
            $data->impeded_solemnity_transfer ?? null,
            $data->chrism_mass ?? null
        );
    }
}
