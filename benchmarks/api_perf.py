#!/usr/bin/env python3
"""Time the live OpenAustralia API under a light sequential load.

No API key is used. Calls that need a key are timed only for the rejection.
The same functions are then timed through the public docs explorer
(/api/docs/<method>), which runs the function, skips API-key logging, forces
verbose output, and wraps the payload in the HTML documentation page.

Raw rows go to benchmarks/api-perf/raw.jsonl. A summary goes to summary.json.
"""

from __future__ import annotations

import html
import json
import math
import re
import subprocess
import time
import urllib.parse
from pathlib import Path

BASE = "https://www.openaustralia.org.au"
UA = "OpenAustraliaPerfBenchmark/1.0 (sequential, one-off research)"
OUT_DIR = Path(__file__).resolve().parent / "api-perf"
PAUSE_S = 1.5
RUNS = 7
TIMEOUT_S = 90

# Cases filled in after discovery. Static cases are declared below.
CASES: list[dict] = []


def percentile(values: list[float], p: float) -> float | None:
    """Linear interpolation, same definition as numpy's percentile default."""
    if not values:
        return None
    ordered = sorted(values)
    if len(ordered) == 1:
        return ordered[0]
    rank = (len(ordered) - 1) * p
    low = math.floor(rank)
    high = math.ceil(rank)
    if low == high:
        return ordered[int(rank)]
    weight = rank - low
    return ordered[low] * (1 - weight) + ordered[high] * weight


def fetch(url: str, timeout: int = TIMEOUT_S, extra_headers: list[str] | None = None) -> dict:
    """One curl request. Times are seconds. size_download is bytes on the wire."""
    header_file = OUT_DIR / "_headers.tmp"
    body_file = OUT_DIR / "_body.tmp"
    cmd = [
        "curl",
        "-sS",
        "--compressed",
        "-D",
        str(header_file),
        "-o",
        str(body_file),
        "--max-time",
        str(timeout),
        "-A",
        UA,
        "-H",
        "Accept: */*",
        "-w",
        "%{http_code} %{time_namelookup} %{time_connect} %{time_appconnect} "
        "%{time_pretransfer} %{time_starttransfer} %{time_total} %{size_download} %{exitcode}",
        url,
    ]
    if extra_headers:
        for header in extra_headers:
            cmd.extend(["-H", header])
    started = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())
    try:
        proc = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout + 15)
    except subprocess.TimeoutExpired:
        return {
            "started": started,
            "url": url,
            "timeout": True,
            "curl_exit": None,
            "error": "client timeout",
        }
    parts = (proc.stdout or "").split()
    timed_out = proc.returncode == 28
    row = {
        "started": started,
        "url": url,
        "timeout": timed_out,
        "curl_exit": proc.returncode,
        "curl_error": (proc.stderr or "").strip()[:400],
    }
    if len(parts) >= 8:
        row.update(
            {
                "status": int(parts[0]) if parts[0].isdigit() else None,
                "time_namelookup": float(parts[1]),
                "time_connect": float(parts[2]),
                "time_appconnect": float(parts[3]),
                "time_pretransfer": float(parts[4]),
                "ttfb_s": float(parts[5]),
                "total_s": float(parts[6]),
                "wire_bytes": int(float(parts[7])),
            }
        )
    headers = {}
    if header_file.exists():
        for line in header_file.read_text(errors="replace").splitlines():
            if ":" in line:
                name, value = line.split(":", 1)
                headers[name.strip().lower()] = value.strip()
    row["cf_cache"] = headers.get("cf-cache-status")
    row["cf_ray"] = headers.get("cf-ray")
    row["cache_control"] = headers.get("cache-control")
    row["last_modified"] = headers.get("last-modified")
    row["content_type"] = headers.get("content-type")
    row["content_encoding"] = headers.get("content-encoding")
    body = ""
    if body_file.exists():
        body = body_file.read_text(errors="replace")
        row["decoded_bytes"] = len(body.encode("utf-8", errors="replace"))
    payload = extract_payload(body)
    if payload is not None:
        row["payload_bytes"] = len(payload.encode("utf-8", errors="replace"))
        row["payload_head"] = payload[:180].replace("\n", " ")
        row["payload_error"] = payload_error(payload)
    else:
        row["payload_bytes"] = None
        row["body_head"] = body[:180].replace("\n", " ")
    return row


