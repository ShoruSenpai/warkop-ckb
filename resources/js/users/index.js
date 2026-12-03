import {
    createUserStore,
    filterAccounts,
    getAccounts,
    getInactiveEmployees,
    validateAccountInformation,
    validateEmployeeInformation,
} from "./store.js";
import {
    createAccount as createAccountRequest,
    fetchAccount,
    fetchAccounts,
    fetchInactiveEmployees,
    reactivateEmployee as reactivateEmployeeRequest,
    resignAccount,
    UserManagementApiError,
} from "./api.js";
import {
    escapeHtml,
    renderAccountDetail,
    renderAccountList,
    renderAccountReview,
    renderInactiveDetail,
    renderInactiveEmployees,
    renderUserSummary,
} from "./view.js";

const store = createUserStore();
const accountModal = document.querySelector("#account-wizard-modal");
const detailModal = document.querySelector("#user-detail-modal");
const wizardForm = document.querySelector("#account-wizard-form");
const wizard = {
    step: 1,
    mode: "create",
    employee: null,
    saving: false,
    returnFocus: null,
};
let detailFocus = null;

function showElement(element) {
    element.hidden = false;
    element.classList.remove("hidden");
}

function hideElement(element) {
    element.hidden = true;
    element.classList.add("hidden");
}

function openDialog(element, focusTarget) {
    element.dataset.returnFocus = document.activeElement?.id ?? "";
    element.classList.remove("hidden");
    element.classList.add("flex");
    element.setAttribute("aria-hidden", "false");
    document.body.dataset.dialogOpen = "true";
    window.setTimeout(() => focusTarget?.focus(), 0);
}

function closeDialog(element, focusTarget) {
    element.classList.add("hidden");
    element.classList.remove("flex");
    element.setAttribute("aria-hidden", "true");
    if (document.querySelectorAll('[role="dialog"][aria-hidden="false"]').length === 0) {
        delete document.body.dataset.dialogOpen;
    }

    const previous = document.getElementById(element.dataset.returnFocus);
    (focusTarget ?? previous)?.focus();
}

function setListStatus(message, type = "loading", action = "") {
    const status = document.querySelector("#user-list-status");
    const icon =
        type === "loading"
            ? '<i class="fas fa-spinner fa-spin text-lg text-ckb-accent" aria-hidden="true"></i>'
            : type === "error"
              ? '<i class="fas fa-circle-exclamation text-lg text-ckb-error" aria-hidden="true"></i>'
              : '<i class="fas fa-users-cog text-lg text-ckb-on-surface-variant" aria-hidden="true"></i>';
    const actionButton = action
        ? '<button type="button" id="btn-retry-users" class="mt-4 inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-ckb-outline-variant px-4 text-xs font-semibold text-ckb-primary hover:bg-ckb-surface-container-low focus-visible:outline-2 focus-visible:outline-ckb-accent">Coba lagi</button>'
        : "";

    status.innerHTML = `
        ${icon}
        <p class="mt-3 text-xs font-semibold text-ckb-on-surface">${escapeHtml(message)}</p>
        ${actionButton}
    `;
    showElement(status);
    hideElement(document.querySelector("#user-account-table-wrap"));
    hideElement(document.querySelector("#user-account-cards"));
}

function renderFilteredAccounts() {
    const state = store.getState();
    const accounts = filterAccounts(getAccounts(store), {
        q: document.querySelector("#user-search").value,
        role: document.querySelector("#user-role-filter").value,
    });

    renderUserSummary(state.accounts.map(({ user }) => user));
    if (accounts.length === 0) {
        const hasFilters =
            document.querySelector("#user-search").value.trim() ||
            document.querySelector("#user-role-filter").value;
        setListStatus(
            hasFilters
                ? "Tidak ada akun yang cocok. Ubah kata pencarian atau filter role."
                : "Belum ada akun pengguna.",
            "empty",
        );
        const status = document.querySelector("#user-list-status");
        if (hasFilters) {
            status.insertAdjacentHTML(
                "beforeend",
                '<button type="button" id="btn-clear-user-filters" class="mt-3 min-h-10 cursor-pointer rounded-lg px-3 text-xs font-semibold text-ckb-primary hover:bg-ckb-primary/10">Hapus filter</button>',
            );
        }
        return;
    }

    hideElement(document.querySelector("#user-list-status"));
    renderAccountList(accounts);
    showElement(document.querySelector("#user-account-table-wrap"));
    showElement(document.querySelector("#user-account-cards"));
}

