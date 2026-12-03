import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { createServer } from "node:http";
import { readFileSync, statSync } from "node:fs";
import path from "node:path";
import test, { after, before } from "node:test";
import puppeteer from "puppeteer";

const root = process.cwd();
const publicRoot = path.join(root, "public");
const renderScript = path.join(
    root,
    "tests",
    "browser",
    "render-schedule-page.php",
);
const manifest = JSON.parse(
    readFileSync(path.join(publicRoot, "build", "manifest.json"), "utf8"),
);
const pages = {
    owner: execFileSync("php", [renderScript, "owner"], { encoding: "utf8" }),
    admin: execFileSync("php", [renderScript, "admin"], { encoding: "utf8" }),
};
let browser;
const apiEmployees = [
    { id: 101, employee_code: "DEMO-01", full_name: "Ayu Lestari", position: "Barista", is_active: true },
    { id: 102, employee_code: "DEMO-02", full_name: "Bima Saputra", position: "Cashier", is_active: true },
    { id: 104, employee_code: "DEMO-04", full_name: "Raka Pratama", position: "Barista", is_active: true },
    { id: 105, employee_code: "DEMO-05", full_name: "Dina Maharani", position: "Cashier", is_active: false },
    { id: 106, employee_code: "DEMO-06", full_name: "Contoh Administrator", position: "Admin", is_active: true },
    { id: 107, employee_code: "DEMO-07", full_name: "Contoh Pengembang", position: "Developer", is_active: true },
    { id: 108, employee_code: "DEMO-08", full_name: "Contoh Pemilik", position: "Owner", is_active: true },
];
let apiSchedules = [];
let apiWeek = null;
let nextScheduleId = 6;
const apiRequests = [];

