<?php

namespace Tests\Feature;

use App\Models\Properties;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PropertyAvailabilityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PropertyAvailabilityTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $role = 'user'): User
    {
        return User::factory()->create([
            'role' => $role,
        ]);
    }

    private function createProperty(array $overrides = []): Properties
    {
        return Properties::create(array_merge([
            'name'       => 'Aula Test Muchtaruddin',
            'type'       => 'aula',
            'capacity'   => 70,
            'room_type'  => 'aula',
            'area'       => '120',
            'facilities' => 'AC, Proyektor',
            'price'      => 1000000,
            'unit'       => 1,
            'status'     => 'ative',
        ], $overrides));
    }

    private function createTransaction(User $user, Properties $property, array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'name'           => 'Pemesan Test',
            'instansi'       => 'Instansi Test',
            'kegiatan'       => 'Rapat Koordinasi',
            'start'          => '2030-06-04',
            'end'            => '2030-06-06',
            'jam_start'      => null,
            'jam_end'        => null,
            'jumlah_peserta' => 30,
            'color'          => '#0d6efd',
            'property_id'    => $property->id,
            'status'         => 'approved',
            'description'    => null,
            'user_id'        => $user->id,
            'affiliation'    => 'internal_pu',
            'phone_number'   => '081234567890',
            'email'          => 'pemesan@example.com',
            'ordered_unit'   => 1,
            'total_harga'    => 0,
        ], $overrides));
    }

    public function test_aula_with_approved_null_time_transaction_is_not_available_on_same_dates(): void
    {
        $user = $this->createUser();
        $aula = $this->createProperty(['type' => 'aula', 'unit' => 1]);

        // Kasus bug utama: transaksi approved pada non-fasilitas memiliki jam_start & jam_end NULL
        $this->createTransaction($user, $aula, [
            'start'     => '2030-06-04',
            'end'       => '2030-06-06',
            'jam_start' => null,
            'jam_end'   => null,
            'status'    => 'approved',
        ]);

        $response = $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'      => $aula->id,
            'start_date'    => '2030-06-04',
            'end_date'      => '2030-06-06',
            'ordered_unit'  => 1,
            'property_type' => 'aula',
        ]);

        $response->assertOk()
            ->assertJson([
                'available'   => false,
                'avail_count' => 0,
                'checked_type' => 'aula',
            ]);
    }

    public function test_enclosing_and_enclosed_date_ranges_are_detected_as_conflicting(): void
    {
        $user = $this->createUser();
        $aula = $this->createProperty(['type' => 'kelas', 'unit' => 1]);

        $this->createTransaction($user, $aula, [
            'start'  => '2030-06-01',
            'end'    => '2030-06-10',
            'status' => 'approved',
        ]);

        // Request berada sepenuhnya di dalam rentang existing (dulu lolos karena whereBetween)
        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $aula->id,
            'start_date'   => '2030-06-04',
            'end_date'     => '2030-06-06',
            'ordered_unit' => 1,
        ])->assertOk()->assertJson([
            'available'   => false,
            'avail_count' => 0,
        ]);

        // Rentang bersebelahan (tidak bentrok) harus tersedia
        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $aula->id,
            'start_date'   => '2030-06-11',
            'end_date'     => '2030-06-12',
            'ordered_unit' => 1,
        ])->assertOk()->assertJson([
            'available'   => true,
            'avail_count' => 1,
        ]);
    }

    public function test_only_waiting_payment_and_approved_block_availability(): void
    {
        $user = $this->createUser();
        $aula = $this->createProperty(['type' => 'aula', 'unit' => 1]);

        // pending, rejected, dan cancelled tidak boleh memblokir
        foreach (['pending', 'rejected', 'cancelled'] as $nonBlocking) {
            $this->createTransaction($user, $aula, [
                'start'  => '2030-07-10',
                'end'    => '2030-07-12',
                'status' => $nonBlocking,
            ]);
        }

        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $aula->id,
            'start_date'   => '2030-07-10',
            'end_date'     => '2030-07-12',
            'ordered_unit' => 1,
        ])->assertOk()->assertJson([
            'available'   => true,
            'avail_count' => 1,
        ]);

        // waiting_payment harus memblokir
        $this->createTransaction($user, $aula, [
            'start'  => '2030-07-10',
            'end'    => '2030-07-12',
            'status' => 'waiting_payment',
        ]);

        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $aula->id,
            'start_date'   => '2030-07-10',
            'end_date'     => '2030-07-12',
            'ordered_unit' => 1,
        ])->assertOk()->assertJson([
            'available'   => false,
            'avail_count' => 0,
        ]);
    }

    public function test_fasilitas_checks_time_overlap_properly(): void
    {
        $user = $this->createUser();
        $fasilitas = $this->createProperty([
            'name' => 'Lapangan Tenis Test',
            'type' => 'fasilitas',
            'unit' => 1,
        ]);

        $this->createTransaction($user, $fasilitas, [
            'start'     => '2030-08-05',
            'end'       => '2030-08-05',
            'jam_start' => '08:00:00',
            'jam_end'   => '12:00:00',
            'status'    => 'approved',
        ]);

        // Jam bentrok (10:00 - 14:00)
        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $fasilitas->id,
            'start_date'   => '2030-08-05',
            'end_date'     => '2030-08-05',
            'ordered_unit' => 1,
            'jam_start'    => '10:00',
            'jam_end'      => '14:00',
        ])->assertOk()->assertJson([
            'available'   => false,
            'avail_count' => 0,
        ]);

        // Jam bersebelahan (12:00 - 15:00) -> tersedia
        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $fasilitas->id,
            'start_date'   => '2030-08-05',
            'end_date'     => '2030-08-05',
            'ordered_unit' => 1,
            'jam_start'    => '12:00',
            'jam_end'      => '15:00',
        ])->assertOk()->assertJson([
            'available'   => true,
            'avail_count' => 1,
        ]);
    }

    public function test_multi_unit_property_uses_peak_daily_usage(): void
    {
        $user = $this->createUser();
        $asrama = $this->createProperty([
            'name' => 'Asrama Test',
            'type' => 'asrama',
            'unit' => 5,
        ]);

        // 3 unit dipakai tgl 1-2, 3 unit lain dipakai tgl 5-6 -> peak harian = 3 (bukan 6)
        $this->createTransaction($user, $asrama, [
            'start'        => '2030-09-01',
            'end'          => '2030-09-02',
            'ordered_unit' => 3,
            'status'       => 'approved',
        ]);
        $this->createTransaction($user, $asrama, [
            'start'        => '2030-09-05',
            'end'          => '2030-09-06',
            'ordered_unit' => 3,
            'status'       => 'waiting_payment',
        ]);

        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $asrama->id,
            'start_date'   => '2030-09-01',
            'end_date'     => '2030-09-06',
            'ordered_unit' => 2,
        ])->assertOk()->assertJson([
            'available'   => true,
            'avail_count' => 2,
        ]);

        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $asrama->id,
            'start_date'   => '2030-09-01',
            'end_date'     => '2030-09-06',
            'ordered_unit' => 3,
        ])->assertOk()->assertJson([
            'available'   => false,
            'avail_count' => 2,
        ]);
    }

    public function test_booking_store_blocks_double_booking_on_server_side(): void
    {
        Mail::fake();

        $user = $this->createUser();
        $aula = $this->createProperty(['type' => 'aula', 'unit' => 1]);

        $this->createTransaction($user, $aula, [
            'start'  => '2030-10-04',
            'end'    => '2030-10-06',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($user)->post(route('bookings.store'), [
            'name'           => 'Budi',
            'office'         => 'Bapekom',
            'event'          => 'Rapat Ganda',
            'start'          => '2030-10-04',
            'end'            => '2030-10-06',
            'jam_start'      => '00:00',
            'jam_end'        => '00:00',
            'jumlah_peserta' => 20,
            'venue'          => $aula->id,
            'affiliation'    => 'internal_pu',
            'ordered_unit'   => 1,
            'total_harga'    => 0,
            'email'          => 'budi@example.com',
            'phone_number'   => '08123456789',
        ]);

        $response->assertSessionHasErrors('start');
        $this->assertEquals(1, Transaction::where('property_id', $aula->id)->count());
    }

    public function test_booking_store_succeeds_when_only_pending_exists_and_nullifies_time_for_non_fasilitas(): void
    {
        Mail::fake();

        $user = $this->createUser();
        $aula = $this->createProperty(['type' => 'aula', 'unit' => 1]);

        // Pesanan pending masih boleh dipesan user lain secara paralel
        $this->createTransaction($user, $aula, [
            'start'  => '2030-10-10',
            'end'    => '2030-10-12',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->post(route('bookings.store'), [
            'name'           => 'Siti',
            'office'         => 'Bapekom',
            'event'          => 'Rapat Paralel',
            'start'          => '2030-10-10',
            'end'            => '2030-10-12',
            'jam_start'      => '00:00',
            'jam_end'        => '00:00',
            'jumlah_peserta' => 25,
            'venue'          => $aula->id,
            'affiliation'    => 'internal_pu',
            'ordered_unit'   => 1,
            'total_harga'    => 0,
            'email'          => 'siti@example.com',
            'phone_number'   => '08123456789',
        ]);

        $response->assertSessionHas('success');
        $created = Transaction::where('property_id', $aula->id)
            ->where('kegiatan', 'Rapat Paralel')
            ->first();

        $this->assertNotNull($created);
        $this->assertNull($created->jam_start);
        $this->assertNull($created->jam_end);
    }

    public function test_check_availability_rejects_invalid_date_or_same_fasilitas_time(): void
    {
        $user = $this->createUser();
        $aula = $this->createProperty(['type' => 'aula', 'unit' => 1]);
        $fasilitas = $this->createProperty(['type' => 'fasilitas', 'unit' => 1]);

        // end_date < start_date -> 422
        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $aula->id,
            'start_date'   => '2030-12-10',
            'end_date'     => '2030-12-08',
            'ordered_unit' => 1,
        ])->assertStatus(422);

        // fasilitas dengan jam_start == jam_end -> 422
        $this->actingAs($user)->postJson(route('properties.check'), [
            'venue_id'     => $fasilitas->id,
            'start_date'   => '2030-12-10',
            'end_date'     => '2030-12-10',
            'ordered_unit' => 1,
            'jam_start'    => '08:00',
            'jam_end'      => '08:00',
        ])->assertStatus(422);
    }

    public function test_admin_transaction_update_prevents_approving_conflicting_booking(): void
    {
        $admin = $this->createUser('admin');
        $user = $this->createUser('user');
        $aula = $this->createProperty(['type' => 'aula', 'unit' => 1]);

        $approvedTx = $this->createTransaction($user, $aula, [
            'start'  => '2030-11-04',
            'end'    => '2030-11-06',
            'status' => 'approved',
        ]);

        $pendingTx = $this->createTransaction($user, $aula, [
            'start'  => '2030-11-05',
            'end'    => '2030-11-07',
            'status' => 'pending',
        ]);

        // Admin mencoba approve transaksi pending yang bentrok -> harus ditolak
        $response = $this->actingAs($admin)->post(route('transactions.update', $pendingTx->id), [
            'user_id'        => $user->id,
            'office'         => 'Instansi B',
            'affiliation'    => 'internal_pu',
            'phone_number'   => '08123456789',
            'email'          => 'b@example.com',
            'event'          => 'Kegiatan B',
            'ordered_unit'   => 1,
            'start'          => '2030-11-05',
            'end'            => '2030-11-07',
            'jumlah_peserta' => 25,
            'status'         => 'approved',
            'total_harga'    => 0,
            'ruangan_id'     => $aula->id,
        ]);

        $response->assertSessionHasErrors('status');
        $this->assertEquals('pending', $pendingTx->fresh()->status);

        // Admin mengedit transaksi approved miliknya sendiri -> harus berhasil (exclude self)
        $selfUpdate = $this->actingAs($admin)->post(route('transactions.update', $approvedTx->id), [
            'user_id'        => $user->id,
            'office'         => 'Instansi A Updated',
            'affiliation'    => 'internal_pu',
            'phone_number'   => '08123456789',
            'email'          => 'a@example.com',
            'event'          => 'Kegiatan A Updated',
            'ordered_unit'   => 1,
            'start'          => '2030-11-04',
            'end'            => '2030-11-06',
            'jumlah_peserta' => 30,
            'status'         => 'approved',
            'total_harga'    => 0,
            'ruangan_id'     => $aula->id,
        ]);

        $selfUpdate->assertSessionHas('success');
        $this->assertEquals('Instansi A Updated', $approvedTx->fresh()->instansi);
    }

    public function test_time_range_overlap_helper_supports_overnight_windows(): void
    {
        $service = new PropertyAvailabilityService();

        $this->assertTrue($service->timeRangesOverlap('08:00', '12:00', '11:00', '13:00'));
        $this->assertFalse($service->timeRangesOverlap('08:00', '12:00', '12:00', '15:00'));
        $this->assertTrue($service->timeRangesOverlap('22:00', '02:00', '01:00', '03:00'));
        $this->assertFalse($service->timeRangesOverlap('22:00', '02:00', '02:00', '06:00'));
    }
}
