<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    public function test_dashboard_renders_only_the_requested_data_sections(): void
    {
        $owner = (new User())->forceFill([
            "id" => 1,
            "role" => "owner",
        ]);
        $owner->setRelation("employee", null);

        $response = $this->withoutVite()
            ->actingAs($owner)
            ->get("/dashboard")
            ->assertOk()
            ->assertSee("Total penjualan")
            ->assertSee("Total transaksi")
            ->assertSee("Rata-rata transaksi")
            ->assertSee("Pembelian diterima")
            ->assertSee("Tren penjualan")
            ->assertSee("Produk terlaris")
            ->assertSee("Karyawan bertugas hari ini")
            ->assertSee("Stok bahan baku terendah");

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'data-dashboard-section="kpis"'));
        $this->assertSame(1, substr_count($html, 'data-dashboard-section="sales-chart"'));
        $this->assertSame(1, substr_count($html, 'data-dashboard-section="top-products"'));
        $this->assertSame(1, substr_count($html, 'data-dashboard-section="employees"'));
        $this->assertSame(1, substr_count($html, 'data-dashboard-section="materials"'));
        $this->assertStringNotContainsString("847.500", $html);
    }
}