function renderInactiveList() {
    const query = document
        .querySelector("#inactive-search")
        .value.trim()
        .toLocaleLowerCase("id-ID");
    const employees = getInactiveEmployees(store).filter((employee) =>
        [employee.full_name, employee.employee_code, employee.position].some(
            (value) => String(value ?? "").toLocaleLowerCase("id-ID").includes(query),
        ),
    );
    const status = document.querySelector("#inactive-list-status");

    if (!employees.length) {
        status.innerHTML = `
            <i class="fas fa-ban text-lg text-ckb-on-surface-variant" aria-hidden="true"></i>
            <p class="mt-3 text-xs font-semibold text-ckb-on-surface">${query ? "Tidak ada karyawan yang cocok." : "Belum ada karyawan nonaktif."}</p>
            <p class="mt-1 text-xs text-ckb-on-surface-variant">Data identitas karyawan nonaktif akan tetap tersedia di sini.</p>
        `;
        showElement(status);
        document.querySelector("#inactive-employee-list").innerHTML = "";
        return;
    }

    hideElement(status);
    renderInactiveEmployees(employees);
}

function renderAll() {
    renderFilteredAccounts();
    renderInactiveList();
}

async function loadData() {
    const status = document.querySelector("#user-list-status");
    const retry = document.querySelector("#btn-retry-users");
    if (retry) retry.disabled = true;
    setListStatus("Memuat akun dari server...", "loading");
    const inactiveStatus = document.querySelector("#inactive-list-status");
    inactiveStatus.textContent = "Memuat data karyawan nonaktif dari server...";
    showElement(inactiveStatus);

    try {
        const [accounts, inactiveEmployees] = await Promise.all([
            fetchAccounts(),
            fetchInactiveEmployees(),
        ]);
        store.setData({ accounts, inactiveEmployees });
        renderAll();
        return true;
    } catch {
        store.clear();
        renderUserSummary([]);
        renderAccountList([]);
        setListStatus("Data akun dari server tidak dapat dimuat. Periksa koneksi lalu coba lagi.", "error", true);
        document.querySelector("#inactive-employee-list").innerHTML = "";
        inactiveStatus.innerHTML = '<p class="text-xs font-semibold text-ckb-error">Data karyawan nonaktif dari server tidak dapat dimuat.</p>';
        showElement(inactiveStatus);
        return false;
    }
}

function activateTab(name, moveFocus = false) {
    const isAccounts = name === "accounts";
    const tab = document.querySelector(
        isAccounts ? "#tab-user-accounts" : "#tab-inactive-employees",
    );
    const otherTab = document.querySelector(
        isAccounts ? "#tab-inactive-employees" : "#tab-user-accounts",
    );
    const panel = document.querySelector(
        isAccounts ? "#panel-user-accounts" : "#panel-inactive-employees",
    );
    const otherPanel = document.querySelector(
        isAccounts ? "#panel-inactive-employees" : "#panel-user-accounts",
    );

    tab.setAttribute("aria-selected", "true");
    tab.tabIndex = 0;
    otherTab.setAttribute("aria-selected", "false");
    otherTab.tabIndex = -1;
    tab.classList.add("border-ckb-primary", "text-ckb-primary");
    tab.classList.remove("border-transparent", "text-ckb-on-surface-variant");
    otherTab.classList.remove("border-ckb-primary", "text-ckb-primary");
    otherTab.classList.add("border-transparent", "text-ckb-on-surface-variant");
    showElement(panel);
    hideElement(otherPanel);
    if (moveFocus) tab.focus();
}

function accountValues() {
    return {
        username: document.querySelector("#account-username").value,
        email: document.querySelector("#account-email").value,
        password: document.querySelector("#account-password").value,
        role: document.querySelector("#account-role").value,
    };
}

function employeeValues() {
    return {
        employee_code: document.querySelector("#employee-code").value,
        full_name: document.querySelector("#employee-full-name").value,
        position: document.querySelector("#employee-position").value,
        phone_number: document.querySelector("#employee-phone").value,
        pin_code: document.querySelector("#employee-pin").value,
    };
}

