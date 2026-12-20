# Latin through gettext, and whole-phrase commons — design

Date: 2026-12-20. Status: approved approach, design for review.

## Why

Two problems with one root.

1. **"From the Common of …" cannot be translated in every language.** `LitCommons::fullTranslate()` builds the
   label from four pieces: `_('From the Common')`, a glue word (`pgettext('(SING_FEMM)', 'of the')`, `(PLUR_FEMM) of`,
   `(PLUR_MASC) of`, `(SING_MASC) of the`), the common's name (`_('Martyrs')`) and an optional `': ' . _('For One Martyr')`.
   That works only where a separate word sits between the two nouns. Croatian has no translation for the glue, so
   gettext falls back to the English word and the API prints "Iz Zajedničkog **of** Mučenici"; Hungarian translated the
   glue as best it could and gets "Az Általános **nak** Vértanúk". Both languages mark the relation on the noun itself.
2. **Latin never uses gettext.** `LocaleConfigurator::configure()` resets the process to `setlocale(LC_ALL, 'C')` for
   Latin, and glibc ignores every catalogue while `LC_MESSAGES` is `C` (also `C.UTF-8`, tested on glibc 2.39). So all
   Latin output comes from hard-coded tables and `isLatin()` branches, the Latin translations on Weblate are never
   read (Latin calendars show their messages in English: see the `ambrosian-2025` golden master), and the glue strings
   had to be tagged "Latin: leave empty!", which Weblate handles badly because it wants every string translated.

The goal is that every language, Latin included, is translated in Weblate the same way, with no string that must be
left empty, and that the Latin special cases in the code shrink to what is genuinely grammar, not translation.

## Goals

- Latin requests read `i18n/la/LC_MESSAGES/litcal.mo` like any other language.
- "From the Common of X" is one translatable phrase per general common, so each language writes it in its own grammar.
- The four glue strings disappear from the API catalogue; no API string carries "leave empty" or "do not translate".
- The hard-coded Latin label branches move to the catalogue, one group per PR, each verified by golden masters.
- A wiki page documents the final setup for future maintainers and translators.

## Non-goals

- `LatinUtils` stays: months, weekdays and ordinals must be declined ("hebdomadæ primæ", "Dominica II") and ICU has no
  Latin. The Latin ferial names built from them stay in code.
- Event names are not affected: they come from the Latin data files (`i18n/la.json`), not gettext.
- Defaulting to `la` when no locale is requested (handlers, `CalendarParams`, `EventsParams`) is not a translation and
  stays.
- No change to dates or numbers: dates use ICU `IntlDateFormatter` (independent of `setlocale`) plus `LatinUtils` for
  Latin, numbers are plain digits.

## Anti-goals

- A Latin response that silently turns English where it used to be Latin. Every Latin string that a removed branch
  used to produce must be present in `la/litcal.po` before the branch goes, and the golden masters must show the same
  Latin text, except where the PR corrects a value to the printed source: each such change is listed in the PR with
  its source, and the golden masters show exactly those changes and no others.
- Weblate and the repository's `.po` files diverging, or a PR's `.po` edits being overwritten by a Weblate push.

## Approaches considered

| Approach                                                          | Trade-off                                                                                                     | Decision |
|-------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------|----------|
| Whole phrase per general common ("From the Common of Martyrs")    | Seven strings instead of one pattern; each language writes correct grammar; glue disappears                   | chosen   |
| Template with placeholder ("From the Common of %s")               | Fewer strings, but the inserted name cannot change case, so Croatian and Hungarian stay wrong                 | rejected |
| Let translators mark the glue as empty                            | Smallest change, keeps the "leave empty" workaround and still wrong in Croatian and Hungarian                 | rejected |
| Latin through gettext (switch only `LC_MESSAGES`)                 | Latin becomes an ordinary Weblate language and its branches can be removed; Latin messages change all at once | chosen   |
| Keep Latin hard-coded, put the seven Latin phrases in a PHP table | No runtime change, but Weblate keeps carrying Latin strings the API never reads                               | rejected |

## Design

### PR 1 — Latin through gettext (API)

- `LocaleConfigurator::configure()`, Latin branch: keep `setlocale(LC_ALL, 'C')` (numbers, time, ctype unchanged),
  then `setlocale(LC_MESSAGES, [...])` with installed UTF-8 locales (`en_US.UTF-8`, `en_US.utf8`, then any other
  candidate the builder finds reliable), and `putenv('LANGUAGE=la')`. Tested: with `LC_MESSAGES=en_US.UTF-8` and
  `LANGUAGE=la`, `_('Vigil Mass')` returns "Missa in Vigilia" while `LC_NUMERIC` and `LC_TIME` stay `C`.
