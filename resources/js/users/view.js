const ROLE_LABELS = Object.freeze({
    owner: "Owner",
    admin: "Admin",
    cashier: "Cashier",
    employee: "Employee",
});

const ROLE_BADGE_CLASSES = Object.freeze({
    owner: "border-ckb-warning/35 bg-ckb-warning-container text-ckb-on-warning-container",
    admin: "border-ckb-accent/30 bg-ckb-accent-container text-ckb-on-accent-container",
    cashier: "border-ckb-success/30 bg-ckb-success-container text-ckb-on-success-container",
    employee: "border-ckb-outline-variant bg-ckb-surface-container-low text-ckb-on-surface-variant",
});

const dateFormatter = new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
    timeZone: "Asia/Jakarta",
});

const dateTimeFormatter = new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    timeZone: "Asia/Jakarta",
});

export function escapeHtml(value) {
    return String(value ?? "").replace(/[&<>"']/g, (character) => {
        const entities = {
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;",
        };

        return entities[character];
    });
}

export function formatDate(value, includeTime = false) {
    if (!value) return "—";
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) return "—";

    return (includeTime ? dateTimeFormatter : dateFormatter).format(date);
}

export function renderUserRoleBadge(role) {
    const normalized = String(role ?? "").toLowerCase();
    const label = ROLE_LABELS[normalized] ?? "Tidak dikenal";
    const classes =
        ROLE_BADGE_CLASSES[normalized] ??
        "border-ckb-outline-variant bg-ckb-surface-container-low text-ckb-on-surface-variant";

    return `<span class="inline-flex min-h-7 items-center rounded-full border px-2.5 py-1 text-[10px] font-semibold ${classes}">${escapeHtml(label)}</span>`;
}

function renderAccountRow({ user }) {
    return `
        <tr class="bg-ckb-surface transition-colors hover:bg-ckb-surface-container-low">
            <td class="px-4 py-3.5 text-xs font-semibold text-ckb-primary">${escapeHtml(user.username)}</td>
            <td class="px-4 py-3.5 text-xs text-ckb-on-surface">${escapeHtml(user.email)}</td>
            <td class="px-4 py-3.5">${renderUserRoleBadge(user.role)}</td>
            <td class="whitespace-nowrap px-4 py-3.5 text-xs text-ckb-on-surface-variant">${escapeHtml(formatDate(user.created_at))}</td>
            <td class="px-4 py-3.5 text-right">
                <button type="button" data-open-user="${escapeHtml(user.id)}" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-lg px-3 text-xs font-semibold text-ckb-primary transition hover:bg-ckb-primary/10 focus-visible:outline-2 focus-visible:outline-ckb-accent">
                    Detail <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
                </button>
            </td>
        </tr>
    `;
}

function renderAccountCard({ user }) {
    return `
        <article class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-3.5 shadow-surface">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <h3 class="truncate text-sm font-bold text-ckb-primary">${escapeHtml(user.username)}</h3>
                    <p class="mt-1 break-all text-xs text-ckb-on-surface-variant">${escapeHtml(user.email)}</p>
                </div>
                ${renderUserRoleBadge(user.role)}
            </div>
            <div class="mt-3 flex items-center justify-between gap-2 border-t border-ckb-outline-variant/40 pt-3">
                <p class="text-[10px] text-ckb-on-surface-variant">Dibuat ${escapeHtml(formatDate(user.created_at))}</p>
                <button type="button" data-open-user="${escapeHtml(user.id)}" class="inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-lg px-3 text-xs font-semibold text-ckb-primary transition hover:bg-ckb-primary/10 focus-visible:outline-2 focus-visible:outline-ckb-accent">
                    Detail <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
                </button>
            </div>
        </article>
    `;
}

export function renderAccountList(accounts) {
    document.querySelector("#user-account-table-body").innerHTML = accounts
        .map(renderAccountRow)
        .join("");
    document.querySelector("#user-account-cards").innerHTML = accounts
        .map(renderAccountCard)
        .join("");
}

export function renderUserSummary(users) {
    document.querySelector("#summary-user-total").textContent = users.length;
    for (const role of ["owner", "admin", "cashier", "employee"]) {
        document.querySelector(`#summary-role-${role}`).textContent = users.filter(
            (user) => user.role === role,
        ).length;
    }
    document.querySelector("#tab-account-count").textContent = `(${users.length})`;
}

