#!/usr/bin/env python3
"""Fold docs/decrees/register/<year>.json fragments into docs/decrees/notitiae-register.json."""
import json
import re
from pathlib import Path

from notitiae.corpus import REPO_ROOT

REGISTER = REPO_ROOT / "docs/decrees/notitiae-register.json"
FRAGMENTS = REPO_ROOT / "docs/decrees/register"
REVIEW = REPO_ROOT / "docs/decrees/notitiae-review.json"
STATUSES = ("recorded", "applied", "not_applicable", "rejected")


def implemented_calendars(repo_root: Path = REPO_ROOT) -> dict:
    cal = repo_root / "jsondata/sourcedata/rite/roman/calendars"
    return {
        "nations": {p.name for p in (cal / "nations").iterdir() if p.is_dir()},
        "dioceses": {p.name for n in (cal / "dioceses").iterdir() if n.is_dir() for p in n.iterdir() if p.is_dir()},
        "wider_regions": {p.name for p in (cal / "wider_regions").iterdir() if p.is_dir()},
    }


def is_implemented(target: dict, impl: dict) -> bool:
    level = target.get("level")
    if level == "general":
        return True
    if level == "wider_region":
        name = target.get("wider_region") or ""
        return name.lower().replace(" ", "-") in impl["wider_regions"]
    if level == "national":
        return target.get("nation") in impl["nations"]
    if level == "diocesan":
        return target.get("diocese_id") in impl["dioceses"]
    return False


def sort_key(e: dict) -> tuple[str, str]:
    return (e.get("date") or "9999-99-99", e["id"])


# Protocol-less ids end in ``p<pdf page>-<n>`` (optionally ``-<m>`` for a distinct act); whatever sits between the
# year and that tail is the issue token — absent in the oldest spelling, possibly mis-spelled in later ones.
_PROTOCOL_LESS_ID = re.compile(r"^N(\d{4})-(?:.+-)?(p\d+-\d+(?:-\d+)?)$")
_BARE_N_TOKEN = re.compile(r"^N(\d{4})-N-")


def normalise_id(entry: dict) -> str:
    """Canonical id for an entry, whatever spelling the transcriber used. Deterministic and idempotent.

    Protocol-less ids are unique per *file*, not per year, so they carry the issue token, always rebuilt from
    ``source.issue``: ``N2008-p51-1`` in Notitiae 521-522 becomes ``N2008-521-522-p51-1``, and an id written
    with the token as printed (``N1967-36-p27-1``) becomes ``N1967-036-p27-1`` once ``source.issue`` is the
    file-name spelling. Early volumes wrote the bare ``N.`` of ``Prot. N. 833/69`` into the id; that token is
    dropped (``N1969-N-833-69`` → ``N1969-833-69``).
    """
    id_ = entry["id"]
    m = _PROTOCOL_LESS_ID.match(id_)
    if m:
        return f"N{m.group(1)}-{entry['source']['issue']}-{m.group(2)}"
    return _BARE_N_TOKEN.sub(r"N\1-", id_)


def _unsafe_to_fold(kept: dict, new: dict) -> bool:
    """Same id, but plausibly two different acts: printed in different volumes under different (or no) protocols."""
    if kept["source"]["pdf"] == new["source"]["pdf"]:
        return False
    a, b = kept.get("protocol"), new.get("protocol")
    return a is None or b is None or a != b


def merge(fragments: list[list[dict]], impl: dict, review: dict[str, dict] | None = None) -> list[dict]:
    by_id: dict[str, dict] = {}
    for frag in fragments:
        for e in frag:
            e = json.loads(json.dumps(e))
            e["id"] = normalise_id(e)
            e["api"]["calendar_implemented"] = is_implemented(e["target"], impl)
            if e["id"] in by_id:
                kept = by_id[e["id"]]
                if _unsafe_to_fold(kept, e):
                    raise ValueError(
                        f"refusing to fold {e['id']}: {kept['source']['pdf']} p.{kept['source']['pdf_pages'][0]} "
                        f"(protocol {kept.get('protocol')!r}) vs {e['source']['pdf']} p.{e['source']['pdf_pages'][0]} "
                        f"(protocol {e.get('protocol')!r}) — different volumes and different protocols; "
                        "fold by hand in the fragment or give one of them its own id"
                    )
                _cite(kept, e["source"])
                for extra in e.get("also_in", []):
                    _cite(kept, extra)
            else:
                extra = e.pop("also_in", [])
                by_id[e["id"]] = e
                for source in extra:
                    _cite(e, source)
    if review is not None:
        apply_review(by_id, review)
    return sorted(by_id.values(), key=sort_key)