- If no candidate locale can be set, fall back to today's behaviour (English messages for Latin), never an error, and
  log a warning once. This holds only while every Latin label is still hard-coded: messages were English before, so
  nothing turns English. The first PR that removes a Latin branch (PR 2, which removes `LitCommon::LATIN`) changes the
  fallback to a `ServiceUnavailableException`, as for any other language whose system locale is missing, because from
  then on an English fallback would produce exactly the silent Latin-to-English change the anti-goals rule out. (Decided
  in review of PR 1.)
- Every route that renders gettext strings for Latin must go through `configure()`. Checked: `CalendarHandler`,
  `EventsHandler` and `FerialEventNameGenerator` already do, so they pick the change up. `EasterHandler` calls
  `setlocale()` itself but renders no gettext strings (its Latin months come from `LatinUtils`), so it stays as is.
- Untranslated Latin strings fall back to English, as in every other language.
- Latin golden masters are regenerated. Their diff is the list of Latin strings that now appear (mostly messages).
  Reviewing them is part of PR 1's acceptance, so the golden masters never record unreviewed Latin: the strings are
  corrected on Weblate first, Weblate's changes are flushed into `development` (see "Weblate procedure"), the PR branch
  merges `development`, and only then are the golden masters regenerated. (Decided during the design review.)
- The Docker image installs `locales-all`; production already requires installed system locales for every other
  language, so `en_US.UTF-8` is present. The PR notes this as a deploy precondition.
- Tests: a Latin `LocaleConfigurator` test asserting a known catalogue string comes back in Latin, that `LC_NUMERIC`
  and `LC_TIME` stay `C`, and that the next non-Latin request in the same process is unaffected (persistent workers).

### PR 2 — whole-phrase commons (API)

- `LitCommon` gains one method returning the full phrase for each general common, with a translators' note:
  `_('From the Common of the Dedication of a Church')`, `_('From the Common of the Blessed Virgin Mary')`,
  `_('From the Common of Martyrs')`, `_('From the Common of Pastors')`, `_('From the Common of Doctors of the Church')`,
  `_('From the Common of Virgins')`, `_('From the Common of Holy Men and Women')`. The English follows The Roman Missal
  (2011), so "Doctors" becomes "Doctors of the Church". `LitCommon::translate()` returns this phrase for a general
  common, so the bare names ("Martyrs") leave the catalogue: nothing prints them.
- `LitCommons::fullTranslate()` uses it; the specific part (`': ' . For One Martyr`) stays.
- Alternatives follow the Missal: Missale Romanum 2002 prints "De Communi martyrum: pro virgine martyre, vel de
  Communi virginum: pro una virgine", a comma and a lowercase continuation. Case cannot be changed in code (German
  capitalises nouns), so `LitCommon` gains a second method with seven continuation phrases, `_('or from the Common of
  Martyrs')` and so on, and the separator before them is translatable (`pgettext`, English and Latin `', '`). English
  reads "From the Common of Martyrs: For a Virgin Martyr, or from the Common of Virgins: For One Virgin". In Latin the
  specific commons are lowercase after the colon ("pro uno martyre"), as printed. (Decided with the user while
  implementing PR 2.)
- `LitCommon::possessive()` and its four `pgettext` strings are removed; so are the Latin branches in `LitCommons`
  (`'De Commune'`, `'vel'`, `getPossessive()`, and `i18n()`'s Latin path for the general commons once their phrases
  are in the catalogue). The specific commons ("Pro uno martyre") move to the catalogue in the same PR, since
  `fullTranslate()` is their only Latin consumer; the builder confirms that before removing `LitCommon::LATIN`.
- Translations are pre-filled in the same PR so nothing regresses:
  - every language except Croatian, Hungarian, Latin and Italian gets `From the Common` + glue + name, exactly as it
    renders today, with "; " before an alternative, so its golden masters stay identical. Each is listed in the PR for
    a translator to bring into line with its own Missal on Weblate. (Decided during the design review; Italian was
    moved to the next item while implementing, under the rule that liturgical texts match the printed source.)
  - Croatian, Hungarian, Latin and Italian are written fresh. Italian follows the Messale Romano 2020 ("Dal Comune dei
    martiri: per una vergine martire, o dal Comune delle vergini: per una vergine"). Latin follows the Missale Romanum 2002: "De Communi
    dedicationis ecclesiæ", "De Communi beatæ Mariæ Virginis", "De Communi martyrum", "De Communi pastorum",
    "De Communi doctorum Ecclesiæ", "De Communi virginum", "De Communi sanctorum". This corrects today's "De Commune",
    "Doctorum" and "Sanctorum et Sanctarum".
- `.pot`, every `.po` and the compiled `.mo` files are updated in the PR, following the Weblate procedure below.
- Golden masters: identical text in every language except Croatian, Hungarian, Latin, Italian and English. Croatian,
  Hungarian and Latin change to the new phrases; Italian and English change to their Missals' wording (the comma and
  lowercase continuation, Italian's lowercase names and specific commons, English's "Doctors of the Church"), following
  the rule that liturgical texts match the printed source. `LitCommonsLatinFormsTest` is updated to the new Latin.