function markFieldErrors(errors, fields) {
    for (const name of fields) {
        const input = document.querySelector(
            `[name="${name}"]`,
        );
        const error = document.querySelector(
            name === "full_name"
                ? "#error-full_name"
                : name === "phone_number"
                  ? "#error-phone_number"
                  : name === "pin_code"
                    ? "#error-pin_code"
                    : `#error-${name}`,
        );
        const message = errors[name] ?? "";
        error.textContent = message;
        error.classList.toggle("hidden", !message);
        input.setAttribute("aria-invalid", String(Boolean(message)));
    }

    const first = fields.find((name) => errors[name]);
    if (first) document.querySelector(`[name="${first}"]`).focus();
}

function validateAccountStep() {
    const values = accountValues();
    const errors = validateAccountInformation(values);
    const users = store.getState().accounts.map(({ user }) => user);
    if (
        !errors.username &&
        users.some(
            (user) =>
                user.username.toLocaleLowerCase("id-ID") ===
                values.username.trim().toLocaleLowerCase("id-ID"),
        )
    ) {
            errors.username = "Username sudah digunakan.";
    }
    if (
        !errors.email &&
        users.some(
            (user) =>
                user.email.toLocaleLowerCase("id-ID") ===
                values.email.trim().toLocaleLowerCase("id-ID"),
        )
    ) {
            errors.email = "Email sudah digunakan.";
    }

    markFieldErrors(errors, ["username", "email", "password", "role"]);
    return Object.keys(errors).length === 0;
}

function validateEmployeeStep() {
    const values = employeeValues();
    const errors = validateEmployeeInformation(values);
    const employees = store.getState().accounts
        .map(({ employee }) => employee)
        .filter(Boolean);
    const currentEmployeeId = wizard.employee?.id;
    if (
        !errors.employee_code &&
        employees.some(
            (employee) =>
                employee.id !== currentEmployeeId &&
                employee.employee_code.toLocaleLowerCase("id-ID") ===
                    values.employee_code.trim().toLocaleLowerCase("id-ID"),
        )
    ) {
        errors.employee_code = "Employee code sudah digunakan.";
    }

    markFieldErrors(errors, [
        "employee_code",
        "full_name",
        "position",
        "phone_number",
        "pin_code",
    ]);
    return Object.keys(errors).length === 0;
}

function resetFieldErrors() {
    for (const name of [
        "username",
        "email",
        "password",
        "role",
        "employee_code",
        "full_name",
        "position",
        "phone_number",
        "pin_code",
    ]) {
        const input = document.querySelector(`[name="${name}"]`);
        const error = document.querySelector(
            name === "full_name"
                ? "#error-full_name"
                : name === "phone_number"
                  ? "#error-phone_number"
                  : name === "pin_code"
                    ? "#error-pin_code"
                    : `#error-${name}`,
        );
        error.textContent = "";
        error.classList.add("hidden");
        input.setAttribute("aria-invalid", "false");
    }
    document.querySelector("#wizard-form-error").classList.add("hidden");
}

function renderWizardStep() {
    for (const step of [1, 2, 3]) {
        const panel = document.querySelector(`#wizard-step-${step}`);
        const indicator = document.querySelector(
            `[data-step-indicator="${step}"]`,
        );
        const current = wizard.step === step;
        panel.hidden = !current;
        panel.classList.toggle("hidden", !current);
        indicator.classList.toggle("text-ckb-primary", current);
        indicator.classList.toggle("text-ckb-on-surface-variant", !current);
        const number = indicator.querySelector("span");
        number.classList.toggle("bg-ckb-primary", current);
        number.classList.toggle("text-ckb-on-primary", current);
        number.classList.toggle("bg-ckb-surface-container", !current);
        number.classList.toggle("text-ckb-on-surface-variant", !current);
    }

    document.querySelector("#wizard-step-label").textContent =
        `Langkah ${wizard.step} dari 3`;
    const back = document.querySelector("#wizard-back");
    const next = document.querySelector("#wizard-next");
    const submit = document.querySelector("#wizard-submit");
    back.hidden = wizard.step === 1;
    back.classList.toggle("hidden", wizard.step === 1);
    next.hidden = wizard.step === 3;
    next.classList.toggle("hidden", wizard.step === 3);
    submit.hidden = wizard.step !== 3;
    submit.classList.toggle("hidden", wizard.step !== 3);
    submit.innerHTML = wizard.mode === "reactivate"
        ? '<i class="fas fa-circle-check" aria-hidden="true"></i> Aktifkan & Buat Akun'
        : '<i class="fas fa-check" aria-hidden="true"></i> Buat Akun';
}

