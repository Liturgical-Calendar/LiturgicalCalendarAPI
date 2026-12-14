<?php

namespace LiturgicalCalendar\Api\Enum;

/**
 * The grammatical gender of a saint, for messages that must agree with it in gendered languages.
 *
 * gettext has no notion of gender: a message that agrees with it is registered under a context,
 * the `(SING_FEMM)` / `(SING_MASC)` contexts that LitCommon already uses, and each language
 * translates each one (#1109).
 */
enum GrammaticalGender: string
{
    use EnumToArrayTrait;

    case FEMININE  = 'feminine';
    case MASCULINE = 'masculine';
}
