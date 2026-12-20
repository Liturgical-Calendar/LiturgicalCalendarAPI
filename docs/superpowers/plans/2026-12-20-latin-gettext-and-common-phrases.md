# Latin through gettext, and whole-phrase commons — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Latin requests read the Latin gettext catalogue (PR 1), and "From the Common of X" becomes one translatable
phrase per general common with the glue strings removed (PR 2).

**Architecture:** PR 1 changes only the Latin branch of `LocaleConfigurator::configure()`: `LC_ALL` stays `C`, only
`LC_MESSAGES` is switched to an installed locale so glibc honours `LANGUAGE=la`. PR 2 adds `LitCommon::fromTheCommon()`
and rewrites `LitCommons::fullTranslate()` around it, removing the possessive glue and the Latin tables of `LitCommons`.

**Tech Stack:** PHP 8.4, glibc gettext via PHP `_()`/`pgettext()`, GNU gettext tools (`xgettext`, `msgmerge`, `msgfmt`),
PHPUnit 12, Weblate (`~/.local/bin/weblate-api`, `wlc`).

**Spec:** `docs/superpowers/specs/2026-12-20-latin-gettext-and-common-phrases-design.md`

## Global Constraints

- PR 1 on branch `feat/latin-gettext` (worktree `wt-api-commons`); PR 2 on `feat/common-phrases`, branched from
  `origin/development` after PR 1 is merged. Both target `development`.
- `LC_NUMERIC`, `LC_TIME` and every other category except `LC_MESSAGES` stay `C` for Latin.
- If no `LC_MESSAGES` candidate can be set, Latin behaves as today (English messages), never an error.
- No string in the API catalogue may carry "leave empty" or "do not translate" after PR 2.
- Latin phrases, verbatim from the Missale Romanum 2002: "De Communi dedicationis ecclesiæ", "De Communi beatæ Mariæ
  Virginis", "De Communi martyrum", "De Communi pastorum", "De Communi doctorum Ecclesiæ", "De Communi virginum",
  "De Communi sanctorum".
- English output must not change: the new msgids equal today's English composition.
- Golden masters: never pass `--exclude-group` on the CLI; regenerate with
  `rm -rf engineCache && vendor/bin/phpunit --group golden-master-generate phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`.
- Full suite: `composer test:isolated` (baseline 6 PHPUnit notices, 26 skips). Also `composer analyse`, `composer lint`.
- Weblate steps follow the spec's "Weblate procedure". Merging the `weblate` pull request and the feature PRs needs the
  user's go-ahead; ask, do not merge unasked.
- Never `rm` a variable-built path unguarded; scratch files go in the session scratchpad.

## Review Focus

1. A Latin request followed by a non-Latin one in the same PHP worker: the second must get its own catalogue, not Latin
   (persistent `php -S` and FPM workers). Pinned in Task 1.
2. A non-Latin request followed by a Latin one: `LC_MESSAGES` must not stay on the previous language's locale with
   `LANGUAGE=la` lost. Pinned in Task 1.
3. A Latin string with no Latin translation yet: must come out in English, not empty. Pinned in Task 1.
4. A common with a specific part in Croatian/Hungarian/Latin ("…: Pro uno martyre"): the phrase plus the specific part,
   no stray glue. Pinned in Task 5.
5. Several commons joined with "; or": the join is translated in every locale, Latin "vel" from the catalogue. Pinned in
   Task 5.

---

## PR 1 — Latin through gettext

### Task 1: Switch `LC_MESSAGES` for Latin

**Files:**

- Modify: `src/Services/LocaleConfigurator.php` (Latin branch of `configure()`, `reset()`)
- Test: `phpunit_tests/Services/LocaleConfiguratorTest.php`

**Interfaces:**

- Produces: `LocaleConfigurator::configure('la' | 'la_VA')` leaves `setlocale(LC_MESSAGES, 0)` on an installed UTF-8
  locale and `getenv('LANGUAGE') === 'la'`; `ConfiguredLocale` unchanged (`isLatin` true, `runtimeLocale` `'la'`).
- Produces: `public const LATIN_MESSAGES_LOCALES = ['en_US.UTF-8', 'en_US.utf8', 'en_GB.UTF-8', 'en_GB.utf8'];` on
  `LocaleConfigurator`.

- [ ] **Step 1: Replace `testLatinResetsAndClearsLanguage` and add tests**

