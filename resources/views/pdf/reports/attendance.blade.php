<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $reportTitle }}</title>
    <style>{!! $pdfStyles !!}</style>
    <style>.attendance-table { font-size: 7pt; } .attendance-table th, .attendance-table td { padding: 5px 4px; }</style>
</head>
<body>
    <main class="report-document">
        <header class="report-heading">
            <p class="report-brand">Warkop Cak Kebo · Laporan Administrasi</p>
            <h1>Laporan Presensi Karyawan</h1>
            <p class="report-period">Periode metrik: {{ $reportingPeriod }} · Grafik: {{ $chartPeriodLabel }}</p>
            <p class="report-generated">Dibuat {{ $generatedAt->format('d-m-Y H:i') }}</p>
        </header>

        <section aria-label="Ringkasan presensi">
            <div class="summary-grid">
            <article class="summary-item"><p class="summary-label">Total Kehadiran</p><p class="summary-value">{{ number_format($metrics['total_attendance'], 0, ',', '.') }}</p><p class="summary-period">Tepat waktu dan terlambat</p></article>
            <article class="summary-item"><p class="summary-label">Terlambat</p><p class="summary-value">{{ number_format($metrics['late'], 0, ',', '.') }}</p><p class="summary-period">Check-in lebih dari 15 menit setelah jadwal</p></article>
            <article class="summary-item"><p class="summary-label">Tidak Hadir</p><p class="summary-value">{{ number_format($metrics['absent'], 0, ',', '.') }}</p><p class="summary-period">Shift berakhir tanpa check-in</p></article>
            </div>
        </section>

        <section class="report-section" aria-labelledby="attendance-chart-title">
            <h2 id="attendance-chart-title">Tren presensi · {{ $chartPeriodLabel }}</h2>
            <div class="chart-container"><canvas data-pdf-chart width="1000" height="370" role="img" aria-label="Tren tepat waktu, terlambat, dan tidak hadir"></canvas></div>
        </section>

        <section class="report-section" aria-labelledby="attendance-history-title">
            <h2 id="attendance-history-title">Riwayat presensi</h2>
            <table class="report-table attendance-table">
                <thead><tr>
                    <th scope="col">Karyawan</th><th scope="col">Posisi</th><th scope="col">Tanggal jadwal</th><th scope="col">Mulai</th><th scope="col">Selesai</th><th scope="col">Check-in</th><th scope="col">Status</th><th scope="col">Durasi terlambat</th>
                </tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <td>{{ $record['employee_name'] }}</td>
                            <td>{{ $record['position'] ?: '—' }}</td>
                            <td>{{ \Carbon\CarbonImmutable::parse($record['schedule_date'])->format('d-m-Y') }}</td>
                            <td>{{ $record['scheduled_start_time'] ?: '—' }}</td>
                            <td>{{ $record['scheduled_end_time'] ?: '—' }}</td>
                            <td>{{ \Carbon\CarbonImmutable::parse($record['clock_in'])->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</td>
                            <td class="status">{{ $record['status_label'] }}</td>
                            <td>{{ $record['late_duration_minutes'] === null ? '—' : $record['late_duration_minutes'].' menit' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty-row">Tidak ada catatan check-in pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </main>

    <script>{!! $chartJs !!}</script>
    <script>window.pdfChartConfiguration = {{ Illuminate\Support\Js::from($chartConfiguration) }};</script>
    <script>{!! $chartRenderer !!}</script>
</body>
</html>
