#!/usr/bin/env python3
"""Generate compact demo order-history JSON for Warkop Cak Kebo.

Reads:
- database/seeders/data/products.json
- database/seeders/data/users.json
- database/seeders/data/employees.json

Writes only order data to database/seeders/data/order_history.json.
Cashier identity is stored as employee_code, resolved from users.json +
employees.json through users.key -> employees.user_key.

No third-party packages are required. Python 3.9+ is recommended.
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import random
import sys
from collections import Counter
from pathlib import Path
from typing import Any


def find_project_root() -> Path:
    """Find the Laravel root even when this script is inside seeders/tools/."""
    script_path = Path(__file__).resolve()

    for parent in script_path.parents:
        if (parent / "artisan").is_file():
            return parent

    # Fallback for projects where the artisan file is not available.
    for parent in script_path.parents:
        if (parent / "database" / "seeders" / "data").is_dir():
            return parent

    raise SystemExit(
        "Root project Laravel tidak ditemukan. Letakkan script di dalam project "
        "atau pastikan file artisan tersedia."
    )


PROJECT_ROOT = find_project_root()
DATA_DIR = PROJECT_ROOT / "database" / "seeders" / "data"
DEFAULT_PRODUCTS = DATA_DIR / "products.json"
DEFAULT_USERS = DATA_DIR / "users.json"
DEFAULT_EMPLOYEES = DATA_DIR / "employees.json"
DEFAULT_OUTPUT = DATA_DIR / "order_history.json"

# Relative selection weights. Categories absent from products.json are ignored.
CATEGORY_WEIGHTS: dict[str, int] = {
    "Food - Rice": 15,
    "Food - Noodles": 10,
    "Hot Coffee": 17,
    "Iced Coffee": 16,
    "Milk Based": 10,
    "Choco Based": 5,
    "Tea Family": 5,
    "Soda & Squash": 6,
    "Snack": 13,
    "Other": 2,
    "Cigarette": 3,
}

PAYMENT_METHODS = ("cash", "qris", "transfer")
PAYMENT_WEIGHTS = (48, 42, 10)


def parse_date(value: str) -> dt.date:
    try:
        return dt.date.fromisoformat(value)
    except ValueError as exc:
        raise argparse.ArgumentTypeError(
            f"Tanggal tidak valid: {value}. Gunakan format YYYY-MM-DD."
        ) from exc


def read_json(path: Path, label: str) -> Any:
    if not path.is_file():
        raise SystemExit(
            f"File {label} tidak ditemukan: {path}\n"
            "Pastikan file JSON berada di database/seeders/data/ "
            "atau gunakan argumen path."
        )

    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except json.JSONDecodeError as exc:
        raise SystemExit(
            f"JSON {label} tidak valid pada baris {exc.lineno}, "
            f"kolom {exc.colno}: {exc.msg}"
        ) from exc