```php
public function testLatinReadsTheLatinCatalogue(): void
{
    foreach ([LitLocale::LATIN_PRIMARY_LANGUAGE, LitLocale::LATIN] as $latin) {
        $result = LocaleConfigurator::configure($latin);
        self::assertTrue($result->isLatin);
        self::assertSame('la', getenv('LANGUAGE'));
        self::assertContains(setlocale(LC_MESSAGES, 0), LocaleConfigurator::LATIN_MESSAGES_LOCALES);
        self::assertSame('C', setlocale(LC_NUMERIC, 0));
        self::assertSame('C', setlocale(LC_TIME, 0));
        bindtextdomain('litcal', Router::$apiFilePath . 'i18n');
        textdomain('litcal');
        self::assertSame('Missa in Vigilia', _('Vigil Mass'));
        self::assertSame('No such msgid 7f3a', _('No such msgid 7f3a'));
    }
}

public function testLatinThenFrenchThenLatinDoNotLeak(): void
{
    LocaleConfigurator::configure('la');
    LocaleConfigurator::configure('fr');
    self::assertStringStartsWith('fr', (string) getenv('LANGUAGE'));
    self::assertStringStartsWith('fr_FR', (string) setlocale(LC_MESSAGES, 0));
    LocaleConfigurator::configure('la');
    self::assertSame('la', getenv('LANGUAGE'));
    self::assertContains(setlocale(LC_MESSAGES, 0), LocaleConfigurator::LATIN_MESSAGES_LOCALES);
}
```

`setUp()`/`tearDown()` already save and restore `LANGUAGE` and `LC_ALL`; extend them to `LC_MESSAGES` and restore the
text domain if the test bound it.

- [ ] **Step 2: Run, expect FAIL** — `vendor/bin/phpunit phpunit_tests/Services/LocaleConfiguratorTest.php`
  (LANGUAGE is false, `_('Vigil Mass')` is English).
- [ ] **Step 3: Implement.** In the Latin branch: `setlocale(LC_ALL, 'C')`, then `setlocale(LC_MESSAGES,
  self::LATIN_MESSAGES_LOCALES)`; on success `putenv('LANGUAGE=la')`, otherwise `putenv('LANGUAGE')` and log one warning
  per process (a static flag; channel of your choice through `LoggerFactory`). `\Locale::setDefault('la')` as today.
  Update the class and method docblocks: "reset" no longer means English for Latin.
- [ ] **Step 4: Run, expect PASS**, plus `vendor/bin/phpunit phpunit_tests/Enum/LitLocaleIsLatinTest.php
  phpunit_tests/Handlers/HandlerModelLocaleParityTest.php phpunit_tests/Handlers/AmbrosianLocaleEnforcementTest.php`.
- [ ] **Step 5: Commit** `feat(i18n): read the Latin gettext catalogue for Latin requests`.

### Task 2: Review the Latin strings that now appear, then regenerate the golden masters

**Files:**

- Modify: `phpunit_tests/fixtures/golden-master/*.json` (the 9 `la` fixtures, and any other that changes)
- Scratch: a list of the Latin strings that changed (not committed)

- [ ] **Step 1:** Regenerate the golden masters on the branch. Expected: only the 9 Latin fixtures change. Any other
  fixture changing is a bug in Task 1: stop and fix it.
- [ ] **Step 2:** From the diff, list every string that went from English to Latin (messages and any other field), with
  its msgid, its Latin unit on Weblate (`liturgical-calendar-api%252Fapi-strings/la`), state and target.
- [ ] **Step 3:** Review each against the English source and Latin liturgical usage; correct on Weblate with state 20
  (`weblate-api set-unit <id> '<text>' 20`), checking placeholders match. Record what changed in the scratch list.
- [ ] **Step 4:** Flush Weblate: `weblate-api commit-push liturgical-calendar/liturgical-calendar-api%252Fapi-strings`,
  then ask the user to approve merging the resulting `weblate` pull request; once merged, `git merge origin/development`
  into the branch.
- [ ] **Step 5:** Regenerate the golden masters again; confirm the Latin fixtures now carry the reviewed text and that
  `CalendarGoldenMasterTest` passes. Commit `test: Latin golden masters read the Latin catalogue`.

### Task 3: Verify and open PR 1

- [ ] **Step 1:** `composer test:isolated`, `composer analyse`, `composer lint`. Expected: all green, 6 notices, 26 skips.
- [ ] **Step 2:** Push, open the PR to `development`. Body: the mechanism (only `LC_MESSAGES` switched, why `C` and
  `C.UTF-8` cannot work), the deploy precondition (`en_US.UTF-8` installed; Docker installs `locales-all`), the list of
  Latin strings reviewed, and that PR 2 and the label clean-ups follow. Wait for CodeRabbit and CI; merge only with the
  user's go-ahead.

