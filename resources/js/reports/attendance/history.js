import { apiFetch } from "@/utils/api.js";
import { buildHistoryQuery, preserveReportPeriod } from "./logic.js";

const root = document.querySelector("[data-attendance-history]");

if (root) {
    const state = {
        period: root.dataset.period || "month", from: root.dataset.from || "", to: root.dataset.to || "",
        search: "", position: "", status: "", page: 1, per_page: 20, loading: false, requestId: 0, requestController: null,
    };
    const period = root.querySelector("[data-filter-period]");
    const custom = root.querySelector("[data-filter-custom-range]");
    const fromInput = root.querySelector("[data-filter-from]");
    const toInput = root.querySelector("[data-filter-to]");
    const search = root.querySelector("[data-filter-search]");
    const position = root.querySelector("[data-filter-position]");
    const status = root.querySelector("[data-filter-status]");
    period.value = state.period;
    fromInput.value = state.from;
    toInput.value = state.to;
    custom.hidden = state.period !== "custom";
    root.querySelector("[data-dashboard-link]").href = preserveReportPeriod(root.dataset.dashboardUrl, state);
    loadHistory();

    period.addEventListener("change", () => { custom.hidden = period.value !== "custom"; });
    root.addEventListener("click", (event) => {
        if (event.target.closest("[data-apply-filters]")) {
            applyDraftFilters();
        } else if (event.target.closest("[data-previous-page]")) {
            state.page = Math.max(1, state.page - 1); loadHistory();
        } else if (event.target.closest("[data-next-page]")) {
            state.page += 1; loadHistory();
        }
    });

    function applyDraftFilters() {
        state.period = period.value;
        state.from = state.period === "custom" ? fromInput.value : "";
        state.to = state.period === "custom" ? toInput.value : "";
        state.search = search.value.trim();
        state.position = position.value;
        state.status = status.value;
        state.page = 1;
        if (!buildHistoryQuery(state)) {
            const error = root.querySelector("[data-filter-error]");
            error.textContent = "Pilih rentang tanggal khusus yang valid.";
            error.hidden = false;
            return;
        }
        root.querySelector("[data-filter-error]").hidden = true;
        root.querySelector("[data-dashboard-link]").href = preserveReportPeriod(root.dataset.dashboardUrl, state);
        loadHistory();
    }

    async function loadHistory() {
        const query = buildHistoryQuery(state);
        if (!query) {
            if (state.period === "custom") {
                const error = root.querySelector("[data-filter-error]");
                error.textContent = "Pilih rentang tanggal khusus yang valid.";
                error.hidden = false;
                root.querySelector("[data-history-summary]").textContent = "Periksa tanggal periode laporan.";
                root.querySelector("[data-history-list]").innerHTML = '<tr><td colspan="9" class="px-3 py-8 text-center text-xs text-ckb-on-surface-variant">Rentang tanggal khusus belum valid.</td></tr>';
            }
            return;
        }
        state.requestController?.abort();
        state.requestController = new AbortController();
        state.loading = true;
        const requestId = ++state.requestId;
        const list = root.querySelector("[data-history-list]");
        list.setAttribute("aria-busy", "true");
        root.querySelector("[data-history-summary]").textContent = "Memuat riwayat presensi...";
        try {
            const { response, data } = await apiFetch(`/api/reports/attendance?${query}`, { signal: state.requestController.signal });
            if (requestId !== state.requestId) return;
            if (!response.ok || !data.success) throw new Error(data.message || "Riwayat tidak dapat dimuat.");
            render(data.data || [], data.meta || {});
        } catch (error) {
            if (error.name === "AbortError") return;
            if (requestId !== state.requestId) return;
            renderError(error.message || "Riwayat presensi tidak dapat dimuat.");
        } finally {
            if (requestId === state.requestId) state.loading = false;
        }
    }

    function render(records, meta) {
        const list = root.querySelector("[data-history-list]");
        list.replaceChildren();
        list.setAttribute("aria-busy", "false");
        for (const item of meta.position_options || []) {
            if ([...position.options].some((option) => option.value === item)) continue;
            position.add(new Option(item, item));
        }
        for (const record of records) {
            const row = document.querySelector("#attendance-history-row-template").content.firstElementChild.cloneNode(true);
            const values = {
                employee_name: record.employee_name || "Karyawan tidak tersedia",
                position: record.position || "—",
                schedule_date: formatDate(record.schedule_date),
                scheduled_start_time: record.scheduled_start_time || "—",
                scheduled_end_time: record.scheduled_end_time || "—",
                clock_in: formatDateTime(record.clock_in),
                late_duration: record.late_duration_minutes === null ? "—" : `${record.late_duration_minutes} menit`,
            };
            for (const [key, value] of Object.entries(values)) row.querySelector(`[data-field="${key}"]`).textContent = value;
            const badge = row.querySelector('[data-field="status"]');
            badge.textContent = record.status_label || (record.status === "late" ? "Terlambat" : "Tepat waktu");
            badge.className = `inline-flex min-h-7 items-center rounded-md px-2 text-[10px] font-semibold ${record.status === "late" ? "bg-ckb-error-container text-ckb-on-error-container" : "bg-ckb-success-container text-ckb-on-success-container"}`;
            row.querySelector("[data-detail-link]").href = preserveReportPeriod(root.dataset.detailUrlTemplate.replace("__ATTENDANCE__", record.id), state);
            list.append(row);
        }
        if (!records.length) list.innerHTML = '<tr><td colspan="9" class="px-3 py-8 text-center text-xs text-ckb-on-surface-variant">Tidak ada riwayat yang cocok dengan filter ini.</td></tr>';
        const summary = root.querySelector("[data-history-summary]");
        summary.textContent = `${formatNumber(meta.total || 0)} catatan pada periode ${formatPeriod(state.from, state.to, state.period)}`;
        const pagination = root.querySelector("[data-history-pagination]");
        pagination.hidden = !meta.total;
        root.querySelector("[data-pagination-status]").textContent = `${formatNumber(meta.from || 0)}–${formatNumber(meta.to || 0)} dari ${formatNumber(meta.total || 0)}`;
        root.querySelector("[data-previous-page]").disabled = Number(meta.current_page || 1) <= 1;
        root.querySelector("[data-next-page]").disabled = Number(meta.current_page || 1) >= Number(meta.last_page || 1);
        state.page = Number(meta.current_page || 1);
    }

    function renderError(message) {
        const list = root.querySelector("[data-history-list]");
        list.innerHTML = `<tr><td colspan="9" class="px-3 py-8 text-center text-xs text-ckb-error">${escapeHtml(message)}</td></tr>`;
        list.setAttribute("aria-busy", "false");
        root.querySelector("[data-history-summary]").textContent = "Riwayat presensi tidak dapat dimuat.";
    }
}

function formatNumber(value) { return new Intl.NumberFormat("id-ID").format(Number(value) || 0); }
function formatDate(value) { return value ? new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeZone: "Asia/Jakarta" }).format(new Date(`${value}T00:00:00+07:00`)) : "—"; }
function formatDateTime(value) { return value ? new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Jakarta" }).format(new Date(value)) : "—"; }
function formatPeriod(from, to, period) { return from && to ? `${formatDate(from)} – ${formatDate(to)}` : period || "bulan ini"; }
function escapeHtml(value) { const node = document.createElement("span"); node.textContent = value; return node.innerHTML; }
