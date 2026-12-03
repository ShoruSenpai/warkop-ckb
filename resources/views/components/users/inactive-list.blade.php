<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <h2 class="text-sm font-bold text-ckb-primary">Identitas karyawan nonaktif</h2>
        <p class="mt-1 max-w-xl text-xs leading-relaxed text-ckb-on-surface-variant">Data karyawan tetap disimpan. Akun login yang sudah dilepas tidak muncul di daftar akun pengguna.</p>
    </div>
    <label class="relative w-full sm:max-w-sm">
        <span class="sr-only">Cari karyawan nonaktif</span>
        <i class="fas fa-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-ckb-outline" aria-hidden="true"></i>
        <input type="search" id="inactive-search" placeholder="Cari nama, kode, atau posisi..." autocomplete="off" class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 pl-9 text-xs text-ckb-on-surface outline-none transition focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent sm:text-sm motion-reduce:transition-none" />
    </label>
</div>

<div id="inactive-list-status" class="hidden rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-8 text-center" role="status" aria-live="polite"></div>
<div id="inactive-employee-list" class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3"></div>