---

## PR 2 — whole-phrase commons

### Task 4: Prepare Weblate and the branch

- [ ] **Step 1:** After PR 1 is merged: flush Weblate (as Task 2 Step 4, asking before merging the `weblate` PR), then
  lock `api-strings` (`weblate-api post components/liturgical-calendar/liturgical-calendar-api%252Fapi-strings/lock/
  '{"lock": true}'`).
- [ ] **Step 2:** Create `feat/common-phrases` from the updated `origin/development` in `wt-api-commons`.

### Task 5: `LitCommon::fromTheCommon()` and the new `fullTranslate()`

**Files:**

- Modify: `src/Enum/LitCommon.php` (add `fromTheCommon()`, remove `possessive()` and `LATIN`)
- Modify: `src/Models/Calendar/LitCommons.php` (`fullTranslate()`, `i18n()`, remove `getPossessive()`)
- Modify: `src/Services/LocaleConfigurator.php` (the no-locale Latin fallback throws; see Interfaces)
- Test: `phpunit_tests/Models/Calendar/LitCommonsLatinFormsTest.php`, new `phpunit_tests/Models/Calendar/LitCommonsPhrasesTest.php`

**Interfaces:**

- Produces: `LitCommon::fromTheCommon(): string`, valid only for `LitCommon::COMMUNES_GENERALIS` (throws
  `\InvalidArgumentException` otherwise, like `possessive()` did). Returns, with a `/**translators: … */` note each:
  `_('From the Common of the Dedication of a Church')`, `_('From the Common of the Blessed Virgin Mary')`,
  `_('From the Common of Martyrs')`, `_('From the Common of Pastors')`, `_('From the Common of Doctors')`,
  `_('From the Common of Virgins')`, `_('From the Common of Holy Men and Women')`.
- Produces: `LitCommons::i18n(LitCommon $litCommon): string` returns `$litCommon->translate()` for every locale (the
  `$locale` parameter goes; update callers). `fullTranslate(string $locale)` keeps its signature.
- Before removing `LitCommon::LATIN`, `grep -rn "LitCommon::LATIN" src phpunit_tests` must show no other consumer.
- Modify: `src/Services/LocaleConfigurator.php`. With `LitCommon::LATIN` gone, Latin with no candidate
  `LC_MESSAGES` locale throws `ServiceUnavailableException` instead of falling back to English (spec, PR 1, decided in
  review of PR 1). Update `testLatinWithoutACandidateLocaleFallsBackToEnglishAndWarnsOnce` and its fixture to expect
  the exception, RED first.

- [ ] **Step 1: Tests.** `LitCommonsPhrasesTest` runs under a configured locale (`LocaleConfigurator::configure()` +
  `bindtextdomain('litcal', …)`; restore in `tearDown()` as `LocaleConfiguratorTest` does) with a data provider:

  | locale | commons                                                          | expected                                                                             |
  |--------|------------------------------------------------------------------|--------------------------------------------------------------------------------------|
  | `en`   | `[MARTYRUM, PRO_UNO_MARTYRE]`                                    | `From the Common of Martyrs: For One Martyr`                                         |
  | `en`   | `[BEATAE_MARIAE_VIRGINIS]`                                       | `From the Common of the Blessed Virgin Mary`                                         |
  | `la`   | `[MARTYRUM, PRO_UNO_MARTYRE]`                                    | `De Communi martyrum: Pro uno martyre`                                               |
  | `la`   | `[MARTYRUM, PRO_VIRGINE_MARTYRE]`, `[VIRGINUM, PRO_UNA_VIRGINE]` | `De Communi martyrum: Pro virgine martyre; vel De Communi virginum: Pro una virgine` |
  | `hr`   | `[MARTYRUM]`                                                     | `Iz zajedničkog obrasca za mučenike`                                                 |
  | `hu`   | `[MARTYRUM]`                                                     | `A vértanúk közös miséiből`                                                          |
  | `it`   | `[MARTYRUM]`                                                     | today's Italian rendering, copied from the `it_IT` golden master                     |

  Plus: no output in any provider row contains `' of '` unless the locale is `en`; `fromTheCommon()` on
  `PRO_UNO_MARTYRE` throws. Update `LitCommonsLatinFormsTest` to the new Latin (`De Communi`, `vel` from the catalogue)
  and give it the same locale set-up.
