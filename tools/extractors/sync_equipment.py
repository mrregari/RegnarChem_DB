#!/usr/bin/env python3
"""Fetch equipment prototypes from every registered fork and publish one snapshot."""
from __future__ import annotations

import argparse
import json
import sys
import tempfile
import time
from pathlib import Path

from config import FORK_REGISTRY
from ss14_equipment_extractor import fetch_fork

ROOT = Path(__file__).resolve().parents[2]
DEFAULT_OUTPUT = ROOT / "data" / "equipment-items.json"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    parser.add_argument("--workers", type=int, choices=range(1, 9), default=2)
    args = parser.parse_args()

    rows: list[dict] = []
    reports: list[dict] = []
    failed = False
    for fork_id, conf in FORK_REGISTRY.items():
        print(f"\\n=== {fork_id}: {conf.get('name', fork_id)} ===", flush=True)
        fork_rows, report = fetch_fork(fork_id, conf, max_files=0, workers=args.workers)
        reports.append(report)
        if report.get("error") or report.get("failed_files", 0) or report.get("truncated"):
            failed = True
            print(f"Не удалось полностью собрать {fork_id}: {report}", file=sys.stderr, flush=True)
            continue
        rows.extend(fork_rows)

    if failed or len(reports) != len(FORK_REGISTRY):
        print("Экспорт не опубликован: есть ошибки. Предыдущий файл сохранён.", file=sys.stderr)
        return 1

    rows.sort(key=lambda row: (
        str(row.get("source_fork", "")),
        str(row.get("category", "")),
        str(row.get("name", "")).casefold(),
        str(row.get("prototype_id", "")),
    ))
    payload = {
        "schema_version": 1,
        "selection_profile": "functional_equipment_v2",
        "generated_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "items": rows,
        "reports": reports,
    }
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.NamedTemporaryFile(
        mode="w", encoding="utf-8", dir=args.output.parent,
        prefix=args.output.name + ".", suffix=".tmp", delete=False,
    ) as handle:
        temp_path = Path(handle.name)
        json.dump(payload, handle, ensure_ascii=False, separators=(",", ":"))
    try:
        temp_path.replace(args.output)
    finally:
        temp_path.unlink(missing_ok=True)
    print(f"Сохранено {len(rows)} предметов из {len(reports)} форков: {args.output}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