function openWizard({ mode = "create", employee = null } = {}) {
    wizard.step = 1;
    wizard.mode = mode;
    wizard.employee = employee ? { ...employee } : null;
    wizard.saving = false;
    wizard.returnFocus = document.activeElement;
    wizardForm.reset();
    resetFieldErrors();

    const reactivating = mode === "reactivate";
    document.querySelector("#account-wizard-title").textContent = reactivating
        ? "Aktifkan Kembali Karyawan"
        : "Tambah Akun";
    document.querySelector("#wizard-mode-label").textContent = reactivating
        ? "Buat akun login untuk identitas lama"
        : "Akun dan identitas baru";
    document.querySelector("#employee-step-description").textContent =
        reactivating
            ? "Perbarui informasi bila diperlukan. Identitas karyawan lama akan tetap digunakan."
            : "Setiap akun baru akan terhubung ke satu identitas karyawan.";
    const identityNote = document.querySelector("#reactivation-identity-note");
    identityNote.hidden = !reactivating;
    identityNote.classList.toggle("hidden", !reactivating);
    if (reactivating) {
        identityNote.innerHTML = `Record karyawan <strong>#${escapeHtml(employee.id)}</strong> · ${escapeHtml(employee.employee_code)} akan digunakan kembali. Employee code tidak berubah kecuali Anda mengeditnya secara eksplisit.`;
        document.querySelector("#employee-code").value = employee.employee_code;
        document.querySelector("#employee-full-name").value = employee.full_name;
        document.querySelector("#employee-position").value = employee.position;
        document.querySelector("#employee-phone").value = employee.phone_number ?? "";
        document.querySelector("#employee-pin").value = "";
        document.querySelector("#pin-hint").textContent = employee.has_pin
            ? "PIN tersimpan. Kosongkan untuk mempertahankan atau isi untuk mengganti."
            : "Belum ada PIN. Pengisian bersifat opsional.";
    } else {
        document.querySelector("#pin-hint").textContent =
            "PIN disamarkan dan tidak ditampilkan pada ringkasan.";
    }
    document.querySelector("#new-employee-active-note").hidden = reactivating;
    document.querySelector("#new-employee-active-note").classList.toggle("hidden", reactivating);
    renderWizardStep();
    openDialog(accountModal, document.querySelector("#account-username"));
}

function closeWizard() {
    if (wizard.saving) return;
    const focusTarget = wizard.returnFocus;
    closeDialog(accountModal, focusTarget);
    wizardForm.reset();
    resetFieldErrors();
    wizard.employee = null;
}

async function openAccountDetail(userId) {
    detailFocus = document.activeElement;
    const actions = document.querySelector("#user-detail-actions");
    document.querySelector("#user-detail-title").textContent = "Memuat detail akun";
    document.querySelector("#user-detail-content").innerHTML = '<p class="p-4 text-sm text-ckb-on-surface-variant"><i class="fas fa-spinner fa-spin mr-2" aria-hidden="true"></i>Memuat informasi akun dan karyawan dari server...</p>';
    actions.innerHTML = '<p class="mr-auto text-xs text-ckb-on-surface-variant"><i class="fas fa-spinner fa-spin mr-2" aria-hidden="true"></i>Memuat detail akun dari server...</p>';
    openDialog(detailModal, actions.querySelector("button"));

    let account;
    try {
        account = await fetchAccount(userId);
    } catch {
        actions.innerHTML = `
            <p class="mr-auto text-xs text-ckb-error">Detail akun tidak dapat dimuat.</p>
            <button type="button" data-retry-account="${escapeHtml(userId)}" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant px-4 py-2 text-xs font-semibold text-ckb-primary">Coba lagi</button>
            <button type="button" data-detail-close class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant px-4 py-2 text-xs font-semibold text-ckb-on-surface">Tutup</button>`;
        actions.querySelector("[data-retry-account]")?.focus();
        return;
    }

    const { user, employee } = account;
    renderAccountDetail({ user, employee });
    actions.innerHTML = employee
        ? `
            <button type="button" data-detail-close class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant px-4 py-2 text-xs font-semibold text-ckb-on-surface transition hover:bg-ckb-surface-container-low sm:text-sm">Tutup</button>
            <button type="button" id="btn-resign-user" data-user-id="${escapeHtml(user.id)}" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-ckb-error/35 bg-ckb-surface px-4 py-2 text-xs font-semibold text-ckb-error transition hover:bg-ckb-error-container focus-visible:outline-2 focus-visible:outline-ckb-error sm:text-sm"><i class="fas fa-minus-square" aria-hidden="true"></i> Nonaktifkan Karyawan & Hapus Akun Login</button>
        `
        : `
            <p class="mr-auto text-xs text-ckb-on-surface-variant">Aksi resign tidak tersedia karena data karyawan belum terhubung.</p>
            <button type="button" data-detail-close class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant px-4 py-2 text-xs font-semibold text-ckb-on-surface transition hover:bg-ckb-surface-container-low sm:text-sm">Tutup</button>
        `;
    actions.querySelector("button")?.focus();
}