def extract_payload(body: str) -> str | None:
    marker = body.find('name="output"')
    if marker < 0:
        # Keyed (or keyless) API responses are the body itself, not an HTML page.
        stripped = body.strip()
        if stripped.startswith("{") or stripped.startswith("[") or stripped.startswith("a:"):
            return stripped
        return None
    start = body.find("<pre>", marker)
    end = body.find("</pre>", start if start >= 0 else marker)
    if start < 0 or end < 0:
        return None
    return html.unescape(body[start + 5 : end])


def payload_error(payload: str) -> str | None:
    match = re.search(r'"error"\s*:\s*"((?:\\.|[^"\\])*)"', payload)
    if match:
        return match.group(1)[:240]
    if "Unknown function" in payload or "No API key" in payload:
        return payload[:240]
    return None


def docs(method: str, **params: str) -> str:
    query = urllib.parse.urlencode(params)
    url = f"{BASE}/api/docs/{method}"
    if query:
        url += "?" + query
    return url


def pause() -> None:
    time.sleep(PAUSE_S)


def once(url: str, timeout: int = TIMEOUT_S) -> tuple[dict, str | None]:
    row = fetch(url, timeout=timeout)
    pause()
    payload = None
    # Re-read is unnecessary; payload_head is truncated. Discovery uses a dedicated parse.
    return row, payload


def discover_payload(url: str) -> str:
    row = fetch(url)
    pause()
    if row.get("timeout") or not row.get("status"):
        raise RuntimeError(f"discovery failed for {url}: {row}")
    # fetch() keeps only a head. Re-fetch is wasteful; parse from the temp body instead.
    body = (OUT_DIR / "_body.tmp").read_text(errors="replace") if (OUT_DIR / "_body.tmp").exists() else ""
    # The body file is from the last fetch, which is this one, before pause. Good.
    payload = extract_payload(body)
    if payload is None:
        raise RuntimeError(f"no payload from {url}: status={row.get('status')} head={row.get('body_head')}")
    (OUT_DIR / "discovery-last.json").write_text(
        json.dumps({"url": url, "status": row.get("status"), "total_s": row.get("total_s"), "payload_bytes": len(payload)}, indent=2)
    )
    return payload


def load_json_payload(url: str):
    text = discover_payload(url)
    try:
        return json.loads(text)
    except json.JSONDecodeError as exc:
        raise RuntimeError(f"payload from {url} is not JSON: {exc}; head={text[:200]!r}") from exc