function addDays(dateString, days) {
    const date = new Date(`${dateString}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

function scheduleResource(schedule) {
    const endsNextDay = schedule.end_time < schedule.start_time;

    return {
        ...schedule,
        start_time: `${schedule.start_time.slice(0, 5)}:00`,
        end_time: `${schedule.end_time.slice(0, 5)}:00`,
        end_date: endsNextDay
            ? addDays(schedule.schedule_date, 1)
            : schedule.schedule_date,
        ends_next_day: endsNextDay,
    };
}

function resetApiStore(from) {
    apiWeek = from;
    nextScheduleId = 7;
    apiSchedules = [
        [101, -1, "Malam", "22:00", "01:00"],
        [101, 0, "Pagi", "07:00", "15:00"],
        [102, 0, "Pagi", "07:00", "15:00"],
        [104, 2, "Pagi", "08:00", "16:00"],
        [101, 3, "Sore", "14:00", "22:00"],
        [102, 4, "Sore", "14:00", "22:00"],
    ].map(([employeeId, offset, shiftName, startTime, endTime], index) => ({
        id: index + 1,
        employee_id: employeeId,
        shift_name: shiftName,
        schedule_date: addDays(from, offset),
        start_time: startTime,
        end_time: endTime,
        employee: apiEmployees.find((employee) => employee.id === employeeId),
    }));
}

function json(response, status, body) {
    response.writeHead(status, { "Content-Type": "application/json; charset=utf-8" });
    response.end(JSON.stringify(body));
}

async function serveScheduleApi(request, response, url) {
    apiRequests.push({ method: request.method, url: `${url.pathname}${url.search}` });
    const segments = url.pathname.split("/").filter(Boolean);

    if (url.pathname === "/api/employees" && request.method === "GET") {
        const activeOnly = ["1", "true"].includes(url.searchParams.get("is_active"));
        const includeId = url.searchParams.get("include_id");
        const employees = apiEmployees.filter(
            (employee) => !activeOnly || employee.is_active || String(employee.id) === includeId,
        );
        json(response, 200, { success: true, data: employees });
        return;
    }

    if (url.pathname === "/api/employee-schedules" && request.method === "GET") {
        const from = url.searchParams.get("from");
        const to = url.searchParams.get("to");
        if (!apiSchedules.length || apiWeek !== from) resetApiStore(from);

        const position = url.searchParams.get("position")?.toLocaleLowerCase("id-ID");
        const query = url.searchParams.get("q")?.trim().toLocaleLowerCase("id-ID");
        if (query === "__slow__") {
            await new Promise((resolve) => setTimeout(resolve, 350));
        }
        if (query === "__error__") {
            json(response, 503, {
                success: false,
                message: "Jadwal sementara belum dapat dimuat.",
            });
            return;
        }
        const schedules = apiSchedules
            .filter((schedule) =>
                (schedule.schedule_date >= from && schedule.schedule_date <= to) ||
                (schedule.schedule_date === addDays(from, -1) &&
                    schedule.end_time < schedule.start_time &&
                    schedule.end_time > "00:00"),
            )
            .filter((schedule) => !position || schedule.employee.position.toLocaleLowerCase("id-ID") === position)
            .filter((schedule) => !query || `${schedule.employee.full_name} ${schedule.employee.employee_code}`.toLocaleLowerCase("id-ID").includes(query))
            .sort((left, right) => left.schedule_date.localeCompare(right.schedule_date) || left.start_time.localeCompare(right.start_time))
            .map(scheduleResource);
        json(response, 200, { success: true, data: schedules });
        return;
    }

    const collection = segments[0] === "api" && segments[1] === "employee-schedules";
    if (!collection) {
        json(response, 404, { success: false, message: "Endpoint tidak ditemukan." });
        return;
    }

    let body = {};
    if (request.method === "POST" || request.method === "PUT") {
        const chunks = [];
        for await (const chunk of request) chunks.push(chunk);
        body = JSON.parse(Buffer.concat(chunks).toString("utf8") || "{}");
    }

    if (segments.length === 2 && request.method === "POST") {
        const employee = apiEmployees.find((item) => item.id === Number(body.employee_id));
        const record = {
            ...body,
            id: nextScheduleId++,
            employee_id: Number(body.employee_id),
            employee,
        };
        apiSchedules.push(record);
        json(response, 201, { success: true, data: scheduleResource(record) });
        return;
    }

    const id = Number(segments[2]);
    const index = apiSchedules.findIndex((schedule) => String(schedule.id) === String(id));
    if (index < 0) {
        json(response, 404, { success: false, message: "Jadwal tidak ditemukan." });
        return;
    }

    if (request.method === "GET") {
        json(response, 200, { success: true, data: scheduleResource(apiSchedules[index]) });
        return;
    }
    if (request.method === "PUT") {
        const employee = apiEmployees.find((item) => item.id === Number(body.employee_id));
        apiSchedules[index] = { ...apiSchedules[index], ...body, employee_id: Number(body.employee_id), employee };
        json(response, 200, { success: true, data: scheduleResource(apiSchedules[index]) });
        return;
    }
    if (request.method === "DELETE") {
        apiSchedules.splice(index, 1);
        json(response, 200, { success: true, message: "Jadwal berhasil dihapus." });
        return;
    }

    json(response, 405, { success: false, message: "Metode tidak didukung." });
}

function servePublic(request, response) {
    const requestUrl = new URL(request.url, "http://127.0.0.1");
    const requestedPath = decodeURIComponent(requestUrl.pathname);
    if (requestedPath.startsWith("/api/")) {
        void serveScheduleApi(request, response, requestUrl).catch((error) => {
            json(response, 500, { success: false, message: error.message });
        });
        return;
    }
    const page =
        requestedPath === "/owner"
            ? pages.owner
            : requestedPath === "/admin"
              ? pages.admin
              : null;

    if (page) {
        apiSchedules = [];
        apiWeek = null;
        apiRequests.length = 0;
        const port = server.address().port;
        response.writeHead(200, { "Content-Type": "text/html; charset=utf-8" });
        const localAsset = (entry) =>
            `http://127.0.0.1:${port}/build/${manifest[entry].file}`;
        const html = page
            .replaceAll("http://warkop-ckb.test/", `http://127.0.0.1:${port}/`)
            .replace(
                /<script type="module" src="http:\/\/\[::1\]:5173\/@vite\/client"><\/script>/g,
                "",
            )
            .replaceAll(
                "http://[::1]:5173/resources/css/app.css",
                localAsset("resources/css/app.css"),
            )
            .replaceAll(
                "http://[::1]:5173/resources/js/app.js",
                localAsset("resources/js/app.js"),
            )
            .replaceAll(
                "http://[::1]:5173/resources/js/schedule/index.js",
                localAsset("resources/js/schedule/index.js"),
            );
        response.end(html);
        return;
    }

    const filePath = path.resolve(publicRoot, `.${requestedPath}`);
    if (
        !filePath.startsWith(publicRoot + path.sep) ||
        !statSync(filePath, { throwIfNoEntry: false })?.isFile()
    ) {
        response.writeHead(404);
        response.end();
        return;
    }

    const extension = path.extname(filePath);
    const type =
        extension === ".js"
            ? "text/javascript"
            : extension === ".css"
              ? "text/css"
              : "application/octet-stream";
    response.writeHead(200, { "Content-Type": type });
    response.end(readFileSync(filePath));
}

