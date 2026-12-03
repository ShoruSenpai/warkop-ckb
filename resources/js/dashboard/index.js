import { apiFetch } from "@/utils/api.js";
import { Chart, ckbChartColors } from "@/utils/chart.js";
import { ckbColorWithAlpha } from "@/utils/theme.js";
import { lowestStock, stockStatus } from "./stock.js";
import { lastSevenBusinessDates } from "./period.js";
import { createSectionLoader } from "./section-loader.js";

const root = document.querySelector("[data-dashboard]");

if (root) {
    const state = {
        kpis: { period: "month" },
        sales: { period: "month", startDate: "", endDate: "" },
        products: { period: "month", startDate: "", endDate: "" },
    };
    const chartColors = ckbChartColors();

    const salesCanvas = root.querySelector('[data-dashboard-chart="sales"]');
    const productsCanvas = root.querySelector(
        '[data-dashboard-chart="products"]',
    );
    const salesChart = salesCanvas
        ? new Chart(salesCanvas, {
              type: "line",
              data: {
                  labels: [],
                  datasets: [
                      {
                          label: "Omzet",
                          data: [],
                          borderColor: chartColors.primary,
                          backgroundColor: ckbColorWithAlpha("primary", 0.12),
                          fill: true,
                          tension: 0.28,
                          pointRadius: 2,
                          pointHoverRadius: 5,
                      },
                  ],
              },
              options: {
                  responsive: true,
                  maintainAspectRatio: false,
                  plugins: {
                      legend: { display: false },
                      tooltip: {
                          callbacks: {
                              label: (context) => formatRupiah(context.parsed.y),
                          },
                      },
                  },
                  scales: {
                      x: {
                          grid: { display: false },
                          ticks: { color: chartColors.muted, maxTicksLimit: 8 },
                      },
                      y: {
                          beginAtZero: true,
                          grid: { color: chartColors.grid },
                          ticks: {
                              color: chartColors.muted,
                              maxTicksLimit: 5,
                              callback: formatCompactRupiah,
                          },
                      },
                  },
              },
          })
        : null;
    const productsChart = productsCanvas
        ? new Chart(productsCanvas, {
              type: "bar",
              data: {
                  labels: [],
                  datasets: [
                      {
                          label: "Terjual",
                          data: [],
                          backgroundColor: chartColors.primary,
                          borderRadius: 4,
                          maxBarThickness: 24,
                      },
                  ],
              },
              options: {
                  indexAxis: "y",
                  responsive: true,
                  maintainAspectRatio: false,
                  plugins: {
                      legend: { display: false },
                      tooltip: {
                          callbacks: {
                              label: (context) => `${formatNumber(context.parsed.x)} terjual`,
                          },
                      },
                  },
                  scales: {
                      x: {
                          beginAtZero: true,
                          grid: { color: chartColors.grid },
                          ticks: {
                              color: chartColors.muted,
                              precision: 0,
                              callback: formatNumber,
                          },
                      },
                      y: {
                          grid: { display: false },
                          ticks: { color: chartColors.muted, autoSkip: false },
                      },
                  },
              },
          })
        : null;

    async function getSummary(section, period, signal, dates = {}) {
        const params = new URLSearchParams({ period, section });
        if (period === "custom" || dates.startDate) {
            params.set("start_date", dates.startDate);
            params.set("end_date", dates.endDate);
        }

        const { data } = await apiFetch(
            `/api/reports/sales/summary?${params}`,
            { signal },
        );

        if (!data.success) {
            throw new Error(data.message || "Laporan penjualan tidak tersedia.");
        }

        return data.data;
    }

    async function getPurchaseSummary(period, signal, dates = {}) {
        const params = new URLSearchParams({ period, section: "metrics" });
        if (period === "custom") {
            params.set("start_date", dates.startDate);
            params.set("end_date", dates.endDate);
        }
        const { data } = await apiFetch(
            `/api/reports/purchases/summary?${params}`,
            { signal },
        );

        if (!data.success) {
            throw new Error(data.message || "Laporan pembelian tidak tersedia.");
        }

        return data.data;
    }

    const kpiLoader = createSectionLoader({
        fetchData: async ({ period }, signal) => {
            const dates = period === "week" ? lastSevenBusinessDates() : {};
            const apiPeriod = period === "week" ? "custom" : period;

            return Promise.allSettled([
                getSummary("metrics", apiPeriod, signal, dates),
                getPurchaseSummary(apiPeriod, signal, dates),
            ]);
        },
        onLoading: () => setKpisLoading(),
        onData: (results, { period }) => renderKpis(results, period),
        onError: () => setKpisError(),
        onSettled: () => setSectionBusy("kpis", false),
    });

    const salesLoader = createSectionLoader({
        fetchData: (params, signal) =>
            getSummary("chart", params.period, signal, params),
        onLoading: () => setChartLoading("sales"),
        onData: (data) => renderSalesChart(data.chart),
        onError: () => setChartError("sales"),
        onSettled: () => setSectionBusy("sales-chart", false),
    });

    const productsLoader = createSectionLoader({
        fetchData: (params, signal) =>
            getSummary("top-products", params.period, signal, params),
        onLoading: () => setChartLoading("products"),
        onData: (data) => renderProductsChart(data.products),
        onError: () => setChartError("products"),
        onSettled: () => setSectionBusy("top-products", false),
    });

    const employeesLoader = createSectionLoader({
        fetchData: async (_params, signal) => {
            const { data } = await apiFetch("/api/dashboard/employees/today", {
                signal,
            });
            if (!data.success) {
                throw new Error(data.message || "Jadwal karyawan tidak tersedia.");
            }
            return data;
        },
        onLoading: () => renderListLoading("employees", "Memuat jadwal karyawan..."),
        onData: renderEmployees,
        onError: () => renderListError("employees", "Jadwal karyawan tidak dapat dimuat."),
        onSettled: () => setSectionBusy("employees", false),
    });

    const materialsLoader = createSectionLoader({
        fetchData: async (_params, signal) => {
            const { data } = await apiFetch("/api/raw-materials", { signal });
            if (!data.success) {
                throw new Error(data.message || "Stok bahan baku tidak tersedia.");
            }
            return data;
        },
        onLoading: () => renderListLoading("materials", "Memuat stok bahan baku..."),
        onData: renderMaterials,
        onError: () => renderListError("materials", "Stok bahan baku tidak dapat dimuat."),
        onSettled: () => setSectionBusy("materials", false),
    });

    root.addEventListener("click", (event) => {
        const filter = event.target.closest("[data-filter-group]");
        const group = filter?.dataset.filterGroup;

        if (group === "dashboard-kpi-period") {
            state.kpis.period = filter.dataset.filterValue;
            setPressedState(group, filter);
            void kpiLoader({ period: state.kpis.period });
            return;
        }

        if (group === "dashboard-sales-period") {
            state.sales.period = filter.dataset.filterValue;
            setPressedState(group, filter);
            showCustomDates("sales", state.sales.period === "custom");
            if (state.sales.period !== "custom") void loadSalesChart();
            return;
        }

        if (group === "dashboard-products-period") {
            state.products.period = filter.dataset.filterValue;
            setPressedState(group, filter);
            showCustomDates("products", state.products.period === "custom");
            if (state.products.period !== "custom") void loadProductsChart();
            return;
        }

        const apply = event.target.closest("[data-dashboard-apply]");
        if (apply) {
            const key = apply.dataset.dashboardApply;
            if (key === "sales" && validCustomPeriod("sales")) {
                void loadSalesChart();
            }
            if (key === "products" && validCustomPeriod("products")) {
                void loadProductsChart();
            }
            return;
        }

        const retry = event.target.closest("[data-dashboard-retry]");
        if (retry) {
            const section = retry.dataset.dashboardRetry;
            if (section.startsWith("dashboard-sales-") || section === "dashboard-purchases-received") {
                void kpiLoader({ period: state.kpis.period });
            }
            if (section === "sales") void loadSalesChart();
            if (section === "products") void loadProductsChart();
            if (section === "employees") void employeesLoader();
            if (section === "materials") void materialsLoader();
        }
    });

    root.addEventListener("change", (event) => {
        const field = event.target;
        if (field.matches("[data-dashboard-date-start]") || field.matches("[data-dashboard-date-end]")) {
            const key = field.matches('[data-dashboard-date-start="sales"], [data-dashboard-date-end="sales"]')
                ? "sales"
                : "products";
            state[key].startDate = root.querySelector(`[data-dashboard-date-start="${key}"]`).value;
            state[key].endDate = root.querySelector(`[data-dashboard-date-end="${key}"]`).value;
            clearCustomDateValidity(key);
        }
    });

    function loadSalesChart() {
        return salesLoader({
            period: state.sales.period,
            startDate: state.sales.startDate,
            endDate: state.sales.endDate,
        });
    }

    function loadProductsChart() {
        return productsLoader({
            period: state.products.period,
            startDate: state.products.startDate,
            endDate: state.products.endDate,
        });
    }

    function setPressedState(group, selected) {
        root.querySelectorAll(`[data-filter-group="${group}"]`).forEach((button) => {
            const active = button === selected;
            button.setAttribute("aria-pressed", String(active));
            button.classList.toggle("bg-ckb-primary", active);
            button.classList.toggle("text-ckb-on-primary", active);
            button.classList.toggle("shadow-surface", active);
            button.classList.toggle("text-ckb-on-secondary-container", !active);
        });
    }

    function showCustomDates(key, show) {
        root.querySelector(`[data-dashboard-custom="${key}"]`).hidden = !show;
    }

    function validCustomPeriod(key) {
        const start = root.querySelector(`[data-dashboard-date-start="${key}"]`);
        const end = root.querySelector(`[data-dashboard-date-end="${key}"]`);
        const valid = Boolean(start.value && end.value && start.value <= end.value);
        start.setCustomValidity(valid || !start.value ? "" : "Tanggal awal harus sebelum tanggal akhir.");
        end.setCustomValidity(valid || !end.value ? "" : "Tanggal akhir harus sesudah tanggal awal.");
        if (!valid) (start.value ? end : start).reportValidity();
        return valid;
    }

    function clearCustomDateValidity(key) {
        root.querySelector(`[data-dashboard-date-start="${key}"]`).setCustomValidity("");
        root.querySelector(`[data-dashboard-date-end="${key}"]`).setCustomValidity("");
    }

    function setSectionBusy(section, busy) {
        root.querySelector(`[data-dashboard-section="${section}"]`)?.setAttribute(
            "aria-busy",
            String(busy),
        );
    }

    function kpiCard(key) {
        return root.querySelector(`[data-sales-report-card="${key}"]`);
    }

    function setKpisLoading() {
        setSectionBusy("kpis", true);
        ["dashboard-sales-total", "dashboard-sales-count", "dashboard-sales-average", "dashboard-purchases-received"].forEach((key) => {
            const card = kpiCard(key);
            if (!card) return;
            card.setAttribute("aria-busy", "true");
            card.querySelector(`[data-sales-kpi-note="${key}"]`).textContent = "Memuat data periode...";
            card.querySelector(`[data-sales-retry="${key}"]`).hidden = true;
        });
    }

    function renderKpis(results, period) {
        const sales = results[0];
        const purchases = results[1];
        const salesMetrics = sales.status === "fulfilled"
            ? sales.value.metrics ?? {}
            : null;

        if (salesMetrics) {
            const range = sales.value.period_range;
            renderKpi(
                "dashboard-sales-total",
                salesMetrics.total_sales?.current,
                formatRupiah,
                range,
            );
            renderKpi(
                "dashboard-sales-count",
                salesMetrics.transaction_count?.current,
                formatNumber,
                range,
            );
            renderKpi(
                "dashboard-sales-average",
                salesMetrics.average_ticket?.current,
                formatRupiah,
                range,
            );
        } else {
            ["dashboard-sales-total", "dashboard-sales-count", "dashboard-sales-average"].forEach((key) => {
                renderKpiError(key);
            });
        }

        if (purchases.status === "fulfilled") {
            renderKpi(
                "dashboard-purchases-received",
                purchases.value.metrics?.received_total,
                formatRupiah,
                null,
            );
        } else {
            renderKpiError("dashboard-purchases-received");
        }

        state.kpis.period = period;
    }

    function renderKpi(key, value, formatter, range) {
        const card = kpiCard(key);
        if (!card) return;
        const numericValue = Number(value);
        card.querySelector(`[data-sales-kpi-value="${key}"]`).textContent =
            formatter(Number.isFinite(numericValue) ? numericValue : 0);
        card.querySelector(`[data-sales-kpi-note="${key}"]`).textContent =
            key === "dashboard-purchases-received"
                ? "Nilai invoice berstatus diterima."
                : "Transaksi selesai dan dibayar.";
        card.querySelector(`[data-sales-kpi-period="${key}"]`).textContent =
            range ? `${range.start_date} – ${range.end_date}` : periodLabel(state.kpis.period);
        card.querySelector(`[data-sales-retry="${key}"]`).hidden = true;
        card.setAttribute("aria-busy", "false");
    }

    function renderKpiError(key) {
        const card = kpiCard(key);
        if (!card) return;
        card.querySelector(`[data-sales-kpi-note="${key}"]`).textContent =
            "Data KPI tidak dapat dimuat.";
        card.querySelector(`[data-sales-retry="${key}"]`).hidden = false;
        card.setAttribute("aria-busy", "false");
    }

    function setKpisError() {
        ["dashboard-sales-total", "dashboard-sales-count", "dashboard-sales-average", "dashboard-purchases-received"].forEach(renderKpiError);
    }

    function setChartLoading(key) {
        const section = key === "sales" ? "sales-chart" : "top-products";
        setSectionBusy(section, true);
        root.querySelector(`[data-dashboard-error="${key}"]`).hidden = true;
        const empty = root.querySelector(`[data-dashboard-chart-empty="${key}"]`);
        empty.hidden = false;
        empty.textContent = `Memuat ${key === "sales" ? "grafik penjualan" : "produk terlaris"}...`;
    }

    function renderSalesChart(data = {}) {
        const labels = Array.isArray(data.labels) ? data.labels : [];
        const revenue = Array.isArray(data.revenue) ? data.revenue : [];
        salesChart.data.labels = labels;
        salesChart.data.datasets[0].data = revenue;
        salesChart.update();
        const empty = root.querySelector('[data-dashboard-chart-empty="sales"]');
        const hasSales = revenue.some((amount) => Number(amount) > 0);
        empty.textContent = "Belum ada transaksi pada periode ini.";
        empty.hidden = hasSales;
        root.querySelector('[data-dashboard-error="sales"]').hidden = true;
    }

    function renderProductsChart(products = []) {
        const rows = Array.isArray(products) ? products.slice(0, 5) : [];
        const labels = rows.map((product) => String(product.name ?? "Produk"));
        const quantities = rows.map((product) => Number(product.quantity) || 0);
        productsChart.data.labels = labels;
        productsChart.data.datasets[0].data = quantities;
        productsChart.update();
        const empty = root.querySelector('[data-dashboard-chart-empty="products"]');
        empty.textContent = "Belum ada produk terjual pada periode ini.";
        empty.hidden = rows.length > 0;
        root.querySelector('[data-dashboard-error="products"]').hidden = true;
    }

    function setChartError(key) {
        const section = key === "sales" ? "sales-chart" : "top-products";
        setSectionBusy(section, false);
        root.querySelector(`[data-dashboard-chart-empty="${key}"]`).hidden = true;
        root.querySelector(`[data-dashboard-error="${key}"]`).hidden = false;
    }

    function renderListLoading(key, message) {
        setSectionBusy(key, true);
        const retry = root.querySelector(`[data-dashboard-retry="${key}"]`);
        if (retry) retry.hidden = true;
        root.querySelector(`[data-dashboard-list="${key}"]`).innerHTML =
            `<p class="py-8 text-center text-xs text-ckb-on-surface-variant">${message}</p>`;
    }

    function renderListError(key, message) {
        setSectionBusy(key, false);
        root.querySelector(`[data-dashboard-list="${key}"]`).innerHTML =
            `<p class="py-8 text-center text-xs text-ckb-on-surface-variant">${message}</p>`;
        root.querySelector(`[data-dashboard-retry="${key}"]`).hidden = false;
    }

    function renderEmployees(payload) {
        const employees = Array.isArray(payload.data) ? payload.data : [];
        const date = payload.meta?.date;
        root.querySelector("[data-dashboard-employees-date]").textContent = date
            ? `Jadwal dan presensi · ${date}`
            : "Jadwal dan presensi";
        const list = root.querySelector('[data-dashboard-list="employees"]');

        if (employees.length === 0) {
            list.innerHTML = '<p class="py-8 text-center text-xs text-ckb-on-surface-variant">Tidak ada karyawan aktif yang memiliki jadwal hari ini.</p>';
            root.querySelector('[data-dashboard-retry="employees"]').hidden = true;
            return;
        }

        list.innerHTML = employees.map((employee) => {
            const status = presenceStatus(employee.attendance_status);
            const schedules = Array.isArray(employee.schedules) ? employee.schedules : [];
            const scheduleText = schedules.map((schedule) =>
                `<span class="inline-flex rounded-md bg-ckb-surface-container-low px-2 py-1 text-[10px] font-medium text-ckb-on-surface-variant">${escapeHtml(schedule.shift_name)} · ${escapeHtml(schedule.start_time.slice(0, 5))}–${escapeHtml(schedule.end_time.slice(0, 5))}</span>`,
            ).join(" ");
            const checkIn = employee.clock_in
                ? formatBusinessTime(employee.clock_in)
                : "Belum check-in";
            const checkOut = employee.clock_out
                ? formatBusinessTime(employee.clock_out)
                : employee.clock_in
                  ? "Belum check-out"
                  : "—";

            return `<article class="space-y-2 py-3 first:pt-0 last:pb-0">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="truncate text-xs font-semibold text-ckb-primary">${escapeHtml(employee.full_name)}</h3>
                        <p class="mt-0.5 text-[10px] text-ckb-on-surface-variant">${escapeHtml(employee.position)}</p>
                    </div>
                    <span class="inline-flex shrink-0 items-center rounded-md px-2 py-1 text-[10px] font-semibold ${status.className}">${escapeHtml(status.label)}</span>
                </div>
                <div class="flex flex-wrap gap-1.5">${scheduleText}</div>
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-[10px] text-ckb-on-surface-variant">
                    <span>Check-in: <strong class="font-semibold text-ckb-primary">${escapeHtml(checkIn)}</strong></span>
                    <span>Check-out: <strong class="font-semibold text-ckb-primary">${escapeHtml(checkOut)}</strong></span>
                </div>
            </article>`;
        }).join("");
        root.querySelector('[data-dashboard-retry="employees"]').hidden = true;
    }

    function renderMaterials(payload) {
        const materials = Array.isArray(payload.data) ? payload.data.slice() : [];
        const list = root.querySelector('[data-dashboard-list="materials"]');
        const lowest = lowestStock(materials, 5);

        if (lowest.length === 0) {
            list.innerHTML = '<p class="py-8 text-center text-xs text-ckb-on-surface-variant">Belum ada data bahan baku.</p>';
            root.querySelector('[data-dashboard-retry="materials"]').hidden = true;
            return;
        }

        list.innerHTML = lowest.map((material) => {
            const stock = Number(material.current_stock);
            const stockState = stockStatus(material);
            const status = {
                ...stockState,
                className: stockState.severity === "empty"
                    ? "bg-ckb-error-container text-ckb-on-error-container"
                    : stockState.severity === "low"
                      ? "bg-ckb-warning-container text-ckb-warning"
                      : "bg-ckb-success-container text-ckb-success",
                warning: stockState.severity !== "safe",
            };
            const warningIcon = status.warning
                ? '<i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>'
                : "";
            const minimumText = status.minimumStock !== null
                ? `<p class="mt-1 text-[10px] text-ckb-on-surface-variant">Batas minimum ${formatNumber(status.minimumStock)} ${escapeHtml(material.unit_measurement)}</p>`
                : "";

            return `<article class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                <div class="min-w-0">
                    <h3 class="truncate text-xs font-semibold text-ckb-primary">${escapeHtml(material.name)}</h3>
                    <p class="mt-1 text-xs text-ckb-on-surface-variant"><strong class="font-semibold text-ckb-primary">${formatNumber(Number.isFinite(stock) ? stock : 0)} ${escapeHtml(material.unit_measurement)}</strong></p>
                    ${minimumText}
                </div>
                <span class="inline-flex shrink-0 items-center rounded-md px-2 py-1 text-[10px] font-semibold ${status.className}">${warningIcon}${status.label}</span>
            </article>`;
        }).join("");
        root.querySelector('[data-dashboard-retry="materials"]').hidden = true;
    }

    function presenceStatus(value) {
        if (value === "completed") {
            return { label: "Selesai", className: "bg-ckb-success-container text-ckb-success" };
        }
        if (value === "not_checked_out") {
            return { label: "Belum check-out", className: "bg-ckb-warning-container text-ckb-warning" };
        }
        return { label: "Belum check-in", className: "bg-ckb-surface-container-low text-ckb-on-surface-variant" };
    }

    function formatRupiah(value) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            maximumFractionDigits: 0,
        }).format(Number(value) || 0);
    }

    function formatCompactRupiah(value) {
        return new Intl.NumberFormat("id-ID", {
            notation: "compact",
            maximumFractionDigits: 1,
        }).format(Number(value) || 0);
    }

    function formatNumber(value) {
        return new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 }).format(Number(value) || 0);
    }

    function formatBusinessTime(value) {
        return new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Jakarta",
            hour: "2-digit",
            minute: "2-digit",
        }).format(new Date(value));
    }

    function periodLabel(period) {
        return {
            week: "7 Hari Terakhir",
            month: "Bulan Ini",
            year: "Tahun Ini",
        }[period] ?? period;
    }

    function escapeHtml(value) {
        return String(value ?? "").replace(/[&<>"']/g, (character) => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;",
        })[character]);
    }

    void kpiLoader({ period: state.kpis.period });
    void loadSalesChart();
    void loadProductsChart();
    void employeesLoader();
    void materialsLoader();
}