def discover() -> dict:
    """Pick a recent sitting day, a long debate, and real member ids."""
    found: dict = {"notes": []}
    dates: list[str] = []
    year_used = None
    for year in ("2026", "2025", "2024"):
        try:
            data = load_json_payload(docs("getDebates", type="representatives", year=year, output="js"))
        except RuntimeError as exc:
            found["notes"].append(str(exc))
            continue
        if isinstance(data, dict) and data.get("dates"):
            dates = list(data["dates"])
            year_used = year
            break
        found["notes"].append(f"year {year} returned no dates")
    if not dates:
        raise RuntimeError("could not find a representatives sitting day")
    found["year"] = year_used
    found["reps_date"] = dates[-1]
    found["reps_dates_in_year"] = len(dates)

    # Senate year may differ; use the same calendar year and fall back to the reps date.
    try:
        senate = load_json_payload(docs("getDebates", type="senate", year=year_used, output="js"))
        senate_dates = senate.get("dates") if isinstance(senate, dict) else None
        found["senate_date"] = senate_dates[-1] if senate_dates else found["reps_date"]
        found["senate_dates_in_year"] = len(senate_dates or [])
    except RuntimeError as exc:
        found["notes"].append(str(exc))
        found["senate_date"] = found["reps_date"]

    day = load_json_payload(
        docs("getDebates", type="representatives", date=found["reps_date"], output="js")
    )
    best = {"gid": None, "contentcount": -1, "kind": None, "body": None}
    section_gid = None
    if isinstance(day, list):
        for block in day:
            entry = block.get("entry") or {}
            if section_gid is None and entry.get("gid"):
                section_gid = entry.get("gid")
            for kind, row in [("section", entry), *[("subsection", s) for s in block.get("subs") or []]]:
                count = row.get("contentcount")
                try:
                    count_n = int(count)
                except (TypeError, ValueError):
                    count_n = -1
                if row.get("gid") and count_n > best["contentcount"]:
                    best = {
                        "gid": row.get("gid"),
                        "contentcount": count_n,
                        "kind": kind,
                        "body": (row.get("body") or "")[:120],
                    }
    found["section_gid"] = section_gid
    found["busiest_gid"] = best["gid"]
    found["busiest_kind"] = best["kind"]
    found["busiest_contentcount"] = best["contentcount"]
    found["busiest_body"] = best["body"]
    found["day_blocks"] = len(day) if isinstance(day, list) else None

    reps = load_json_payload(docs("getRepresentatives", output="js"))
    if not isinstance(reps, list) or not reps:
        raise RuntimeError("getRepresentatives returned no rows")
    person = reps[0]
    found["rep_person_id"] = person.get("person_id")
    found["rep_member_id"] = person.get("member_id")
    found["rep_name"] = person.get("name") or person.get("full_name")
    found["rep_division"] = person.get("constituency")
    found["rep_count"] = len(reps)
    # A second member, used only as a search string (surname).
    found["rep_search"] = (person.get("last_name") or "Smith").split()[-1]

    senators = load_json_payload(docs("getSenators", output="js"))
    if isinstance(senators, list) and senators:
        senator = senators[0]
        found["senator_person_id"] = senator.get("person_id")
        found["senator_name"] = senator.get("name") or senator.get("full_name")
        found["senator_state"] = senator.get("constituency")
        found["senator_count"] = len(senators)
        found["senator_search"] = (senator.get("last_name") or "Wong").split()[-1]
    return found


def add_case(case_id: str, label: str, url: str, runs: int = RUNS, timeout: int = TIMEOUT_S, group: str = "api") -> None:
    CASES.append(
        {
            "id": case_id,
            "label": label,
            "url": url,
            "runs": runs,
            "timeout": timeout,
            "group": group,
        }
    )


