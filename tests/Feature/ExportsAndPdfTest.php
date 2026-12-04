<?php

namespace Tests\Feature;

use App\Models\DetailKamarTransaction;
use App\Models\Kamar;
use App\Models\Penghuni;
use App\Models\Properties;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ExportsAndPdfTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function makeProperty(array $overrides = []): Properties
    {
        return Properties::create(array_merge([
            'name'       => 'Aula Export Test ' . uniqid(),
            'type'       => 'aula',
            'capacity'   => 60,
            'room_type'  => 'aula',
            'area'       => '100',
            'facilities' => 'AC, Proyektor',
            'price'      => 500000,
            'unit'       => 1,
            'status'     => 'ative',
        ], $overrides));
    }

    private function makeTransaction(User $user, Properties $property, array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'name'           => 'Pemesan Export',
            'instansi'       => 'Bapekom VI Surabaya',
            'kegiatan'       => 'Pelatihan Export',
            'start'          => '2034-01-10',
            'end'            => '2034-01-12',
            'jam_start'      => null,
            'jam_end'        => null,
            'jumlah_peserta' => 25,
            'color'          => '#0d6efd',
            'property_id'    => $property->id,
            'status'         => 'approved',
            'description'    => 'Catatan export test',
            'user_id'        => $user->id,
            'affiliation'    => 'internal_pu',
            'phone_number'   => '081234567890',
            'email'          => 'export@example.com',
            'ordered_unit'   => 1,
            'total_harga'    => 0,
        ], $overrides));
    }

    private function loadSpreadsheetFromResponse(\Illuminate\Testing\TestResponse $response): Spreadsheet
    {
        $baseResponse = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $baseResponse);

        $filePath = $baseResponse->getFile()->getPathname();
        $this->assertFileExists($filePath);

        $spreadsheet = IOFactory::load($filePath);

        // Bersihkan file sementara agar tidak menumpuk di storage
        @unlink($filePath);

        return $spreadsheet;
    }

    public function test_ruangan_exports_downloads_valid_xlsx(): void
    {
        $admin = $this->makeUser('admin');
        $prop = $this->makeProperty(['name' => 'Ruang Export Legacy ' . uniqid()]);
        $kegiatan = 'Kegiatan Legacy ' . uniqid();

        $this->makeTransaction($admin, $prop, [
            'kegiatan' => $kegiatan,
            'start'    => '2034-03-10',
            'end'      => '2034-03-11',
        ]);

        $response = $this->actingAs($admin)->get(route('transactions.ruangan.export'));
        $response->assertOk();

        $spreadsheet = $this->loadSpreadsheetFromResponse($response);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Instansi', $sheet->getCell('A1')->getValue());
        $this->assertSame('Tempat', $sheet->getCell('E1')->getValue());

        $found = false;
        foreach ($sheet->toArray() as $row) {
            if (($row[1] ?? null) === $kegiatan && ($row[4] ?? null) === $prop->name) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Baris transaksi yang baru dibuat harus muncul pada hasil RuanganExports.');
    }

    public function test_ruangan_multi_month_matrix_export_generates_sheets_totals_and_freeze_pane(): void
    {
        $admin = $this->makeUser('admin');
        $prop = $this->makeProperty(['name' => 'Aula Matrix ' . uniqid()]);

        // Lintas bulan: 30-31 Jan 2034 (2 hari) + 1-2 Feb 2034 (2 hari)
        $this->makeTransaction($admin, $prop, [
            'kegiatan' => 'Rapat Lintas Bulan',
            'start'    => '2034-01-30',
            'end'      => '2034-02-02',
            'status'   => 'approved',
        ]);

        $response = $this->actingAs($admin)->get(route('transactions.ruangan.export.matrix', [
            'start_month' => '2034-01',
            'end_month'   => '2034-02',
        ]));
        $response->assertOk();

        $spreadsheet = $this->loadSpreadsheetFromResponse($response);
        $this->assertSame(2, $spreadsheet->getSheetCount());

        // Cek sheet pertama (Januari 2034)
        $janSheet = $spreadsheet->getSheet(0);
        $this->assertSame('Rekap Peminjaman Ruangan', $janSheet->getCell('A1')->getValue());
        $this->assertSame('B5', $janSheet->getFreezePane());

        // Cari kolom properti kita di row 4
        $propColIndex = null;
        $highestCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($janSheet->getHighestColumn());
        for ($col = 2; $col <= $highestCol; $col++) {
            if ($janSheet->getCell([$col, 4])->getValue() === $prop->name) {
                $propColIndex = $col;
                break;
            }
        }
        $this->assertNotNull($propColIndex, 'Kolom properti harus ditemukan di header matriks.');

        // Row 5 = 2034-01-01, maka 2034-01-30 = row 34, 2034-01-31 = row 35, sumRow = row 37 (lastRow 35 + 2)
        $this->assertStringContainsString('Rapat Lintas Bulan', (string) $janSheet->getCell([$propColIndex, 34])->getValue());
        $this->assertSame(2, (int) $janSheet->getCell([$propColIndex, 37])->getValue());

        // Cek sheet kedua (Februari 2034 -> 28 hari -> lastRow = 32, sumRow = 34)
        $febSheet = $spreadsheet->getSheet(1);
        $this->assertSame('B5', $febSheet->getFreezePane());
        $this->assertSame(2, (int) $febSheet->getCell([$propColIndex, 34])->getValue());
    }

    public function test_ruangan_simple_export_downloads_valid_xlsx_and_resets_row_numbering(): void
    {
        $admin = $this->makeUser('admin');
        $prop = $this->makeProperty(['name' => 'Kelas Simple ' . uniqid()]);

        $this->makeTransaction($admin, $prop, [
            'kegiatan' => 'Simple Test 1',
            'start'    => '2034-05-05',
            'end'      => '2034-05-06',
        ]);
        $this->makeTransaction($admin, $prop, [
            'kegiatan' => 'Simple Test 2',
            'start'    => '2034-05-10',
            'end'      => '2034-05-11',
        ]);

        // Eksekusi pertama
        $res1 = $this->actingAs($admin)->get(route('transactions.ruangan.export-simple', [
            'start_month' => '2034-05',
            'end_month'   => '2034-05',
        ]));
        $res1->assertOk();
        $sheet1 = $this->loadSpreadsheetFromResponse($res1)->getActiveSheet();

        $this->assertSame('Rekap Peminjaman Ruangan', $sheet1->getCell('A1')->getValue());
        $this->assertSame('No', $sheet1->getCell('A3')->getValue());
        $this->assertSame(1, (int) $sheet1->getCell('A4')->getValue());
        $this->assertSame(2, (int) $sheet1->getCell('A5')->getValue());

        // Eksekusi kedua dalam proses yang sama -> nomor urut WAJIB reset ke 1
        $res2 = $this->actingAs($admin)->get(route('transactions.ruangan.export-simple', [
            'start_month' => '2034-05',
            'end_month'   => '2034-05',
        ]));
        $res2->assertOk();
        $sheet2 = $this->loadSpreadsheetFromResponse($res2)->getActiveSheet();

        $this->assertSame(1, (int) $sheet2->getCell('A4')->getValue());
    }

    public function test_yearly_property_usage_export_downloads_valid_xlsx(): void
    {
        $admin = $this->makeUser('admin');
        $prop = $this->makeProperty(['name' => 'Aula Tahunan ' . uniqid()]);

        // 3 hari di Maret 2035
        $this->makeTransaction($admin, $prop, [
            'start'  => '2035-03-10',
            'end'    => '2035-03-12',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($admin)->get(route('export.perTahun', ['year' => 2035]));
        $response->assertOk();

        $spreadsheet = $this->loadSpreadsheetFromResponse($response);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Rekap Tahun 2035', $sheet->getTitle());
        $this->assertSame('Rekap Peminjaman Ruangan Tahun 2035', $sheet->getCell('A1')->getValue());
        $this->assertSame('Nama Fasilitas', $sheet->getCell('A2')->getValue());
        $this->assertSame('Maret', $sheet->getCell('D2')->getValue());

        $foundMarchDays = null;
        foreach ($sheet->toArray() as $row) {
            if (($row[0] ?? null) === $prop->name) {
                $foundMarchDays = (int) $row[3]; // Index 3 = kolom D (Maret)
                break;
            }
        }
        $this->assertSame(3, $foundMarchDays);
    }

    public function test_bedrooms_use_multi_month_matrix_export_downloads_valid_xlsx(): void
    {
        $admin = $this->makeUser('admin');
        $asrama = $this->makeProperty([
            'name' => 'Wisma Export ' . uniqid(),
            'type' => 'asrama',
            'unit' => 5,
        ]);

        $kamar = Kamar::create([
            'properties_id' => $asrama->id,
            'nama_kamar'    => 'Kamar-999',
            'kapasitas'     => 2,
            'lantai'        => 1,
        ]);

        $tx = $this->makeTransaction($admin, $asrama, [
            'kegiatan' => 'Diklat Penginapan',
            'start'    => '2034-07-02',
            'end'      => '2034-07-04',
            'status'   => 'approved',
        ]);

        $detail = DetailKamarTransaction::create([
            'transaction_id' => $tx->id,
            'kamar_id'       => $kamar->id,
            'start'          => '2034-07-02',
            'end'            => '2034-07-04',
        ]);

        Penghuni::create([
            'detail_kamar_transaction_id' => $detail->id,
            'nama_penghuni'               => 'Andi Penghuni',
        ]);

        $response = $this->actingAs($admin)->get(route('bedroomsUse.export.matrix', [
            'start_month' => '2034-07',
            'end_month'   => '2034-07',
        ]));
        $response->assertOk();

        $spreadsheet = $this->loadSpreadsheetFromResponse($response);
        $this->assertSame(1, $spreadsheet->getSheetCount());

        $sheet = $spreadsheet->getSheet(0);
        $this->assertSame('Rekap Kamar Terpakai', $sheet->getCell('A1')->getValue());
        $this->assertSame('B5', $sheet->getFreezePane());

        $expectedHeader = $asrama->name . ' - Kamar-999';
        $this->assertSame($expectedHeader, $sheet->getCell('B4')->getValue());
        // Row 5 = 2034-07-01, maka 2034-07-02 = row 6
        $this->assertStringContainsString('Andi Penghuni', (string) $sheet->getCell('B6')->getValue());
        // Juli 31 hari -> lastRow = 35 -> sumRow = 37
        $this->assertSame(3, (int) $sheet->getCell('B37')->getValue());
    }

    public function test_request_letter_pdf_generation_returns_valid_pdf_document(): void
    {
        $user = $this->makeUser('user');
        $prop = $this->makeProperty(['name' => 'Aula PDF Test ' . uniqid()]);
        $tx = $this->makeTransaction($user, $prop, [
            'kegiatan' => 'Seminar PDF DomPDF',
            'status'   => 'approved',
        ]);

        $response = $this->actingAs($user)->get(route('transactions.request_letter.generate', $tx->id));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_kamar_terpakai_formats_one_day_range_correctly_under_carbon_3(): void
    {
        $admin = $this->makeUser('admin');
        $asrama = $this->makeProperty([
            'name' => 'Wisma Carbon3 ' . uniqid(),
            'type' => 'asrama',
            'unit' => 2,
        ]);

        $kamar = Kamar::create([
            'properties_id' => $asrama->id,
            'nama_kamar'    => 'C3-101',
            'kapasitas'     => 2,
            'lantai'        => 1,
        ]);

        $start = now()->addDays(2)->startOfDay();
        $end   = now()->addDays(3)->startOfDay(); // tepat 1 hari selisih

        $tx = $this->makeTransaction($admin, $asrama, [
            'kegiatan' => 'Uji Carbon 3',
            'start'    => $start->toDateString(),
            'end'      => $end->toDateString(),
            'status'   => 'approved',
        ]);

        DetailKamarTransaction::create([
            'transaction_id' => $tx->id,
            'kamar_id'       => $kamar->id,
            'start'          => $start->toDateString(),
            'end'            => $end->toDateString(),
        ]);

        $response = $this->actingAs($admin)->get(route('penghunis'));
        $response->assertOk();

        $rooms = collect($response->viewData('rooms'));
        $match = $rooms->first(fn($r) => $r['kamar']->id === $kamar->id);
        $this->assertNotNull($match);

        $expectedRange = $start->format('d M Y') . ' – ' . $end->format('d M Y');
        $this->assertSame($expectedRange, $match['bookings'][0]['range']);
    }
}
