<div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_12rem]">
    <label class="relative min-w-0">
        <span class="sr-only">Cari username atau email</span>
        <i class="fas fa-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-ckb-outline" aria-hidden="true"></i>
        <input type="search" id="user-search" placeholder="Cari username atau email..." autocomplete="off" class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 pl-9 text-xs text-ckb-on-surface outline-none transition focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent sm:text-sm motion-reduce:transition-none" />
    </label>
    <label>
        <span class="sr-only">Filter berdasarkan role akun</span>
        <select id="user-role-filter" class="min-h-11 w-full cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-xs text-ckb-on-surface outline-none transition focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent sm:text-sm motion-reduce:transition-none">
            <option value="">Semua role</option>
            <option value="owner">Owner</option>
            <option value="admin">Admin</option>
            <option value="cashier">Cashier</option>
            <option value="employee">Employee</option>
        </select>
    </label>
</div>

<div id="user-list-status" class="hidden rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface p-8 text-center" role="status" aria-live="polite"></div>

<div id="user-account-table-wrap" class="hidden overflow-x-auto rounded-xl border border-ckb-outline-variant/50">
    <table class="w-full min-w-[680px] border-collapse text-left">
        <thead class="bg-ckb-surface-container-low text-[10px] font-semibold uppercase tracking-[0.08em] text-ckb-on-surface-variant">
            <tr>
                <th scope="col" class="px-4 py-3">Username</th>
                <th scope="col" class="px-4 py-3">Email</th>
                <th scope="col" class="px-4 py-3">Role</th>
                <th scope="col" class="px-4 py-3">Dibuat</th>
                <th scope="col" class="px-4 py-3"><span class="sr-only">Aksi</span></th>
            </tr>
        </thead>
        <tbody id="user-account-table-body" class="divide-y divide-ckb-outline-variant/40"></tbody>
    </table>
</div>

<div id="user-account-cards" class="grid grid-cols-1 gap-2 sm:grid-cols-2 sm:gap-3 lg:hidden"></div>
