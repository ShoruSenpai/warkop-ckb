import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { createServer } from "node:http";
import { readFileSync, statSync } from "node:fs";
import path from "node:path";
import test, { after, before } from "node:test";
import puppeteer from "puppeteer";

const root = process.cwd();
const publicRoot = path.join(root, "public");
const renderScript = path.join(root, "tests", "browser", "render-users-page.php");
const manifest = JSON.parse(
    readFileSync(path.join(publicRoot, "build", "manifest.json"), "utf8"),
);
const pageHtml = execFileSync("php", [renderScript], { encoding: "utf8" });
const apiRequests = [];
const apiPayloads = [];
let browser;
let accounts;
let inactiveEmployees;

function employee(id, userId, employeeCode, fullName, position, { active = true, hasPin = false } = {}) {
    return {
        id, user_id: userId, employee_code: employeeCode, full_name: fullName,
        position, phone_number: "08123456789", is_active: active, has_pin: hasPin,
        created_at: "2026-01-01T00:00:00Z", updated_at: "2026-01-01T00:00:00Z",
    };
}

function user(id, username, role, accountEmployee) {
    return {
        user: {
            id, username, email: `${username}@warkop.test`, role,
            created_at: "2026-01-01T00:00:00Z", updated_at: "2026-01-01T00:00:00Z",
        },
        employee: accountEmployee,
    };
}

function resetApiState() {
    accounts = [
        user(1, "owner", "owner", employee(1, 1, "EMP-001", "Owner Warkop", "Owner Operasional")),
        user(2, "admin", "admin", employee(2, 2, "EMP-002", "Admin Warkop", "Supervisor")),
        user(3, "rara.putri", "cashier", employee(3, 3, "EMP-003", "Rara Putri", "Barista", { hasPin: true })),
        user(4, "staff.satu", "employee", employee(4, 4, "EMP-004", "Staff Satu", "Barista")),
        user(5, "staff.dua", "employee", employee(5, 5, "EMP-005", "Staff Dua", "Cook")),
        user(6, "kasir.dua", "cashier", employee(6, 6, "EMP-006", "Kasir Dua", "Kasir")),
        user(7, "staff.tiga", "employee", employee(7, 7, "EMP-007", "Staff Tiga", "Kitchen")),
    ];
    inactiveEmployees = [employee(8, null, "EMP-008", "Lina Pertiwi", "Kasir", { active: false, hasPin: true })];
}

async function readJson(request) {
    const chunks = [];
    for await (const chunk of request) chunks.push(chunk);
    const body = chunks.length ? JSON.parse(Buffer.concat(chunks).toString("utf8")) : {};
    if (request.method !== "GET") apiPayloads.push({ path: request.url, body });
    return body;
}

function respond(response, status, data) {
    response.writeHead(status, { "Content-Type": "application/json" });
    response.end(JSON.stringify(data));
}

