import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { createServer } from "node:http";
import { readFileSync, statSync, createReadStream } from "node:fs";
import path from "node:path";
import test, { after, before } from "node:test";
import puppeteer from "puppeteer";

const root = process.cwd();
const publicRoot = path.join(root, "public");
const renderScript = path.join(root, "tests", "browser", "render-attendance-page.php");
const requests = [];
let server;
let browser;
let baseUrl;

function record(id, status = "on_time") {
    return {
        id,
        employee_id: id,
        employee_name: `Karyawan ${id}`,
        employee_code: `EMP-${id}`,
        position: id % 2 ? "Barista" : "Kasir",
        schedule_date: "2026-11-30",
        scheduled_start_time: "08:00:00",
        scheduled_end_time: "16:00:00",
        clock_in: `2026-11-30T08:${String(id).padStart(2, "0")}:00+07:00`,
        status,
        status_label: status === "late" ? "Terlambat" : "Tepat waktu",
        late_duration_minutes: status === "late" ? 20 : null,
    };
}

function htmlPage(page, query = new URLSearchParams()) {
    const args = ["owner", page, query.get("period") || "month", query.get("from") || "", query.get("to") || "", "42"];
    const html = execFileSync("php", [renderScript, ...args], { encoding: "utf8" });
    return html.replaceAll("http://localhost:8000", baseUrl);
}

function json(response, body, status = 200) {
    response.writeHead(status, { "Content-Type": "application/json; charset=utf-8" });
    response.end(JSON.stringify(body));
}

before(async () => {
    server = createServer((request, response) => {
        const url = new URL(request.url, baseUrl || "http://127.0.0.1");
        requests.push({ method: request.method, url: `${url.pathname}${url.search}` });

        if (url.pathname === "/api/reports/attendance/overview") {
            const latest = [1, 2, 3, 4, 5].map((id) => record(id, id === 2 ? "late" : "on_time"));
            json(response, { success: true, data: {
                period: url.searchParams.get("period") || "month", from: "2026-11-01", to: "2026-11-30",
                metrics: { total_attendance: 5, on_time: 4, late: 1, absent: 2 },
                chart: {
                    labels: ["1 Nov", "2 Nov"],
                    categories: [
                        { key: "on_time", label: "Tepat Waktu", value: 4 },
                        { key: "late", label: "Terlambat", value: 1 },
                        { key: "absent", label: "Tidak Hadir", value: 2 },
                    ],
                    series: { on_time: [2, 2], late: [1, 0], absent: [0, 2] },
                }, latest,
            } });
            return;
        }
        if (url.pathname === "/api/reports/attendance") {
            const page = Number(url.searchParams.get("page") || 1);
            const filtered = url.searchParams.get("status") === "late" ? [record(2, "late")] : [record(1), record(2, "late")];
            json(response, { success: true, data: filtered, meta: {
                current_page: page, last_page: 2, per_page: 20, total: 21,
                from: page === 1 ? 1 : 21, to: page === 1 ? 20 : 21,
                position_options: ["Barista", "Kasir"],
            } });
            return;
        }
        if (url.pathname === "/api/reports/attendance/42") {
            json(response, { success: true, data: {
                ...record(42, "late"), employee_name: "Ayu Lestari", employee_code: "EMP-042",
                shift_name: "Pagi", late_duration_minutes: 16,
                gps: { latitude: null, longitude: null }, selfie_image_url: null,
                is_verified_by_admin: false, location_validation: null, notes: null,
            } });
            return;
        }

        if (url.pathname.startsWith("/reports/attendance")) {
            const query = url.searchParams;
            const page = url.pathname.endsWith("/history") ? "history" : /\/\d+$/.test(url.pathname) ? "detail" : "overview";
            response.writeHead(200, { "Content-Type": "text/html; charset=utf-8" });
            response.end(htmlPage(page, query));
            return;
        }

        const assetPath = path.resolve(publicRoot, `.${decodeURIComponent(url.pathname)}`);
        if (assetPath.startsWith(path.join(publicRoot, "build")) && statSync(assetPath, { throwIfNoEntry: false })?.isFile()) {
            const type = assetPath.endsWith(".css") ? "text/css" : "text/javascript";
            response.writeHead(200, { "Content-Type": `${type}; charset=utf-8` });
            createReadStream(assetPath).pipe(response);
            return;
        }
        response.writeHead(404);
        response.end("Not found");
    });
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    baseUrl = `http://127.0.0.1:${server.address().port}`;
    browser = await puppeteer.launch({ headless: true, args: ["--no-sandbox"] });
});

