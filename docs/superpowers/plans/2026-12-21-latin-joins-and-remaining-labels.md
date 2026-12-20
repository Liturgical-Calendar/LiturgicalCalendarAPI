# Latin Joins and Remaining Labels Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove the last hard-coded Latin from labels and names (groups 2 and 3 of the spec), so a Latin request reads its
labels from the Latin catalogue, corrected to the Missale Romanum (2002) where the old Latin differed.

**Architecture:** Each `LitLocale::isLatin()` / `=== LATIN_PRIMARY_LANGUAGE` branch that returns a word or a phrase
frame is deleted, and the gettext call of the other branch serves Latin too. Branches that pick a Latin *form*
(weekday names, ordinals, month names from `LatinUtils`) stay, as the spec rules. One new whole phrase replaces the
"Second Sunday of Easter *or* Divine Mercy Sunday" glue.

**Tech Stack:** PHP 8.4, gettext (`_()`, `pgettext()`), PHPUnit 12, xgettext/msgmerge/msgfmt.

**Spec:** `docs/superpowers/specs/2026-12-20-latin-gettext-and-common-phrases-design.md` (section "PR 3 onward").

## Global Constraints

- Latin wording follows the printed source; the old hard-coded tables and the old catalogue give way to it. Every
  changed Latin value is listed in the PR with its source (spec anti-goal: the golden masters show exactly those
  changes and no others).
- Forms stay in `LatinUtils` (weekday names, ordinals, months); only words and phrase frames move to the catalogue.
- Non-Latin output must not change, in any language.
- A test that renders Latin uses `GettextLocaleTrait` (`useGettextLocale(LitLocale::LATIN)`, `restoreGettextLocale()`
  in `tearDown()`).
- Template regeneration, exactly as CI: `xgettext --from-code=UTF-8 --add-comments='translators:'
  --keyword="pgettext:1c,2" -o i18n/litcal.pot $(git ls-files '*.php' ':!phpunit_tests')`, then for every
  `i18n/*/LC_MESSAGES/litcal.po`: `msgmerge -q --update --no-fuzzy-matching --backup=none` and `msgfmt -c -o …mo`.
- Weblate `api-strings` is locked while the PR is open.
- Out of scope (rulings): the Ambrosian temporale's bilingual Latin/Italian names (source texts, tied to #1221 and the
  2026 *editio altera*); `EasterHandler`'s Latin date strings and `LocaleDateFormatter` (date forms); the English
  country name in the Latin "Found Missals for region" message (ICU has no Latin region names); the `"%s Decembris"` /
  `"%s Ianuarii"` date forms in `FerialEventNameGenerator`; Latin Sunday names in the temporale source data.

## Latin values and their sources

MR = Missale Romanum, editio typica tertia (2002), text extract in the scratchpad (`mr2002.txt`).

| msgid                                                | Latin now (hard-coded / catalogue)                           | Latin after                                                 | Source                                                          |
|------------------------------------------------------|--------------------------------------------------------------|-------------------------------------------------------------|-----------------------------------------------------------------|
| `of the %s Week of Easter`                           | Hebdomadæ %s Temporis Paschali                               | Hebdomadæ %s Paschæ                                         | MR "Dominica II Paschæ"; "Temporis Paschali" is not Latin       |
| `of the %s Week of Ordinary Time`                    | Hebdomadæ %s Temporis per annum                              | Hebdomadæ %s per annum                                      | MR heading "HEBDOMADA I « PER ANNUM »"                          |
| `%s Day of the Octave of Christmas`                  | Dies %s Octavæ Nativitatis                                   | Dies %s infra octavam Nativitatis Domini                    | MR "De V die infra octavam Nativitatis Domini"                  |
| `after Ash Wednesday`                                | post Feria IV Cinerum                                        | post Cineres                                                | MR "Feria quinta post Cineres", "Sabbato post Cineres"          |
| `%s of Holy Week`                                    | %s Hebdomadæ Sanctæ                                          | %s Hebdomadæ sanctæ                                         | MR "FERIA II HEBDOMADÆ SANCTÆ"; n. 59 "Hebdomadæ sanctæ"        |
| `%s within the Octave of Easter`                     | %s infra Octavam Paschæ                                      | %s infra octavam Paschæ                                     | MR "FERIA II INFRA OCTAVAM PASCHÆ"; "Dies infra octavam Paschæ" |
| `Saturday Memorial of the Blessed Virgin Mary`       | Memoria Sanctæ Mariæ in Sabbato                              | Memoria sanctæ Mariæ in sabbato                             | MR, IGMR n. 378                                                 |
| `%s or Divine Mercy Sunday` (new)                    | %s vel Dominica Divinæ Misericordiæ                          | %s seu de divina Misericordia                               | MR "DOMINICA II PASCHÆ seu de divina Misericordia"              |
| `Masses and Prayers for Various Needs and Occasions` | (catalogue) Missae et Precationes …                          | MISSÆ ET ORATIONES PRO VARIIS NECESSITATIBUS VEL AD DIVERSA | MR section title; today's hard-coded output                     |
| the 54 Masses for various needs (`translate()`)      | catalogue: retranslations from English                       | `LitMassVariousNeeds::LATIN`, i.e. MR titles                | 52 of 54 verbatim in MR; "aeris" (not "æris") per MR            |
| `Our Lord Jesus Christ, The Eternal High Priest`     | hard: Domini Nostri Iesu Christi Summi et Aeterni Sacerdotis | unchanged (hard-coded value)                                | no printed source at hand: keep today's output, flag it         |
| `YEAR`, `Vigil Mass`, `or`                           | ANNUM, Missa in Vigilia, vel                                 | unchanged                                                   | catalogue already equals the hard-coded value                   |