def calendar_of(target: dict) -> str:
    """The calendar an act is for, as a path of every non-empty field of its target: `general`, `national/PL`,
    `wider_region/Europe`, `diocesan/IT/romamo_it/Roma`. Fields the register adds later join the path after the known
    ones, so that no part of a target can change unseen."""
    known = ["nation", "wider_region", "diocese_id", "diocese", "institute"]
    keys = known + sorted(k for k in target if k not in known and k != "level")
    return "/".join([target["level"], *(str(target[k]) for k in keys if target.get(k))])


def _words(text: str) -> str:
    return " ".join(text.split())


def apply_review(by_id: dict[str, dict], review: dict[str, dict]) -> None:
    """Set each reviewed act's `api.status`, `applied_in` and `note` from its decision in the review file.

    A decision quotes the opening words of its act (`act`) and names its calendar (`calendar`), so that a decision cannot pass to another act that takes
    over its id when a volume is re-imported. It names where the API follows the act (`applied_in`, required for `applied`) or why a calendar API cannot
    follow it (`note`, required for `not_applicable`). The review file is the only source of a status: an act with no
    decision is `recorded`, so removing a decision undoes it.
    """
    unknown = sorted(set(review) - set(by_id))
    if unknown:
        raise ValueError(f"the review decides acts the register does not hold: {', '.join(unknown)}")
    for id_, decision in review.items():
        if not isinstance(decision, dict):
            raise ValueError(f"{id_}: a decision must be an object, not {decision!r}")
        for field in ("applied_in", "note", "act", "calendar"):
            value = decision.get(field)
            if value is not None and not (isinstance(value, str) and value.strip()):
                raise ValueError(f"{id_}: {field} must be a non-empty string, not {value!r}")
        act, calendar = decision.get("act"), decision.get("calendar")
        if not act or not calendar:
            raise ValueError(f"{id_}: a decision must quote the opening words of its act (act) and name its calendar (calendar)")
        entry = by_id[id_]
        if calendar != calendar_of(entry["target"]):
            raise ValueError(
                f"{id_}: the decision is for the calendar {calendar!r}, but the register's {id_} is for "
                f"{calendar_of(entry['target'])!r}; move the decision to the id of its act"
            )
        if not _words(entry.get("excerpt") or "").startswith(_words(act)):
            raise ValueError(
                f"{id_}: the decision is for an act beginning {act!r}, but the register's {id_} begins "
                f"{(entry.get('excerpt') or '')[:60]!r}. If the act now has another id, move the decision there; if its "
                "excerpt was only corrected, check the act against the source and update its act quote"
            )
        status = decision.get("status")
        if status not in STATUSES:
            raise ValueError(f"{id_}: unknown status {status!r}")
        if status == "applied" and not decision.get("applied_in"):
            raise ValueError(f"{id_}: an applied act must say where the API follows it (applied_in)")
        if status == "not_applicable" and not decision.get("note"):
            raise ValueError(f"{id_}: a not-applicable act must say why (note)")
        api = by_id[id_]["api"]
        api["status"] = status
        api["applied_in"] = decision.get("applied_in")
        api.pop("note", None)
        if decision.get("note"):
            api["note"] = decision["note"]
    for id_ in by_id.keys() - review.keys():
        api = by_id[id_]["api"]
        api["status"] = "recorded"
        api["applied_in"] = None
        api.pop("note", None)


def _cite(kept: dict, source: dict) -> None:
    """Add a further printing to kept["also_in"], unless it is kept's own source or already cited (re-merges are no-ops)."""
    if source == kept["source"] or source in kept.get("also_in", []):
        return
    kept.setdefault("also_in", []).append(source)


def load_review(path: Path = REVIEW) -> dict:
    """The review decisions. A missing file is an error, never an empty review: rebuilding without it would
    turn every decided act back to `recorded`. To reset every decision on purpose, write `{}` to the file."""
    if not path.exists():
        raise SystemExit(f"{path} is missing; restore it (or write {{}} to it to reset every decision) and run the merge again")
    review = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(review, dict):
        raise SystemExit(f"{path} must hold a JSON object keyed by act id, not {type(review).__name__}")
    return review


def main() -> None:
    existing = json.loads(REGISTER.read_text(encoding="utf-8")) if REGISTER.exists() else []
    review = load_review()
    fragments = [json.loads(p.read_text(encoding="utf-8")) for p in sorted(FRAGMENTS.glob("*.json"))] if FRAGMENTS.exists() else []
    out = merge([existing, *fragments], implemented_calendars(), review)
    REGISTER.write_text(json.dumps(out, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"{len(out)} entries; {sum(e['api']['calendar_implemented'] for e in out)} on implemented calendars; "
          f"{sum(e['needs_review'] for e in out)} need review; "
          f"{sum(e['api']['status'] == 'applied' for e in out)} applied, "
          f"{sum(e['api']['status'] == 'not_applicable' for e in out)} not applicable")


if __name__ == "__main__":
    main()