after(async () => {
    await browser?.close();
    await new Promise((resolve) => server?.close(resolve));
});

test("dashboard has separate KPI and chart filters and draws three colored trend series", async () => {
    const page = await browser.newPage();
    await page.setViewport({ width: 1280, height: 900 });
    requests.length = 0;
    await page.goto(`${baseUrl}/reports/attendance`, { waitUntil: "networkidle0" });
    await page.waitForFunction(() => document.querySelectorAll("[data-latest-employee]").length === 5);
    assert.equal(await page.$$eval("[data-attendance-kpi]", (items) => items.length), 3);
    await page.waitForFunction(() => document.querySelector("[data-attendance-chart-canvas]")?.dataset.series === "on_time,late,absent");
    assert.equal(await page.$eval('[data-attendance-value="total_attendance"]', (element) => element.textContent), "5");

    await page.click('[data-filter-group="attendance-metrics-period"][data-filter-value="today"]');
    await page.waitForFunction(() => document.querySelector("[data-history-link]")?.href.includes("period=today"));
    assert.ok(requests.some((item) => item.url.includes("/api/reports/attendance/overview?period=today")));
    const yearResponse = page.waitForResponse((response) => response.url().includes("/api/reports/attendance/overview?period=year"));
    await page.click('[data-filter-group="attendance-chart-period"][data-filter-value="year"]');
    await yearResponse;
    assert.equal(await page.$$eval('[data-filter-group="attendance-metrics-period"][aria-pressed="true"]', (items) => items[0].dataset.filterValue), "today");
    assert.equal(await page.$$eval('[data-filter-group="attendance-chart-period"][aria-pressed="true"]', (items) => items[0].dataset.filterValue), "year");
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1));
    await page.screenshot({ path: path.join(root, ".superpowers/sdd/2026-11-30-attendance-report/attendance-refresh-preview.png"), fullPage: true });
    await page.close();
});

test("history applies draft filters, paginates, and keeps the selected period on detail navigation", async () => {
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844 });
    requests.length = 0;
    await page.goto(`${baseUrl}/reports/attendance/history?period=custom&from=2026-11-01&to=2026-11-20`, { waitUntil: "networkidle0" });
    await page.waitForFunction(() => document.querySelector("[data-history-list]")?.textContent.includes("Karyawan 1"));
    const initialCount = requests.filter((item) => item.url.startsWith("/api/reports/attendance?")).length;
    await page.select("[data-filter-status]", "late");
    await new Promise((resolve) => setTimeout(resolve, 100));
    assert.equal(requests.filter((item) => item.url.startsWith("/api/reports/attendance?")).length, initialCount);
    await page.click("[data-apply-filters]");
    await page.waitForFunction(() => document.querySelector("[data-history-list]")?.textContent.includes("Karyawan 2"));
    assert.ok(requests.some((item) => item.url.includes("status=late") && item.url.includes("from=2026-11-01")));
    const nextPageResponse = page.waitForResponse((response) => response.url().includes("page=2"));
    await page.click("[data-next-page]");
    await nextPageResponse;
    const detailHref = await page.$eval("[data-detail-link]", (link) => link.href);
    assert.ok(detailHref.includes("period=custom"));
    assert.ok(detailHref.includes("from=2026-11-01"));
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1));
    await page.close();
});

test("attendance detail loads authorized metadata and handles missing selfie and GPS", async () => {
    const page = await browser.newPage();
    requests.length = 0;
    await page.goto(`${baseUrl}/reports/attendance/42?period=week`, { waitUntil: "networkidle0" });
    await page.waitForFunction(() => document.querySelector("[data-detail-content]")?.hidden === false);
    assert.equal(await page.$eval("[data-detail-name]", (element) => element.textContent), "Ayu Lestari");
    assert.equal(await page.$eval("[data-detail-gps]", (element) => element.textContent), "Informasi GPS tidak tersedia.");
    assert.equal(await page.$eval("[data-selfie-empty]", (element) => element.classList.contains("hidden")), false);
    assert.ok(requests.some((item) => item.url === "/api/reports/attendance/42"));
    await page.close();
});