- [ ] **Step 2: Run, expect FAIL** (method missing).
- [ ] **Step 3: Implement** `fromTheCommon()` and the new `fullTranslate()`: for each item, `fromTheCommon()` of the
  general common, then `': ' . translate()` of the specific one if present; each later item uses
  `orFromTheCommon()` instead, joined by the translatable separator (see the spec's PR 2 alternatives rule). Keep the
  PROPRIO and NONE early returns, PROPRIO now via `translate()` (`_('Proper')`).
- [ ] **Step 4: Run.** English rows pass now; the `la`/`hr`/`hu`/`it` rows pass after Task 6. `composer analyse` clean.
- [ ] **Step 5: Commit** `feat(i18n): translate "From the Common of …" as whole phrases`.

### Task 6: Catalogue — new phrases, pre-filled; glue removed

**Files:**

- Modify: `i18n/litcal.pot`, `i18n/*/LC_MESSAGES/litcal.po`, `i18n/*/LC_MESSAGES/litcal.mo`

- [ ] **Step 1:** Regenerate the `.pot` exactly as CI does:
  `xgettext --from-code=UTF-8 --add-comments='translators:' --keyword="pgettext:1c,2" -o i18n/litcal.pot $(git ls-files '*.php')`.
  The four `of`/`of the` entries are gone; the seven phrases are present.
- [ ] **Step 2:** `msgmerge --update --no-fuzzy-matching --backup=none` each `.po` against it.
- [ ] **Step 3:** Pre-fill the seven phrases with a scratch script:
  - every locale except `hr`, `hu`, `la`: the translation of `From the Common`, a space, the translation of the glue
    for that common's gender and number, a space, the translation of the common's name, all read from the `.po` as it
    was before Step 2, which is exactly what the API renders today. Review `it`, `es`, `fr`, `pt`, `pt_BR`, `de`, `nl`;
    copy `pl`, `sk`, `vi`, `id` unreviewed and list them for the PR.
  - `la`: the seven phrases from Global Constraints.
  - `hr`: `Iz zajedničkog obrasca za posvetu crkve`, `Iz zajedničkog obrasca za Blaženu Djevicu Mariju`,
    `Iz zajedničkog obrasca za mučenike`, `Iz zajedničkog obrasca za pastire`, `Iz zajedničkog obrasca za crkvene
    naučitelje`, `Iz zajedničkog obrasca za djevice`, `Iz zajedničkog obrasca za svete muževe i žene`.
  - `hu`: `A templomszentelés közös miséjéből`, `A Boldogságos Szűz Mária közös miséiből`, `A vértanúk közös
    miséiből`, `A pásztorok közös miséiből`, `Az egyháztanítók közös miséiből`, `A szüzek közös miséiből`,
    `A szentek közös miséiből`.
  - Croatian and Hungarian are listed in the PR for a native speaker's review.
- [ ] **Step 4:** `msgfmt -c -o …/litcal.mo …/litcal.po` for every locale; `msgfmt -c` must report no errors.
- [ ] **Step 5:** Run `LitCommonsPhrasesTest` and `LitCommonsLatinFormsTest`: all rows PASS.
- [ ] **Step 6: Commit** `feat(i18n): whole-phrase commons in every catalogue; drop the glue strings`.

### Task 7: Golden masters, verify, open PR 2

- [ ] **Step 1:** Regenerate the golden masters. Expected: only `la` and `hr_HR` fixtures change, and only in
  `common_lcl` (plus Latin "Proprium" where Latin used to print "Proprio": the catalogue's Latin for `Proper`). Any
  `it_IT`, `fr_FR`, `nl_NL`, `pl_PL`, `en_*` change is a pre-fill error: fix the `.po`, not the fixture.
- [ ] **Step 2:** `composer test:isolated`, `composer analyse`, `composer lint`. Commit fixtures
  `test: golden masters with whole-phrase commons`.
- [ ] **Step 3:** Push, open the PR. Body lists the unreviewed `pl`/`sk`/`vi`/`id` copies and the new `hr`/`hu` phrases
  for native review, the Latin corrections (Communi, doctorum Ecclesiæ, sanctorum, Proprium), and the Weblate lock.
- [ ] **Step 4:** After the user approves and the PR merges: have Weblate pull `development`
  (`weblate-api post components/liturgical-calendar/liturgical-calendar-api%252Fapi-strings/repository/ '{"operation": "pull"}'`)
  and unlock the component (`… /lock/ '{"lock": false}'`). Confirm on Weblate that the four glue units are gone and
  the seven phrases show as translated in every language.
