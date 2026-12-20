# Latin labels for grade, colour and season through gettext — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `LitGrade`, `LitColor` and `LitSeason` read their Latin labels from the Latin catalogue, like every other
language, with the wording of the printed Missal.

**Architecture:** Since #1223 a Latin request reads `i18n/la/LC_MESSAGES/litcal.po` through `LocaleConfigurator`. The
three enums still branch on `LitLocale::isLatin()` and return hard-coded Latin. This PR deletes those branches and puts
the Latin in the catalogue instead, corrected to the Missale Romanum where the two disagree.

**Tech Stack:** PHP 8.4, gettext, PHPUnit 12, golden-master fixtures.

**Spec:** `docs/superpowers/specs/2026-12-20-latin-gettext-and-common-phrases-design.md`, section "PR 3 onward", group 1.
The spec expected identical Latin output. The user's later rule overrides it: liturgical texts match the printed source,
so where the table and the source differ, the source wins and the Latin golden masters change. Task 3 records this in
the spec.

## Global Constraints

- Latin wording comes from the Missale Romanum, editio typica tertia (2002): Institutio Generalis n. 346 for colours,
  the Normae universales de anno liturgico and the Tabula dierum liturgicorum for grades and seasons. Where the Missal
  has no term, the ruling is recorded in this plan and in the PR body.
- Only `la` changes in the catalogues. Weblate's api-strings component is locked while the PR is open. After the merge,
  check the `weblate` branch before unlocking: the template-update add-on runs even while the component is locked.
- `LitGrade::i18n()` keeps its signature (`$locale`, `$html`, `$abbreviate`): about forty callers pass the request's
  locale, which is the one gettext is set to.
- Latin catalogue values, decided from the sources:

| msgid                                        | Latin                                                 | Source                                                                                         |
|----------------------------------------------|-------------------------------------------------------|------------------------------------------------------------------------------------------------|
| weekday / w                                  | feria / f                                             | Tabula; abbreviation as the table had it                                                       |
| commemoration / m*                           | commemoratio / m*                                     | Tabula; abbreviation as the table had it                                                       |
| optional memorial / m                        | memoria ad libitum / m                                | Normae n. 14, Tabula ("memoriæ ad libitum")                                                    |
| Memorial / M                                 | Memoria obligatoria / M                               | Tabula                                                                                         |
| FEAST, FEAST OF THE LORD, SOLEMNITY          | FESTUM, FESTUM DOMINI, SOLLEMNITAS                    | Tabula                                                                                         |
| celebration with precedence over solemnities | celebratio altioris ordinis quam sollemnitatis        | no printed term; the table's wording is kept                                                   |
| green, purple, white, red, rose, black       | viridis, violaceus, albus, ruber, rosaceus, niger     | IGMR n. 346                                                                                    |
| morello (Ambrosian)                          | violaceus                                             | Missale Ambrosianum 1981, n. 321 d (PDF p. 56); the rite never uses the Roman purple           |
| Advent, Christmas, Ordinary Time             | Tempus Adventus, Tempus Nativitatis, Tempus per annum | Missal headings                                                                                |
| Lent                                         | Tempus Quadragesimæ                                   | Missal heading (the table's "Quadragesima" was wrong)                                          |
| Easter Triduum                               | Sacrum Triduum paschale                               | Missal heading                                                                                 |
| Easter                                       | Tempus paschale                                       | Missal heading                                                                                 |
| After Epiphany, After Pentecost (Ambrosian)  | Tempus post Epiphaniam, Tempus post Pentecosten       | not in MA 1981, where these weeks are "tempus « per annum »" (n. 43); to check against MA 2026 |

## Ambrosian sources

In the Ambrosian rite the Italian edition is the authority and the Latin is its translation. The Latin of the edition in
force is the Missale Ambrosianum editio altera (Centro Ambrosiano, 2026, ISBN 9788868948627), which replaced the 1981
Latin; the project has no copy of it yet. The 1981 edition, saved with its OCR text in the user's
`Documents/LitCal/Ambrosian Missals` folder, stands in for it: n. 321 d gives "Color violaceus" for Advent and Lent, and
the rite's colours (`AmbrosianRiteProfile::colors()`) never include the Roman purple, so no calendar shows two colours
both called "violaceus". The seasons after Epiphany and after Pentecost came with the 2024 reform, so the 1981 book
cannot name them; the plan keeps the descriptive "Tempus post …". All three values are provisional until checked against
the 2026 edition, and the PR says so.

## Review Focus

1. A Latin `/calendar` response: every `color_lcl`, `grade_lcl`, `grade_abbr` and `liturgical_season_lcl` is Latin,
   none English (a msgid missing from `la.po` would fall through to English silently).
2. A Latin `/events` response: same fields, same Latin (a different handler, configured separately).
3. The HTML grade forms (`<i>…</i>`, the `$html` flag) are unchanged around the new values.
4. The Ambrosian calendar in Latin: morello reads "violaceus", and the two Ambrosian seasons read Latin.
5. A non-Latin request after a Latin one in the same worker: its own language, never Latin.

---

### Task 1: The enums read Latin from the catalogue

**Files:**

- Modify: `src/Enum/LitGrade.php`, `src/Enum/LitColor.php`, `src/Enum/LitSeason.php`
- Modify: `i18n/la/LC_MESSAGES/litcal.po`, `i18n/la/LC_MESSAGES/litcal.mo`
- Test: `phpunit_tests/Enum/LitGradeTest.php`, `LitColorTest.php`, `LitColorAmbrosianTest.php`, `LitSeasonTest.php`

- [ ] **Step 1:** Change the Latin assertions in the four tests to the table above, each under
  `GettextLocaleTrait::useGettextLocale('la')` (and once with `la_VA`), restoring in `tearDown()`. Add
  `testEveryLatinLabelComesFromTheCatalogue`: for every case of the three enums, the Latin label differs from the
  English one (catches a missing `la.po` entry).
- [ ] **Step 2:** Run the four tests. Expected: FAIL on violaceus/rosaceus, Tempus Quadragesimæ and the other changed
  values.
- [ ] **Step 3:** Delete every `$isLatin` branch in the three enums, leaving `_('…')`. The unreachable "invalid value"
  arm of `LitGrade` keeps its English literal. Remove imports left unused.
- [ ] **Step 4:** Set the `la.po` entries to the table, then `msgfmt -c -o i18n/la/LC_MESSAGES/litcal.mo …`.
- [ ] **Step 5:** Run the four tests and `composer analyse`. Expected: PASS, no errors.
- [ ] **Step 6:** Commit `feat(i18n): grade, colour and season read their Latin from the catalogue`.

### Task 2: Golden masters

- [ ] **Step 1:** `rm -rf engineCache && vendor/bin/phpunit --group golden-master-generate
  phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`.
- [ ] **Step 2:** Check with a script that only the Latin fixtures changed, only in `color_lcl`, `grade_lcl`,
  `grade_abbr`, `liturgical_season_lcl` and messages that embed a grade, and only to the table's values.
- [ ] **Step 3:** Commit `test: Latin golden masters use the Missal's wording for grade, colour and season`.

### Task 3: Spec, suite, PR

- [ ] **Step 1:** In the spec's "PR 3 onward" section, replace "proving identical Latin output" with the source rule,
  and record the morello and Ambrosian-season rulings.
- [ ] **Step 2:** `composer test:isolated`. Expected: no failures.
- [ ] **Step 3:** Lock Weblate api-strings, push, open the PR against `development`, listing the source for each changed
  Latin value.
