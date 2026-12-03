<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AttendanceReportPageTest extends TestCase
{
    public function test_owner_and_admin_can_render_report_history_and_detail_pages(): void
    {
        foreach (['owner', 'admin'] as $role) {
            $this->withoutVite()
                ->actingAs($this->user($role))
                ->get('/reports/attendance?period=year')
                ->assertOk()
                ->assertSee('Total Kehadiran')
                ->assertSee('Terlambat')
                ->assertSee('Tidak Hadir')
                ->assertSee('data-attendance-overview');

            $this->get('/reports/attendance/history?period=custom&from=2026-11-01&to=2026-11-20')
                ->assertOk()
                ->assertSee('Riwayat Presensi')
                ->assertSee('data-attendance-history')
                ->assertSee('2026-11-01');

            $this->get('/reports/attendance/42?period=week')
                ->assertOk()
                ->assertSee('Detail Presensi')
                ->assertSee('data-attendance-id="42"', false);
        }
    }

    public function test_attendance_report_web_pages_are_restricted_to_owner_and_admin(): void
    {
        foreach (['cashier', 'employee'] as $role) {
            $this->actingAs($this->user($role))
                ->get('/reports/attendance/history')
                ->assertRedirect('/login');
        }

        auth()->forgetGuards();
        $this->get('/reports/attendance')->assertRedirect('/login');
    }

    private function user(string $role): User
    {
        $user = new User();
        $user->forceFill([
            'id' => $role === 'owner' ? 1 : ($role === 'admin' ? 2 : 3),
            'role' => $role,
        ]);
        $user->setRelation('employee', null);

        return $user;
    }
}