Two values the table leaves as they are: "Hebdomadæ %s Adventus" and "Hebdomadæ %s Quadragesimæ" (agree with MR).
The US-only Mass "For Giving Thanks to God for the Gift of Human Life" has no Latin text: its Latin msgstr is the
English, as the hard-coded table has it.

"Die Domini" (the coinciding Sunday's label) becomes `LatinUtils::LATIN_DAYOFTHEWEEK[0]` ("Dominica"), the weekday
form the other languages also get from their date formatter. It is the grammatical subject in "praevalet %s '…'", where
"Die Domini" (ablative) was wrong.

The four Doctor decrees' Latin names in `decrees/i18n/la.json` already equal what the Latin branch builds (checked for
StTeresaJesus, StCatherineSiena, StThereseChildJesus, StIrenaeus): that branch goes with no output change.

## Review Focus

1. A non-Latin request after a Latin one in the same worker gets its own language, for the new Divine Mercy phrase
   (Task 2 test `testDivineMercyPhraseAfterLatinReadsItsOwnLanguage`).
2. Every non-Latin catalogue renders the new `%s or Divine Mercy Sunday` exactly as the old glue did (Task 2 test
   `testDivineMercyPhraseMatchesTheOldGlueInEveryLanguage`).
3. `/temporale` (`FerialEventNameGenerator`) and `/calendar` (`CalendarHandler`) name the same ferial `event_key`
   differently in Latin: today "Dies Quinta infra Octavam Nativitatis" vs "Dies Quintus Octavæ Nativitatis" (Task 3
   test `testGeneratorMatchesTheCalendarForEveryFerialKey`).
4. A Mass for various needs with two formularies keeps its "; vel " join (Task 1 test
   `testTwoMassesJoinWithVel`).
5. The Ambrosian golden masters do not change (Task 2, Step 8).

---

### Task 1: Masses for various needs and the "or" joins

**Files:**

- Modify: `src/Enum/LitMassVariousNeeds.php` (`fullTranslate()`, delete `LATIN` after moving its values into the test)
- Modify: `src/Models/DerivesLiturgicalFieldsTrait.php:160-175`, `src/Utilities.php:449`
- Modify: `i18n/la/LC_MESSAGES/litcal.po` (+ `.mo`)
- Test: `phpunit_tests/Enum/LitMassVariousNeedsLatinTest.php` (create)

**Interfaces:**

- Produces: `LitMassVariousNeeds::fullTranslate(): string` (no parameter). Callers: `DerivesLiturgicalFieldsTrait` only
  (grep for others and update them).

- [ ] **Step 1: Write the failing test** `LitMassVariousNeedsLatinTest` (uses `GettextLocaleTrait`):
  - `testEveryMassReadsTheMissalTitleFromTheCatalogue`: data provider over every case, with the expected Latin copied
    from `LitMassVariousNeeds::LATIN` before it is deleted, except `AD_POSTULANDAM_AERIS_SERENITATEM` ⇒
    `'Ad postulandam aeris serenitatem'`. Asserts `$case->translate()` under Latin.
  - `testTheHeadingIsTheMissalSection`: `LitMassVariousNeeds::PRO_ECCLESIA->fullTranslate()` under Latin ===
    `'MISSÆ ET ORATIONES PRO VARIIS NECESSITATIBUS VEL AD DIVERSA: Pro Ecclesia'`.
  - `testEnglishIsUnchanged`: under `en`, `PRO_ECCLESIA->fullTranslate()` ===
    `'Masses and Prayers for Various Needs and Occasions: For the Church'`.
  - `testTwoMassesJoinWithVel`: `Utilities::parseColorToString` is not the join for Masses; assert through the model
    that sets `common_lcl` (find the smallest public path in `DerivesLiturgicalFieldsTrait`'s users; a `LiturgicalEvent`
    built with `[PRO_ECCLESIA, PRO_PAPA]` as common) that Latin `common_lcl` ===
    `'MISSÆ … AD DIVERSA: Pro Ecclesia; vel MISSÆ … AD DIVERSA: Pro Papa'` (full strings).
