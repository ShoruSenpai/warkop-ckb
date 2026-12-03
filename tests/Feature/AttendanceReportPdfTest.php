<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\TestCase;

class AttendanceReportPdfTest extends TestCase
{
    private int $employeeId;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 18:00:00', 'Asia/Jakarta'));

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_code');
            $table->string('full_name');
            $table->string('position');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->string('shift_name');
            $table->date('schedule_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestampsTz();
        });
        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id');
            $table->date('attendance_date');
            $table->timestampTz('clock_in');
            $table->timestampTz('clock_out')->nullable();
            $table->decimal('latitude', 12, 8)->default(0);
            $table->decimal('longitude', 12, 8)->default(0);
            $table->string('selfie_image_url')->nullable();
            $table->string('status')->default('present');
            $table->timestampsTz();
        });
        Schema::create('store_status_logs', function (Blueprint $table): void {
            $table->id();
            $table->boolean('previous_is_open')->nullable();
            $table->boolean('new_is_open');
            $table->string('event_type');
            $table->string('reason')->nullable();
            $table->timestampTz('effective_until')->nullable();
            $table->timestampTz('changed_at');
            $table->timestampTz('created_at')->useCurrent();
        });

        $this->employeeId = (int) DB::table('employees')->insertGetId([
            'employee_code' => 'EMP-001',
            'full_name' => 'Ayu Lestari',
            'position' => 'Barista',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_pdf_export_uses_selected_period_backend_data_filename_and_report_roles(): void
    {
        Pdf::fake();
        $this->seedAttendanceRows(1);

        $this->actingAs($this->user('admin'))
            ->get('/reports/attendance/pdf?period=custom&from=2026-11-30&to=2026-11-30&chart_period=year')
            ->assertOk();

        Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
            $configuration = $pdf->viewData['chartConfiguration'];

            return preg_match('/^laporan-presensi-\d{2}-\d{2}-\d{4}-\d{2}-\d{2}\.pdf$/', $pdf->downloadName) === 1
                && $pdf->isDownload()
                && $pdf->viewName === 'pdf.reports.attendance'
                && $pdf->viewData['reportingPeriod'] === '30 Nov 2026 – 30 Nov 2026'
                && $pdf->viewData['metrics']['total_attendance'] === 1
                && $pdf->viewData['metrics']['late'] === 1
                && $pdf->viewData['records'][0]['employee_name'] === 'Ayu Lestari'
                && in_array('Nov 2026', $configuration['labels'], true)
                && array_column($configuration['datasets'], 'label') === ['Tepat Waktu', 'Terlambat', 'Tidak Hadir']
                && array_column($configuration['datasets'], 'color') === ['#287a56', '#8b5a16', '#c7484e']
                && $pdf->viewData['chartPeriodLabel'] === 'Tahun ini';
        });

        $this->actingAs($this->user('cashier'))
            ->get('/reports/attendance/pdf')
            ->assertRedirect('/login');
    }

    #[Group('chromium')]
    public function test_attendance_pdf_renders_a_multi_page_document_with_real_chromium(): void
    {
        config()->set('laravel-pdf.driver', 'browsershot');
        $this->seedAttendanceRows(45);

        $response = $this->actingAs($this->user('owner'))
            ->get('/reports/attendance/pdf?period=month');

        $pdf = $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition')
            ->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThanOrEqual(2, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
    }

    private function seedAttendanceRows(int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            $date = CarbonImmutable::parse('2026-11-30', 'Asia/Jakarta');
            $employeeId = $index === 0 ? $this->employeeId : (int) DB::table('employees')->insertGetId([
                'employee_code' => sprintf('EMP-%03d', $index + 1),
                'full_name' => sprintf('Karyawan %03d', $index + 1),
                'position' => 'Barista',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('employee_schedules')->insert([
                'employee_id' => $employeeId,
                'shift_name' => 'Pagi',
                'schedule_date' => $date->toDateString(),
                'start_time' => '08:00:00',
                'end_time' => '16:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('attendances')->insert([
                'employee_id' => $employeeId,
                'attendance_date' => $date->toDateString(),
                'clock_in' => $date->setTime(8, $index === 0 ? 16 : 0),
                'latitude' => 0,
                'longitude' => 0,
                'status' => 'present',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function user(string $role): User
    {
        $user = new User();
        $user->forceFill(['id' => $role === 'owner' ? 1 : ($role === 'admin' ? 2 : 3), 'role' => $role]);
        $user->setRelation('employee', null);

        return $user;
    }
}
