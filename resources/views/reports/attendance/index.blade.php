<x-layout title="Laporan Presensi">
    <div
        class="mx-auto w-full max-w-[1440px] space-y-4"
        data-attendance-overview
        data-period="{{ request('period', 'month') }}"
        data-from="{{ request('from', '') }}"
        data-to="{{ request('to', '') }}"
        data-chart-period="{{ request('chart_period', 'month') }}"
        data-chart-from="{{ request('chart_from', '') }}"
        data-chart-to="{{ request('chart_to', '') }}"
        data-history-url="{{ route('reports.attendance.history') }}"
        data-detail-url-template="{{ route('reports.attendance.show', ['attendance' => '__ATTENDANCE__']) }}"
    >
        <header class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-ckb-on-surface-variant">Kehadiran karyawan</p>
                <h1 class="text-xl font-bold leading-tight text-ckb-primary sm:text-2xl">Laporan Presensi</h1>
                <p data-period-label class="mt-1 text-xs text-ckb-on-surface-variant">Memuat periode laporan...</p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
                <button type="button" data-attendance-export class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 self-start rounded-lg bg-ckb-primary px-4 text-xs font-semibold text-ckb-on-primary transition hover:bg-ckb-accent active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent disabled:cursor-not-allowed disabled:opacity-60 motion-reduce:transition-none sm:self-auto">
                    <span data-export-idle><i class="fas fa-file-pdf" aria-hidden="true"></i></span>
                    <span data-export-loading hidden><i class="fas fa-spinner fa-spin" aria-hidden="true"></i></span>
                    <span data-export-label>Unduh PDF</span>
                </button>
            </div>
        </header>

        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Ringkasan presensi" data-attendance-metrics>
            <div class="col-span-full flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-semibold text-ckb-on-surface-variant">Periode metrik · <span data-metrics-period-label>Bulan ini</span></p>
                <x-report.segmented-filter group="attendance-metrics-period" label="Periode tiga metrik presensi" :options="['today' => 'Hari Ini', 'week' => '7 Hari', 'month' => 'Bulan Ini', 'year' => 'Tahun Ini', 'custom' => 'Pilih Tanggal']" selected="month" />
                <div data-metrics-custom class="flex w-full flex-wrap items-end justify-end gap-2" hidden>
                    <label class="flex flex-col gap-1 text-[10px] font-bold uppercase tracking-[0.1em] text-ckb-on-surface-variant">Dari tanggal<input data-period-from type="date" class="min-h-10 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-xs text-ckb-primary"></label>
                    <label class="flex flex-col gap-1 text-[10px] font-bold uppercase tracking-[0.1em] text-ckb-on-surface-variant">Sampai tanggal<input data-period-to type="date" class="min-h-10 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-xs text-ckb-primary"></label>
                    <button type="button" data-apply-period class="min-h-10 cursor-pointer rounded-lg bg-ckb-primary px-3 text-xs font-semibold text-ckb-on-primary">Terapkan</button>
                </div>
                <p data-period-error class="w-full text-right text-xs text-ckb-error" role="alert" hidden></p>
            </div>
            <x-report.attendance.metric-card label="Total Kehadiran" note="Tepat waktu dan terlambat pada periode ini" icon="fa-user-check" data-key="total_attendance" />
            <x-report.attendance.metric-card label="Terlambat" note="Check-in lebih dari 15 menit setelah mulai shift" icon="fa-user-clock" data-key="late" />
            <x-report.attendance.metric-card label="Tidak Hadir" note="Shift berakhir tanpa check-in dan tidak terkena penutupan" icon="fa-user-times" data-key="absent" />
        </section>

        <section class="grid grid-cols-1 gap-3 xl:grid-cols-3" aria-label="Analisis presensi">
            <x-report.attendance.chart />
            <x-report.attendance.latest-table />
        </section>
    </div>

    <template id="attendance-latest-row-template">
        <li class="py-3 first:pt-2 last:pb-0">
            <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="min-w-0">
                    <p data-latest-employee class="truncate text-xs font-semibold text-ckb-primary"></p>
                    <p data-latest-meta class="mt-1 text-[11px] text-ckb-on-surface-variant"></p>
                    <p data-latest-time class="mt-1 text-[11px] text-ckb-on-surface-variant"></p>
                </div>
                <span data-latest-status class="inline-flex min-h-7 shrink-0 items-center rounded-md px-2 text-[10px] font-semibold"></span>
            </div>
            <a data-latest-detail href="#" class="mt-2 inline-flex min-h-11 cursor-pointer items-center gap-1 text-xs font-semibold text-ckb-accent hover:text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent motion-reduce:transition-none">
                Lihat detail <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
            </a>
        </li>
    </template>

    <x-slot:script>
        @vite ("resources/js/reports/attendance/index.js")
    </x-slot:script>
</x-layout>
