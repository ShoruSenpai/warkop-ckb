#!/usr/bin/env python3
"""Generate randomized order-history JSON for Warkop Cak Kebo.

Reads the maintained Laravel seeder data:
- database/seeders/data/products.json
- database/seeders/data/users.json
- database/seeders/data/employees.json

Writes only the order definitions needed by OrderHistorySeeder:
- invoice_code
- date and time (WIB business clock)
- cashier_employee_code (reference only; no duplicated cashier profile)
- status, order_type, payment_method
- items: category, product, quantity

No database connection and no third-party Python packages are required.
Python 3.9+ is supported.
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import random
import sys
from collections import Counter, defaultdict
from pathlib import Path
from typing import Any


DEFAULT_START = dt.date(2026, 6, 1)
DEFAULT_END = dt.date(2026, 12, 31)
DEFAULT_MIN_ORDERS = 30
DEFAULT_MAX_ORDERS = 50
DEFAULT_RANDOM_SEED = 20261202

# Relative category selection weights. Missing/empty categories are ignored.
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
ORDER_STATUSES = ("completed", "cancelled")
ORDER_STATUS_WEIGHTS = (92, 8)
BUSINESS_OPEN_MINUTE = 8 * 60
BUSINESS_CLOSE_MINUTE = 22 * 60


def find_project_root() -> Path:
    """Locate the Laravel root by walking upward from this script."""
    for parent in Path(__file__).resolve().parents:
        if (parent / "artisan").is_file():
            return parent
        if (parent / "database" / "seeders" / "data").is_dir():
            return parent

    raise SystemExit(
        "Root project Laravel tidak ditemukan. Pastikan script berada di "
        "database/seeders/tools/ dan folder database/seeders/data tersedia."
    )


def read_json(path: Path, label: str) -> Any:
    if not path.is_file():
        raise SystemExit(f"File {label} tidak ditemukan: {path}")
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except json.JSONDecodeError as exc:
        raise SystemExit(
            f"JSON {label} tidak valid pada baris {exc.lineno}, "
            f"kolom {exc.colno}: {exc.msg}"
        ) from exc
    except OSError as exc:
        raise SystemExit(f"Tidak dapat membaca {label}: {exc}") from exc


def extract_list(payload: Any, key: str, label: str) -> list[dict[str, Any]]:
    rows = payload.get(key) if isinstance(payload, dict) else None
    if not isinstance(rows, list) or not rows:
        raise SystemExit(f"{label} harus memiliki properti '{key}' berupa array tidak kosong.")
    if not all(isinstance(row, dict) for row in rows):
        raise SystemExit(f"Setiap entri pada {label}.{key} harus berupa object JSON.")
    return rows


def load_cashiers(users_path: Path, employees_path: Path) -> list[str]:
    users = extract_list(read_json(users_path, "users.json"), "users", "users.json")
    employees = extract_list(
        read_json(employees_path, "employees.json"), "employees", "employees.json"
    )

    user_by_key: dict[str, dict[str, Any]] = {}
    for index, user in enumerate(users, start=1):
        key = user.get("key")
        role = user.get("role")
        if not isinstance(key, str) or not key.strip():
            raise SystemExit(f"users.json: key tidak valid pada user ke-{index}.")
        if key in user_by_key:
            raise SystemExit(f"users.json: user key duplikat '{key}'.")
        if not isinstance(role, str):
            raise SystemExit(f"users.json: role tidak valid untuk user '{key}'.")
        user_by_key[key] = user

    cashiers: list[str] = []
    seen_codes: set[str] = set()
    cashier_position_seen = 0

    for index, employee in enumerate(employees, start=1):
        position = employee.get("position")
        is_active = employee.get("is_active", True)
        if not isinstance(position, str):
            continue
        if position.strip().casefold() not in {"cashier", "kasir"}:
            continue
        if is_active is not True:
            continue

        cashier_position_seen += 1
        employee_code = employee.get("employee_code")
        user_key = employee.get("user_key")
        if not isinstance(employee_code, str) or not employee_code.strip():
            raise SystemExit(f"employees.json: employee_code kasir ke-{index} tidak valid.")
        if employee_code in seen_codes:
            raise SystemExit(f"employees.json: employee_code duplikat '{employee_code}'.")
        if not isinstance(user_key, str) or not user_key.strip():
            raise SystemExit(
                f"Profil kasir '{employee_code}' harus memiliki user_key agar role bisa diverifikasi."
            )

        user = user_by_key.get(user_key)
        if user is None:
            raise SystemExit(
                f"Profil kasir '{employee_code}' mengacu ke user_key '{user_key}' yang tidak ada."
            )
        if user.get("role") != "cashier":
            raise SystemExit(
                f"User '{user_key}' memiliki role '{user.get('role')}', bukan 'cashier'. "
                "Periksa users.json dan employees.json."
            )

        seen_codes.add(employee_code)
        cashiers.append(employee_code)

    if len(cashiers) < 2:
        detail = (
            f"Ditemukan {len(cashiers)} kasir aktif yang cocok. "
            f"Ada {cashier_position_seen} profil aktif dengan position Cashier/Kasir. "
            "Pastikan setiap profil memiliki user_key yang terhubung ke users.json "
            "dengan role='cashier'."
        )
        raise SystemExit(detail)

    return sorted(cashiers)


def load_products(path: Path) -> dict[str, list[dict[str, Any]]]:
    products = extract_list(read_json(path, "products.json"), "products", "products.json")
    by_category: dict[str, list[dict[str, Any]]] = defaultdict(list)
    seen: set[tuple[str, str]] = set()

    for index, product in enumerate(products, start=1):
        category = product.get("category")
        name = product.get("name")
        price = product.get("base_price")
        status = product.get("status", "available")
        placeholder = product.get("is_placeholder", False)

        if not isinstance(category, str) or not category.strip():
            raise SystemExit(f"products.json: category tidak valid pada produk ke-{index}.")
        if not isinstance(name, str) or not name.strip():
            raise SystemExit(f"products.json: name tidak valid pada produk ke-{index}.")
        if not isinstance(price, int) or isinstance(price, bool) or price < 0:
            raise SystemExit(f"products.json: base_price tidak valid untuk '{name}'.")
        if status not in {"available", "sold_out", "disabled"}:
            raise SystemExit(f"products.json: status tidak valid untuk '{name}'.")
        if not isinstance(placeholder, bool):
            raise SystemExit(f"products.json: is_placeholder harus boolean untuk '{name}'.")

        identity = (category.strip().casefold(), name.strip().casefold())
        if identity in seen:
            raise SystemExit(f"products.json: produk duplikat '{category} / {name}'.")
        seen.add(identity)

        # Do not generate sales for disabled, sold-out, zero-priced, or placeholder items.
        if status != "available" or placeholder or price <= 0:
            continue

        by_category[category.strip()].append(
            {"category": category.strip(), "name": name.strip()}
        )

    if not by_category:
        raise SystemExit("Tidak ada produk aktif yang bisa digunakan untuk order history.")
    return dict(by_category)


def parse_iso_date(value: str) -> dt.date:
    try:
        return dt.date.fromisoformat(value)
    except ValueError as exc:
        raise argparse.ArgumentTypeError(
            f"Tanggal tidak valid: {value}. Gunakan format YYYY-MM-DD."
        ) from exc


def choose_product_items(
    rng: random.Random,
    products_by_category: dict[str, list[dict[str, Any]]],
) -> list[dict[str, Any]]:
    categories = [
        category
        for category, products in products_by_category.items()
        if products and CATEGORY_WEIGHTS.get(category, 1) > 0
    ]
    weights = [CATEGORY_WEIGHTS.get(category, 1) for category in categories]

    item_count = rng.choices((1, 2, 3, 4), weights=(38, 36, 19, 7), k=1)[0]
    selected: list[dict[str, Any]] = []
    used: set[tuple[str, str]] = set()

    # Try category-weighted selections first; fall back across all active products
    # if a small category runs out of distinct choices within this order.
    attempts = 0
    while len(selected) < item_count and attempts < 50:
        attempts += 1
        category = rng.choices(categories, weights=weights, k=1)[0]
        product = rng.choice(products_by_category[category])
        key = (product["category"].casefold(), product["name"].casefold())
        if key in used:
            continue
        used.add(key)
        selected.append(
            {
                "category": product["category"],
                "product": product["name"],
                "quantity": rng.choices((1, 2, 3), weights=(72, 23, 5), k=1)[0],
            }
        )

    if len(selected) < item_count:
        all_products = [item for group in products_by_category.values() for item in group]
        remaining = [
            item for item in all_products
            if (item["category"].casefold(), item["name"].casefold()) not in used
        ]
        rng.shuffle(remaining)
        for product in remaining[: item_count - len(selected)]:
            selected.append(
                {
                    "category": product["category"],
                    "product": product["name"],
                    "quantity": rng.choices((1, 2, 3), weights=(72, 23, 5), k=1)[0],
                }
            )

    return selected


def generate_orders(
    start: dt.date,
    end: dt.date,
    min_orders: int,
    max_orders: int,
    seed: int,
    cashiers: list[str],
    products_by_category: dict[str, list[dict[str, Any]]],
) -> tuple[list[dict[str, Any]], dict[str, int]]:
    rng = random.Random(seed)
    orders: list[dict[str, Any]] = []
    daily_counts: dict[str, int] = {}
    current = start

    while current <= end:
        date_text = current.isoformat()
        count = rng.randint(min_orders, max_orders)
        daily_counts[date_text] = count

        # Unique minute slots make the daily ordering deterministic and readable.
        total_minutes = BUSINESS_CLOSE_MINUTE - BUSINESS_OPEN_MINUTE
        minute_slots = sorted(rng.sample(range(total_minutes), count))

        for sequence, minute_offset in enumerate(minute_slots, start=1):
            minute_of_day = BUSINESS_OPEN_MINUTE + minute_offset
            hour, minute = divmod(minute_of_day, 60)
            time_text = f"{hour:02d}:{minute:02d}:00"

            orders.append(
                {
                    "invoice_code": f"SEED-{current:%Y%m%d}-{sequence:03d}",
                    "date": date_text,
                    "time": time_text,
                    "cashier_employee_code": rng.choice(cashiers),
                    "status": rng.choices(ORDER_STATUSES, weights=ORDER_STATUS_WEIGHTS, k=1)[0],
                    "order_type": "dinein",
                    "payment_method": rng.choices(
                        PAYMENT_METHODS, weights=PAYMENT_WEIGHTS, k=1
                    )[0],
                    "items": choose_product_items(rng, products_by_category),
                }
            )

        current += dt.timedelta(days=1)

    return orders, daily_counts


def write_json(path: Path, orders: list[dict[str, Any]]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    payload = {"orders": orders}
    temporary_path = path.with_suffix(path.suffix + ".tmp")

    try:
        temporary_path.write_text(
            json.dumps(payload, ensure_ascii=False, indent=2) + "\n",
            encoding="utf-8",
        )
        temporary_path.replace(path)
    except OSError as exc:
        try:
            temporary_path.unlink(missing_ok=True)
        except OSError:
            pass
        raise SystemExit(f"Gagal menulis order history JSON: {exc}") from exc


def build_parser() -> argparse.ArgumentParser:
    project_root = find_project_root()
    data_dir = project_root / "database" / "seeders" / "data"

    parser = argparse.ArgumentParser(
        description="Generate randomized Warkop Cak Kebo order-history JSON."
    )
    parser.add_argument("--start", type=parse_iso_date, default=DEFAULT_START,
                        help="Tanggal awal inklusif (YYYY-MM-DD). Default: 2026-06-01.")
    parser.add_argument("--end", type=parse_iso_date, default=DEFAULT_END,
                        help="Tanggal akhir inklusif (YYYY-MM-DD). Default: 2026-12-31.")
    parser.add_argument("--min-orders", type=int, default=DEFAULT_MIN_ORDERS,
                        help="Jumlah order minimum per hari. Default: 30.")
    parser.add_argument("--max-orders", type=int, default=DEFAULT_MAX_ORDERS,
                        help="Jumlah order maksimum per hari. Default: 50.")
    parser.add_argument("--seed", type=int, default=DEFAULT_RANDOM_SEED,
                        help="Random seed agar hasil bisa dibuat ulang secara konsisten.")
    parser.add_argument("--products", type=Path, default=data_dir / "products.json",
                        help="Path products.json.")
    parser.add_argument("--users", type=Path, default=data_dir / "users.json",
                        help="Path users.json.")
    parser.add_argument("--employees", type=Path, default=data_dir / "employees.json",
                        help="Path employees.json.")
    parser.add_argument("--output", type=Path, default=data_dir / "order_history.json",
                        help="Path output order_history.json.")
    return parser


def main() -> int:
    parser = build_parser()
    args = parser.parse_args()

    if args.end < args.start:
        parser.error("--end tidak boleh lebih awal daripada --start.")
    if args.min_orders < 1 or args.max_orders < args.min_orders:
        parser.error("Batas order harian tidak valid.")
    if args.max_orders > (BUSINESS_CLOSE_MINUTE - BUSINESS_OPEN_MINUTE):
        parser.error("--max-orders melebihi jumlah slot waktu operasional per hari.")

    cashiers = load_cashiers(args.users, args.employees)
    products = load_products(args.products)
    orders, daily_counts = generate_orders(
        start=args.start,
        end=args.end,
        min_orders=args.min_orders,
        max_orders=args.max_orders,
        seed=args.seed,
        cashiers=cashiers,
        products_by_category=products,
    )
    write_json(args.output, orders)

    print("Order history berhasil dibuat.")
    print(f"Periode       : {args.start} s.d. {args.end}")
    print(f"Jumlah hari   : {len(daily_counts)}")
    print(f"Total order   : {len(orders):,}")
    print(f"Order/hari    : {min(daily_counts.values())}-{max(daily_counts.values())}")
    print(f"Kasir         : {', '.join(cashiers)}")
    print(f"Produk aktif  : {sum(len(items) for items in products.values())}")
    print(f"Output        : {args.output.resolve()}")
    print("Catatan       : JSON hanya berisi order dan item; harga/ID di-resolve oleh PHP seeder.")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except KeyboardInterrupt:
        print("Dibatalkan oleh pengguna.", file=sys.stderr)
        raise SystemExit(130)
