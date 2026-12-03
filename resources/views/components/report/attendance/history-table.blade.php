<section class="overflow-hidden rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface shadow-surface" aria-label="Riwayat presensi karyawan">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[980px] border-collapse text-left">
            <thead class="border-b border-ckb-outline-variant/50 bg-ckb-surface-container-low">
                <tr class="text-[10px] font-medium uppercase tracking-wider text-ckb-on-surface-variant">
                    <th scope="col" class="px-3 py-3">Karyawan</th>
                    <th scope="col" class="px-3 py-3">Posisi</th>
                    <th scope="col" class="px-3 py-3">Tanggal jadwal</th>
                    <th scope="col" class="px-3 py-3">Mulai</th>
                    <th scope="col" class="px-3 py-3">Selesai</th>
                    <th scope="col" class="px-3 py-3">Check-in</th>
                    <th scope="col" class="px-3 py-3">Status</th>
                    <th scope="col" class="px-3 py-3">Durasi terlambat</th>
                    <th scope="col" class="px-3 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody data-history-list aria-live="polite" aria-busy="true">
                <tr><td colspan="9" class="px-3 py-8 text-center text-xs text-ckb-on-surface-variant">Memuat riwayat presensi...</td></tr>
            </tbody>
        </table>
    </div>
    <div data-history-pagination class="flex flex-col gap-3 border-t border-ckb-outline-variant/50 px-3 py-3 sm:flex-row sm:items-center sm:justify-between" hidden>
        <p data-pagination-status class="text-xs text-ckb-on-surface-variant" role="status"></p>
        <div class="flex gap-2">
            <button type="button" data-previous-page class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant px-3 text-xs font-semibold text-ckb-primary transition hover:bg-ckb-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none" disabled>Sebelumnya</button>
            <button type="button" data-next-page class="min-h-11 cursor-pointer rounded-lg border border-ckb-outline-variant px-3 text-xs font-semibold text-ckb-primary transition hover:bg-ckb-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none" disabled>Berikutnya</button>
        </div>
    </div>
</section>