### Weblate procedure (PRs that edit `i18n/`)

Weblate's `api-strings` component reads from `development` and pushes its commits to the `weblate` branch, which reaches
`development` through a pull request. The builder runs these steps with `wlc` / `weblate-api`:

1. Commit and push Weblate's pending changes (`weblate-api commit-push`), and merge the resulting `weblate` pull request
   into `development` if there is one.
2. Lock the `api-strings` component, so no translation lands while the PR is open.
3. Branch from (or merge) the updated `development`, edit `i18n/`, open the PR.
4. After the PR merges, have Weblate pull `development` and unlock the component.

### PR 3 onward — remove the remaining Latin label branches (API)

One PR per group, each adding the Latin translations to `la/litcal.po` and regenerating the golden masters. Latin
output is not held identical: where the old hard-coded Latin and the printed source differ, the source wins (the rule
that liturgical texts match the printed books), and the PR lists the source of every changed value. For the Ambrosian
rite the source is the Latin translation of the Italian edition in force, the Missale Ambrosianum editio altera
(Centro Ambrosiano, 2026, ISBN 9788868948627), which replaced the 1981 Latin. The project has no copy of it yet, so
Ambrosian Latin is taken from the 1981 edition where it has the term, and otherwise ruled in the PR; both are
provisional until checked against the 2026 book.

Group 1 is done, except the coinciding event's "Die Domini", a single label that moves with group 3: the tables had
"purpura", "rosea", "Tempus Quadragesima", "Triduum Paschale" and "Tempus Paschale" where the Missale Romanum has
"violaceus", "rosaceus" (IGMR n. 346), "Tempus Quadragesimæ", "Sacrum Triduum paschale" and "Tempus paschale"; the
Ambrosian morello is "violaceus" (Missale Ambrosianum 1981, n. 321 d).

1. `LitGrade`, `LitColor`, `LitSeason` Latin tables, and the coinciding event's `grade_lcl` in
   `LiturgicalEventCollection`.
2. The `'vel'` / `_('or')` joins in `Utilities::parseColorToString()` and `DerivesLiturgicalFieldsTrait`.
3. Single labels in `CalendarHandler` and `LiturgicalEventCollection`: "Die Domini", the Eternal High Priest's name,
   "et Doctor", "post Feria IV Cinerum".

Groups 2 and 3 are done, in one PR, with the weekday frames of `CalendarHandler` and `FerialEventNameGenerator`, which
also hard-coded Latin, and the Masses for various needs, whose catalogue Latin had been retranslated from the English.
Corrected to the Missale Romanum (2002): "Hebdomadæ %s Paschæ" (the table's "Temporis Paschali" was not Latin),
"Hebdomadæ %s per annum", "Dies %s infra octavam Nativitatis Domini", "post Cineres", "Memoria sanctæ Mariæ in
sabbato" (n. 378), "… seu de divina Misericordia", and the Missal's titles of the Masses for various needs. "Die
Domini" became the weekday form "Dominica". What still branches on Latin is the forms in `LatinUtils` (weekdays,
ordinals, months) and the code that uses them, by design; besides that, the Ambrosian temporale's bilingual source
names (with #1221 and the 2026 editio altera), the Latin dates of `/easter`, and the English country name in the Latin
"Found Missals for region" message (ICU has no Latin region names).

### Frontend and Alexa Newsbrief

`LiturgicalCalendarFrontend/src/LitCommon.php` and `AmazonAlexa-newsbrief/src/Enum/LitCommon.php` copy the glue
pattern and its four strings. Each gets the PR 2 change (whole phrases, glue removed, translations pre-filled) as its
own PR, after the API's. Whether their Latin also moves to gettext is decided per repository once the API is done.

### Wiki page

When the API work is merged, a dedicated page in `LiturgicalCalendarAPI.wiki` documents the final setup: how a
request's locale reaches gettext (`LocaleConfigurator`, `LANGUAGE`, the `LC_MESSAGES` switch for Latin and why), where
catalogues live and how Weblate syncs them, the rule that composed labels are whole translatable phrases rather than
glued fragments, what stays in `LatinUtils` and why, and the deploy precondition on installed locales.

## Left to the builder

- The exact fallback list of `LC_MESSAGES` candidates, and where the one-time warning is logged.
- Method and test names.
- How the `.po` pre-fill is generated (a one-off script is fine; it is not committed unless useful again).
