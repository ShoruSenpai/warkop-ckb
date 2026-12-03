import assert from "node:assert/strict";
import test from "node:test";
import { lastSevenBusinessDates } from "../../resources/js/dashboard/period.js";

test("the shared seven-day KPI range follows the Asia/Jakarta date", () => {
    const afterUtcMidnight = new Date("2026-11-28T18:30:00.000Z");

    assert.deepEqual(lastSevenBusinessDates(afterUtcMidnight), {
        startDate: "2026-11-23",
        endDate: "2026-11-29",
    });
});

test("the shared seven-day KPI range crosses a month boundary", () => {
    const atStartOfJakartaMonth = new Date("2026-11-30T17:30:00.000Z");

    assert.deepEqual(lastSevenBusinessDates(atStartOfJakartaMonth), {
        startDate: "2026-11-25",
        endDate: "2026-12-01",
    });
});
