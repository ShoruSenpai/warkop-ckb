import assert from "node:assert/strict";
import test from "node:test";
import {
    createUserStore,
    filterAccounts,
    getAccounts,
    getInactiveEmployees,
    validateAccountInformation,
    validateEmployeeInformation,
} from "../../resources/js/users/store.js";

test("API store keeps user and employee resource records separate", () => {
    const store = createUserStore();
    const account = {
        user: { id: 4, username: "rara", email: "rara@example.test", role: "cashier" },
        employee: { id: 9, user_id: 4, full_name: "Rara", position: "Barista", is_active: true, has_pin: true },
    };
    const inactiveEmployee = { id: 3, user_id: null, employee_code: "EMP-3", is_active: false };

    store.setData({ accounts: [account], inactiveEmployees: [inactiveEmployee] });
    account.user.username = "mutated";

    assert.equal(getAccounts(store)[0].user.username, "rara");
    assert.equal(getAccounts(store)[0].employee.position, "Barista");
    assert.equal(getInactiveEmployees(store)[0].user_id, null);
    assert.equal(filterAccounts(getAccounts(store), { q: "RARA", role: "cashier" }).length, 1);
    assert.equal(filterAccounts(getAccounts(store), { role: "admin" }).length, 0);
});

test("store clear removes server data without inserting a fallback", () => {
    const store = createUserStore();
    store.setData({ accounts: [{ user: { id: 1 }, employee: null }], inactiveEmployees: [] });
    store.clear();
    assert.deepEqual(store.getState(), { accounts: [], inactiveEmployees: [] });
});

test("account form validates required values, limits, email and role", () => {
    assert.deepEqual(
        validateAccountInformation({ username: "u".repeat(21), email: "bad", password: "", role: "manager" }),
        {
            username: "Username maksimal 20 karakter.",
            email: "Masukkan alamat email yang valid (maksimal 50 karakter).",
            password: "Password wajib diisi.",
            role: "Pilih role yang tersedia.",
        },
    );
});

test("employee position remains free-form and PIN and phone may be blank", () => {
    assert.deepEqual(
        validateEmployeeInformation({
            employee_code: "EMP-1",
            full_name: "Nama",
            position: "Head of Coffee Lab",
            phone_number: "",
            pin_code: "",
        }),
        {},
    );
    assert.deepEqual(
        validateEmployeeInformation({
            employee_code: "E".repeat(21),
            full_name: "N".repeat(101),
            position: "P".repeat(51),
            phone_number: "0".repeat(31),
            pin_code: "1".repeat(11),
        }),
        {
            employee_code: "Employee code maksimal 20 karakter.",
            full_name: "Nama lengkap maksimal 100 karakter.",
            position: "Posisi maksimal 50 karakter.",
            phone_number: "Nomor telepon maksimal 30 karakter.",
            pin_code: "PIN maksimal 10 karakter.",
        },
    );
});
