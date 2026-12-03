import assert from "node:assert/strict";
import test from "node:test";
import {
    buildHistoryQuery,
    buildHistoryUrl,
    buildPeriodQuery,
    isValidCustomRange,
    normalizeAttendanceChart,
    normalizeAttendanceSeries,
    preserveReportPeriod,
} from "../../resources/js/reports/attendance/logic.js";

test("standard periods create one period-only query", () => {
    for (const period of ["today", "week", "month", "year"]) {
        assert.equal(buildPeriodQuery({ period }).toString(), `period=${period}`);
    }
});

test("custom period requires ordered real dates and preserves both bounds", () => {
    assert.equal(isValidCustomRange("2026-11-01", "2026-11-30"), true);
    assert.equal(isValidCustomRange("2026-11-30", "2026-11-01"), false);
    assert.equal(isValidCustomRange("2026-02-30", "2026-03-01"), false);
    assert.equal(buildPeriodQuery({ period: "custom", from: "2026-11-01", to: "2026-11-30" }).toString(),
        "period=custom&from=2026-11-01&to=2026-11-30");
    assert.equal(buildPeriodQuery({ period: "custom", from: "", to: "" }), null);
});

test("history query contains only applied values and the requested page", () => {
    const query = buildHistoryQuery({
        period: "month",
        search: "  Rara Putri ",
        position: "Barista",
        status: "late",
        page: 2,
        per_page: 20,
        employee_id: "",
    });

    assert.equal(query.toString(), "period=month&search=Rara+Putri&position=Barista&status=late&page=2&per_page=20");
});

test("history and detail navigation preserve the selected custom period", () => {
    const period = { period: "custom", from: "2026-11-01", to: "2026-11-15" };

    assert.equal(
        buildHistoryUrl(period),
        "/reports/attendance/history?period=custom&from=2026-11-01&to=2026-11-15",
    );
    assert.equal(
        preserveReportPeriod("/reports/attendance/42", period),
        "/reports/attendance/42?period=custom&from=2026-11-01&to=2026-11-15",
    );
});

test("chart normalization keeps the three backend categories mutually exclusive", () => {
    assert.deepEqual(
        normalizeAttendanceChart({
            categories: [
                { key: "on_time", label: "Tepat Waktu", value: 12 },
                { key: "late", label: "Terlambat", value: 3 },
                { key: "absent", label: "Tidak Hadir", value: 2 },
            ],
        }),
        [
            { key: "on_time", label: "Tepat Waktu", value: 12 },
            { key: "late", label: "Terlambat", value: 3 },
            { key: "absent", label: "Tidak Hadir", value: 2 },
        ],
    );
    assert.deepEqual(normalizeAttendanceChart({ categories: [] }), []);
});

test("chart series produces three trend datasets without combining categories", () => {
    assert.deepEqual(normalizeAttendanceSeries({
        labels: ["1 Nov", "2 Nov"],
        series: {
            on_time: [3, 2],
            late: [1, 0],
            absent: [0, 2],
        },
    }), [
        { key: "on_time", label: "Tepat Waktu", values: [3, 2] },
        { key: "late", label: "Terlambat", values: [1, 0] },
        { key: "absent", label: "Tidak Hadir", values: [0, 2] },
    ]);
    assert.deepEqual(normalizeAttendanceSeries({ labels: [], series: {} }), []);
});