export function renderInactiveEmployees(employees) {
    document.querySelector("#tab-inactive-count").textContent =
        `(${employees.length})`;
    document.querySelector("#inactive-employee-list").innerHTML = employees
        .map(
            (employee) => `
                <article class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-3.5 shadow-surface">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-ckb-primary">${escapeHtml(employee.full_name)}</p>
                            <p class="mt-1 text-xs text-ckb-on-surface-variant">${escapeHtml(employee.employee_code)} <span aria-hidden="true">·</span> ${escapeHtml(employee.position)}</p>
                        </div>
                        <span class="inline-flex min-h-7 shrink-0 items-center rounded-full border border-ckb-outline-variant bg-ckb-surface-container-low px-2.5 py-1 text-[10px] font-semibold text-ckb-on-surface-variant">Nonaktif</span>
                    </div>
                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-ckb-outline-variant/40 pt-3">
                        <p class="text-[10px] text-ckb-on-surface-variant">ID karyawan ${escapeHtml(employee.id)}</p>
                        <button type="button" data-open-inactive="${escapeHtml(employee.id)}" class="inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-lg px-3 text-xs font-semibold text-ckb-primary transition hover:bg-ckb-primary/10 focus-visible:outline-2 focus-visible:outline-ckb-accent">
                            Detail <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
                        </button>
                    </div>
                </article>
            `,
        )
        .join("");
}

function detailField(label, value, { sensitive = false } = {}) {
    const displayed = sensitive
        ? value
            ? "•••••• (disamarkan)"
            : "Belum diatur"
        : value || "Belum diisi";

    return `
        <div class="min-w-0 rounded-lg bg-ckb-surface-container-low px-3 py-2.5">
            <dt class="text-[10px] font-medium text-ckb-on-surface-variant">${escapeHtml(label)}</dt>
            <dd class="mt-1 break-words text-xs font-semibold text-ckb-on-surface">${escapeHtml(displayed)}</dd>
        </div>
    `;
}

export function renderAccountDetail({ user, employee }) {
    const employeeContent = employee
        ? `
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h3 class="text-sm font-bold text-ckb-primary">Informasi karyawan</h3>
                <span class="rounded-full border ${employee.is_active ? "border-ckb-success/30 bg-ckb-success-container text-ckb-on-success-container" : "border-ckb-outline-variant bg-ckb-surface-container text-ckb-on-surface-variant"} px-2.5 py-1 text-[10px] font-semibold">${employee.is_active ? "Aktif" : "Nonaktif"}</span>
            </div>
            <dl class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                ${detailField("Employee code", employee.employee_code)}
                ${detailField("Nama lengkap", employee.full_name)}
                ${detailField("Posisi", employee.position)}
                ${detailField("Nomor telepon", employee.phone_number)}
                ${detailField("PIN operator", employee.has_pin, { sensitive: true })}
                ${detailField("ID karyawan", employee.id)}
            </dl>
        `
        : `
            <div class="rounded-lg border border-ckb-warning/30 bg-ckb-warning-container p-3 text-xs leading-relaxed text-ckb-on-warning-container">
                Data karyawan yang terhubung belum tersedia. Informasi akun tetap dapat dilihat.
            </div>
        `;

    document.querySelector("#user-detail-title").textContent =
        `Detail ${user.username}`;
    document.querySelector("#user-detail-content").innerHTML = `
        <section aria-labelledby="user-detail-account-heading" class="rounded-xl border border-ckb-outline-variant/50 p-3.5 sm:p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 id="user-detail-account-heading" class="text-sm font-bold text-ckb-primary">Informasi akun</h3>
                ${renderUserRoleBadge(user.role)}
            </div>
            <dl class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                ${detailField("Username", user.username)}
                ${detailField("Email", user.email)}
                ${detailField("ID akun", user.id)}
                ${detailField("Role", ROLE_LABELS[user.role] ?? "Tidak dikenal")}
                ${detailField("Dibuat", formatDate(user.created_at, true))}
                ${detailField("Diperbarui", formatDate(user.updated_at, true))}
            </dl>
        </section>
        <section aria-labelledby="user-detail-employee-heading" class="rounded-xl border border-ckb-outline-variant/50 p-3.5 sm:p-4">
            ${employeeContent}
        </section>
    `;
}

