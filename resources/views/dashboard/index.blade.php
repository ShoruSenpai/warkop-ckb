<x-layout title="Dashboard">
    <div class="mx-auto w-full max-w-[1440px] space-y-4" data-dashboard>
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-ckb-on-surface-variant">Ringkasan Operasional</p>
                <h1 class="text-xl font-bold leading-tight text-ckb-primary sm:text-2xl">Dashboard</h1>
                <p class="mt-1 text-xs text-ckb-on-surface-variant">
                    {{
                        \Carbon\CarbonImmutable::now(
                            "Asia/Jakarta",
                        )
                            ->locale("id")
                            ->translatedFormat("l, d M Y")
                    }}
                </p>
            </div>

            <div class="self-start sm:self-auto">
                <x-report.segmented-filter
                    group="dashboard-kpi-period"
                    label="Periode KPI"
                    :options="[
                        'week' => '7 Hari Terakhir',
                        'month' => 'Bulan Ini',
                        'year' => 'Tahun Ini',
                    ]"
                    selected="month"
                />
            </div>
        </header>

        {{-- KPI Utama --}}
        <section
            aria-label="KPI utama"
            class="space-y-3"
            data-dashboard-section="kpis"
        >
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-report.sales.metric-card
                    label="Total penjualan"
                    value="Memuat..."
                    note="Transaksi selesai dan dibayar."
                    delta=""
                    icon="fa-file-invoice-dollar"
                    data-key="dashboard-sales-total"
                />

                <x-report.sales.metric-card
                    label="Total transaksi"
                    value="Memuat..."
                    note="Transaksi selesai dan dibayar."
                    delta=""
                    icon="fa-cash-register"
                    data-key="dashboard-sales-count"
                />

                <x-report.sales.metric-card
                    label="Rata-rata transaksi"
                    value="Memuat..."
                    note="Rata-rata nilai transaksi berhasil."
                    delta=""
                    icon="fa-chart-line"
                    data-key="dashboard-sales-average"
                />

                <x-report.sales.metric-card
                    label="Pembelian diterima"
                    value="Memuat..."
                    note="Nilai invoice berstatus diterima."
                    delta=""
                    icon="fa-truck-loading"
                    data-key="dashboard-purchases-received"
                />
            </div>
        </section>

        {{-- Grafik Tren Penjualan: Full Width --}}
        <section
            class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface-container-lowest p-4 shadow-surface"
            aria-labelledby="dashboard-sales-title"
            data-dashboard-section="sales-chart"
            aria-busy="true"
        >
            <div class="space-y-3">
                <div>
                    <h2
                        id="dashboard-sales-title"
                        class="text-sm font-bold text-ckb-primary"
                    >
                        Tren penjualan
                    </h2>

                    <p class="mt-1 text-xs text-ckb-on-surface-variant">Omzet dari transaksi selesai dan dibayar.</p>
                </div>

                <x-report.segmented-filter
                    group="dashboard-sales-period"
                    label="Periode grafik penjualan"
                    :options="[
                        'today' => 'Hari Ini',
                        'week' => 'Minggu Ini',
                        'month' => 'Bulan Ini',
                        'year' => 'Tahun Ini',
                        'custom' => 'Kustom',
                    ]"
                    selected="month"
                />

                <div
                    data-dashboard-custom="sales"
                    class="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                    hidden
                >
                    <label
                        class="flex min-w-0 flex-col gap-1 text-[10px] font-semibold text-ckb-on-surface-variant"
                    >
                        Dari tanggal

                        <input
                            type="date"
                            required
                            data-dashboard-date-start="sales"
                            class="min-h-11 min-w-0 rounded-lg border border-ckb-outline-variant bg-ckb-surface px-2 text-xs text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent"
                        />
                    </label>

                    <label
                        class="flex min-w-0 flex-col gap-1 text-[10px] font-semibold text-ckb-on-surface-variant"
                    >
                        Sampai tanggal

                        <input
                            type="date"
                            required
                            data-dashboard-date-end="sales"
                            class="min-h-11 min-w-0 rounded-lg border border-ckb-outline-variant bg-ckb-surface px-2 text-xs text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent"
                        />
                    </label>

                    <button
                        type="button"
                        data-dashboard-apply="sales"
                        class="min-h-10 cursor-pointer rounded-lg bg-ckb-primary px-4 text-xs font-semibold text-ckb-on-primary hover:bg-ckb-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent"
                    >
                        Terapkan
                    </button>
                </div>
            </div>

            <div
                class="relative mt-4 h-72 sm:h-80"
                data-dashboard-chart-wrap="sales"
            >
                <canvas
                    data-dashboard-chart="sales"
                    role="img"
                    aria-label="Grafik tren omzet penjualan"
                ></canvas>

                <p
                    data-dashboard-chart-empty="sales"
                    class="absolute inset-0 flex items-center justify-center rounded-lg bg-ckb-surface-container-low px-4 text-center text-xs text-ckb-on-surface-variant"
                >Memuat grafik penjualan...</p>
            </div>

            <div
                class="mt-3 flex flex-wrap items-center justify-center gap-2 text-xs text-ckb-on-surface-variant"
                data-dashboard-error="sales"
                role="status"
                hidden
            >
                <span>Grafik penjualan tidak dapat dimuat.</span>

                <button
                    type="button"
                    data-dashboard-retry="sales"
                    class="min-h-9 cursor-pointer rounded-lg border border-ckb-outline-variant px-3 font-semibold text-ckb-primary"
                >
                    Coba lagi
                </button>
            </div>
        </section>

        {{-- Produk Terlaris 3/4 + Bahan Baku 1/4 --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-4">
            {{-- Produk Terlaris: 3/4 --}}
            <section
                class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface-container-lowest p-4 shadow-surface xl:col-span-3"
                aria-labelledby="dashboard-products-title"
                data-dashboard-section="top-products"
                aria-busy="true"
            >
                <div class="space-y-3">
                    <div>
                        <h2
                            id="dashboard-products-title"
                            class="text-sm font-bold text-ckb-primary"
                        >
                            Produk terlaris
                        </h2>

                        <p class="mt-1 text-xs text-ckb-on-surface-variant">Diurutkan berdasarkan jumlah produk terjual.</p>
                    </div>

                    <x-report.segmented-filter
                        group="dashboard-products-period"
                        label="Periode grafik produk terlaris"
                        :options="[
                            'today' => 'Hari Ini',
                            'week' => 'Minggu Ini',
                            'month' => 'Bulan Ini',
                            'year' => 'Tahun Ini',
                            'custom' => 'Kustom',
                        ]"
                        selected="month"
                    />

                    <div
                        data-dashboard-custom="products"
                        class="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                        hidden
                    >
                        <label
                            class="flex min-w-0 flex-col gap-1 text-[10px] font-semibold text-ckb-on-surface-variant"
                        >
                            Dari tanggal

                            <input
                                type="date"
                                required
                                data-dashboard-date-start="products"
                                class="min-h-11 min-w-0 rounded-lg border border-ckb-outline-variant bg-ckb-surface px-2 text-xs text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent"
                            />
                        </label>

                        <label
                            class="flex min-w-0 flex-col gap-1 text-[10px] font-semibold text-ckb-on-surface-variant"
                        >
                            Sampai tanggal

                            <input
                                type="date"
                                required
                                data-dashboard-date-end="products"
                                class="min-h-11 min-w-0 rounded-lg border border-ckb-outline-variant bg-ckb-surface px-2 text-xs text-ckb-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent"
                            />
                        </label>

                        <button
                            type="button"
                            data-dashboard-apply="products"
                            class="min-h-10 cursor-pointer rounded-lg bg-ckb-primary px-4 text-xs font-semibold text-ckb-on-primary hover:bg-ckb-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ckb-accent"
                        >
                            Terapkan
                        </button>
                    </div>
                </div>

                <div
                    class="relative mt-4 h-72 sm:h-80"
                    data-dashboard-chart-wrap="products"
                >
                    <canvas
                        data-dashboard-chart="products"
                        role="img"
                        aria-label="Grafik batang jumlah produk terjual"
                    ></canvas>

                    <p
                        data-dashboard-chart-empty="products"
                        class="absolute inset-0 flex items-center justify-center rounded-lg bg-ckb-surface-container-low px-4 text-center text-xs text-ckb-on-surface-variant"
                    >Memuat produk terlaris...</p>
                </div>

                <div
                    class="mt-3 flex flex-wrap items-center justify-center gap-2 text-xs text-ckb-on-surface-variant"
                    data-dashboard-error="products"
                    role="status"
                    hidden
                >
                    <span>Produk terlaris tidak dapat dimuat.</span>

                    <button
                        type="button"
                        data-dashboard-retry="products"
                        class="min-h-9 cursor-pointer rounded-lg border border-ckb-outline-variant px-3 font-semibold text-ckb-primary"
                    >
                        Coba lagi
                    </button>
                </div>
            </section>

            {{-- Stok Bahan Baku: 1/4 --}}
            <section
                class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface-container-lowest p-4 shadow-surface xl:col-span-1"
                aria-labelledby="dashboard-materials-title"
                data-dashboard-section="materials"
                aria-busy="true"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2
                            id="dashboard-materials-title"
                            class="text-sm font-bold text-ckb-primary"
                        >
                            Stok bahan baku
                        </h2>

                        <p class="mt-1 text-xs text-ckb-on-surface-variant">Lima stok terendah.</p>
                    </div>

                    <button
                        type="button"
                        data-dashboard-retry="materials"
                        class="min-h-9 shrink-0 cursor-pointer rounded-lg border border-ckb-outline-variant px-2 text-xs font-semibold text-ckb-primary"
                        hidden
                    >
                        Coba lagi
                    </button>
                </div>

                <div
                    data-dashboard-list="materials"
                    class="mt-3 divide-y divide-ckb-outline-variant/50"
                    aria-live="polite"
                >
                    <p class="py-8 text-center text-xs text-ckb-on-surface-variant">Memuat stok bahan baku...</p>
                </div>
            </section>
        </div>

        {{-- Karyawan Bertugas: Full Width --}}
        <section
            class="min-w-0 rounded-xl border border-ckb-outline-variant/50 bg-ckb-surface-container-lowest p-4 shadow-surface"
            aria-labelledby="dashboard-employees-title"
            data-dashboard-section="employees"
            aria-busy="true"
        >
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2
                        id="dashboard-employees-title"
                        class="text-sm font-bold text-ckb-primary"
                    >
                        Karyawan bertugas hari ini
                    </h2>

                    <p
                        class="mt-1 text-xs text-ckb-on-surface-variant"
                        data-dashboard-employees-date
                    >Jadwal dan presensi</p>
                </div>

                <button
                    type="button"
                    data-dashboard-retry="employees"
                    class="min-h-9 shrink-0 cursor-pointer rounded-lg border border-ckb-outline-variant px-3 text-xs font-semibold text-ckb-primary"
                    hidden
                >
                    Coba lagi
                </button>
            </div>

            <div
                data-dashboard-list="employees"
                class="mt-3 divide-y divide-ckb-outline-variant/50"
                aria-live="polite"
            >
                <p class="py-8 text-center text-xs text-ckb-on-surface-variant">Memuat jadwal karyawan...</p>
            </div>
        </section>
    </div>

    <x-slot:script>
        @vite ("resources/js/dashboard/index.js")
    </x-slot:script>
</x-layout>