- [ ] **Step 2: Run it.** `vendor/bin/phpunit phpunit_tests/Enum/LitMassVariousNeedsLatinTest.php` — Expected: FAIL
  (catalogue retranslations, `fullTranslate()` signature).
- [ ] **Step 3: Implement.** `fullTranslate(): string` returns `_('Masses and Prayers for Various Needs and
  Occasions') . ': ' . $this->translate()`; delete `LATIN`; the trait calls `$item->fullTranslate()` and both joins use
  `_('or')` (keep the translator comments). Set the Latin msgstrs (by msgctxt + msgid, as `translate()` emits them) to
  the test's values, and the heading's to the value above; compile the `.mo`.
- [ ] **Step 4: Run** the new test and `vendor/bin/phpunit phpunit_tests/Enum phpunit_tests/Models` — Expected: PASS.
- [ ] **Step 5: Commit** `feat(i18n): Masses for various needs read their Missal titles from the Latin catalogue`.

### Task 2: Calendar labels (CalendarHandler, LiturgicalEventCollection, RomanTemporale)

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (Eternal High Priest ~2759; Advent ~2980; Christmas octave ~3040; Lent
  ~3127; after Ash Wednesday ~3152; Doctor rename ~3885; Easter ~4262; Ordinary Time ~4340 and ~4390; Saturday BVM
  ~4435). Leave every `$dayOfTheWeek` branch that reads `LatinUtils`.
- Modify: `src/Models/Calendar/LiturgicalEventCollection.php` (`$this->T` ~197; "Die Domini" ~2309 and ~2624)
- Modify: `src/Models/Calendar/Temporale/RomanTemporale.php:190-205` (Divine Mercy)
- Modify: `i18n/*/LC_MESSAGES/litcal.po` (+ `.mo`), `i18n/litcal.pot`
- Test: `phpunit_tests/I18n/LatinCalendarLabelsTest.php` (create)

**Interfaces:**

- Produces: msgid `'%s or Divine Mercy Sunday'` (translator note: "%s is the name of the Second Sunday of Easter").
  The old msgid `'Divine Mercy Sunday'` disappears if nothing else uses it (grep).

- [ ] **Step 1: Write the failing test** `LatinCalendarLabelsTest` (uses `GettextLocaleTrait`):
  - `testLatinFramesFollowTheMissal`: under Latin, `sprintf(_('of the %s Week of Easter'), 'Secundæ')` ===
    `'Hebdomadæ Secundæ Paschæ'`; likewise for every row of the plan's table that has a msgid (Ordinary Time,
    Christmas octave with `'Quintus'`, `after Ash Wednesday`, Saturday BVM, Divine Mercy with
    `'Dominica II in Paschæ'` ⇒ `'Dominica II in Paschæ seu de divina Misericordia'`, Eternal High Priest ⇒
    `'Domini Nostri Iesu Christi Summi et Aeterni Sacerdotis'`, `YEAR` ⇒ `'ANNUM'`, `Vigil Mass` ⇒ `'Missa in Vigilia'`).
  - `testDivineMercyPhraseMatchesTheOldGlueInEveryLanguage`: for every catalogue folder except `la`, under that locale,
    `sprintf(_('%s or Divine Mercy Sunday'), 'X')` === `'X ' . _('or') . ' ' . _('Divine Mercy Sunday')` as the
    language's `.po` had them before this task — store those expected strings in the test's provider, computed once
    now from the current catalogues.
  - `testDivineMercyPhraseAfterLatinReadsItsOwnLanguage`: Latin, then `it`: the Italian expectation from the provider.
  - `testNoLatinLabelBranchesRemain`: reads the five modified source files and asserts none of these literals is
    present: `'Temporis Paschali'`, `'post Feria IV Cinerum'`, `'Octavæ Nativitatis'`, `'Die Domini'`,
    `'Memoria Sanctæ Mariæ in Sabbato'`, `'Dominica Divinæ Misericordiæ'`, `'Summi et Aeterni Sacerdotis'`,
    `'et Ecclesiæ doctoris'`, `'Missa in Vigilia'`, `'Hebdomadæ %s'`.
