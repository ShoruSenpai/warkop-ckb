import test from "node:test";
import assert from "node:assert/strict";
import { FixtureAdapter } from "../../resources/js/schedule/mock-adapter.js";

globalThis.document = {
    cookie: "",
    querySelector: () => null,
};

const { ApiAdapter } = await import("../../resources/js/schedule/service.js");

test("fixture CRUD changes only its in-memory collection and resolves employee records", async () => {
    const adapter = new FixtureAdapter(new Date(2026, 10, 25));
    const created = await adapter.createSchedule({
        employee_id: 101,
        shift_name: "Pagi",
        schedule_date: "2026-11-29",
        start_time: "07:00",
        end_time: "15:00",
    });

    assert.equal(created.source, "local-fixture");
    assert.equal(created.data.employee.full_name, "Ayu Lestari");

    const edited = await adapter.updateSchedule(created.data.id, {
        employee_id: 102,
        shift_name: "Sore",
        schedule_date: "2026-11-29",
        start_time: "14:00",
        end_time: "22:00",
    });
    assert.equal(edited.data.employee.full_name, "Bima Saputra");
    assert.equal(edited.data.shift_name, "Sore");

    await adapter.deleteSchedule(created.data.id);
    await assert.rejects(
        adapter.getScheduleById(created.data.id),
        /tidak ditemukan/,
    );
    assert.equal(adapter.schedules.length, 5);
});

test("new schedule choices include active employees only when requested", async () => {
    const adapter = new FixtureAdapter(new Date(2026, 10, 25));
    const result = await adapter.getEmployeesForSchedule({ is_active: true });

    assert.equal(result.data.length, 6);
    assert.ok(result.data.every((employee) => employee.is_active));
});

test("API adapter sends schedule filters and employee include id through apiFetch", async () => {
    const calls = [];
    globalThis.fetch = async (url, options = {}) => {
        calls.push({ url, options });

        return new Response(JSON.stringify({ success: true, data: [] }), {
            status: 200,
            headers: { "Content-Type": "application/json" },
        });
    };
    const adapter = new ApiAdapter();

    await adapter.getSchedules({
        from: "2026-11-23",
        to: "2026-11-29",
        position: "Barista",
        q: "Ayu Lestari",
    });
    await adapter.getEmployeesForSchedule({
        is_active: true,
        include_id: 105,
    });

    assert.equal(
        calls[0].url,
        "/api/employee-schedules?from=2026-11-23&to=2026-11-29&position=Barista&q=Ayu+Lestari",
    );
    assert.equal(
        calls[1].url,
        "/api/employees?is_active=1&include_id=105",
    );
    assert.equal(calls[0].options.credentials, "same-origin");
});

test("API adapter sends CRUD methods and exposes server validation errors", async () => {
    const calls = [];
    globalThis.fetch = async (url, options = {}) => {
        calls.push({ url, options });

        if (options.method === "DELETE") {
            return new Response(JSON.stringify({ success: true }), {
                status: 200,
            });
        }

        if (options.method === "PUT") {
            return new Response(
                JSON.stringify({
                    success: false,
                    message: "Data tidak valid.",
                    errors: { start_time: ["Jadwal bertumpang tindih."] },
                }),
                { status: 422 },
            );
        }

        return new Response(JSON.stringify({ success: true, data: { id: 42 } }), {
            status: 201,
            headers: { "Content-Type": "application/json" },
        });
    };
    const adapter = new ApiAdapter();
    const payload = {
        employee_id: 7,
        shift_name: "Malam",
        schedule_date: "2026-11-30",
        start_time: "22:00",
        end_time: "01:00",
    };

    await adapter.createSchedule(payload);
    await assert.rejects(
        adapter.updateSchedule(42, payload),
        (error) =>
            error.status === 422 &&
            error.data.errors.start_time[0] === "Jadwal bertumpang tindih.",
    );
    await adapter.deleteSchedule(42);

    assert.deepEqual(
        calls.map(({ url, options }) => [url, options.method ?? "GET"]),
        [
            ["/api/employee-schedules", "POST"],
            ["/api/employee-schedules/42", "PUT"],
            ["/api/employee-schedules/42", "DELETE"],
        ],
    );
    assert.deepEqual(JSON.parse(calls[0].options.body), payload);
});
