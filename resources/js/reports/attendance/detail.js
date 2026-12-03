import { apiFetch } from "@/utils/api.js";
import { preserveReportPeriod } from "./logic.js";

const root = document.querySelector("[data-attendance-detail]");

if (root) {
    const period = { period: root.dataset.period || "month", from: root.dataset.from || "", to: root.dataset.to || "" };
    root.querySelector("[data-history-link]").href = preserveReportPeriod(root.dataset.historyUrl, period);
    load();

    async function load() {
        const state = root.querySelector("[data-detail-state]");
        try {
            const { response, data } = await apiFetch(`/api/reports/attendance/${encodeURIComponent(root.dataset.attendanceId)}`);
            if (!response.ok || !data.success) throw new Error(data.message || "Detail presensi tidak dapat dimuat.");
            render(data.data);
        } catch (error) {
            state.textContent = error.message || "Detail presensi tidak dapat dimuat. Coba muat ulang halaman.";
            state.classList.add("text-ckb-error");
        }
    }

    function render(record) {
        root.querySelector("[data-detail-state]").textContent = "Informasi check-in dari catatan presensi.";
        root.querySelector("[data-detail-content]").hidden = false;
        root.querySelector("[data-detail-name]").textContent = record.employee_name || "Karyawan tidak tersedia";
        root.querySelector("[data-detail-code]").textContent = record.employee_code ? `Kode karyawan: ${record.employee_code}` : "Kode karyawan tidak tersedia";
        root.querySelector("[data-detail-position]").textContent = record.position || "Posisi tidak tersedia";
        for (const field of ["schedule_date", "shift_name", "scheduled_start_time", "scheduled_end_time", "clock_in", "late_duration_minutes", "is_verified_by_admin", "notes"]) {
            const element = root.querySelector(`[data-detail-field="${field}"]`);
            if (!element) continue;
            const value = record[field];
            element.textContent = field === "schedule_date" ? formatDate(value)
                : field === "clock_in" ? formatDateTime(value)
                    : field === "late_duration_minutes" ? (value === null ? "Tidak terlambat" : `${value} menit`)
                        : field === "is_verified_by_admin" ? (value ? "Sudah diverifikasi" : "Belum diverifikasi")
                            : value || "Informasi tidak tersedia";
        }
        const status = root.querySelector("[data-detail-status]");
        status.textContent = record.status_label || (record.status === "late" ? "Terlambat" : "Tepat waktu");
        status.className = `mt-1 inline-flex min-h-7 items-center rounded-md px-2 text-xs font-semibold ${record.status === "late" ? "bg-ckb-error-container text-ckb-on-error-container" : "bg-ckb-success-container text-ckb-on-success-container"}`;
        const hasGps = record.gps?.latitude !== null && record.gps?.latitude !== undefined && record.gps?.longitude !== null && record.gps?.longitude !== undefined;
        root.querySelector("[data-detail-gps]").textContent = hasGps ? `${record.gps.latitude}, ${record.gps.longitude}` : "Informasi GPS tidak tersedia.";
        root.querySelector("[data-detail-location-validation]").textContent = record.location_validation || "Informasi validasi lokasi tidak tersedia.";
        const image = root.querySelector("[data-selfie-image]");
        const empty = root.querySelector("[data-selfie-empty]");
        if (record.selfie_image_url) {
            image.src = record.selfie_image_url;
            image.classList.remove("hidden");
            empty.classList.add("hidden");
            image.addEventListener("error", () => {
                image.classList.add("hidden");
                empty.textContent = "Bukti foto tidak dapat ditampilkan.";
                empty.classList.remove("hidden");
            }, { once: true });
        }
    }
}

function formatDate(value) { return value ? new Intl.DateTimeFormat("id-ID", { dateStyle: "long", timeZone: "Asia/Jakarta" }).format(new Date(`${value}T00:00:00+07:00`)) : "Informasi tidak tersedia"; }
function formatDateTime(value) { return value ? new Intl.DateTimeFormat("id-ID", { dateStyle: "long", timeStyle: "short", timeZone: "Asia/Jakarta" }).format(new Date(value)) : "Informasi tidak tersedia"; }
