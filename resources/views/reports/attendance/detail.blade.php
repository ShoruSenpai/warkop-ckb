<x-layout title="Detail Presensi">
    <div
        class="mx-auto w-full max-w-[1440px] space-y-4"
        data-attendance-detail
        data-attendance-id="{{ $attendanceId }}"
        data-period="{{ request('period', 'month') }}"
        data-from="{{ request('from', '') }}"
        data-to="{{ request('to', '') }}"
        data-history-url="{{ route('reports.attendance.history') }}"
    >
        <header>
            <a data-history-link href="{{ route('reports.attendance.history', ['period' => request('period', 'month'), 'from' => request('from'), 'to' => request('to')]) }}" class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-xs font-semibold text-ckb-primary transition hover:text-ckb-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent motion-reduce:transition-none">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali ke riwayat presensi
            </a>
            <p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-ckb-on-surface-variant">Rincian presensi</p>
            <h1 class="text-xl font-bold leading-tight text-ckb-primary sm:text-2xl">Detail Presensi</h1>
            <p data-detail-state class="mt-1 text-xs text-ckb-on-surface-variant" role="status" aria-live="polite">Memuat detail presensi...</p>
        </header>

        <div data-detail-content class="grid grid-cols-1 gap-3 xl:grid-cols-3" hidden>
            <section class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-4 shadow-surface sm:p-5 xl:col-span-2" aria-labelledby="attendance-detail-information-title">
                <div class="border-b border-ckb-outline-variant/50 pb-3">
                    <p data-detail-position class="text-[10px] font-bold uppercase tracking-[0.12em] text-ckb-on-surface-variant"></p>
                    <h2 id="attendance-detail-information-title" data-detail-name class="mt-1 text-lg font-bold text-ckb-primary"></h2>
                    <p data-detail-code class="mt-1 text-xs text-ckb-on-surface-variant"></p>
                </div>
                <dl class="mt-4 grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
                    <div><dt class="text-xs text-ckb-on-surface-variant">Tanggal jadwal kerja</dt><dd data-detail-field="schedule_date" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Nama shift</dt><dd data-detail-field="shift_name" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Jadwal mulai</dt><dd data-detail-field="scheduled_start_time" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Jadwal selesai</dt><dd data-detail-field="scheduled_end_time" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Waktu check-in</dt><dd data-detail-field="clock_in" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Status presensi</dt><dd data-detail-status class="mt-1 inline-flex min-h-7 items-center rounded-md px-2 text-xs font-semibold"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Durasi terlambat</dt><dd data-detail-field="late_duration_minutes" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div><dt class="text-xs text-ckb-on-surface-variant">Verifikasi admin</dt><dd data-detail-field="is_verified_by_admin" class="mt-1 text-sm font-semibold text-ckb-primary"></dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-ckb-on-surface-variant">Koordinat GPS</dt><dd data-detail-gps class="mt-1 break-words text-sm font-semibold text-ckb-primary"></dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-ckb-on-surface-variant">Validasi lokasi</dt><dd data-detail-location-validation class="mt-1 text-sm text-ckb-on-surface-variant"></dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-ckb-on-surface-variant">Catatan</dt><dd data-detail-field="notes" class="mt-1 whitespace-pre-wrap text-sm text-ckb-primary"></dd></div>
                </dl>
            </section>

            <section class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-4 shadow-surface sm:p-5" aria-labelledby="attendance-selfie-title">
                <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-ckb-on-surface-variant">Bukti presensi</p>
                <h2 id="attendance-selfie-title" class="mt-1 text-sm font-bold text-ckb-primary">Foto check-in</h2>
                <div data-selfie-container class="mt-3 flex min-h-48 items-center justify-center overflow-hidden rounded-lg bg-ckb-surface-container-low">
                    <p data-selfie-empty class="px-4 py-8 text-center text-xs text-ckb-on-surface-variant">Bukti foto tidak tersedia.</p>
                    <img data-selfie-image class="hidden max-h-[28rem] w-full object-contain" alt="Foto selfie bukti presensi karyawan">
                </div>
            </section>
        </div>
    </div>

    <x-slot:script>
        @vite ("resources/js/reports/attendance/detail.js")
    </x-slot:script>
</x-layout>
