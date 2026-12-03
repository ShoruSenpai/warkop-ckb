<section
    class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-4 shadow-surface sm:p-5 xl:col-span-2"
    aria-labelledby="attendance-chart-title"
    data-attendance-chart-card
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-ckb-on-surface-variant">Tren presensi</p>
            <h2 id="attendance-chart-title" class="mt-1 text-sm font-bold text-ckb-primary">Perbandingan kehadiran</h2>
        </div>
        <div class="flex flex-col items-end gap-2">
            <x-report.segmented-filter group="attendance-chart-period" label="Periode grafik presensi" :options="['today' => 'Hari Ini', 'week' => '7 Hari', 'month' => 'Bulan Ini', 'year' => 'Tahun Ini', 'custom' => 'Pilih Tanggal']" selected="month" />
            <p data-chart-period class="text-xs text-ckb-on-surface-variant">Bulan ini</p>
            <div data-chart-custom class="flex flex-wrap items-end justify-end gap-2" hidden>
                <label class="flex flex-col gap-1 text-[10px] font-bold uppercase tracking-[0.1em] text-ckb-on-surface-variant">Dari tanggal<input data-chart-from type="date" class="min-h-10 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-xs text-ckb-primary"></label>
                <label class="flex flex-col gap-1 text-[10px] font-bold uppercase tracking-[0.1em] text-ckb-on-surface-variant">Sampai tanggal<input data-chart-to type="date" class="min-h-10 cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 text-xs text-ckb-primary"></label>
                <button type="button" data-apply-chart-period class="min-h-10 cursor-pointer rounded-lg bg-ckb-primary px-3 text-xs font-semibold text-ckb-on-primary">Terapkan</button>
            </div>
            <p data-chart-period-error class="text-right text-xs text-ckb-error" role="alert" hidden></p>
        </div>
    </div>

    <div class="mt-4" data-attendance-chart aria-busy="true">
        <div class="h-56 sm:h-64">
            <canvas data-attendance-chart-canvas role="img" aria-label="Perbandingan jumlah tepat waktu, terlambat, dan tidak hadir"></canvas>
        </div>
        <p data-chart-state class="mt-2 min-h-5 text-center text-xs text-ckb-on-surface-variant" role="status" aria-live="polite">Memuat perbandingan kehadiran...</p>
    </div>
</section>
