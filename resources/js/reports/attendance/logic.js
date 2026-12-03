const PERIODS = new Set(["today", "week", "month", "year", "custom"]);
const CATEGORY_KEYS = ["on_time", "late", "absent"];

export function isValidCustomRange(from, to) {
    return isRealDate(from) && isRealDate(to) && from <= to;
}

export function buildPeriodQuery({ period = "month", from = "", to = "" } = {}) {
    if (!PERIODS.has(period)) return null;

    const query = new URLSearchParams({ period });
    if (period !== "custom") return query;
    if (!isValidCustomRange(from, to)) return null;

    query.set("from", from);
    query.set("to", to);
    return query;
}

export function buildHistoryQuery(filters = {}) {
    const query = buildPeriodQuery(filters);
    if (!query) return null;

    for (const key of ["search", "position", "status", "employee_id", "page", "per_page"]) {
        const value = String(filters[key] ?? "").trim();
        if (value) query.set(key, value);
    }

    return query;
}

export function buildHistoryUrl(filters = {}) {
    const query = buildPeriodQuery(filters);

    return query
        ? `/reports/attendance/history?${query.toString()}`
        : "/reports/attendance/history";
}

export function preserveReportPeriod(path, period = {}) {
    const query = buildPeriodQuery(period);
    if (!query) return path;

    const [pathname, hash = ""] = path.split("#", 2);
    const [base, existing = ""] = pathname.split("?", 2);
    const params = new URLSearchParams(existing);
    for (const [key, value] of query) params.set(key, value);

    const suffix = hash ? `#${hash}` : "";
    return `${base}?${params.toString()}${suffix}`;
}

export function normalizeAttendanceChart(chart = {}) {
    if (!Array.isArray(chart.categories) || chart.categories.length !== CATEGORY_KEYS.length) {
        return [];
    }

    const categories = new Map(chart.categories.map((category) => [category.key, category]));
    if (CATEGORY_KEYS.some((key) => !categories.has(key))) return [];

    return CATEGORY_KEYS.map((key) => {
        const category = categories.get(key);
        const value = Number(category.value);

        if (!Number.isFinite(value) || value < 0 || typeof category.label !== "string") {
            return null;
        }

        return { key, label: category.label, value };
    }).filter(Boolean);
}

export function normalizeAttendanceSeries(chart = {}) {
    const keys = ["on_time", "late", "absent"];
    if (!Array.isArray(chart.labels) || !chart.labels.length || !chart.series) return [];

    return keys.map((key, index) => {
        const labels = ["Tepat Waktu", "Terlambat", "Tidak Hadir"];
        const values = chart.series[key];
        if (!Array.isArray(values) || values.length !== chart.labels.length) return null;
        const normalized = values.map(Number);
        if (normalized.some((value) => !Number.isFinite(value) || value < 0)) return null;
        return { key, label: labels[index], values: normalized };
    }).filter(Boolean);
}

function isRealDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(`${value}T00:00:00.000Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}
