<?php

namespace LiturgicalCalendar\Api\Models\Metadata;

use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Models\AbstractJsonRepresentation;

/**
 * @phpstan-type DiocesanCalendarSettingsObject \stdClass&object{epiphany?:string,ascension?:string,corpus_christi?:string,assumption?:string,all_saints?:string,chrism_mass?:string}
 * @phpstan-type DiocesanCalendarSettingsArray array{epiphany?:string,ascension?:string,corpus_christi?:string,assumption?:string,all_saints?:string,chrism_mass?:string}
 * @implements \IteratorAggregate<string,Epiphany|Ascension|CorpusChristi|SundayTransfer|ChrismMass>
 */
final class MetadataDiocesanCalendarSettings extends AbstractJsonRepresentation implements \IteratorAggregate
{
    public readonly ?Epiphany $epiphany;

    public readonly ?Ascension $ascension;

    public readonly ?CorpusChristi $corpus_christi;

    public readonly ?SundayTransfer $assumption;

    public readonly ?SundayTransfer $all_saints;

    public readonly ?ChrismMass $chrism_mass;

    public function __construct(
        ?Epiphany $epiphany            = null,
        ?Ascension $ascension          = null,
        ?CorpusChristi $corpus_christi = null,
        ?SundayTransfer $assumption    = null,
        ?SundayTransfer $all_saints    = null,
        ?ChrismMass $chrism_mass       = null
    ) {
        $this->epiphany       = $epiphany;
        $this->ascension      = $ascension;
        $this->corpus_christi = $corpus_christi;
        $this->assumption     = $assumption;
        $this->all_saints     = $all_saints;
        $this->chrism_mass    = $chrism_mass;
    }

    /**
     * {@inheritDoc}
     * @return array{epiphany?:string,ascension?:string,corpus_christi?:string,assumption?:string,all_saints?:string,chrism_mass?:string}
     */
    public function jsonSerialize(): array
    {
        $retArr = [];
        if ($this->epiphany !== null) {
            $retArr['epiphany'] = $this->epiphany->value;
        }
        if ($this->ascension !== null) {
            $retArr['ascension'] = $this->ascension->value;
        }
        if ($this->corpus_christi !== null) {
            $retArr['corpus_christi'] = $this->corpus_christi->value;
        }
        if ($this->assumption !== null) {
            $retArr['assumption'] = $this->assumption->value;
        }
        if ($this->all_saints !== null) {
            $retArr['all_saints'] = $this->all_saints->value;
        }
        if ($this->chrism_mass !== null) {
            $retArr['chrism_mass'] = $this->chrism_mass->value;
        }
        return $retArr;
    }

    /**
     * Creates an instance of DiocesanCalendarSettings from an associative array.
     *
     * @param DiocesanCalendarSettingsArray $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        return new static(
            array_key_exists('epiphany', $data) ? Epiphany::tryFrom($data['epiphany']) : null,
            array_key_exists('ascension', $data) ? Ascension::tryFrom($data['ascension']) : null,
            array_key_exists('corpus_christi', $data) ? CorpusChristi::tryFrom($data['corpus_christi']) : null,
            array_key_exists('assumption', $data) ? SundayTransfer::tryFrom($data['assumption']) : null,
            array_key_exists('all_saints', $data) ? SundayTransfer::tryFrom($data['all_saints']) : null,
            array_key_exists('chrism_mass', $data) ? ChrismMass::tryFrom($data['chrism_mass']) : null
        );
    }

    /**
     * Creates an instance of DiocesanCalendarSettings from a stdClass object.
     *
     * The object may have any of the following properties:
     * - epiphany (string|null): when Epiphany is celebrated
     * - ascension (string|null): when Ascension is celebrated
     * - corpus_christi (string|null): when Corpus Christi is celebrated
     * - assumption (string|null): when the Assumption is celebrated
     * - all_saints (string|null): when All Saints is celebrated
     * - chrism_mass (string|null): the day of Holy Week on which the Chrism Mass is celebrated
     *
     * @param DiocesanCalendarSettingsObject $data
     * @return static
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        return new static(
            isset($data->epiphany) ? Epiphany::tryFrom($data->epiphany) : null,
            isset($data->ascension) ? Ascension::tryFrom($data->ascension) : null,
            isset($data->corpus_christi) ? CorpusChristi::tryFrom($data->corpus_christi) : null,
            isset($data->assumption) ? SundayTransfer::tryFrom($data->assumption) : null,
            isset($data->all_saints) ? SundayTransfer::tryFrom($data->all_saints) : null,
            isset($data->chrism_mass) ? ChrismMass::tryFrom($data->chrism_mass) : null
        );
    }

    /**
     * Returns an iterator for the diocesan calendar settings.
     *
     * This method can be used to iterate over the settings for the diocesan calendar.
     * The iterator will yield the following key-value pairs:
     * - epiphany (Epiphany|null): when Epiphany is celebrated
     * - ascension (Ascension|null): when Ascension is celebrated
     * - corpus_christi (CorpusChristi|null): when Corpus Christi is celebrated
     * - assumption (SundayTransfer|null): when the Assumption is celebrated
     * - all_saints (SundayTransfer|null): when All Saints is celebrated
     * - chrism_mass (ChrismMass|null): the day of Holy Week on which the Chrism Mass is celebrated
     *
     * @return \Traversable<string,Epiphany|Ascension|CorpusChristi|SundayTransfer|ChrismMass> An iterator for the diocesan calendar settings.
     */
    public function getIterator(): \Traversable
    {
        /** @var array<string,Epiphany|Ascension|CorpusChristi|SundayTransfer|ChrismMass> $objVars */
        $objVars = get_object_vars($this);
        $nonNull = array_filter($objVars, fn (Epiphany|Ascension|CorpusChristi|SundayTransfer|ChrismMass|null $value): bool => $value !== null);
        return new \ArrayIterator($nonNull);
    }
}