def build_cases(found: dict) -> None:
    date = found["reps_date"]
    senate_date = found["senate_date"]
    person = str(found["rep_person_id"])
    member = str(found["rep_member_id"])
    division = found["rep_division"] or "Sydney"
    state = found["senator_state"] or "Queensland"
    rep_search = found["rep_search"] or "Smith"
    senator_search = found["senator_search"] or "Wong"

    add_case("nokey_reps", "No key: getRepresentatives", f"{BASE}/api/getRepresentatives", group="baseline")
    add_case(
        "nokey_search",
        "No key: getHansard search=housing",
        f"{BASE}/api/getHansard?search=housing&output=js",
        group="baseline",
    )
    add_case(
        "docs_shell",
        "Docs page, function not run (no output param)",
        docs("getDebates"),
        group="baseline",
    )
    add_case(
        "docs_error",
        "Docs page, missing parameter (getDebates)",
        docs("getDebates", output="js"),
        group="baseline",
    )
    add_case("comments", "getComments (not a method)", docs("getComments", output="js"), group="baseline")

    add_case("reps", "getRepresentatives (current)", docs("getRepresentatives", output="js"))
    add_case(
        "reps_search",
        f"getRepresentatives search={rep_search}",
        docs("getRepresentatives", search=rep_search, output="js"),
    )
    add_case("reps_party", "getRepresentatives party=Labor", docs("getRepresentatives", party="Labor", output="js"))
    add_case(
        "reps_date",
        "getRepresentatives date=2013-09-07",
        docs("getRepresentatives", date="2013-09-07", output="js"),
    )
    add_case(
        "reps_postcode",
        "getRepresentatives postcode=2000",
        docs("getRepresentatives", postcode="2000", output="js"),
    )
    add_case(
        "rep_id",
        f"getRepresentative id={person} ({found.get('rep_name')})",
        docs("getRepresentative", id=person, output="js"),
    )
    add_case(
        "rep_division",
        f"getRepresentative division={division}",
        docs("getRepresentative", division=division, output="js"),
    )

    add_case("senators", "getSenators (current)", docs("getSenators", output="js"))
    add_case("senators_state", f"getSenators state={state}", docs("getSenators", state=state, output="js"))
    add_case(
        "senators_search",
        f"getSenators search={senator_search}",
        docs("getSenators", search=senator_search, output="js"),
    )
    add_case("senators_party", "getSenators party=Liberal", docs("getSenators", party="Liberal", output="js"))
    if found.get("senator_person_id"):
        add_case(
            "senator_id",
            f"getSenator id={found['senator_person_id']} ({found.get('senator_name')})",
            docs("getSenator", id=str(found["senator_person_id"]), output="js"),
        )

    add_case("divisions", "getDivisions (current)", docs("getDivisions", output="js"))
    add_case("divisions_search", "getDivisions search=Sydney", docs("getDivisions", search="Sydney", output="js"))
    add_case("divisions_postcode", "getDivisions postcode=2000", docs("getDivisions", postcode="2000", output="js"))

    add_case(
        "debates_date",
        f"getDebates representatives date={date}",
        docs("getDebates", type="representatives", date=date, output="js"),
    )
    add_case(
        "debates_date_senate",
        f"getDebates senate date={senate_date}",
        docs("getDebates", type="senate", date=senate_date, output="js"),
    )
    add_case(
        "debates_date_xml",
        f"getDebates representatives date={date} output=xml",
        docs("getDebates", type="representatives", date=date, output="xml"),
    )
    add_case(
        "debates_search",
        "getDebates representatives search=housing",
        docs("getDebates", type="representatives", search="housing", output="js"),
    )
    add_case(
        "debates_search_100",
        "getDebates representatives search=housing num=100",
        docs("getDebates", type="representatives", search="housing", num="100", output="js"),
        timeout=120,
    )
    add_case(
        "debates_search_senate",
        "getDebates senate search=climate",
        docs("getDebates", type="senate", search="climate", output="js"),
    )
    add_case(
        "debates_year",
        f"getDebates representatives year={found['year']}",
        docs("getDebates", type="representatives", year=str(found["year"]), output="js"),
    )
    add_case(
        "hansard_housing",
        "getHansard search=housing",
        docs("getHansard", search="housing", output="js"),
    )
    add_case(
        "hansard_housing_relevance",
        "getHansard search=housing order=r",
        docs("getHansard", search="housing", order="r", output="js"),
    )
    add_case(
        "hansard_the",
        "getHansard search=the (common word)",
        docs("getHansard", search="the", output="js"),
    )
    add_case(
        "hansard_num_100",
        "getHansard search=housing num=100",
        docs("getHansard", search="housing", num="100", output="js"),
        timeout=120,
    )
    # speaker: in the search index is the member id, not the person id. Time both.
    add_case(
        "hansard_person",
        f"getHansard person={person} (person id)",
        docs("getHansard", person=person, output="js"),
    )
    add_case(
        "hansard_member",
        f"getHansard person={member} (member id)",
        docs("getHansard", person=member, output="js"),
    )
    add_case(
        "hansard_by_person",
        "getHansard search=housing order=p (up to 10000 hits)",
        docs("getHansard", search="housing", order="p", output="js"),
        runs=4,
        timeout=120,
    )
    if found.get("section_gid"):
        add_case(
            "debate_section",
            f"getDebates gid={found['section_gid']} (first section that day)",
            docs("getDebates", type="representatives", gid=found["section_gid"], output="js"),
            timeout=120,
        )
    if found.get("busiest_gid"):
        add_case(
            "debate_busiest",
            f"getDebates gid={found['busiest_gid']} ({found.get('busiest_kind')}, contentcount={found.get('busiest_contentcount')})",
            docs("getDebates", type="representatives", gid=found["busiest_gid"], output="js"),
            timeout=120,
        )


