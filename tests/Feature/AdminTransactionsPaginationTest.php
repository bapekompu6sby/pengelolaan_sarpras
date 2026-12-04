<?php

namespace Tests\Feature;

use App\Models\Kamar;
use App\Models\Properties;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminTransactionsPaginationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function makeProperty(array $overrides = []): Properties
    {
        return Properties::create(array_merge([
            'name'       => 'Aula Pagination Test',
            'type'       => 'aula',
            'capacity'   => 60,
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
        return Transaction::create(array_merge([
            'name'           => 'Pemesan Paginate',
            'instansi'       => 'Instansi Paginate',
            'kegiatan'       => 'Kegiatan Paginate',
            'start'          => '2031-01-10',
            'end'            => '2031-01-12',
            'jam_start'      => null,
            'jam_end'        => null,
            'jumlah_peserta' => 20,
            'color'          => '#0d6efd',
            'property_id'    => $property->id,
            'status'         => 'pending',
            'description'    => 'Catatan test',
            'user_id'        => $user->id,
            'affiliation'    => 'internal_pu',
            'phone_number'   => '081234567890',
            'email'          => 'paginate@example.com',
            'ordered_unit'   => 1,
            'total_harga'    => 0,
        ], $overrides));
    }

    public function test_admin_transactions_page_renders_single_reusable_modals_without_dom_explosion(): void
    {
        $admin = $this->makeUser('admin');
        $prop = $this->makeProperty();

        for ($i = 1; $i <= 5; $i++) {
            $this->makeTransaction($admin, $prop, ['kegiatan' => "Kegiatan Unik {$i}"]);
        }

        $response = $this->actingAs($admin)->get(route('transactions'));
        $response->assertOk();

        $html = $response->getContent();

        // Modal hanya dirender 1 kali (tidak terduplikasi per baris)
        $this->assertSame(1, substr_count($html, 'id="exportRuanganModal"'));
        $this->assertSame(1, substr_count($html, 'id="modalDetailEdit"'));
        $this->assertSame(1, substr_count($html, 'id="modalTambahPenghuni"'));

        // Tidak ada lagi render per-row modal lama
        $this->assertStringNotContainsString('id="modalDetailEdit', str_replace('id="modalDetailEdit"', '', $html));
        $this->assertStringContainsString('id="adminTransactionsTable"', $html);
    }

    public function test_server_side_data_endpoint_paginates_filters_searches_and_clamps_length(): void
    {
        $admin = $this->makeUser('admin');
        $propA = $this->makeProperty(['name' => 'Ruang Alpha XYZ99']);
        $propB = $this->makeProperty(['name' => 'Asrama Beta XYZ99', 'type' => 'asrama', 'unit' => 10]);

        // Buat 15 transaksi dengan token unik agar isolasi dari data DB existing terjamin
        $token = 'TOK_' . uniqid();
        for ($i = 1; $i <= 12; $i++) {
            $this->makeTransaction($admin, $propA, [
                'name'     => "User {$token} {$i}",
                'kegiatan' => "Rapat {$token} {$i}",
                'status'   => 'pending',
            ]);
        }
        for ($i = 1; $i <= 3; $i++) {
            $this->makeTransaction($admin, $propB, [
                'name'     => "Approved {$token} {$i}",
                'kegiatan' => "Diklat {$token} {$i}",
                'status'   => 'approved',
            ]);
        }

        // Halaman 1 (length = 10) dengan pencarian token unik
        $page1 = $this->actingAs($admin)->getJson(route('transactions.data', [
            'draw'   => 1,
            'start'  => 0,
            'length' => 10,
            'search' => ['value' => $token],
        ]));

        $page1->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsFiltered', 15)
            ->assertJsonCount(10, 'data');

        // Halaman 2 (sisa 5 baris)
        $page2 = $this->actingAs($admin)->getJson(route('transactions.data', [
            'draw'   => 2,
            'start'  => 10,
            'length' => 10,
            'search' => ['value' => $token],
        ]));

        $page2->assertOk()
            ->assertJsonPath('recordsFiltered', 15)
            ->assertJsonCount(5, 'data');

        $idsPage1 = collect($page1->json('data'))->pluck('id')->all();
        $idsPage2 = collect($page2->json('data'))->pluck('id')->all();
        $this->assertEmpty(array_intersect($idsPage1, $idsPage2));

        // Filter status = approved + token unik -> tepat 3 baris, dan can_add_penghuni = true untuk asrama approved
        $approvedOnly = $this->actingAs($admin)->getJson(route('transactions.data', [
            'draw'   => 3,
            'start'  => 0,
            'length' => 10,
            'status' => 'approved',
            'search' => ['value' => $token],
        ]));

        $approvedOnly->assertOk()
            ->assertJsonPath('recordsFiltered', 3)
            ->assertJsonCount(3, 'data');

        $this->assertTrue($approvedOnly->json('data.0.can_add_penghuni'));

        // Uji whitelist sorting (kolom ilegal tidak menyebabkan SQL error)
        $safeSort = $this->actingAs($admin)->getJson(route('transactions.data', [
            'draw'    => 4,
            'start'   => 0,
            'length'  => 9999, // harus di-clamp maksimal 100
            'columns' => [['name' => 'id; DROP TABLE transactions;--']],
            'order'   => [['column' => 0, 'dir' => 'asc']],
        ]));

        $safeSort->assertOk();
        $this->assertLessThanOrEqual(100, count($safeSort->json('data')));
    }

    public function test_detail_and_rooms_json_endpoints_return_expected_payload(): void
    {
        $admin = $this->makeUser('admin');
        $asrama = $this->makeProperty(['name' => 'Wisma Merapi Test', 'type' => 'asrama', 'unit' => 5]);

        Kamar::create([
            'properties_id' => $asrama->id,
            'nama_kamar'    => '101',
            'kapasitas'     => 2,
            'lantai'        => 1,
        ]);
        Kamar::create([
            'properties_id' => $asrama->id,
            'nama_kamar'    => '201',
            'kapasitas'     => 3,
            'lantai'        => 2,
        ]);

        $tx = $this->makeTransaction($admin, $asrama, [
            'name'           => 'Budi Detail',
            'instansi'       => 'Bapekom VI',
            'kegiatan'       => 'Pelatihan Teknis',
            'status'         => 'approved',
            'ordered_unit'   => 2,
            'jumlah_peserta' => 4,
            'total_harga'    => 1500000,
        ]);

        // Detail endpoint
        $this->actingAs($admin)->getJson(route('transactions.detail.json', $tx->id))
            ->assertOk()
            ->assertJson([
                'id'            => $tx->id,
                'name'          => 'Budi Detail',
                'instansi'      => 'Bapekom VI',
                'kegiatan'      => 'Pelatihan Teknis',
                'status'        => 'approved',
                'ordered_unit'  => 2,
                'property_id'   => $asrama->id,
                'property_type' => 'asrama',
                'update_url'    => route('transactions.update', $tx->id),
            ]);

        // Rooms endpoint
        $roomsRes = $this->actingAs($admin)->getJson(route('transactions.rooms.json', $tx->id));
        $roomsRes->assertOk()
            ->assertJsonPath('transaction.id', $tx->id)
            ->assertJsonCount(2, 'floors');
    }

    public function test_regular_user_cannot_access_admin_transaction_json_endpoints(): void
    {
        $user = $this->makeUser('user');
        $prop = $this->makeProperty();
        $tx = $this->makeTransaction($user, $prop);

        $this->actingAs($user)->getJson(route('transactions.data'))->assertForbidden();
        $this->actingAs($user)->getJson(route('transactions.detail.json', $tx->id))->assertForbidden();
        $this->actingAs($user)->getJson(route('transactions.rooms.json', $tx->id))->assertForbidden();
    }
}
