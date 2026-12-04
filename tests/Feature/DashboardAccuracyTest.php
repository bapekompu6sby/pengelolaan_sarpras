<?php

namespace Tests\Feature;

use App\Models\Properties;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardAccuracyTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function makeProperty(array $overrides = []): Properties
    {
        return Properties::create(array_merge([
            'name'       => 'Properti Dashboard Test',
            'type'       => 'aula',
            'capacity'   => 50,
            'room_type'  => 'aula',
            'area'       => '100',
            'facilities' => 'AC',
            'price'      => 500000,
            'unit'       => 1,
            'status'     => 'ative',
        ], $overrides));
    }

    private function makeTransaction(User $user, Properties $property, array $overrides = []): Transaction
    {
        $today = now('Asia/Jakarta')->toDateString();

        return Transaction::create(array_merge([
            'name'           => 'Pemesan Dashboard',
            'instansi'       => 'Instansi Dashboard',
            'kegiatan'       => 'Kegiatan Dashboard',
            'start'          => $today,
            'end'            => $today,
            'jam_start'      => null,
            'jam_end'        => null,
            'jumlah_peserta' => 20,
            'color'          => '#0d6efd',
            'property_id'    => $property->id,
            'status'         => 'approved',
            'description'    => null,
            'user_id'        => $user->id,
            'affiliation'    => 'internal_pu',
            'phone_number'   => '081234567890',
            'email'          => 'dash@example.com',
            'ordered_unit'   => 1,
            'total_harga'    => 0,
        ], $overrides));
    }

    public function test_dashboard_excludes_inactive_properties_and_counts_only_approved_today(): void
    {
        $admin = $this->makeUser('admin');
        $today = now('Asia/Jakarta')->toDateString();

        // Hitung baseline sebelum menambah fixture
        $baseAulaStock = (int) Properties::where('status', 'ative')->where('type', 'aula')->sum('unit');
        $baseAulaUsed  = (int) Transaction::join('properties', 'properties.id', '=', 'transactions.property_id')
            ->where('properties.status', 'ative')
            ->where('properties.type', 'aula')
            ->where('transactions.status', 'approved')
            ->whereDate('transactions.start', '<=', $today)
            ->whereDate('transactions.end', '>=', $today)
            ->sum('transactions.ordered_unit');

        $activeAula   = $this->makeProperty(['name' => 'Aula Aktif Test', 'type' => 'aula', 'unit' => 2, 'status' => 'ative']);
        $inactiveAula = $this->makeProperty(['name' => 'Aula Nonaktif Test', 'type' => 'aula', 'unit' => 5, 'status' => 'inactive']);

        // 1 transaksi approved pada properti aktif (1 unit)
        $this->makeTransaction($admin, $activeAula, ['status' => 'approved', 'ordered_unit' => 1]);
        // 1 transaksi pending pada properti aktif -> tidak boleh menambah terisi
        $this->makeTransaction($admin, $activeAula, ['status' => 'pending', 'ordered_unit' => 1]);
        // 1 transaksi approved pada properti nonaktif -> tidak boleh dihitung
        $this->makeTransaction($admin, $inactiveAula, ['status' => 'approved', 'ordered_unit' => 1]);

        $expectedStock = $baseAulaStock + 2; // properti nonaktif (unit 5) TIDAK ikut
        $expectedUsed  = $baseAulaUsed + 1;  // hanya approved di properti aktif
        $expectedAvail = max(0, $expectedStock - $expectedUsed);

        // Cek /dashboard (public/user)
        $pubRes = $this->actingAs($admin)->get(route('dashboard'));
        $pubRes->assertOk()
            ->assertViewHas('aulaStock', $expectedStock)
            ->assertViewHas('aulaNotAvailable', $expectedUsed)
            ->assertViewHas('availableAula', $expectedAvail)
            ->assertSee('Fasilitas Lainnya');

        // Cek /dashboardAdmin
        $admRes = $this->actingAs($admin)->get(route('dashboardAdmin'));
        $admRes->assertOk()
            ->assertViewHas('aulaStock', $expectedStock)
            ->assertViewHas('aulaNotAvailable', $expectedUsed)
            ->assertViewHas('availableAula', $expectedAvail);
    }

    public function test_admin_dashboard_charts_and_monthly_pivot_clamp_cross_month_transactions(): void
    {
        $admin = $this->makeUser('admin');
        $propName = 'Aula Lintas Bulan ' . uniqid();
        $aula = $this->makeProperty(['name' => $propName, 'type' => 'aula', 'unit' => 1]);

        // Transaksi lintas bulan: 29 Jan 2032 - 02 Feb 2032
        // Januari = 3 hari (29, 30, 31), Februari = 2 hari (1, 2), Total = 5 hari
        $this->makeTransaction($admin, $aula, [
            'start'  => '2032-01-29',
            'end'    => '2032-02-02',
            'status' => 'approved',
        ]);

        // 1) Filter chart bulan Januari 2032 -> harus tepat 3 hari (bukan 5 hari)
        $janRes = $this->actingAs($admin)->get(route('dashboardAdmin', [
            'year'       => 2032,
            'month'      => 1,
            'pivot_year' => 2032,
        ]));
        $janRes->assertOk();

        $charts = $janRes->viewData('charts');
        $idx = array_search($propName, $charts['aula']['labels'], true);
        $this->assertNotFalse($idx);
        $this->assertSame(3, $charts['aula']['data'][$idx]);

        // 2) Pivot bulanan 2032 -> jan=3, feb=2, total=5
        $rekap = collect($janRes->viewData('rekapBulanan'))->firstWhere('properti', $propName);
        $this->assertNotNull($rekap);
        $this->assertSame(3, (int) $rekap->jan);
        $this->assertSame(2, (int) $rekap->feb);
        $this->assertSame(5, (int) $rekap->total);
    }
}
