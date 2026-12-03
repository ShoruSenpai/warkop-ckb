import { Chart, ckbChartColors } from "@/utils/chart.js";
import { ckbColor } from "@/utils/theme.js";
import { apiFetch } from "@/utils/api.js";
import { downloadReportPdf } from "@/utils/report-download.js";
import { buildPeriodQuery, normalizeAttendanceSeries, preserveReportPeriod } from "./logic.js";

const root = document.querySelector("[data-attendance-overview]");

if (root) {
    const state = {
        metrics: { period: root.dataset.period || "month", from: root.dataset.from || "", to: root.dataset.to || "" },
        chart: { period: root.dataset.chartPeriod || "month", from: root.dataset.chartFrom || "", to: root.dataset.chartTo || "" },
        pdfExporting: false,
        requestIds: { metrics: 0, chart: 0 },
        controllers: { metrics: null, chart: null },
        chartInstance: null,
    };
    const metricsDates = root.querySelector("[data-metrics-custom]");
    const chartDates = root.querySelector("[data-chart-custom]");
    const periodError = root.querySelector("[data-period-error]");
    const chartCanvas = root.querySelector("[data-attendance-chart-canvas]");
    root.querySelector("[data-period-from]").value = state.metrics.from;
    root.querySelector("[data-period-to]").value = state.metrics.to;
    root.querySelector("[data-chart-from]").value = state.chart.from;
    root.querySelector("[data-chart-to]").value = state.chart.to;
    metricsDates.hidden = state.metrics.period !== "custom";
    chartDates.hidden = state.chart.period !== "custom";
    setFilterState("attendance-metrics-period", state.metrics.period);
    setFilterState("attendance-chart-period", state.chart.period);
    syncNavigation();
    loadMetrics();
    loadChart();

    root.addEventListener("click", (event) => {
        const filter = event.target.closest("[data-filter-group]");
        if (filter) {
            const group = filter.dataset.filterGroup;
            const value = filter.dataset.filterValue;
            if (group === "attendance-metrics-period") {
                state.metrics.period = value;
                metricsDates.hidden = value !== "custom";
                setFilterState(group, value);
                if (value !== "custom") {
                    state.metrics.from = "";
                    state.metrics.to = "";
                    loadMetrics();
                }
            } else if (group === "attendance-chart-period") {
                state.chart.period = value;
                chartDates.hidden = value !== "custom";
                setFilterState(group, value);
                if (value !== "custom") {
                    state.chart.from = "";
                    state.chart.to = "";
                    loadChart();
                }
            }
            syncNavigation();
            return;
        }

        if (event.target.closest("[data-apply-period]")) {
            state.metrics.from = root.querySelector("[data-period-from]").value;
            state.metrics.to = root.querySelector("[data-period-to]").value;
            if (!buildPeriodQuery(state.metrics)) return showDateError("Pilih rentang tanggal metrik yang valid.");
            periodError.hidden = true;
            syncNavigation();
            loadMetrics();
        }

        if (event.target.closest("[data-apply-chart-period]")) {
            state.chart.from = root.querySelector("[data-chart-from]").value;
            state.chart.to = root.querySelector("[data-chart-to]").value;
            if (!buildPeriodQuery(state.chart)) {
                const message = root.querySelector("[data-chart-period-error]");
                message.textContent = "Pilih rentang tanggal grafik yang valid.";
                message.hidden = false;
                return;
            }
            root.querySelector("[data-chart-period-error]").hidden = true;
            loadChart();
        }

        if (event.target.closest("[data-attendance-export]") && !state.pdfExporting) {
            const metricsQuery = buildPeriodQuery(state.metrics);
            const chartQuery = buildPeriodQuery(state.chart);
            if (!metricsQuery || !chartQuery) {
                showDateError("Lengkapi dan periksa rentang tanggal sebelum mengunduh PDF.");
                return;
            }
            const query = new URLSearchParams(metricsQuery);
            query.set("chart_period", state.chart.period);
            if (state.chart.period === "custom") {
                query.set("chart_from", state.chart.from);
                query.set("chart_to", state.chart.to);
            }
            state.pdfExporting = true;
            downloadReportPdf(event.target.closest("[data-attendance-export]"), `/reports/attendance/pdf?${query}`, "presensi")
                .finally(() => { state.pdfExporting = false; });
        }
    });

    async function loadMetrics() {
        const query = buildPeriodQuery(state.metrics);
        if (!query) return;
        const id = ++state.requestIds.metrics;
        state.controllers.metrics?.abort();
        state.controllers.metrics = new AbortController();
        root.querySelector("[data-attendance-metrics]").setAttribute("aria-busy", "true");
        try {
            const { response, data } = await apiFetch(`/api/reports/attendance/overview?${query}`, { signal: state.controllers.metrics.signal });
            if (id !== state.requestIds.metrics) return;
            if (!response.ok || !data.success) throw new Error(data.message || "Ringkasan presensi tidak dapat dimuat.");
            renderMetrics(data.data);
        } catch (error) {
            if (error.name === "AbortError" || id !== state.requestIds.metrics) return;
            renderMetricError(error.message);
        } finally {
            if (id === state.requestIds.metrics) root.querySelector("[data-attendance-metrics]").setAttribute("aria-busy", "false");
        }
    }

    async function loadChart() {
        const query = buildPeriodQuery(state.chart);
        if (!query) return;
        const id = ++state.requestIds.chart;
        state.controllers.chart?.abort();
        state.controllers.chart = new AbortController();
        const card = root.querySelector("[data-attendance-chart]");
        card.setAttribute("aria-busy", "true");
        root.querySelector("[data-chart-state]").textContent = "Memuat tren presensi...";
        try {
            const { response, data } = await apiFetch(`/api/reports/attendance/overview?${query}`, { signal: state.controllers.chart.signal });
            if (id !== state.requestIds.chart) return;
            if (!response.ok || !data.success) throw new Error(data.message || "Grafik presensi tidak dapat dimuat.");
            renderChart(data.data.chart, data.data.from, data.data.to);
        } catch (error) {
            if (error.name === "AbortError" || id !== state.requestIds.chart) return;
            root.querySelector("[data-chart-state]").textContent = error.message || "Grafik presensi tidak dapat dimuat.";
            setChartData([], []);
        } finally {
            if (id === state.requestIds.chart) card.setAttribute("aria-busy", "false");
        }
    }

    function renderMetrics(data) {
        for (const key of ["total_attendance", "late", "absent"]) {
            const value = root.querySelector(`[data-attendance-value="${key}"]`);
            if (value) value.textContent = formatNumber(data.metrics?.[key]);
        }
        root.querySelector("[data-period-label]").textContent = formatPeriod(data.from, data.to);
        root.querySelector("[data-metrics-period-label]").textContent = formatPeriod(data.from, data.to);
        renderLatest(data.latest || []);
        syncNavigation();
    }

    function renderChart(source, from, to) {
        const datasets = normalizeAttendanceSeries(source);
        const colors = { on_time: ckbColor("success"), late: ckbColor("warning"), absent: ckbColor("error") };
        const chartPeriod = root.querySelector("[data-chart-period]");
        chartPeriod.textContent = formatPeriod(from, to);
        if (!datasets.length) {
            setChartData([], []);
            root.querySelector("[data-chart-state]").textContent = "Data tren presensi belum tersedia.";
            return;
        }
        const chartDatasets = datasets.map((dataset) => ({
            label: dataset.label,
            data: dataset.values,
            borderColor: colors[dataset.key],
            backgroundColor: colors[dataset.key],
            pointBackgroundColor: colors[dataset.key],
            pointBorderColor: ckbChartColors().surface,
            pointHoverBackgroundColor: colors[dataset.key],
            pointHoverBorderColor: ckbChartColors().surface,
            borderWidth: 2.5,
            pointRadius: 3,
            pointHoverRadius: 5,
            tension: 0.28,
            fill: false,
        }));
        const labels = source.labels;
        if (!state.chartInstance) {
            const palette = ckbChartColors();
            state.chartInstance = new Chart(chartCanvas, {
                type: "line",
                data: { labels, datasets: chartDatasets },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: "index", intersect: false },
                    plugins: {
                        legend: { position: "bottom", labels: { color: palette.muted, usePointStyle: true, boxWidth: 8, padding: 16, font: { size: 11 } } },
                        tooltip: { callbacks: { label: (context) => ` ${context.dataset.label}: ${formatNumber(context.parsed.y)}` } },
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false }, ticks: { color: palette.muted, maxRotation: 0, autoSkip: true, maxTicksLimit: 12, font: { size: 10 } } },
                        y: { beginAtZero: true, ticks: { precision: 0, color: palette.muted }, border: { display: false }, grid: { color: palette.grid } },
                    },
                },
            });
        } else {
            state.chartInstance.data.labels = labels;
            state.chartInstance.data.datasets = chartDatasets;
            state.chartInstance.update();
        }
        chartCanvas.dataset.series = datasets.map((dataset) => dataset.key).join(",");
        root.querySelector("[data-chart-state]").textContent = labels.some((_, index) => datasets.some((dataset) => dataset.values[index] > 0))
            ? "Perbandingan tepat waktu, terlambat, dan tidak hadir."
            : "Belum ada presensi atau shift berakhir pada periode ini.";
    }

    function setChartData(labels, datasets) {
        if (!state.chartInstance) return;
        state.chartInstance.data.labels = labels;
        state.chartInstance.data.datasets = datasets;
        state.chartInstance.update();
    }

    function renderLatest(records) {
        const list = root.querySelector("[data-latest-list]");
        list.replaceChildren();
        list.setAttribute("aria-busy", "false");
        root.querySelector("[data-latest-count]").textContent = `${records.length} dari maksimal 5 catatan terbaru`;
        if (!records.length) return list.append(messageItem("Belum ada catatan check-in pada periode ini."));
        const template = document.querySelector("#attendance-latest-row-template");
        records.slice(0, 5).forEach((record) => {
            const item = template.content.firstElementChild.cloneNode(true);
            item.querySelector("[data-latest-employee]").textContent = record.employee_name || "Karyawan tidak tersedia";
            item.querySelector("[data-latest-meta]").textContent = `${record.position || "Posisi tidak tersedia"} · ${formatDate(record.schedule_date)}`;
            item.querySelector("[data-latest-time]").textContent = `Check-in ${formatDateTime(record.clock_in)}`;
            setStatus(item.querySelector("[data-latest-status]"), record);
            item.querySelector("[data-latest-detail]").href = preserveReportPeriod(root.dataset.detailUrlTemplate.replace("__ATTENDANCE__", record.id), state.metrics);
            list.append(item);
        });
    }

    function renderMetricError(message) {
        for (const key of ["total_attendance", "late", "absent"]) root.querySelector(`[data-attendance-value="${key}"]`).textContent = "—";
        root.querySelector("[data-period-label]").textContent = message || "Metrik presensi tidak dapat dimuat.";
        root.querySelector("[data-latest-list]").replaceChildren(messageItem("Riwayat terbaru tidak dapat dimuat."));
    }

    function setFilterState(group, value) {
        root.querySelectorAll(`[data-filter-group="${group}"]`).forEach((button) => {
            const selected = button.dataset.filterValue === value;
            button.setAttribute("aria-pressed", String(selected));
            button.classList.toggle("bg-ckb-primary", selected);
            button.classList.toggle("text-ckb-on-primary", selected);
            button.classList.toggle("shadow-surface", selected);
            button.classList.toggle("text-ckb-on-secondary-container", !selected);
        });
    }

    function showDateError(message) {
        periodError.textContent = message;
        periodError.hidden = false;
    }

    function syncNavigation() {
        const link = root.querySelector("[data-history-link]");
        const query = buildPeriodQuery(state.metrics);
        if (link) link.href = query ? `${root.dataset.historyUrl}?${query}` : root.dataset.historyUrl;
    }
}

function setStatus(element, record) {
    element.textContent = record.status_label || (record.status === "late" ? "Terlambat" : "Tepat waktu");
    element.className = `inline-flex min-h-7 shrink-0 items-center rounded-md px-2 text-[10px] font-semibold ${record.status === "late" ? "bg-ckb-error-container text-ckb-on-error-container" : "bg-ckb-success-container text-ckb-on-success-container"}`;
}
function messageItem(message) { const item = document.createElement("li"); item.className = "py-6 text-center text-xs text-ckb-on-surface-variant"; item.textContent = message; return item; }
function formatNumber(value) { return new Intl.NumberFormat("id-ID").format(Number(value) || 0); }
function formatDate(value) { return value ? new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeZone: "Asia/Jakarta" }).format(new Date(`${value}T00:00:00+07:00`)) : "Tanggal tidak tersedia"; }
function formatDateTime(value) { return value ? new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Jakarta" }).format(new Date(value)) : "waktu tidak tersedia"; }
function formatPeriod(from, to) { return from && to ? `${formatDate(from)} – ${formatDate(to)}` : "Periode terpilih"; }