function openInactiveDetail(employeeId) {
    const employee = store.getState().inactiveEmployees.find(
        (record) => Number(record.id) === Number(employeeId),
    );
    if (!employee || employee.is_active || employee.user_id !== null) return;

    renderInactiveDetail(employee);
    document.querySelector("#user-detail-actions").innerHTML = `
        <button type="button" data-detail-close class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant px-4 py-2 text-xs font-semibold text-ckb-on-surface transition hover:bg-ckb-surface-container-low sm:text-sm">Tutup</button>
        <button type="button" id="btn-reactivate-user" data-employee-id="${escapeHtml(employee.id)}" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg bg-ckb-primary px-4 py-2 text-xs font-semibold text-ckb-on-primary transition hover:bg-ckb-accent hover:text-ckb-on-accent focus-visible:outline-2 focus-visible:outline-ckb-accent sm:text-sm"><i class="fas fa-circle-check" aria-hidden="true"></i> Aktifkan Kembali & Buat Akun Login</button>
    `;
    detailFocus = document.activeElement;
    openDialog(detailModal, document.querySelector("#btn-reactivate-user"));
}

async function resignEmployeeAccount(userId) {
    const account = store.getState().accounts.find(
        (record) => Number(record.user.id) === Number(userId),
    );
    const { user, employee } = account ?? {};
    if (!user || !employee) return;

    const result = await Swal.fire({
        icon: "warning",
        title: "Nonaktifkan karyawan dan hapus akun login?",
        html: `
            <p class="mb-3 text-left">Akun <strong>${escapeHtml(user.username)}</strong> akan dihapus permanen dari daftar akun.</p>
            <ul class="space-y-2 text-left text-sm">
                <li>• Karyawan <strong>${escapeHtml(employee.full_name)}</strong> akan menjadi nonaktif.</li>
                <li>• Informasi karyawan tetap dipertahankan.</li>
                <li>• Riwayat aktivitas karyawan tidak ikut dihapus.</li>
                <li>• Akun baru dapat dibuat jika karyawan direkrut kembali.</li>
            </ul>
        `,
        showCancelButton: true,
        confirmButtonText: "Ya, proses resign",
        cancelButtonText: "Batalkan",
        confirmButtonColor: "#c7484e",
        reverseButtons: true,
        focusCancel: true,
    });
    if (!result.isConfirmed) return;

    try {
        await resignAccount(user.id);
        closeDialog(detailModal, document.querySelector("#tab-user-accounts"));
        await loadData();
        activateTab("inactive");
        await Swal.fire({
            toast: true,
            position: "top-end",
            icon: "success",
            title: `${employee.full_name} dipindahkan ke daftar nonaktif.`,
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
        });
    } catch {
        await Swal.fire({
            icon: "error",
            title: "Proses resign gagal",
            text: "Server tidak dapat memproses perubahan. Data akun dan karyawan belum berubah.",
            confirmButtonText: "Mengerti",
        });
    }
}

function openReactivation(employeeId) {
    const employee = store.getState().inactiveEmployees.find(
        (record) => Number(record.id) === Number(employeeId),
    );
    if (!employee || employee.is_active || employee.user_id !== null) return;

    closeDialog(detailModal, document.querySelector("#tab-inactive-employees"));
    openWizard({ mode: "reactivate", employee });
}

