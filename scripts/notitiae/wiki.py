#!/usr/bin/env python3
"""Render the register as the wiki's *Decrees and responsa ad dubia* checklist.

One main page holds the acts that concern a calendar the API has (✅ followed, ⬜ still to consider); the acts whose
calendar is not in the API yet (➖) go on one sub-page per country, one for religious institutes and one for acts that
name no country. Every mark comes from the register: the pages are generated, never edited on the wiki.

Run from `scripts/`: `python3 -m notitiae.wiki`. The pages are written to `scripts/notitiae/out/wiki/`.
"""
import json
from collections import Counter, defaultdict
from pathlib import Path

from notitiae.issues import LEVEL_ORDER, OUT, REGISTER, group_key, load_diocese_names

WIKI_OUT = OUT / "wiki"
COUNTRY_NAMES = Path(__file__).with_name("country_names.json")
PREFIX = "Decrees-and-responsa"
MAIN_PAGE = f"{PREFIX}.md"
RELIGIOUS_PAGE = f"{PREFIX}-religious-institutes.md"
OTHER_PAGE = f"{PREFIX}-other.md"
LINT_HEADER = "<!-- markdownlint-disable MD013 MD026 -->"
GENERATED_NOTE = (
    "*This page is generated from the register of acts, "
    "[`docs/decrees/notitiae-register.json`](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/blob/development/docs/decrees/notitiae-register.json), "
    "by `python3 -m notitiae.wiki`. Do not edit it here: correct an act or its calendar in the register, record or "
    "re-read its decision in `docs/decrees/notitiae-review.json` (the merge does not check a status or note against "
    "the act), then run `python3 -m notitiae.merge`, which checks that each decision's calendar and opening quote "
    "still match the register, and render it again.*"
)
MAIN_INTRO = (
    "Every decree, concession and *responsum ad dubium* of the Dicastery for Divine Worship, and of the Congregations "
    "before it, that bears on a liturgical calendar, and whether this API follows it. So far the acts printed in "
    "[*Notitiae*](https://www.cultodivino.va/it/rivista-notitiae.html) from 1965 to 2022 are listed; the acts "
    "published only on the Dicastery's website are still to be added."
)
DIOCESE_NOTE = (
    "Dioceses are named as *Notitiae* prints them, mostly in Latin, until the register links them to a diocese the API "
    "knows, so one diocese may appear under more than one spelling."
)
LEGEND = (
    "- ✅ the API follows the act\n"
    "- ⬜ the API has the calendar the act concerns, but the act is still to be considered\n"
    "- ➖ the calendar the act concerns is not in the API yet\n"
    "- ⚪ the act cannot be followed by a calendar API; the line says why"
)


def mark(e: dict) -> str:
    if e["api"]["status"] == "applied":
        return "✅"
    if e["api"]["status"] == "not_applicable":
        return "⚪"
    return "⬜" if e["api"]["calendar_implemented"] else "➖"


def line(e: dict) -> str:
    s = e["source"]
    page = s["printed_pages"][0] if s["printed_pages"] and s["printed_pages"][0] else "?"
    text = (
        f"- {mark(e)} {e['date'] or '????-??-??'} · {e['protocol'] or 'no protocol'} · {e['summary_en']} "
        f"([Notitiae {s['year']} p. {page}]({s['url']}#page={s['pdf_pages'][0]}))"
    )
    api = e["api"]
    if api["status"] == "not_applicable":
        text += f" — not applicable: {api['note']}"
    elif api["applied_in"]:
        text += f" — followed in {api['applied_in']}"
        if api.get("note"):
            text += f" ({api['note']})"
    if e["needs_review"]:
        text += " ⚠ summary not yet checked against the source"
    return text


def _sorted(entries: list[dict]) -> list[dict]:
    return sorted(entries, key=lambda e: (e["date"] is None, e["date"] or "", e["id"]))


def _section(heading: str, entries: list[dict]) -> list[str]:
    return [f"## {heading}", ""] + [line(e) for e in _sorted(entries)] + [""]


def _page(title: str, intro: list[str], sections: list[str]) -> str:
    return "\n".join([LINT_HEADER, "", f"# {title}", "", *intro, GENERATED_NOTE, "", *sections]).rstrip() + "\n"


def _sub_page(e: dict) -> str:
    """The sub-page an act whose calendar is not in the API goes on."""
    t = e["target"]
    if t["level"] == "religious":
        return RELIGIOUS_PAGE
    if t.get("nation"):
        return f"{PREFIX}-{t['nation']}.md"
    return OTHER_PAGE


def _main_heading(e: dict, diocese_names: dict[str, str], country_names: dict[str, str]) -> tuple[str, str]:
    kind, name = group_key(e, diocese_names)
    if kind == "national":
        name = country_names.get(name) or name
    return kind, name


def _country_sections(entries: list[dict], diocese_names: dict[str, str]) -> list[str]:
    national, other = [], []
    dioceses: dict[str, list[dict]] = defaultdict(list)
    for e in entries:
        t = e["target"]
        if t["level"] == "diocesan":
            name = diocese_names.get(t.get("diocese_id") or "") or t.get("diocese") or "Unnamed diocese"
            dioceses[name].append(e)
        elif t["level"] == "national":
            national.append(e)
        else:
            other.append(e)
    sections: list[str] = []
    if national:
        sections += _section("National calendar", national)
    for name in sorted(dioceses):
        sections += _section(name, dioceses[name])
    if other:
        sections += _section("Towns, parishes and shrines", other)
    return sections