def summarise(rows: list[dict]) -> dict:
    by_id: dict[str, list[dict]] = {}
    for row in rows:
        by_id.setdefault(row["case_id"], []).append(row)
    summary = []
    for case in CASES:
        samples = by_id.get(case["id"], [])
        ok = [r for r in samples if not r.get("timeout") and r.get("total_s") is not None and (r.get("status") or 0) < 500]
        totals = [r["total_s"] for r in ok]
        ttfbs = [r["ttfb_s"] for r in ok if r.get("ttfb_s") is not None]
        wires = [r["wire_bytes"] for r in ok if r.get("wire_bytes") is not None]
        payloads = [r["payload_bytes"] for r in ok if r.get("payload_bytes") is not None]
        timeouts = sum(1 for r in samples if r.get("timeout"))
        errors = [
            r.get("status")
            for r in samples
            if not r.get("timeout") and r.get("status") is not None and r["status"] >= 400
        ]
        summary.append(
            {
                "id": case["id"],
                "label": case["label"],
                "group": case["group"],
                "url": case["url"],
                "runs": len(samples),
                "ok": len(ok),
                "timeouts": timeouts,
                "http_errors": errors,
                "median_s": percentile(totals, 0.50),
                "p95_s": percentile(totals, 0.95),
                "min_s": min(totals) if totals else None,
                "max_s": max(totals) if totals else None,
                "median_ttfb_s": percentile(ttfbs, 0.50),
                "median_wire_bytes": percentile([float(w) for w in wires], 0.50),
                "median_payload_bytes": percentile([float(p) for p in payloads], 0.50),
                "cf_cache": next((r.get("cf_cache") for r in samples if r.get("cf_cache")), None),
                "cache_control": next((r.get("cache_control") for r in samples if r.get("cache_control")), None),
                "last_modified": next((r.get("last_modified") for r in samples if r.get("last_modified")), None),
                "payload_error": next((r.get("payload_error") for r in samples if r.get("payload_error")), None),
                "cf_ray": next((r.get("cf_ray") for r in samples if r.get("cf_ray")), None),
            }
        )
    return {"cases": summary}


def main() -> None:
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    raw_path = OUT_DIR / "raw.jsonl"
    print("discovery", flush=True)
    found = discover()
    (OUT_DIR / "discovery.json").write_text(json.dumps(found, indent=2) + "\n")
    print(json.dumps(found, indent=2), flush=True)
    build_cases(found)
    rows: list[dict] = []
    with raw_path.open("w") as raw:
        for case in CASES:
            for run in range(1, case["runs"] + 1):
                print(f"{case['id']} {run}/{case['runs']}", flush=True)
                row = fetch(case["url"], timeout=case["timeout"])
                row["case_id"] = case["id"]
                row["run"] = run
                raw.write(json.dumps(row) + "\n")
                raw.flush()
                rows.append(row)
                pause()
    meta = {
        "base": BASE,
        "measured_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "pause_s": PAUSE_S,
        "runs_default": RUNS,
        "client": "curl from a US cloud VM, via Cloudflare (see cf_ray colo)",
        "key": "none. Docs explorer used for the function body. Key rejection timed separately.",
        "percentile": "linear interpolation between nearest ranks",
        "discovery": found,
    }
    summary = summarise(rows)
    summary.update(meta)
    (OUT_DIR / "summary.json").write_text(json.dumps(summary, indent=2) + "\n")
    print("wrote", raw_path, flush=True)


if __name__ == "__main__":
    main()