function setWizardError(message) {
    const error = document.querySelector("#wizard-form-error");
    error.textContent = message;
    error.classList.remove("hidden");
}

async function saveAccount() {
    if (wizard.saving) return;
    const account = accountValues();
    const employee = employeeValues();
    const originalCode = wizard.employee?.employee_code;

    if (wizard.mode === "reactivate" && originalCode !== employee.employee_code) {
        const confirmation = await Swal.fire({
            icon: "warning",
            title: "Ubah employee code historis?",
            text: `Kode ${originalCode} akan diganti menjadi ${employee.employee_code} pada identitas karyawan lama.`,
            showCancelButton: true,
            confirmButtonText: "Ya, gunakan kode baru",
            cancelButtonText: "Kembali",
            confirmButtonColor: "#c7484e",
        });
        if (!confirmation.isConfirmed) return;
    }

    wizard.saving = true;
    const submit = document.querySelector("#wizard-submit");
    const cancel = document.querySelector("#wizard-cancel");
    const back = document.querySelector("#wizard-back");
    submit.disabled = true;
    cancel.disabled = true;
    back.disabled = true;
    submit.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Menyimpan...';

    try {
        const result = wizard.mode === "reactivate"
            ? await reactivateEmployeeRequest(wizard.employee.id, { account, employee })
            : await createAccountRequest({ account, employee });
        const mode = wizard.mode;
        closeDialog(accountModal, wizard.returnFocus);
        wizardForm.reset();
        wizard.employee = null;
        resetFieldErrors();
        await loadData();
        if (mode === "reactivate") activateTab("accounts");

        await Swal.fire({
            toast: true,
            position: "top-end",
            icon: "success",
            title: mode === "reactivate"
                ? `Akun baru #${result.user.id} terhubung ke karyawan #${result.employee.id}.`
                : "Akun dan identitas karyawan berhasil dibuat.",
            showConfirmButton: false,
            timer: 3200,
            timerProgressBar: true,
        });
    } catch (error) {
        const serverErrors = error instanceof UserManagementApiError ? error.errors : {};
        const fieldErrors = {};
        for (const [key, messages] of Object.entries(serverErrors)) {
            const field = key.replace(/^employee\./, "");
            fieldErrors[field] = Array.isArray(messages) ? messages[0] : String(messages);
        }
        markFieldErrors(fieldErrors, ["username", "email", "password", "role", "employee_code", "full_name", "position", "phone_number", "pin_code"]);
        setWizardError(error instanceof UserManagementApiError
            ? `${error.message} Data yang sudah diisi tetap tersedia.`
            : "Server tidak dapat dihubungi. Belum ada perubahan yang diterapkan; data yang sudah diisi tetap tersedia.");
    } finally {
        wizard.saving = false;
        submit.disabled = false;
        cancel.disabled = false;
        back.disabled = false;
        renderWizardStep();
    }
}

function continueWizard() {
    document.querySelector("#wizard-form-error").classList.add("hidden");
    if (wizard.step === 1) {
        if (!validateAccountStep()) return;
        wizard.step = 2;
        renderWizardStep();
        document.querySelector("#employee-code").focus();
        return;
    }

    if (wizard.step === 2) {
        if (!validateEmployeeStep()) return;
        renderAccountReview({
            account: accountValues(),
            employee: employeeValues(),
            reactivationEmployee: wizard.employee,
        });
        wizard.step = 3;
        renderWizardStep();
        document.querySelector("#wizard-submit").focus();
    }
}

document.querySelector("#user-account-table-wrap").addEventListener("click", (event) => {
    const button = event.target.closest("[data-open-user]");
    if (button) openAccountDetail(button.dataset.openUser);
});
document.querySelector("#user-account-cards").addEventListener("click", (event) => {
    const button = event.target.closest("[data-open-user]");
    if (button) openAccountDetail(button.dataset.openUser);
});
document.querySelector("#inactive-employee-list").addEventListener("click", (event) => {
    const button = event.target.closest("[data-open-inactive]");
    if (button) openInactiveDetail(button.dataset.openInactive);
});

document.querySelector("#user-search").addEventListener("input", renderFilteredAccounts);
document.querySelector("#user-role-filter").addEventListener("change", renderFilteredAccounts);
document.querySelector("#inactive-search").addEventListener("input", renderInactiveList);