const server = createServer(servePublic);

async function allowAvatarPlaceholder(page) {
    await page.setRequestInterception(true);
    page.on("request", (request) => {
        if (request.url().startsWith("https://ui-avatars.com/")) {
            void request.respond({
                status: 200,
                contentType: "image/svg+xml",
                body: '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><rect width="40" height="40" fill="#dce5f2"/></svg>',
            });
            return;
        }

        void request.continue();
    });
}

before(async () => {
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    browser = await puppeteer.launch({
        headless: true,
        args: ["--no-sandbox", "--disable-setuid-sandbox"],
    });
});

after(async () => {
    await browser?.close();
    await new Promise((resolve) => server.close(resolve));
});

test("owner can create, edit, delete, navigate, search, and filter API schedules", async () => {
    const page = await browser.newPage({
        viewport: { width: 1440, height: 1000 },
    });
    page.setDefaultTimeout(10000);
    await allowAvatarPlaceholder(page);
    const browserErrors = [];
    page.on("pageerror", (error) => browserErrors.push(error.message));
    page.on("console", (message) => {
        if (
            message.type() === "error" &&
            !message.text().includes("server responded with a status of 503")
        ) {
            browserErrors.push(message.text());
        }
    });
    await page.goto(`http://127.0.0.1:${server.address().port}/owner`, {
        waitUntil: "networkidle0",
    });
    await page.waitForSelector("#schedule-week [data-schedule-id]");

    assert.equal(
        await page.$$eval("#btn-add-schedule", (elements) => elements.length),
        1,
    );
    assert.equal(
        await page.$$eval(
            "#schedule-week [data-schedule-id]",
            (elements) => elements.length,
        ),
        6,
    );
    assert.match(
        await page.$eval('[data-schedule-id="1"]', (card) => card.textContent),
        /Mulai/,
    );

    await page.click("#btn-add-schedule");
    await page.waitForSelector("#schedule-form-modal:not(.hidden)");
    assert.equal(
        await page.$$eval(
            "#schedule-employee option",
            (elements) => elements.length,
        ),
        7,
    );
    await page.select("#schedule-employee", "101");
    assert.equal(
        await page.$eval("#schedule-position", (input) => input.value),
        "Barista",
    );
    await page.$eval("#schedule-shift-name", (input) => {
        input.value = "Tes Tambah";
    });
    await page.$eval("#schedule-date", (input) => {
        input.value =
            document.querySelector("#schedule-app").dataset.currentDate;
    });
    await page.$eval("#schedule-start-time", (input) => {
        input.value = "22:00";
    });
    await page.$eval("#schedule-end-time", (input) => {
        input.value = "01:00";
    });
    await page.click("#btn-save-schedule");
    await page.waitForSelector("#schedule-form-modal.hidden");
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 7,
    );
    assert.match(
        await page.$eval('[data-schedule-id="7"]', (card) => card.textContent),
        /\+1 hari/,
    );

    const scheduleId = "7";
    await page.click(`#schedule-week [data-schedule-id="${scheduleId}"]`);
    await page.waitForSelector("#schedule-detail-modal:not(.hidden)");
    assert.match(
        await page.$eval("#schedule-detail-content", (element) => element.textContent),
        /Tanggal Selesai/,
    );
    await page.click("#btn-edit-schedule");
    await page.waitForSelector("#schedule-form-modal:not(.hidden)");
    await page.$eval("#schedule-shift-name", (input) => {
        input.value = "Tes Edit";
    });
    await page.click("#btn-save-schedule");
    await page.waitForSelector("#schedule-form-modal.hidden");
    await page.click(`#schedule-week [data-schedule-id="${scheduleId}"]`);
    try {
        await page.waitForFunction(() =>
            document
                .querySelector("#schedule-detail-content")
                ?.textContent.includes("Tes Edit"),
        );
    } catch {
        throw new Error(
            `Updated detail did not render: ${await page.$eval("#schedule-detail-content", (element) => element.textContent)}; API record: ${JSON.stringify(apiSchedules.find((schedule) => String(schedule.id) === "7"))}; requests: ${JSON.stringify(apiRequests)}`,
        );
    }
    await page.click("#btn-delete-schedule");
    await page.waitForSelector(".swal2-confirm");
    await page.click(".swal2-confirm");
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 6,
    );

    const previousWeek = await page.$eval(
        "#week-label",
        (label) => label.textContent,
    );
    await page.click("#btn-next-week");
    await page.waitForFunction(
        (previous) =>
            document.querySelector("#week-label")?.textContent !== previous,
        {},
        previousWeek,
    );
    await page.select("#position-filter", "Cashier");
    await page.click("#btn-current-week");
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 2,
    );
    assert.ok(apiRequests.some(({ url }) => url.includes("position=Cashier")));
    const searchResponse = page.waitForResponse((response) =>
        response.url().includes("/api/employee-schedules?") &&
        response.url().includes("q=Bima"),
    );
    await page.type("#schedule-search", "Bima");
    await searchResponse;
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 2,
    );
    assert.ok(apiRequests.some(({ url }) => url.includes("q=Bima")));

    await page.click("#btn-clear-filters");
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 6,
    );

    const slowResponse = page.waitForResponse((response) =>
        response.url().includes("q=__slow__"),
    );
    await page.$eval("#schedule-search", (input) => {
        input.value = "__slow__";
        input.dispatchEvent(new Event("input", { bubbles: true }));
    });
    await page.waitForFunction(
        () =>
            !document.querySelector("#schedule-status")?.classList.contains("hidden") &&
            document.querySelector("#schedule-status")?.textContent.includes("Memuat jadwal"),
    );
    await slowResponse;
    await page.waitForFunction(() =>
        document
            .querySelector("#schedule-status")
            ?.textContent.includes("Tidak ada jadwal yang cocok"),
    );

    const failedResponse = page.waitForResponse((response) =>
        response.url().includes("q=__error__") && response.status() === 503,
    );
    await page.$eval("#schedule-search", (input) => {
        input.value = "__error__";
        input.dispatchEvent(new Event("input", { bubbles: true }));
    });
    await failedResponse;
    await page.waitForSelector("#btn-retry-schedule");
    assert.match(
        await page.$eval("#schedule-status", (element) => element.textContent),
        /Jadwal sementara belum dapat dimuat/,
    );

    const retryResponse = page.waitForResponse((response) =>
        response.url().includes("q=__error__") && response.status() === 503,
    );
    await page.click("#btn-retry-schedule");
    await retryResponse;
    await page.waitForSelector("#btn-retry-schedule");

    const recoveredResponse = page.waitForResponse((response) =>
        response.url().includes("/api/employee-schedules?") &&
        !response.url().includes("q="),
    );
    await page.click("#btn-clear-filters");
    await recoveredResponse;
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 6,
    );
    assert.deepEqual(browserErrors, []);
    await page.close();
});

