<x-layout title="Riwayat Presensi">
    <div
        class="mx-auto w-full max-w-[1440px] space-y-4"
        data-attendance-history
        data-period="{{ request('period', 'month') }}"
        data-from="{{ request('from', '') }}"
        data-to="{{ request('to', '') }}"
        data-detail-url-template="{{ route('reports.attendance.show', ['attendance' => '__ATTENDANCE__']) }}"
        data-dashboard-url="{{ route('reports.attendance.index') }}"
    >
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <a data-dashboard-link href="{{ route('reports.attendance.index', ['period' => request('period', 'month'), 'from' => request('from'), 'to' => request('to')]) }}" class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-xs font-semibold text-ckb-primary transition hover:text-ckb-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent motion-reduce:transition-none">
                    <i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali ke laporan presensi
                </a>
                <p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-ckb-on-surface-variant">Presensi karyawan</p>
                <h1 class="text-xl font-bold leading-tight text-ckb-primary sm:text-2xl">Riwayat Presensi</h1>
                <p data-history-summary class="mt-1 text-xs text-ckb-on-surface-variant" role="status">Memuat riwayat presensi...</p>
            </div>
        </header>

        <section class="rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-4 shadow-surface" aria-label="Filter riwayat presensi">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <label class="flex flex-col gap-1 text-xs font-semibold text-ckb-on-surface-variant">
                    Periode
                    <select data-filter-period class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-sm text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent">
                        <option value="today">Hari ini</option>
                        <option value="week">Minggu ini</option>
                        <option value="month">Bulan ini</option>
                        <option value="year">Tahun ini</option>
                        <option value="custom">Rentang khusus</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-xs font-semibold text-ckb-on-surface-variant">
                    Cari karyawan
                    <input data-filter-search type="search" maxlength="100" autocomplete="off" class="min-h-11 rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-sm text-ckb-primary placeholder:text-ckb-on-surface-variant focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent" placeholder="Nama atau kode karyawan">
                </label>
                <label class="flex flex-col gap-1 text-xs font-semibold text-ckb-on-surface-variant">
                    Posisi
                    <select data-filter-position class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-sm text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent">
                        <option value="">Semua posisi</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-xs font-semibold text-ckb-on-surface-variant">
                    Status presensi
                    <select data-filter-status class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-sm text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent">
                        <option value="">Semua status</option>
                        <option value="on_time">Tepat waktu</option>
                        <option value="late">Terlambat</option>
                    </select>
                </label>
            </div>
            <div data-filter-custom-range class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2" hidden>
                <label class="flex flex-col gap-1 text-xs font-semibold text-ckb-on-surface-variant">
                    Dari tanggal
                    <input data-filter-from type="date" class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-sm text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent">
                </label>
                <label class="flex flex-col gap-1 text-xs font-semibold text-ckb-on-surface-variant">
                    Sampai tanggal
                    <input data-filter-to type="date" class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-sm text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent">
                </label>
            </div>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                <button type="button" data-apply-filters class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg bg-ckb-primary px-4 text-xs font-semibold text-ckb-on-primary transition hover:bg-ckb-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent disabled:cursor-not-allowed disabled:opacity-60 motion-reduce:transition-none">
                    Terapkan filter
                </button>
                <p data-filter-error class="text-xs text-ckb-error" role="alert" hidden></p>
            </div>
        </section>

        <x-report.attendance.history-table />
    </div>

    <template id="attendance-history-row-template">
        <tr class="border-b border-ckb-outline-variant/30 text-xs last:border-0 hover:bg-ckb-surface-container-low sm:text-sm">
            <td data-field="employee_name" class="px-3 py-3 font-semibold text-ckb-primary"></td>
            <td data-field="position" class="px-3 py-3 text-ckb-on-surface"></td>
            <td data-field="schedule_date" class="whitespace-nowrap px-3 py-3 text-ckb-on-surface-variant"></td>
            <td data-field="scheduled_start_time" class="whitespace-nowrap px-3 py-3 text-ckb-on-surface-variant"></td>
            <td data-field="scheduled_end_time" class="whitespace-nowrap px-3 py-3 text-ckb-on-surface-variant"></td>
            <td data-field="clock_in" class="whitespace-nowrap px-3 py-3 text-ckb-on-surface-variant"></td>
            <td class="whitespace-nowrap px-3 py-3"><span data-field="status" class="inline-flex min-h-7 items-center rounded-md px-2 text-[10px] font-semibold"></span></td>
            <td data-field="late_duration" class="whitespace-nowrap px-3 py-3 text-ckb-on-surface-variant"></td>
            <td class="whitespace-nowrap px-3 py-2 text-right"><a data-detail-link href="#" class="inline-flex min-h-11 cursor-pointer items-center rounded-lg bg-ckb-secondary-container px-3 text-xs font-semibold text-ckb-on-secondary-container transition hover:bg-ckb-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent motion-reduce:transition-none">Detail</a></td>
        </tr>
    </template>

    <x-slot:script>
        @vite ("resources/js/reports/attendance/history.js")
    </x-slot:script>
</x-layout>