async function serve(request, response) {
    const url = new URL(request.url, "http://127.0.0.1");
    if (url.pathname.startsWith("/api/")) {
        apiRequests.push(`${request.method} ${url.pathname}`);
        const body = await readJson(request);
        if (request.method === "GET" && url.pathname === "/api/users") {
            respond(response, 200, { success: true, data: accounts });
            return;
        }
        if (request.method === "GET" && url.pathname === "/api/employees/inactive") {
            respond(response, 200, { success: true, data: inactiveEmployees });
            return;
        }
        const accountMatch = url.pathname.match(/^\/api\/users\/(\d+)$/);
        if (request.method === "GET" && accountMatch) {
            const account = accounts.find(({ user: accountUser }) => accountUser.id === Number(accountMatch[1]));
            respond(response, account ? 200 : 404, account ? { success: true, data: account } : { message: "Akun tidak ditemukan." });
            return;
        }
        if (request.method === "POST" && url.pathname === "/api/users") {
            if (body.username === "duplicate") {
                respond(response, 422, {
                    message: "The username has already been taken.",
                    errors: { username: ["Username sudah digunakan."] },
                });
                return;
            }
            const id = Math.max(...accounts.map(({ user: accountUser }) => accountUser.id)) + 1;
            const employeeId = Math.max(0, ...accounts.map(({ employee: item }) => item?.id ?? 0), ...inactiveEmployees.map((item) => item.id)) + 1;
            const now = new Date().toISOString();
            const created = user(id, body.username, body.role, {
                ...employee(employeeId, id, body.employee.employee_code, body.employee.full_name, body.employee.position, { hasPin: Boolean(body.employee.pin_code) }),
                phone_number: body.employee.phone_number || null,
                created_at: now,
                updated_at: now,
            });
            created.user.email = body.email;
            accounts.unshift(created);
            respond(response, 201, { success: true, message: "Akun berhasil dibuat.", data: created });
            return;
        }
        const reactivateMatch = url.pathname.match(/^\/api\/employees\/(\d+)\/reactivate$/);
        if (request.method === "POST" && reactivateMatch) {
            const item = inactiveEmployees.find(({ id }) => id === Number(reactivateMatch[1]));
            if (!item) {
                respond(response, 409, { success: false, message: "Karyawan tidak aktif ditemukan." });
                return;
            }
            const id = Math.max(...accounts.map(({ user: accountUser }) => accountUser.id)) + 1;
            const now = new Date().toISOString();
            const reactivatedEmployee = {
                ...item,
                employee_code: body.employee.employee_code,
                full_name: body.employee.full_name,
                position: body.employee.position,
                phone_number: body.employee.phone_number || null,
                user_id: id,
                is_active: true,
                has_pin: body.employee.pin_code ? true : item.has_pin,
                updated_at: now,
            };
            const created = user(id, body.username, body.role, reactivatedEmployee);
            created.user.email = body.email;
            created.user.created_at = now;
            created.user.updated_at = now;
            inactiveEmployees = inactiveEmployees.filter(({ id: employeeId }) => employeeId !== item.id);
            accounts.unshift(created);
            respond(response, 200, { success: true, message: "Karyawan aktif kembali.", data: created });
            return;
        }
        const resignMatch = url.pathname.match(/^\/api\/users\/(\d+)\/resign$/);
        if (request.method === "POST" && resignMatch) {
            const index = accounts.findIndex(({ user: accountUser }) => accountUser.id === Number(resignMatch[1]));
            if (index < 0) {
                respond(response, 404, { success: false, message: "Akun tidak ditemukan." });
                return;
            }
            const [removed] = accounts.splice(index, 1);
            inactiveEmployees.unshift({ ...removed.employee, user_id: null, is_active: false, updated_at: new Date().toISOString() });
            respond(response, 200, { success: true, data: { deleted_user_id: removed.user.id, deleted_username: removed.user.username, employee: inactiveEmployees[0] } });
            return;
        }
        respond(response, 404, { success: false, message: "API route test tidak ditemukan." });
        return;
    }

    if (url.pathname === "/users") {
        const port = server.address().port;
        const asset = (entry) => `http://127.0.0.1:${port}/build/${manifest[entry].file}`;
        const html = pageHtml
            .replaceAll("http://warkop-ckb.test/", `http://127.0.0.1:${port}/`)
            .replace(
                /<script type="module" src="http:\/\/\[::1\]:5173\/@vite\/client"><\/script>/g,
                "",
            )
            .replaceAll(
                "http://[::1]:5173/resources/css/app.css",
                asset("resources/css/app.css"),
            )
            .replaceAll(
                "http://[::1]:5173/resources/js/app.js",
                asset("resources/js/app.js"),
            )
            .replaceAll(
                "http://[::1]:5173/resources/js/users/index.js",
                asset("resources/js/users/index.js"),
            );
        response.writeHead(200, { "Content-Type": "text/html; charset=utf-8" });
        response.end(html);
        return;
    }

    const filePath = path.resolve(publicRoot, `.${decodeURIComponent(url.pathname)}`);
    if (
        !filePath.startsWith(publicRoot + path.sep) ||
        !statSync(filePath, { throwIfNoEntry: false })?.isFile()
    ) {
        response.writeHead(404);
        response.end();
        return;
    }

    const extension = path.extname(filePath);
    const contentType = extension === ".js"
        ? "text/javascript"
        : extension === ".css"
          ? "text/css"
          : extension === ".woff2"
            ? "font/woff2"
            : "application/octet-stream";
    response.writeHead(200, { "Content-Type": contentType });
    response.end(readFileSync(filePath));
}

