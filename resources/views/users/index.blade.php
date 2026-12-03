<x-layout title="User & Karyawan">
    <div class="mx-auto w-full max-w-[1440px] space-y-4" data-user-management>
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="mb-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-ckb-on-surface-variant">Administrasi akses</p>
                <h1 class="text-xl font-bold leading-tight text-ckb-primary sm:text-2xl">User & Karyawan</h1>
                <p class="mt-1 max-w-2xl text-xs leading-relaxed text-ckb-on-surface-variant">Kelola akun aplikasi dan identitas karyawan dalam satu tempat.</p>
            </div>

            <button
                type="button"
                id="btn-add-user"
                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg bg-ckb-primary px-4 py-2 text-xs font-semibold text-ckb-on-primary transition hover:bg-ckb-accent hover:text-ckb-on-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent sm:w-auto sm:text-sm motion-reduce:transition-none"
            >
                <i class="fas fa-plus" aria-hidden="true"></i>
                Tambah Akun
            </button>
        </header>

        <x-users.summary />

        <section class="overflow-hidden rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface-container-lowest shadow-surface">
            <div class="border-b border-ckb-outline-variant/50 px-3 pt-3 sm:px-5 sm:pt-4">
                <div class="flex gap-1 overflow-x-auto" role="tablist" aria-label="Jenis data pengguna">
                    <button type="button" id="tab-user-accounts" role="tab" aria-selected="true" aria-controls="panel-user-accounts" class="min-h-11 shrink-0 cursor-pointer border-b-2 border-ckb-primary px-3 text-xs font-semibold text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent sm:px-4 sm:text-sm">
                        Akun Pengguna <span id="tab-account-count" class="ml-1 text-[10px] font-medium text-ckb-on-surface-variant"></span>
                    </button>
                    <button type="button" id="tab-inactive-employees" role="tab" aria-selected="false" aria-controls="panel-inactive-employees" class="min-h-11 shrink-0 cursor-pointer border-b-2 border-transparent px-3 text-xs font-semibold text-ckb-on-surface-variant hover:text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent sm:px-4 sm:text-sm">
                        Karyawan Nonaktif <span id="tab-inactive-count" class="ml-1 text-[10px] font-medium"></span>
                    </button>
                </div>
            </div>

            <div id="panel-user-accounts" role="tabpanel" aria-labelledby="tab-user-accounts" class="space-y-4 p-3 sm:p-5">
                <x-users.account-list />
            </div>

            <div id="panel-inactive-employees" role="tabpanel" aria-labelledby="tab-inactive-employees" class="hidden space-y-4 p-3 sm:p-5" hidden>
                <x-users.inactive-list />
            </div>
        </section>
    </div>

    <x-users.user-detail />
    <x-users.account-wizard />

    <x-slot:script>
        @vite ("resources/js/users/index.js")
    </x-slot:script>
</x-layout>