def _index_table(rows: list[tuple[str, int]]) -> list[str]:
    headers = ("Page", "Acts")
    widths = [max([len(headers[0])] + [len(r[0]) for r in rows]), max([len(headers[1])] + [len(str(r[1])) for r in rows])]

    def fmt(a: str, b: str) -> str:
        return f"| {a.ljust(widths[0])} | {b.rjust(widths[1])} |"

    return [fmt(*headers), f"| {'-' * widths[0]} | {'-' * widths[1]} |"] + [fmt(a, str(n)) for a, n in rows]


def _page_code(file: str) -> str | None:
    """The country code a country sub-page is named after; None for the religious and other pages."""
    if file in (RELIGIOUS_PAGE, OTHER_PAGE):
        return None
    return file[len(PREFIX) + 1 : -len(".md")]


def _page_title(file: str, country_names: dict[str, str]) -> str:
    if file == RELIGIOUS_PAGE:
        return "Religious institutes"
    if file == OTHER_PAGE:
        return "Acts that name no country"
    code = _page_code(file) or ""
    return country_names.get(code, code)


def _religious_sections(items: list[dict]) -> list[str]:
    groups: dict[str, list[dict]] = defaultdict(list)
    for e in items:
        groups[e["target"].get("institute") or "Unnamed institute"].append(e)
    return [s for name in sorted(groups) for s in _section(name, groups[name])]


def _sub_page_markdown(
    file: str, items: list[dict], nations_in_api: set[str], diocese_names: dict[str, str], country_names: dict[str, str]
) -> str:
    title = _page_title(file, country_names)
    code = _page_code(file)
    intro = f"Acts whose calendar is not in the API yet. See [Decrees and responsa ad dubia]({PREFIX}) for the others."
    if code in nations_in_api:
        intro = (
            f"The national calendar of {title} is in the API, and its acts are on "
            f"[Decrees and responsa ad dubia]({PREFIX}). This page lists the acts for its dioceses and places whose "
            "calendar is not in the API yet."
        )
    back = [intro, "", LEGEND, ""]
    if code is not None:
        back += [DIOCESE_NOTE, ""]
    if file == RELIGIOUS_PAGE:
        sections = _religious_sections(items)
    elif file == OTHER_PAGE:
        sections = _section("Other acts", items)
    else:
        sections = _country_sections(items, diocese_names)
    return _page(title, back, sections)


def _sub_page_index(by_page: dict[str, list[dict]], nations_in_api: set[str], country_names: dict[str, str]) -> list[str]:
    """The main page's table of sub-pages: countries by name, then religious institutes, then the other acts."""
    countries = sorted(
        (f for f in by_page if f not in (RELIGIOUS_PAGE, OTHER_PAGE)), key=lambda f: _page_title(f, country_names)
    )
    rows = []
    for f in countries + [f for f in (RELIGIOUS_PAGE, OTHER_PAGE) if f in by_page]:
        title = _page_title(f, country_names)
        if _page_code(f) in nations_in_api:
            title += ": dioceses and places"
        rows.append((f"[{title}]({f[: -len('.md')]})", len(by_page[f])))
    if not rows:
        return []
    return ["## Acts on calendars not yet in the API, by country", "", *_index_table(rows), ""]


def _main_page_markdown(
    entries: list[dict], in_api: list[dict], index: list[str], diocese_names: dict[str, str], country_names: dict[str, str]
) -> str:
    counts = Counter(mark(e) for e in entries)
    totals = (
        f"Followed: {counts['✅']} · still to consider: {counts['⬜']} · calendar not in the API yet: {counts['➖']} · "
        f"not applicable: {counts['⚪']}."
    )
    groups: dict[tuple[str, str], list[dict]] = defaultdict(list)
    for e in in_api:
        groups[_main_heading(e, diocese_names, country_names)].append(e)
    sections: list[str] = []
    for (_, name), items in sorted(groups.items(), key=lambda kv: (LEVEL_ORDER[kv[0][0]], kv[0][1])):
        sections += _section(name, items)
    return _page("Decrees and responsa ad dubia", [MAIN_INTRO, "", LEGEND, "", totals, ""], sections + index)


def render_wiki(entries: list[dict], diocese_names: dict[str, str], country_names: dict[str, str]) -> dict[str, str]:
    """Map each wiki file name to its Markdown."""
    in_api = [e for e in entries if e["api"]["calendar_implemented"]]
    by_page: dict[str, list[dict]] = defaultdict(list)
    for e in entries:
        if not e["api"]["calendar_implemented"]:
            by_page[_sub_page(e)].append(e)
    nations_in_api = {
        e["target"]["nation"] for e in in_api if e["target"]["level"] == "national" and e["target"].get("nation")
    }
    pages = {
        file: _sub_page_markdown(file, items, nations_in_api, diocese_names, country_names)
        for file, items in by_page.items()
    }
    index = _sub_page_index(by_page, nations_in_api, country_names)
    pages[MAIN_PAGE] = _main_page_markdown(entries, in_api, index, diocese_names, country_names)
    return pages


def write_pages(pages: dict[str, str], out_dir: Path) -> None:
    """Write the pages, removing any page of an earlier run that is no longer rendered."""
    out_dir.mkdir(parents=True, exist_ok=True)
    for stale in out_dir.glob(f"{PREFIX}*.md"):
        if stale.name not in pages:
            stale.unlink()
    for name, text in pages.items():
        (out_dir / name).write_text(text if text.endswith("\n") else text + "\n", encoding="utf-8")


def main() -> None:
    entries = json.loads(REGISTER.read_text(encoding="utf-8"))
    country_names = json.loads(COUNTRY_NAMES.read_text(encoding="utf-8"))
    pages = render_wiki(entries, load_diocese_names(), country_names)
    write_pages(pages, WIKI_OUT)
    for name in sorted(pages):
        print(f"wrote {WIKI_OUT / name} ({len(pages[name].encode('utf-8'))} bytes)")


if __name__ == "__main__":
    main()