document.querySelector("#user-list-status").addEventListener("click", (event) => {
    if (event.target.closest("#btn-clear-user-filters")) {
        document.querySelector("#user-search").value = "";
        document.querySelector("#user-role-filter").value = "";
        renderFilteredAccounts();
    }
    if (event.target.closest("#btn-retry-users")) void loadData();
});

document.querySelector("#tab-user-accounts").addEventListener("click", () => activateTab("accounts"));
document.querySelector("#tab-inactive-employees").addEventListener("click", () => activateTab("inactive"));
document.querySelector('[role="tablist"]').addEventListener("keydown", (event) => {
    const tabs = [...document.querySelectorAll('[role="tab"]')];
    const current = tabs.indexOf(document.activeElement);
    let nextIndex = null;
    if (event.key === "ArrowRight") nextIndex = (current + 1) % tabs.length;
    if (event.key === "ArrowLeft") nextIndex = (current - 1 + tabs.length) % tabs.length;
    if (event.key === "Home") nextIndex = 0;
    if (event.key === "End") nextIndex = tabs.length - 1;
    if (nextIndex === null) return;
    event.preventDefault();
    activateTab(nextIndex === 0 ? "accounts" : "inactive", true);
});

document.querySelector("#btn-add-user").addEventListener("click", () => openWizard());
document.querySelector("#wizard-next").addEventListener("click", continueWizard);
document.querySelector("#wizard-back").addEventListener("click", () => {
    if (wizard.step > 1 && !wizard.saving) {
        wizard.step -= 1;
        renderWizardStep();
        document.querySelector(
            wizard.step === 1 ? "#account-username" : "#employee-code",
        ).focus();
    }
});
document.querySelector("#wizard-cancel").addEventListener("click", closeWizard);
document.querySelectorAll("[data-wizard-close]").forEach((button) =>
    button.addEventListener("click", closeWizard),
);
wizardForm.addEventListener("submit", (event) => {
    event.preventDefault();
    if (wizard.step === 3) void saveAccount();
});
wizardForm.addEventListener("keydown", (event) => {
    if (
        event.key === "Enter" &&
        event.target.matches("input") &&
        wizard.step < 3
    ) {
        event.preventDefault();
        continueWizard();
    }
});

document.querySelector("#user-detail-actions").addEventListener("click", (event) => {
    const retry = event.target.closest("[data-retry-account]");
    if (retry) {
        void openAccountDetail(retry.dataset.retryAccount);
        return;
    }
    const resign = event.target.closest("#btn-resign-user");
    if (resign) {
        void resignEmployeeAccount(resign.dataset.userId);
        return;
    }
    const reactivate = event.target.closest("#btn-reactivate-user");
    if (reactivate) openReactivation(reactivate.dataset.employeeId);
    if (event.target.closest("[data-detail-close]")) {
        closeDialog(detailModal, detailFocus);
    }
});
document.querySelectorAll("[data-user-detail-close]").forEach((button) =>
    button.addEventListener("click", () => closeDialog(detailModal, detailFocus)),
);

for (const modal of [accountModal, detailModal]) {
    modal.addEventListener("click", (event) => {
        if (event.target === modal) {
            if (modal === accountModal) closeWizard();
            else closeDialog(detailModal, detailFocus);
        }
    });
}

document.addEventListener("keydown", (event) => {
    const activeDialog = [accountModal, detailModal].find(
        (modal) => modal.getAttribute("aria-hidden") === "false",
    );
    if (!activeDialog) return;
    if (event.key === "Escape") {
        event.preventDefault();
        if (activeDialog === accountModal) closeWizard();
        else closeDialog(detailModal, detailFocus);
        return;
    }
    if (event.key !== "Tab") return;

    const focusable = [...activeDialog.querySelectorAll(
        'button:not([disabled]):not([hidden]), input:not([disabled]):not([hidden]), select:not([disabled]):not([hidden]), textarea:not([disabled]):not([hidden]), [tabindex]:not([tabindex="-1"])',
    )].filter((element) => !element.closest("[hidden]") && !element.classList.contains("hidden"));
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable.at(-1);
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
});

renderUserSummary([]);
renderInactiveEmployees([]);
window.setTimeout(() => void loadData(), 0);
