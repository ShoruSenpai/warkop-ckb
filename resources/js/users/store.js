export const USER_ROLES = Object.freeze([
    "owner",
    "admin",
    "cashier",
    "employee",
]);

export function createUserStore() {
    let state = { accounts: [], inactiveEmployees: [] };

    return {
        getState: () => state,
        setData({ accounts, inactiveEmployees }) {
            state = {
                accounts: accounts.map((account) => ({
                    user: { ...account.user },
                    employee: account.employee ? { ...account.employee } : null,
                })),
                inactiveEmployees: inactiveEmployees.map((employee) => ({ ...employee })),
            };
        },
        clear() {
            state = { accounts: [], inactiveEmployees: [] };
        },
    };
}

export function getAccounts(store) {
    return store.getState().accounts;
}

export function getInactiveEmployees(store) {
    return store.getState().inactiveEmployees;
}

export function filterAccounts(accounts, { q = "", role = "" } = {}) {
    const search = String(q).trim().toLocaleLowerCase("id-ID");

    return accounts.filter(({ user }) => {
        if (role && user.role !== role) return false;
        if (!search) return true;

        return [user.username, user.email].some((value) =>
            String(value ?? "").toLocaleLowerCase("id-ID").includes(search),
        );
    });
}

export function validateAccountInformation(account) {
    const errors = {};
    const username = String(account.username ?? "").trim();
    const email = String(account.email ?? "").trim();
    const password = String(account.password ?? "");

    if (!username) errors.username = "Username wajib diisi.";
    else if (username.length > 20) errors.username = "Username maksimal 20 karakter.";

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!email || email.length > 50 || !emailPattern.test(email)) {
        errors.email = "Masukkan alamat email yang valid (maksimal 50 karakter).";
    }

    if (!password) errors.password = "Password wajib diisi.";

    if (!USER_ROLES.includes(account.role)) {
        errors.role = "Pilih role yang tersedia.";
    }

    return errors;
}

export function validateEmployeeInformation(employee) {
    const errors = {};
    const fields = [
        ["employee_code", "Employee code", 20],
        ["full_name", "Nama lengkap", 100],
        ["position", "Posisi", 50],
        ["phone_number", "Nomor telepon", 30],
        ["pin_code", "PIN", 10],
    ];

    for (const [key, label, maximum] of fields) {
        const value = String(employee[key] ?? "").trim();
        const required = ["employee_code", "full_name", "position"].includes(key);

        if (required && !value) {
            errors[key] = `${label} wajib diisi.`;
        } else if (value.length > maximum) {
            errors[key] = `${label} maksimal ${maximum} karakter.`;
        }
    }

    return errors;
}
