<?php

namespace LiturgicalCalendar\Api\Enum;

enum LitColor: string
{
    use EnumToArrayTrait;

    case GREEN   = 'green';
    case PURPLE  = 'purple';
    case WHITE   = 'white';
    case RED     = 'red';
    case ROSE    = 'rose';
    case MORELLO = 'morello';
    case BLACK   = 'black';

    /**
     * Translates a liturgical color to the specified locale.
     *
     * The label comes from the catalogue of the language gettext is set to, Latin included
     * (LocaleConfigurator::configure()); `$locale` is kept for the callers, which pass the request's locale.
     *
     * @param string $locale The request's locale.
     * @return string The translated liturgical color.
     */
    public function i18n(string $locale): string
    {
        return match ($this) {
            /**translators: context = liturgical color */
            LitColor::GREEN  => _('green'),
            /**translators: context = liturgical color */
            LitColor::PURPLE => _('purple'),
            /**translators: context = liturgical color */
            LitColor::WHITE  => _('white'),
            /**translators: context = liturgical color */
            LitColor::RED    => _('red'),
            /**translators: context = liturgical color */
            LitColor::ROSE   => _('rose'),
            /**translators: context = liturgical color of the Ambrosian rite in Advent and Lent ("morello" in the Italian Ambrosian Missal; Latin "violaceus", Missale Ambrosianum 1981, n. 321 d) */
            LitColor::MORELLO => _('morello'),
            /**translators: context = liturgical color */
            LitColor::BLACK   => _('black'),
        };
    }
}