- [ ] **Step 2: Run it.** Expected: FAIL (catalogue values, new msgid missing, literals present).
- [ ] **Step 3: Implement.** Delete the Latin branches, keeping the gettext side; the Divine Mercy name becomes
  `sprintf(_('%s or Divine Mercy Sunday'), $easter2Name)`; "Die Domini" becomes the Latin weekday form
  (`LatinUtils::LATIN_DAYOFTHEWEEK[0]` for Latin, the formatter's weekday otherwise), in one private helper used by both
  sites; the Doctor rename uses `$doctorDecreeLiturgicalEvent->name` for every language.
- [ ] **Step 4: Catalogues.** Regenerate the template (Global Constraints), merge into every `.po`. Fill the new msgid in
  every language from the provider's strings with `%s` in place of `X` (Latin: the table's value), set the Latin
  msgstrs of the table, compile every `.mo`.
- [ ] **Step 5: Run** the new test, `vendor/bin/phpunit phpunit_tests/Enum phpunit_tests/I18n`, `composer analyse` —
  Expected: PASS.
- [ ] **Step 6: Commit** `feat(i18n): calendar labels read their Latin from the catalogue, in the Missal's wording`.
- [ ] **Step 7: Regenerate the golden masters.** `rm -rf engineCache && vendor/bin/phpunit --group golden-master-generate
  phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`.
- [ ] **Step 8: Audit the diff.** Only Latin fixtures change; only `name` values of the table's weekday frames, the
  Saturday memorial, Divine Mercy Sunday, `common_lcl` of Masses for various needs (Task 1), and messages where "Die
  Domini" becomes "Dominica" or those names appear. `ambrosian-2025.json` and `diocese-milano-ambrosian-2025.json`
  unchanged. Any other change is a finding: stop and rule.
- [ ] **Step 9: Commit** `test: Latin golden masters follow the Missal's wording`.

### Task 3: FerialEventNameGenerator agrees with the calendar

**Files:**

- Modify: `src/FerialEventNameGenerator.php` (the Latin branches of Advent, Christmas octave, after Epiphany, after Ash
  Wednesday, Lent, Easter octave, Easter, Ordinary Time, Holy Week; `LATIN_ORDINALS_GENITIVE` / `LATIN_ORDINALS_DAY`)
- Test: `phpunit_tests/FerialEventNameGeneratorConsistencyTest.php` (create)

**Interfaces:**

- Consumes: the catalogue values of Task 2.

- [ ] **Step 1: Write the failing test** `testGeneratorMatchesTheCalendarForEveryFerialKey`: for each Latin golden
  master (`general-2024.json`, `nation-VA-2025.json`), every `litcal` entry whose `event_key` matches the generator's
  patterns except `AdventWeekdayDec*`, `ChristmasWeekdayJan*`, `DayAfterEpiphanyJan*` (date forms, out of scope):
  `(new FerialEventNameGenerator('la'))->generateName($key)` === the fixture's `name`. Set `Router::$apiFilePath` to
  the project root first. The fixtures are the ones Task 2 regenerated.
- [ ] **Step 2: Run it.** Expected: FAIL on the Christmas octave ("Quinta" vs "Quintus") and the frames.
- [ ] **Step 3: Implement.** Delete the frame branches; ordinals come from `Utilities::getOrdinal()` with
  `LatinUtils::LATIN_ORDINAL_FEM_GEN` (weeks) or `LatinUtils::LATIN_ORDINAL` (Christmas octave days), `ucfirst`ed, as in
  `CalendarHandler`; delete the generator's own ordinal tables. Weekday names keep `LatinUtils::LATIN_DAYOFTHEWEEK`.
- [ ] **Step 4: Run** the test and `vendor/bin/phpunit phpunit_tests/Handlers/TemporaleHandlerTest.php` (if present) —
  Expected: PASS.
- [ ] **Step 5: Commit** `fix(temporale): Latin ferial names agree with the calendar`.

### Task 4: Spec and verification

**Files:**

- Modify: the spec's "PR 3 onward" section

- [ ] **Step 1: Spec.** "Group 2 and group 3 are done", with the out-of-scope rulings above.
- [ ] **Step 2: Verify.** `composer analyse`, `composer lint`, then `composer test:isolated` in the background — Expected:
  no failures.
- [ ] **Step 3: Commit** `docs(spec): groups 2 and 3 are done`.
- [ ] **Step 4 (after merge):** in the wiki's Locales and gettext page, mark both remaining rows done and narrow the
  "Code that still asks `LitLocale::isLatin()`" sentence to the date forms.
