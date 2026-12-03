<div id="account-wizard-modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="account-wizard-title" class="fixed inset-0 z-50 hidden items-center justify-center bg-ckb-inverse-surface/55 p-3 sm:p-5">
    <div class="max-h-[calc(100dvh-1.5rem)] w-full max-w-2xl overflow-y-auto rounded-2xl border border-ckb-outline-variant/50 bg-ckb-surface shadow-floating sm:max-h-[calc(100dvh-2.5rem)]">
        <header class="flex items-start justify-between gap-3 border-b border-ckb-outline-variant/50 bg-ckb-primary px-4 py-4 text-ckb-on-primary sm:px-6">
            <div class="min-w-0">
                <p id="wizard-mode-label" class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ckb-on-primary/75">Akun dan identitas</p>
                <h2 id="account-wizard-title" class="mt-1 text-lg font-bold">Tambah Akun</h2>
                <p id="wizard-step-label" class="mt-1 text-xs text-ckb-on-primary/80" aria-live="polite">Langkah 1 dari 3</p>
            </div>
            <button type="button" data-wizard-close aria-label="Tutup wizard akun" class="inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg text-ckb-on-primary/80 transition hover:bg-ckb-on-primary/10 hover:text-ckb-on-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-on-primary">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </header>

        <ol id="wizard-stepper" class="grid grid-cols-3 gap-2 border-b border-ckb-outline-variant/50 px-4 py-3 sm:px-6" aria-label="Progres pembuatan akun">
            <li data-step-indicator="1" class="flex items-center gap-2 text-[10px] font-semibold text-ckb-primary"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ckb-primary text-ckb-on-primary">1</span><span class="hidden sm:inline">Akun</span></li>
            <li data-step-indicator="2" class="flex items-center gap-2 text-[10px] font-semibold text-ckb-on-surface-variant"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ckb-surface-container text-ckb-on-surface-variant">2</span><span class="hidden sm:inline">Karyawan</span></li>
            <li data-step-indicator="3" class="flex items-center gap-2 text-[10px] font-semibold text-ckb-on-surface-variant"><span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ckb-surface-container text-ckb-on-surface-variant">3</span><span class="hidden sm:inline">Tinjau</span></li>
        </ol>

        <form id="account-wizard-form" novalidate class="p-4 sm:p-6">
            <div id="wizard-step-1" data-wizard-step="1" class="space-y-4">
                <div>
                    <h3 class="text-sm font-bold text-ckb-primary">Informasi akun</h3>
                    <p class="mt-1 text-xs text-ckb-on-surface-variant">Role menentukan akses aplikasi. Jabatan karyawan diisi pada langkah berikutnya.</p>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="account-username" class="mb-1 block text-xs font-semibold text-ckb-primary">Username <span aria-hidden="true">*</span></label>
                        <input id="account-username" name="username" type="text" maxlength="20" autocomplete="username" required class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="error-username" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="account-email" class="mb-1 block text-xs font-semibold text-ckb-primary">Email <span aria-hidden="true">*</span></label>
                        <input id="account-email" name="email" type="email" maxlength="50" autocomplete="email" required class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="error-email" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="account-password" class="mb-1 block text-xs font-semibold text-ckb-primary">Password <span aria-hidden="true">*</span></label>
                        <input id="account-password" name="password" type="password" autocomplete="new-password" required aria-describedby="password-hint error-password" class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="password-hint" class="mt-1 text-[10px] text-ckb-on-surface-variant">Password wajib diisi dan tidak ditampilkan pada ringkasan.</p>
                        <p id="error-password" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="account-role" class="mb-1 block text-xs font-semibold text-ckb-primary">Role akun <span aria-hidden="true">*</span></label>
                        <select id="account-role" name="role" required class="min-h-11 w-full cursor-pointer rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent">
                            <option value="">Pilih role</option>
                            <option value="owner">Owner</option>
                            <option value="admin">Admin</option>
                            <option value="cashier">Cashier</option>
                            <option value="employee">Employee</option>
                        </select>
                        <p id="error-role" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                </div>
            </div>

            <div id="wizard-step-2" data-wizard-step="2" class="hidden space-y-4" hidden>
                <div>
                    <h3 class="text-sm font-bold text-ckb-primary">Informasi karyawan</h3>
                    <p id="employee-step-description" class="mt-1 text-xs text-ckb-on-surface-variant">Setiap akun memiliki identitas karyawan yang terhubung.</p>
                </div>
                <div id="reactivation-identity-note" class="hidden rounded-lg border border-ckb-accent/25 bg-ckb-accent-container px-3 py-2 text-xs leading-relaxed text-ckb-on-accent-container" hidden></div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="employee-code" class="mb-1 block text-xs font-semibold text-ckb-primary">Employee code <span aria-hidden="true">*</span></label>
                        <input id="employee-code" name="employee_code" type="text" maxlength="20" required class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="error-employee_code" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="employee-full-name" class="mb-1 block text-xs font-semibold text-ckb-primary">Nama lengkap <span aria-hidden="true">*</span></label>
                        <input id="employee-full-name" name="full_name" type="text" maxlength="100" autocomplete="name" required class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="error-full_name" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="employee-position" class="mb-1 block text-xs font-semibold text-ckb-primary">Posisi <span aria-hidden="true">*</span></label>
                        <input id="employee-position" name="position" type="text" maxlength="50" required placeholder="Contoh: Barista Senior" class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p class="mt-1 text-[10px] text-ckb-on-surface-variant">Jabatan bebas dan terpisah dari role akun.</p>
                        <p id="error-position" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="employee-phone" class="mb-1 block text-xs font-semibold text-ckb-primary">Nomor telepon</label>
                        <input id="employee-phone" name="phone_number" type="tel" maxlength="30" autocomplete="tel" class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="error-phone_number" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                    <div>
                        <label for="employee-pin" class="mb-1 block text-xs font-semibold text-ckb-primary">PIN operator <span class="font-normal text-ckb-on-surface-variant">(opsional)</span></label>
                        <input id="employee-pin" name="pin_code" type="password" maxlength="10" inputmode="numeric" autocomplete="new-password" aria-describedby="pin-hint error-pin_code" class="min-h-11 w-full rounded-lg border border-ckb-outline-variant bg-ckb-surface px-3 py-2 text-sm text-ckb-on-surface outline-none focus:border-ckb-accent focus:ring-1 focus:ring-ckb-accent" />
                        <p id="pin-hint" class="mt-1 text-[10px] text-ckb-on-surface-variant">PIN disamarkan dan tidak ditampilkan pada ringkasan.</p>
                        <p id="error-pin_code" class="mt-1 hidden text-xs text-ckb-error" aria-live="polite"></p>
                    </div>
                </div>
                <p id="new-employee-active-note" class="rounded-lg border border-ckb-success/25 bg-ckb-success-container px-3 py-2 text-xs text-ckb-on-success-container"><i class="fas fa-circle-check mr-1" aria-hidden="true"></i>Status karyawan baru: aktif.</p>
            </div>

            <div id="wizard-step-3" data-wizard-step="3" class="hidden space-y-4" hidden>
                <div>
                    <h3 class="text-sm font-bold text-ckb-primary">Tinjau sebelum membuat akun</h3>
                    <p class="mt-1 text-xs text-ckb-on-surface-variant">Pastikan informasi akun dan identitas karyawan sudah benar.</p>
                </div>
                <div id="account-review" class="space-y-3"></div>
                <p class="rounded-lg border border-ckb-warning/30 bg-ckb-warning-container px-3 py-2 text-xs leading-relaxed text-ckb-on-warning-container">Password dan PIN tidak ditampilkan di sini. Nilai keduanya dikirim ke server dan tidak dikembalikan pada data detail.</p>
            </div>

            <div id="wizard-form-error" class="mt-4 hidden rounded-lg border border-ckb-error/30 bg-ckb-error-container px-3 py-2 text-xs text-ckb-on-error-container" role="alert"></div>

            <footer class="mt-5 flex flex-col-reverse gap-2 border-t border-ckb-outline-variant/50 pt-4 sm:flex-row sm:items-center sm:justify-between">
                <button type="button" id="wizard-cancel" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant bg-ckb-surface px-4 py-2 text-xs font-semibold text-ckb-on-surface transition hover:bg-ckb-surface-container-low disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm">Batal</button>
                <div class="flex flex-col-reverse gap-2 sm:flex-row">
                    <button type="button" id="wizard-back" class="hidden min-h-11 cursor-pointer items-center justify-center rounded-lg border border-ckb-outline-variant bg-ckb-surface px-4 py-2 text-xs font-semibold text-ckb-primary transition hover:bg-ckb-surface-container-low disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm" hidden>Kembali</button>
                    <button type="button" id="wizard-next" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg bg-ckb-primary px-4 py-2 text-xs font-semibold text-ckb-on-primary transition hover:bg-ckb-accent hover:text-ckb-on-accent disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm">Lanjutkan <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                    <button type="submit" id="wizard-submit" class="hidden min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg bg-ckb-primary px-4 py-2 text-xs font-semibold text-ckb-on-primary transition hover:bg-ckb-accent hover:text-ckb-on-accent disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm" hidden><i class="fas fa-check" aria-hidden="true"></i> Buat Akun</button>
                </div>
            </footer>
        </form>
    </div>
</div>