test("admin can search, filter, navigate, and view details without mutation controls", async () => {
    const page = await browser.newPage({
        viewport: { width: 390, height: 844 },
    });
    page.setDefaultTimeout(10000);
    await allowAvatarPlaceholder(page);
    const browserErrors = [];
    page.on("pageerror", (error) => browserErrors.push(error.message));
    page.on("console", (message) => {
        if (message.type() === "error") browserErrors.push(message.text());
    });
    await page.goto(`http://127.0.0.1:${server.address().port}/admin`, {
        waitUntil: "networkidle0",
    });
    await page.waitForSelector("#schedule-week [data-schedule-id]");
    assert.equal(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
        true,
    );

    assert.equal(
        await page.$$eval("#btn-add-schedule", (elements) => elements.length),
        0,
    );
    assert.equal(
        await page.$$eval("#schedule-form", (elements) => elements.length),
        0,
    );
    assert.equal(
        await page.$$eval("#btn-edit-schedule", (elements) => elements.length),
        0,
    );
    assert.equal(
        await page.$$eval(
            "#btn-delete-schedule",
            (elements) => elements.length,
        ),
        0,
    );

    await page.select("#position-filter", "Barista");
    await page.waitForFunction(
        () =>
            document.querySelectorAll("#schedule-week [data-schedule-id]")
                .length === 4,
    );
    await page.click("#schedule-week [data-schedule-id]");
    await page.waitForSelector("#schedule-detail-modal:not(.hidden)");
    assert.equal(
        await page.$$eval(
            "#schedule-detail-actions",
            (elements) => elements.length,
        ),
        0,
    );
    await page.click("#btn-next-week");
    await page.click("#btn-current-week");
    await page.type("#schedule-search", "Bima");
    await page.waitForSelector("#schedule-status:not(.hidden)");
    assert.deepEqual(browserErrors, []);
    await page.close();
});