export function renderInactiveDetail(employee) {
    document.querySelector("#user-detail-title").textContent =
        `Data karyawan · ${employee.full_name}`;
    document.querySelector("#user-detail-content").innerHTML = `
        <section class="rounded-xl border border-ckb-outline-variant/50 p-3.5 sm:p-4" aria-labelledby="inactive-detail-heading">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 id="inactive-detail-heading" class="text-sm font-bold text-ckb-primary">Identitas karyawan</h3>
                <span class="rounded-full border border-ckb-outline-variant bg-ckb-surface-container-low px-2.5 py-1 text-[10px] font-semibold text-ckb-on-surface-variant">Nonaktif</span>
            </div>
            <dl class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                ${detailField("ID karyawan", employee.id)}
                ${detailField("Employee code", employee.employee_code)}
                ${detailField("Nama lengkap", employee.full_name)}
                ${detailField("Posisi", employee.position)}
                ${detailField("Nomor telepon", employee.phone_number)}
                ${detailField("PIN operator", employee.has_pin, { sensitive: true })}
                ${detailField("Record dibuat", formatDate(employee.created_at, true))}
                ${detailField("Pembaruan terakhir", formatDate(employee.updated_at, true))}
            </dl>
        </section>
        <p class="rounded-lg border border-ckb-accent/25 bg-ckb-accent-container px-3 py-2.5 text-xs leading-relaxed text-ckb-on-accent-container">Identitas ini tersimpan dengan ID karyawan <strong>${escapeHtml(employee.id)}</strong>. Aktivasi kembali akan menghubungkan akun login baru ke record yang sama.</p>
    `;
}

function reviewField(label, value) {
    return `<div class="min-w-0"><dt class="text-[10px] font-medium text-ckb-on-surface-variant">${escapeHtml(label)}</dt><dd class="mt-1 break-words text-xs font-semibold text-ckb-on-surface">${escapeHtml(value || "Belum diisi")}</dd></div>`;
}

export function renderAccountReview({ account, employee, reactivationEmployee }) {
    const employeeId = reactivationEmployee?.id;
    const originalCode = reactivationEmployee?.employee_code;
    const pinReview = employee.pin_code
        ? "Diisi, tidak ditampilkan"
        : reactivationEmployee?.has_pin
          ? "PIN tersimpan, dipertahankan"
          : "Tidak diisi";
    const codeChanged = Boolean(
        reactivationEmployee && originalCode !== employee.employee_code,
    );

    document.querySelector("#account-review").innerHTML = `
        ${reactivationEmployee ? `
            <div class="rounded-lg border border-ckb-accent/25 bg-ckb-accent-container px-3 py-2.5 text-xs leading-relaxed text-ckb-on-accent-container">
                Aktivasi kembali memakai record karyawan <strong>#${escapeHtml(employeeId)}</strong>${codeChanged ? ` dengan perubahan employee code dari <strong>${escapeHtml(originalCode)}</strong> ke <strong>${escapeHtml(employee.employee_code)}</strong>.` : ` dan mempertahankan employee code <strong>${escapeHtml(originalCode)}</strong>.`}
            </div>
        ` : ""}
        <section class="rounded-xl border border-ckb-outline-variant/50 p-3.5">
            <h4 class="mb-3 text-xs font-bold uppercase tracking-wide text-ckb-primary">Akun login baru</h4>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                ${reviewField("Username", account.username)}
                ${reviewField("Email", account.email)}
                ${reviewField("Role", ROLE_LABELS[account.role] ?? "Tidak dikenal")}
                ${reviewField("Password", "Diisi, tidak ditampilkan")}
            </dl>
        </section>
        <section class="rounded-xl border border-ckb-outline-variant/50 p-3.5">
            <h4 class="mb-3 text-xs font-bold uppercase tracking-wide text-ckb-primary">Identitas karyawan</h4>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                ${reviewField("Employee code", employee.employee_code)}
                ${reviewField("Nama lengkap", employee.full_name)}
                ${reviewField("Posisi", employee.position)}
                ${reviewField("Nomor telepon", employee.phone_number || "Tidak diisi")}
                ${reviewField("PIN operator", pinReview)}
                ${reviewField("Status", "Aktif")}
            </dl>
        </section>
    `;
}
