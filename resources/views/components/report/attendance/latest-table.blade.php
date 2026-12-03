<section
    class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-4 shadow-surface sm:p-5 xl:col-span-1"
    aria-labelledby="attendance-latest-title"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-ckb-on-surface-variant">Aktivitas terbaru</p>
            <h2 id="attendance-latest-title" class="mt-1 text-sm font-bold text-ckb-primary">Presensi terakhir</h2>
            <p data-latest-count class="mt-1 text-xs text-ckb-on-surface-variant" role="status">Memuat data...</p>
        </div>
        <a
            data-history-link
            href="{{ route('reports.attendance.history', ['period' => request('period', 'month'), 'from' => request('from'), 'to' => request('to')]) }}"
            class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg bg-ckb-secondary-container px-3 text-xs font-semibold text-ckb-on-secondary-container transition hover:bg-ckb-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent motion-reduce:transition-none"
        >
            Lihat semua riwayat
        </a>
    </div>

    <ol data-latest-list class="mt-3 divide-y divide-ckb-outline-variant/40" aria-live="polite" aria-busy="true">
        <li class="py-6 text-center text-xs text-ckb-on-surface-variant">Memuat riwayat presensi...</li>
    </ol>
</section>
