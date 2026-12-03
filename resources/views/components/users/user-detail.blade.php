<div id="user-detail-modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="user-detail-title" class="fixed inset-0 z-50 hidden items-center justify-center bg-ckb-inverse-surface/55 p-3 sm:p-5">
    <div class="max-h-[calc(100dvh-1.5rem)] w-full max-w-3xl overflow-y-auto rounded-2xl border border-ckb-outline-variant/50 bg-ckb-surface shadow-floating sm:max-h-[calc(100dvh-2.5rem)]">
        <header class="sticky top-0 z-10 flex items-start justify-between gap-3 border-b border-ckb-outline-variant/50 bg-ckb-surface px-4 py-4 sm:px-6">
            <div class="min-w-0">
                <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ckb-on-surface-variant">Profil dan akses</p>
                <h2 id="user-detail-title" class="mt-1 text-lg font-bold text-ckb-primary">Detail akun</h2>
            </div>
            <button type="button" data-user-detail-close aria-label="Tutup detail akun" class="inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg text-ckb-on-surface-variant transition hover:bg-ckb-surface-container-low hover:text-ckb-primary focus-visible:outline-2 focus-visible:outline-ckb-accent">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </header>
        <div id="user-detail-content" class="space-y-4 p-4 sm:space-y-5 sm:p-6"></div>
        <footer id="user-detail-actions" class="flex flex-col-reverse gap-2 border-t border-ckb-outline-variant/50 px-4 py-4 sm:flex-row sm:justify-end sm:px-6"></footer>
    </div>
</div>