const server = createServer(serve);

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
    const chrome = browser?.process();
    const closeBrowser = browser?.close().catch(() => {});
    if (closeBrowser) {
        await Promise.race([
            closeBrowser,
            new Promise((resolve) => setTimeout(resolve, 3000)),
        ]);
    }
    if (chrome && chrome.exitCode === null && !chrome.killed) {
        chrome.kill();
        chrome.unref();
        chrome.stdin?.unref?.();
        chrome.stdout?.unref?.();
        chrome.stderr?.unref?.();
    }
    server.closeAllConnections();
    await new Promise((resolve) => server.close(resolve));
});

test("owner can search, inspect details, create accounts, resign and reactivate the same employee", async (t) => {
    apiRequests.length = 0;
    apiPayloads.length = 0;
    resetApiState();
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    t.after(async () => page.close().catch(() => {}));
    page.setDefaultTimeout(10000);
    await allowAvatarPlaceholder(page);
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    page.on("console", (message) => {
        if (
            message.type() === "error" &&
            !message.text().includes("server responded with a status of 503")
        ) errors.push(message.text());
    });
    await page.goto(`http://127.0.0.1:${server.address().port}/users`, {
        waitUntil: "networkidle0",
    });
    await page.waitForSelector("#user-account-table-body tr");

    assert.equal(
        await page.$$eval("#user-account-table-body tr", (rows) => rows.length),
        7,
    );
    assert.equal(await page.$eval("#summary-user-total", (element) => element.textContent), "7");
    assert.equal(
        await page.$eval("#user-account-table-wrap", (element) => element.textContent.includes("Lina Pertiwi")),
        false,
    );

    await page.type("#user-search", "RARA");
    await page.waitForFunction(
        () => document.querySelectorAll("#user-account-table-body tr").length === 1,
    );
    await page.select("#user-role-filter", "cashier");
    await page.waitForFunction(
        () => document.querySelectorAll("#user-account-table-body tr").length === 1,
    );
    await page.click('[data-open-user="3"]');
    await page.waitForSelector('#user-detail-modal[aria-hidden="false"]');
    await page.waitForFunction(() => document.querySelector("#user-detail-content")?.textContent.includes("Rara Putri"));
    const activeDetail = await page.$eval("#user-detail-content", (element) => element.textContent);
    assert.match(activeDetail, /Rara Putri/);
    assert.match(activeDetail, /Barista/);
    assert.doesNotMatch(activeDetail, /1357/);
    assert.doesNotMatch(activeDetail, /mock-password-not-for-authentication/);
    await page.keyboard.press("Escape");
    await page.waitForSelector('#user-detail-modal[aria-hidden="true"]');

    await page.$eval("#user-search", (input) => {
        input.value = "akun-yang-tidak-ada";
        input.dispatchEvent(new Event("input", { bubbles: true }));
    });
    await page.waitForSelector("#btn-clear-user-filters");
    assert.match(
        await page.$eval("#user-list-status", (element) => element.textContent),
        /Tidak ada akun yang cocok/,
    );
    await page.click("#btn-clear-user-filters");
    await page.waitForFunction(
        () => document.querySelectorAll("#user-account-table-body tr").length === 7,
    );
    await page.click("#btn-add-user");
    await page.waitForSelector('#account-wizard-modal[aria-hidden="false"]');
    await page.click("#wizard-next");
    assert.equal(
        await page.$eval("#error-username", (element) => element.textContent),
        "Username wajib diisi.",
    );
    await page.type("#account-username", "staff.baru");
    await page.type("#account-email", "staff.baru@warkop.test");
    await page.type("#account-password", "Password-Baru-2026");
    await page.select("#account-role", "admin");
    await page.click("#wizard-next");
    await page.click("#wizard-back");
    assert.equal(await page.$eval("#account-username", (input) => input.value), "staff.baru");
    assert.equal(await page.$eval("#account-role", (input) => input.value), "admin");
    await page.click("#wizard-next");
    await page.type("#employee-code", "EMP-NEW-01");
    await page.type("#employee-full-name", "Staf Baru");
    await page.type("#employee-position", "Lead Roaster");
    await page.type("#employee-phone", "081234567890");
    await page.type("#employee-pin", "5729");
    await page.click("#wizard-next");
    await page.waitForSelector("#wizard-step-3:not([hidden])");
    const review = await page.$eval("#account-review", (element) => element.textContent);
    assert.match(review, /Admin/);
    assert.match(review, /Lead Roaster/);
    assert.doesNotMatch(review, /Password-Baru-2026|5729/);
    await page.click("#wizard-submit");
    await page.waitForSelector('#account-wizard-modal[aria-hidden="true"]');
    await page.waitForFunction(
        () => document.querySelectorAll("#user-account-table-body tr").length === 8,
    );
    assert.equal(await page.$eval("#summary-user-total", (element) => element.textContent), "8");

    await page.click("#tab-inactive-employees");
    await page.waitForSelector('[data-open-inactive="8"]');
    await page.click('[data-open-inactive="8"]');
    await page.waitForSelector('#user-detail-modal[aria-hidden="false"]');
    const inactiveDetail = await page.$eval("#user-detail-content", (element) => element.textContent);
    assert.match(inactiveDetail, /Lina Pertiwi/);
    assert.match(inactiveDetail, /EMP-008/);
    assert.doesNotMatch(inactiveDetail, /8091/);
    await page.click("#btn-reactivate-user");
    await page.waitForSelector('#account-wizard-modal[aria-hidden="false"]');
    await page.type("#account-username", "lina.kembali");
    await page.type("#account-email", "lina.kembali@warkop.test");
    await page.type("#account-password", "Password-Baru-Lina");
    await page.select("#account-role", "employee");
    await page.click("#wizard-next");
    assert.equal(await page.$eval("#employee-code", (input) => input.value), "EMP-008");
    assert.equal(await page.$eval("#employee-full-name", (input) => input.value), "Lina Pertiwi");
    assert.match(await page.$eval("#pin-hint", (element) => element.textContent), /Kosongkan untuk mempertahankan/);
    await page.click("#wizard-next");
    const reactivationReview = await page.$eval("#account-review", (element) => element.textContent);
    assert.match(reactivationReview, /#8/);
    assert.match(reactivationReview, /EMP-008/);
    assert.match(reactivationReview, /PIN tersimpan, dipertahankan/);
    await page.$eval("#account-wizard-form", (form) => form.requestSubmit());
    await page.waitForSelector('#account-wizard-modal[aria-hidden="true"]');
    await page.waitForFunction(
        () => document.querySelectorAll("#user-account-table-body tr").length === 9,
    );
    assert.equal(await page.$eval("#summary-user-total", (element) => element.textContent), "9");
    await page.click("#tab-inactive-employees");
    await page.waitForFunction(
        () => document.querySelectorAll("#inactive-employee-list [data-open-inactive]").length === 0,
    );
    await page.click("#tab-user-accounts");
    await page.waitForSelector('#user-account-table-body [data-open-user="9"]');

    await page.click('[data-open-user="9"]');
    await page.waitForSelector('#user-detail-modal[aria-hidden="false"]');
    await page.click("#btn-resign-user");
    await page.waitForSelector(".swal2-confirm");
    const confirmation = await page.$eval(".swal2-popup", (element) => element.textContent);
    assert.match(confirmation, /dihapus permanen/);
    assert.match(confirmation, /Riwayat aktivitas karyawan tidak ikut dihapus/);
    await page.click(".swal2-cancel");
    await page.waitForSelector(".swal2-popup", { hidden: true });
    assert.equal(
        await page.$$eval("#user-account-table-body tr", (rows) => rows.length),
        9,
    );

    await page.click("#btn-resign-user");
    await page.waitForSelector(".swal2-confirm");
    await page.click(".swal2-confirm");
    await page.waitForFunction(
        () => document.querySelectorAll("#user-account-table-body tr").length === 8,
    );
    await page.waitForSelector('[data-open-inactive="8"]');
    assert.equal(await page.$eval("#summary-user-total", (element) => element.textContent), "8");

    await page.setViewport({ width: 390, height: 844 });
    assert.equal(
        await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
        true,
    );
    assert.ok(apiRequests.includes("GET /api/users"));
    assert.ok(apiRequests.includes("GET /api/users/3"));
    assert.ok(apiRequests.includes("POST /api/users"));
    assert.ok(apiRequests.includes("GET /api/employees/inactive"));
    assert.ok(apiRequests.includes("POST /api/employees/8/reactivate"));
    assert.ok(apiRequests.includes("POST /api/users/9/resign"));
    assert.deepEqual(apiPayloads[0].body, {
        username: "staff.baru",
        email: "staff.baru@warkop.test",
        password: "Password-Baru-2026",
        role: "admin",
        employee: {
            employee_code: "EMP-NEW-01",
            full_name: "Staf Baru",
            position: "Lead Roaster",
            phone_number: "081234567890",
            pin_code: "5729",
        },
    });
    assert.equal(apiPayloads[1].path, "/api/employees/8/reactivate");
    assert.equal(apiPayloads[1].body.employee.employee_code, "EMP-008");
    assert.equal(apiPayloads[1].body.employee.pin_code, "");
    assert.deepEqual(errors, []);
    await page.close();
});

test("server validation errors keep wizard input available for correction", async (t) => {
    apiRequests.length = 0;
    apiPayloads.length = 0;
    resetApiState();
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    t.after(async () => page.close().catch(() => {}));
    page.setDefaultTimeout(10000);
    await allowAvatarPlaceholder(page);
    await page.goto(`http://127.0.0.1:${server.address().port}/users`, { waitUntil: "networkidle0" });
    await page.waitForSelector("#user-account-table-body tr");
    await page.click("#btn-add-user");
    await page.type("#account-username", "duplicate");
    await page.type("#account-email", "duplicate@warkop.test");
    await page.type("#account-password", "Password-Tetap-Tersimpan");
    await page.select("#account-role", "employee");
    await page.click("#wizard-next");
    await page.type("#employee-code", "EMP-NEW-02");
    await page.type("#employee-full-name", "Staff Percobaan");
    await page.type("#employee-position", "Barista");
    await page.click("#wizard-next");
    await page.click("#wizard-submit");
    await page.waitForFunction(() => !document.querySelector("#wizard-form-error").classList.contains("hidden"));

    assert.equal(await page.$eval("#account-username", (input) => input.value), "duplicate");
    assert.equal(await page.$eval("#account-email", (input) => input.value), "duplicate@warkop.test");
    assert.equal(await page.$eval("#account-password", (input) => input.value), "Password-Tetap-Tersimpan");
    assert.match(await page.$eval("#error-username", (element) => element.textContent), /sudah digunakan/);
    assert.equal(await page.$eval("#summary-user-total", (element) => element.textContent), "7");
    assert.ok(apiRequests.includes("POST /api/users"));
});
