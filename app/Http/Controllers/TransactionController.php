<?php

namespace App\Http\Controllers;



use App\Exports\RuanganExports;
use App\Exports\RuanganMultiMonthExport;
use App\Exports\RuanganSimpleExport;
use App\Exports\WismaExports;
use App\Models\DetailKamarTransaction;
use App\Models\Kamar;
use App\Models\Properties;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PropertyAvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Event\Code\Throwable;
use Barryvdh\DomPDF\Facade\Pdf;
use ZipArchive;

class TransactionController extends Controller
{



    // public function emailTransaction(Transaction $transaction)
    // {
    //     $to = $transaction->user->email ?? 'someone@example.com';

    //     $data = [
    //         'user' => $transaction->user,
    //         'trx'  => $transaction, // kirim objek biar enak dipakai di blade
    //         // tambahkan field lain kalau perlu
    //     ];

    //     Mail::send('emails.transactions_success', $data, function ($message) use ($to, $transaction) {
    //         $message->to($to)
    //             ->subject('Transaksi Berhasil #' . ($transaction->code ?? $transaction->id));
    //     });

    //     return back()->with('success', 'Email transaksi terkirim ke ' . $to);
    // }

    public function history_transaction()
    {
        $user = auth()->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $baseQuery = Transaction::with([
            'properties.kamar',     // pastikan nama relasi sesuai model kamu
            'detailKamars.kamar',
            'detailKamars.penghunis',
        ]);

        $transactions = $user->role === 'admin'
            ? $baseQuery->get()
            : $baseQuery->where('user_id', $user->id)->get();

        // siapkan "floors" sebagai collection ter-group
        $transactions->each(function ($t) {
            $kamar = optional($t->properties)->kamar ?? collect();
            // jika tidak ada kolom 'lantai', sesuaikan key group-nya
            $floors = $kamar->groupBy(fn($k) => $k->lantai ?? 'Tanpa Lantai');
            // "tanamkan" ke relasi virtual biar $t->floors bisa dipakai di Blade
            $t->setRelation('floors', $floors);
        });

        $ruangan = Properties::all();

        return view('user.transactions.index', [
            'transactions' => $transactions,
            'ruangan'      => $ruangan,
        ]);
    }





    public function update_payment_receipt(Request $request, $id)
    {
        try {
            $request->validate([
                'payment_receipt' => 'required|file|mimes:pdf,jpg,jpeg,png|max:20480',
            ], [
                'payment_receipt.max' => 'Ukuran file terlalu besar, maksimal 20 MB.',
            ]);
        } catch (ValidationException $e) {
            return redirect()->back()->with('failed', $e->validator->errors()->first());
        }

        $transaction = Transaction::findOrFail($id);

        if ($request->hasFile('payment_receipt')) {
            $path = $request->file('payment_receipt')->store('uploads/payment_receipt', 'public');
            $transaction->payment_receipt = basename($path);
        }

        $transaction->save();

        return redirect()->back()->with('success', 'Bukti pembayaran berhasil diunggah');
    }

    public function update_request_letter(Request $request, $id)
    {
        try {
            $request->validate([
                'request_letter' => 'required|file|mimes:pdf,jpg,jpeg,png|max:20480',
            ], [
                'request_letter.max' => 'Ukuran file terlalu besar, maksimal 20 MB.',
            ]);
        } catch (ValidationException $e) {
            return redirect()->back()->with('failed', $e->validator->errors()->first());
        }

        $transaction = Transaction::findOrFail($id);

        if ($request->hasFile('request_letter')) {
            $path = $request->file('request_letter')->store('uploads/request_letter', 'public');
            $transaction->request_letter = basename($path);
        }

        $transaction->save();

        return redirect()->back()->with('success', 'Surat permohonan berhasil diunggah');
    }

    public function update_deskription(Request $request, $id)
    {
        try {
            $request->validate([
                'description' => 'nullable|string|max:1000',
            ], [
                'description.max' => 'Deskripsi terlalu panjang, maksimal 1000 karakter.',
            ]);
        } catch (ValidationException $e) {
            return redirect()->back()->with('failed', $e->validator->errors()->first());
        }

        $transaction = Transaction::findOrFail($id);
        $transaction->description = $request->input('description');
        $transaction->save();

        return redirect()->back()->with('success', 'Deskripsi berhasil diperbarui');
    }




    public function pinjam($id)
    {
        $property = Properties::findOrFail($id);
        $userId = Auth::id();
        $user = User::findOrFail($userId);

        return view('user.properties_pinjam_as_user', [
            'property' => $property,
            'user' => $user,
        ]);
    }






    /* ========================================================
$$$$$$\  $$\   $$\  $$$$$$\  $$$$$$$\   $$$$$$\   $$$$$$\  $$$$$$$\  
$$  __$$\ $$ |  $$ | \____$$\ $$  __$$\ $$  __$$\  \____$$\ $$  __$$\ 
$$ |  \__|$$ |  $$ | $$$$$$$ |$$ |  $$ |$$ /  $$ | $$$$$$$ |$$ |  $$ |
$$ |      $$ |  $$ |$$  __$$ |$$ |  $$ |$$ |  $$ |$$  __$$ |$$ |  $$ |
$$ |      \$$$$$$  |\$$$$$$$ |$$ |  $$ |\$$$$$$$ |\$$$$$$$ |$$ |  $$ |
\__|       \______/  \_______|\__|  \__| \____$$ | \_______|\__|  \__|
                                        $$\   $$ |                    
                                        \$$$$$$  |                    
                                         \______/                     
 ======================================================== */
    public function ruangan_show()
    {
        $ruangan = Properties::whereIn('type', ['aula', 'kelas'])->get();

        return view('admin.transaction-ruangan', [
            'properties' => $ruangan,
        ]);
    }

    // public function check_available_ruangan($start, $end, $property_id) 
    public function check_available_ruangan($start, $end, $property_id)
    {
        $transactions = Transaction::where('property_id', $property_id)
            ->whereIn('status', PropertyAvailabilityService::BLOCKING_STATUSES)
            ->whereDate('start', '<=', $end)
            ->whereDate('end', '>=', $start)
            ->get();

        return $transactions;
    }



    public function bookingStore(Request $request, PropertyAvailabilityService $availabilityService)
    {
        $colors = [
            'primary'   => '#0d6efd',
            'secondary' => '#6c757d',
            'success'   => '#198754',
            'info'      => '#0dcaf0',
            'warning'   => '#ffc107',
            'danger'    => '#dc3545',
            'dark'      => '#212529',
        ];

        $request->validate([
            'name'           => 'required|string',
            'office'         => 'required|string',
            'event'          => 'required|string',
            'start'          => 'required|date',
            'end'            => 'required|date|after_or_equal:start',
            'jam_start'      => 'nullable|date_format:H:i',
            'jam_end'        => 'nullable|date_format:H:i',
            'jumlah_peserta' => 'required|integer|min:1',
            'venue'          => 'required|integer|exists:properties,id',
            'request_letter' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:4096',
            'description'    => 'nullable|string',
            'phone_number'   => 'nullable|string',
            'email'          => 'nullable|email', // ← penting
            'affiliation'    => 'required|string',
            'ordered_unit'   => 'required|integer|min:1',
            'total_harga'    => 'required|integer|min:0',
        ], [
            'end.after_or_equal' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
            'ordered_unit.min'   => 'Jumlah unit minimal 1.',
        ]);

        $property    = Properties::findOrFail($request->venue);
        $isFasilitas = strtolower((string) ($property->type ?? '')) === 'fasilitas';

        if ($isFasilitas) {
            $request->validate([
                'jam_start' => ['required', 'date_format:H:i'],
                'jam_end'   => ['required', 'date_format:H:i', 'different:jam_start'],
            ], [
                'jam_start.required' => 'Jam mulai wajib diisi untuk tipe fasilitas.',
                'jam_end.required'   => 'Jam selesai wajib diisi untuk tipe fasilitas.',
                'jam_end.different'  => 'Jam selesai tidak boleh sama dengan jam mulai.',
            ]);
        }

        // Hanya simpan jam untuk tipe fasilitas; selain itu paksa null agar konsisten
        $jamStart = $isFasilitas ? $request->jam_start : null;
        $jamEnd   = $isFasilitas ? $request->jam_end : null;

        try {
            $transaction = DB::transaction(function () use ($request, $colors, $availabilityService, $jamStart, $jamEnd, $isFasilitas) {
                // Lock baris properti untuk mencegah race condition (double booking bersamaan)
                $lockedProperty = Properties::whereKey($request->venue)->lockForUpdate()->firstOrFail();

                $availability = $availabilityService->check(
                    $lockedProperty,
                    $request->start,
                    $request->end,
                    (int) $request->ordered_unit,
                    $jamStart,
                    $jamEnd
                );

                if (!$availability['available']) {
                    $label = $isFasilitas ? 'slot waktu' : 'unit ruangan';
                    $msg   = "Ruangan {$lockedProperty->name} tidak tersedia pada jadwal yang dipilih ({$availability['avail_count']} {$label} tersisa).";
                    throw ValidationException::withMessages(['start' => $msg]);
                }

                // Upload bukti bayar (opsional) — hanya dilakukan setelah lolos cek ketersediaan
                $paymentReceiptPath = $request->hasFile('payment_receipt')
                    ? $request->file('payment_receipt')->store('uploads/payment_receipt', 'public')
                    : null;

                // Upload surat permohonan (opsional)
                $requestLetterPath = $request->hasFile('request_letter')
                    ? $request->file('request_letter')->store('uploads/request_letter', 'public')
                    : null;

                $namePaymentReceipt = $paymentReceiptPath ? basename($paymentReceiptPath) : null;
                $nameRequestLetter  = $requestLetterPath ? basename($requestLetterPath) : null;

                $colorKey = array_rand($colors, 1);

                // SIMPAN TRANSAKSI
                return Transaction::create([
                    'name'            => ucfirst($request->name),
                    'instansi'        => ucfirst($request->office),
                    'kegiatan'        => ucfirst($request->event),
                    'start'           => $request->start,
                    'end'             => $request->end,
                    'jam_start'       => $jamStart,
                    'jam_end'         => $jamEnd,
                    'jumlah_peserta'  => $request->jumlah_peserta,
                    'total_harga'     => $request->total_harga,
                    'color'           => $colors[$colorKey],
                    'property_id'     => $request->venue,
                    'payment_receipt' => $namePaymentReceipt,
                    'request_letter'  => $nameRequestLetter,
                    'description'     => $request->description,
                    'user_id'         => auth()->id(),
                    'email'           => $request->email,
                    'phone_number'    => $request->phone_number,
                    'status'          => 'pending',
                    'affiliation'     => $request->affiliation,
                    'ordered_unit'    => (int) $request->ordered_unit,
                ]);
            });
        } catch (ValidationException $e) {
            return redirect()->back()
                ->withErrors($e->errors())
                ->with('failed', $e->validator->errors()->first())
                ->withInput();
        }

        // === KIRIM EMAIL (kalau pemesan mengisi email) ===
        if ($request->filled('email')) {
            $payload = [
                'user' => auth()->user(),      // atau $transaction->user kalau ada relasi
                'trx'  => $transaction,        // dipakai di emails.transactions_success
            ];

            try {
                Mail::send('emails.transactions_success', ['payload' => $payload], function ($message) use ($request, $transaction) {
                    $message->to($request->email)
                        ->subject('Transaksi Berhasil #' . ($transaction->code ?? $transaction->id));

                    if ($transaction->request_letter) {
                        $path = storage_path('app/public/uploads/request_letter/' . $transaction->request_letter);
                        if (is_file($path)) {
                            $message->attach($path, ['as' => 'surat_permohonan.pdf']);
                        }
                    }
                    if ($transaction->payment_receipt) {
                        $path = storage_path('app/public/uploads/payment_receipt/' . $transaction->payment_receipt);
                        if (is_file($path)) {
                            $message->attach($path, ['as' => 'bukti_bayar.' . pathinfo($path, PATHINFO_EXTENSION)]);
                        }
                    }
                });
            } catch (\Throwable $e) {
                Log::error('Gagal kirim email transaksi: ' . $e->getMessage());
                // lanjut saja, jangan gagalkan booking
            }
        }

        return redirect()->back()->with('success', 'Jadwal berhasil dibuat.');
    }


    public function transactionUpdate(Request $request, $id, PropertyAvailabilityService $availabilityService)
    {
        try {
            // 1) Validasi dasar (tanpa jam)
            $baseRules = [
                'user_id'          => 'required|integer',
                'office'           => 'required|string|max:150',
                'affiliation'      => 'required|string|in:internal_pu,external_pu',
                'phone_number'     => 'required|string|max:20',
                'email'            => 'required|email',
                'event'            => 'required|string|max:255',
                'ordered_unit'     => 'required|integer|min:1',
                'description'      => 'nullable|string',
                'start'            => 'required|date',
                'end'              => 'required|date|after_or_equal:start',
                'jumlah_peserta' => 'nullable|integer|min:1',
                'status'           => 'required|string|in:pending,approved,rejected,waiting_payment,cancelled',
                'rejection_reason' => 'nullable|string|max:255|required_if:status,rejected',
                'total_harga'      => 'required|numeric|min:0',
                'billing_code'     => 'nullable|string',
                'billing_qr'       => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:20480',
                'ruangan_id'       => 'required|exists:properties,id',
                'payment_receipt'  => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:20480',
                'request_letter'   => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:20480',
                'response_letter'  => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:20480',
            ];

            // Validasi dulu supaya bisa baca ruangan_id dengan aman
            $validatedBase = $request->validate($baseRules, [
                'office.max' => 'Nama instansi terlalu panjang (maks 150 karakter).',
            ]);

            // 2) Cek tipe properti dari ruangan_id
            $prop = Properties::findOrFail($validatedBase['ruangan_id']);
            $isFasilitas = strtolower($prop->type) === 'fasilitas';

            // 3) Tambah validasi JAM sesuai tipe
            //    - Kalau fasilitas: wajib isi & format H:i (mendukung normal maupun lintas tengah malam)
            //    - Selain itu: nullable
            $jamRules = $isFasilitas
                ? [
                    'jam_start' => ['required', 'date_format:H:i'],
                    'jam_end'   => ['required', 'date_format:H:i', 'different:jam_start'],
                ]
                : [
                    'jam_start' => ['nullable'],
                    'jam_end'   => ['nullable'],
                ];

            $validatedJam = $request->validate($jamRules, [
                'jam_end.different' => 'Jam selesai tidak boleh sama dengan jam mulai.',
            ]);

            // Gabungkan
            $validated = array_merge($validatedBase, $validatedJam);

            DB::transaction(function () use ($request, $validated, $id, $isFasilitas, $availabilityService) {
                $transaction = Transaction::findOrFail($id);

                // 4) Set nilai JAM:
                //    - Jika fasilitas → pakai input (fallback ke lama jika perlu)
                //    - Jika bukan fasilitas → null-kan pasti
                $jamStart = $isFasilitas ? ($validated['jam_start'] ?? $transaction->jam_start) : null;
                $jamEnd   = $isFasilitas ? ($validated['jam_end']   ?? $transaction->jam_end)   : null;

                // 5) Validasi anti-bentrok saat status masuk kategori aktif (waiting_payment / approved)
                if ($availabilityService->isBlockingStatus($validated['status'])) {
                    $lockedProperty = Properties::whereKey($validated['ruangan_id'])->lockForUpdate()->firstOrFail();

                    $availability = $availabilityService->check(
                        $lockedProperty,
                        $validated['start'],
                        $validated['end'],
                        (int) $validated['ordered_unit'],
                        $jamStart,
                        $jamEnd,
                        (int) $transaction->id
                    );

                    if (!$availability['available']) {
                        $label = $isFasilitas ? 'slot waktu' : 'unit ruangan';
                        throw ValidationException::withMessages([
                            'status' => "Gagal menyimpan: ruangan {$lockedProperty->name} bentrok dengan transaksi lain yang sudah disetujui / menunggu pembayaran pada jadwal tersebut ({$availability['avail_count']} {$label} tersisa).",
                        ]);
                    }
                }

                // === File lama (fallback) ===
                $paymentReceipt  = $request->old_payment_receipt ?? $transaction->payment_receipt;
                $requestLetter   = $request->old_request_letter  ?? $transaction->request_letter;
                $responseLetter  = $request->old_response_letter ?? $transaction->response_letter;
                $billingQr       = $request->old_billing_qr      ?? $transaction->billing_qr;
                $billingCode     = $transaction->billing_code;
                $rejectionReason = $transaction->rejection_reason;

                if ($request->hasFile('payment_receipt')) {
                    $paymentReceipt = basename($request->file('payment_receipt')->store('uploads/payment_receipt', 'public'));
                }
                if ($request->hasFile('request_letter')) {
                    $requestLetter = basename($request->file('request_letter')->store('uploads/request_letter', 'public'));
                }
                if ($request->hasFile('response_letter')) {
                    $responseLetter = basename($request->file('response_letter')->store('uploads/response_letter', 'public'));
                }
                if ($request->hasFile('billing_qr')) {
                    $billingQr = basename($request->file('billing_qr')->store('uploads/billing_qr', 'public'));
                }
                if (!empty($validated['billing_code'])) {
                    $billingCode = $validated['billing_code'];
                }

                if ($validated['status'] === 'rejected') {
                    $rejectionReason = $validated['rejection_reason'] ?? null;
                } elseif (!empty($validated['rejection_reason'])) {
                    $rejectionReason = $validated['rejection_reason'];
                }

                $updated = $transaction->update([
                    'user_id'          => $validated['user_id'],
                    'instansi'         => ucwords($validated['office']),
                    'kegiatan'         => ucwords($validated['event']),
                    'property_id'      => $validated['ruangan_id'],
                    'description'      => $validated['description'] ?? null,
                    'status'           => $validated['status'],
                    'rejection_reason' => $rejectionReason,
                    'billing_code'     => $billingCode,
                    'billing_qr'       => $billingQr,
                    // pastikan format date input sudah YYYY-MM-DD di Blade
                    'start'            => $validated['start'],
                    'end'              => $validated['end'],
                    'jam_start'        => $jamStart,
                    'jam_end'          => $jamEnd,
                    'jumlah_peserta' => $validated['jumlah_peserta'] ?? $transaction->jumlah_peserta,
                    'total_harga'      => $validated['total_harga'],
                    'phone_number'     => $validated['phone_number'],
                    'email'            => $validated['email'],
                    'affiliation'      => $validated['affiliation'],
                    'ordered_unit'     => $validated['ordered_unit'],
                    'payment_receipt'  => $paymentReceipt,
                    'request_letter'   => $requestLetter,
                    'response_letter'  => $responseLetter,
                ]);

                if (!$updated) {
                    throw new \RuntimeException('Tidak ada perubahan data.');
                }
            });

            return back()->with('success', 'Transaksi berhasil diperbarui.');
        } catch (ValidationException $e) {
            return back()
                ->withErrors($e->errors())
                ->with('failed', $e->validator->errors()->first() ?: 'Gagal memperbarui transaksi. Periksa form yang disorot.')
                ->withInput();
        } catch (\Throwable $e) {
            Log::error('Transaction update failed', ['id' => $id, 'error' => $e->getMessage()]);
            return back()
                ->with('failed', 'Gagal memperbarui transaksi. Silakan coba lagi.')
                ->withInput();
        }
    }





    public function ruangan_detail()
    {
        $user = auth()->user();

        $txQuery = Transaction::query()
            ->with([

                'properties:id,name,type,capacity,price,unit,image_path',
                'properties.kamar' => function ($q) {
                    $q->select('id', 'properties_id', 'nama_kamar', 'kapasitas', 'lantai')
                        ->orderBy('lantai')
                        ->orderBy('nama_kamar');
                },


                'detailKamars.kamar:id,nama_kamar,kapasitas,lantai,properties_id',
                'detailKamars.penghunis:id,detail_kamar_transaction_id,nama_penghuni',
            ])
            ->latest();


        if (!$user || $user->role !== 'admin') {
            $txQuery->where('user_id', $user?->id);
        }

        $transactions = $txQuery->get();


        $transactions->each(function ($t) {
            $floors = collect($t->properties?->kamar ?? [])
                ->filter(fn($k) => isset($k->lantai) && $k->lantai !== '' && (int)$k->lantai !== 0)
                ->groupBy(fn($k) => (string) $k->lantai);

            $t->setAttribute('floors', $floors);
        });

        $ruangan = Properties::with([
            'kamar' => function ($q) {
                $q->select('id', 'properties_id', 'nama_kamar', 'kapasitas', 'lantai')
                    ->orderBy('lantai')
                    ->orderBy('nama_kamar');
            }
        ])->get();

        $ruangan->transform(function ($r) {
            if (!in_array($r->type, ['asrama', 'paviliun'])) {
                $r->setRelation('kamar', collect());
            }
            return $r;
        });

        return redirect()->back()->with('transactions', 'ruangan');
    }








    public function ruangan_destroy()
    {
        $ids = explode(',', request()->selected);
        Transaction::destroy($ids);
        // arilmubin
        return redirect()->back()->with('success', 'Transaksi berhasil dihapus');
    }

    public function ruangan_export()
    {
        $now = now()->toDateString();
        return Excel::download(new RuanganExports, "$now-rekap-ruangan.xlsx");
    }
    // public function ruangan_export_matrix(Request $request)
    // {
    //     // startMonth opsional. Default: bulan ini (format YYYY-MM)
    //     $startMonth = $request->input('start_month', now()->format('Y-m'));

    //     $start = Carbon::parse($startMonth . '-01')->startOfMonth();

    //     // jumlah bulan yang ingin dibuat sheet-nya
    //     $months = 3; // bulan ini + 2 bulan ke depan

    //     $fname = 'rekap-ruangan-matrix_' . $start->format('Ym') . '_+' . ($months - 1) . 'bulan.xlsx';
    //     return Excel::download(new RuanganMultiMonthExport($start, $months), $fname);
    // }
    public function ruangan_export_matrix(Request $request)
    {
        // Format input: YYYY-MM (contoh: 2025-09)
        $validator = Validator::make($request->all(), [
            'start_month' => ['nullable', 'regex:/^\d{4}\-\d{2}$/'],
            'end_month'   => ['nullable', 'regex:/^\d{4}\-\d{2}$/'],
        ]);

        if ($validator->fails()) {
            return back()->with('error', 'Format bulan harus YYYY-MM');
        }

        // Default jika kosong: bulan ini
        $startMonthStr = $request->input('start_month', now()->format('Y-m'));
        $endMonthStr   = $request->input('end_month',   now()->format('Y-m'));

        $start = Carbon::createFromFormat('Y-m-d', $startMonthStr . '-01')->startOfMonth();
        $end   = Carbon::createFromFormat('Y-m-d', $endMonthStr . '-01')->endOfMonth();

        // Jika user kebalik (end < start) → tukar
        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()];
        }

        // Hitung jumlah bulan inklusif
        $months = ($start->year * 12 + $start->month);
        $monthe = ($end->year   * 12 + $end->month);
        $count  = ($monthe - $months) + 1; // inklusif

        // (Opsional) path template kalau mau
        $templatePath = null; // storage_path('app/templates/ruangan-matrix-template.xlsx');

        // Nama file: rekap-ruangan-matrix_2025-09_s.d._2025-12.xlsx
        $fname = sprintf(
            'rekap-ruangan-matrix_%s_s.d._%s.xlsx',
            $start->format('Y-m'),
            $end->format('Y-m')
        );

        return Excel::download(new RuanganMultiMonthExport($start, $count, $templatePath), $fname);
    }

    public function ruangan_matrix_preview(Request $request)
    {
        Validator::make($request->all(), [
            'start_month' => ['nullable', 'regex:/^\d{4}\-\d{2}$/'],
            'end_month'   => ['nullable', 'regex:/^\d{4}\-\d{2}$/'],
        ])->validate();

        $startMonthStr = $request->input('start_month', now()->format('Y-m'));
        $endMonthStr   = $request->input('end_month',   now()->format('Y-m'));

        $start = Carbon::createFromFormat('Y-m-d', $startMonthStr . '-01')->startOfMonth();
        $end   = Carbon::createFromFormat('Y-m-d', $endMonthStr . '-01')->endOfMonth();

        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()];
            [$startMonthStr, $endMonthStr] = [$start->format('Y-m'), $end->format('Y-m')];
        }

        $properties = Properties::orderBy('name')->get(['id', 'name']);

        $dates = collect();
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $dates->push($cursor->copy());
            $cursor->addDay();
        }

        $matrix = [];
        foreach ($dates as $date) {
            $matrix[$date->toDateString()] = [];
        }

        $transactions = Transaction::select('name', 'instansi', 'kegiatan', 'start', 'end', 'phone_number', 'property_id')
            ->where('status', 'approved')
            ->whereDate('start', '<=', $end->toDateString())
            ->whereDate('end',   '>=', $start->toDateString())
            ->orderBy('start')
            ->get();

        $propIds = $properties->pluck('id')->all();
        $totals = array_fill_keys($propIds, 0);

        foreach ($transactions as $tx) {
            if (!isset($totals[$tx->property_id])) {
                continue;
            }

            $txStart = Carbon::parse($tx->start)->max($start);
            $txEnd   = Carbon::parse($tx->end)->min($end);

            if ($txEnd->lt($txStart)) {
                continue;
            }

            $entry = [
                'kegiatan' => trim((string) $tx->kegiatan),
                'instansi' => trim((string) $tx->instansi),
                'name' => trim((string) $tx->name),
                'phone' => trim((string) $tx->phone_number),
                'range' => $txStart->format('d M Y') . ' - ' . $txEnd->format('d M Y'),
            ];

            $day = $txStart->copy();
            while ($day->lte($txEnd)) {
                $ymd = $day->toDateString();

                if (!isset($matrix[$ymd][$tx->property_id])) {
                    $matrix[$ymd][$tx->property_id] = [];
                }

                $matrix[$ymd][$tx->property_id][] = $entry;

                $day->addDay();
            }
        }

        foreach ($matrix as $perDay) {
            foreach ($perDay as $propId => $entries) {
                if (!empty($entries)) {
                    $totals[$propId] = ($totals[$propId] ?? 0) + 1;
                }
            }
        }

        $maxTotal = count($totals) ? max($totals) : 0;

        $data = [
            'properties' => $properties,
            'dates' => $dates,
            'matrix' => $matrix,
            'totals' => $totals,
            'maxTotal' => $maxTotal,
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'filters' => [
                'start_month' => $startMonthStr,
                'end_month' => $endMonthStr,
            ],
        ];

        if ($request->ajax()) {
            $html = view('admin.transactions.matrix_panel', $data + ['mode' => 'embed'])->render();
            return response()->json(['html' => $html]);
        }
        return view('admin.transactions.index', [
            'transactions' => collect(),
            'ruangan' => collect(),
            'matrixData' => $data,
            'matrixMode' => 'page',
            'showMatrixOnly' => true,
        ]);
    }

    public function exportRuanganSimple(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'start_month' => ['nullable', 'regex:/^\d{4}\-\d{2}$/'],
            'end_month'   => ['nullable', 'regex:/^\d{4}\-\d{2}$/'],
        ]);

        if ($validator->fails()) {
            return back()->with('failed', 'Format bulan harus YYYY-MM');
        }

        $startMonthStr = $request->input('start_month', now()->format('Y-m'));
        $endMonthStr   = $request->input('end_month',   now()->format('Y-m'));

        $start = Carbon::createFromFormat('Y-m-d', $startMonthStr . '-01')->startOfMonth();
        $end   = Carbon::createFromFormat('Y-m-d', $endMonthStr   . '-01')->endOfMonth();

        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()];
        }

        $fname = sprintf(
            'rekap-ruangan_%s_s.d._%s.xlsx',
            $start->format('Y-m'),
            $end->format('Y-m')
        );

        return Excel::download(new RuanganSimpleExport($start, $end), $fname);
    }



    /* ========================================================
                   $$\                           $$\                     
                   $$ |                          $$ |                    
 $$$$$$$\ $$$$$$\  $$ | $$$$$$\  $$$$$$$\   $$$$$$$ | $$$$$$\   $$$$$$\  
$$  _____|\____$$\ $$ |$$  __$$\ $$  __$$\ $$  __$$ | \____$$\ $$  __$$\ 
$$ /      $$$$$$$ |$$ |$$$$$$$$ |$$ |  $$ |$$ /  $$ | $$$$$$$ |$$ |  \__|
$$ |     $$  __$$ |$$ |$$   ____|$$ |  $$ |$$ |  $$ |$$  __$$ |$$ |      
\$$$$$$$\\$$$$$$$ |$$ |\$$$$$$$\ $$ |  $$ |\$$$$$$$ |\$$$$$$$ |$$ |      
 \_______|\_______|\__| \_______|\__|  \__| \_______| \_______|\__|      
================================================================== */

    // public function calendar()
    // {
    //     $propreties = Properties::all();
    //     // $events = Transaction::all();

    //     // $events = $events->map(function ($item) {
    //     //     return [
    //     //         'title' => $item->kegiatan,
    //     //         'venue' => $item->properties->name,
    //     //         'start' => $item->start,
    //     //         'end' => $item->end,
    //     //         'color' => $item->color,
    //     //     ];
    //     // });

    //     return view('calendar', [
    //         // 'events' => $events,
    //         'properties' => $propreties,
    //     ]);
    // }
    public function calendar()
    {
        $properties = Properties::whereHas('transactions', function ($q) {
            $q->where('status', 'approved');
        })->get();

        return view('calendar', [
            'properties' => $properties,
        ]);
    }




    public function events()
    {
        $events = Transaction::where('status', 'approved')
            ->get();

        $events = $events->map(function ($item) {
            return [
                'title' => $item->properties->name . ' - ' . $item->kegiatan,
                'venue' => $item->properties->id,
                'start' => $item->start,
                'end' => date('Y-m-d', strtotime($item->end . ' +1 day')),
                'color' => $item->color,
                // 'url' => '/transactions/' . $item->id . '/detail',
            ];
        });


        return response()->json($events);
    }



    // new admin — ringan: data tabel diambil via DataTables Server-Side AJAX (/transactions/data)
    public function transactionsAsAdmin()
    {
        $ruangan = Properties::query()
            ->select('id', 'name', 'type', 'capacity', 'price', 'unit')
            ->orderBy('name')
            ->get();

        return view('admin.transactions.index', [
            'ruangan'        => $ruangan,
            'matrixData'     => null,
            'matrixMode'     => 'embed',
            'showMatrixOnly' => false,
        ]);
    }

    /**
     * DataTables Server-Side JSON endpoint untuk tabel transaksi admin.
     */
    public function transactionsAsAdminData(Request $request)
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'supervisor'], true), 403);

        $draw      = max(0, (int) $request->input('draw', 0));
        $start     = max(0, (int) $request->input('start', 0));
        $rawLength = (int) $request->input('length', 10);
        $length    = $rawLength < 1 ? 10 : min($rawLength, 100);

        $search = trim((string) data_get($request->input('search'), 'value', ''));
        if (mb_strlen($search) > 150) {
            $search = mb_substr($search, 0, 150);
        }

        $allowedStatuses = ['pending', 'waiting_payment', 'approved', 'rejected', 'cancelled'];
        $statusFilter    = strtolower(trim((string) $request->input('status', '')));
        if (!in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = '';
        }

        $recordsTotal = Transaction::count();

        $query = Transaction::query()
            ->leftJoin('properties', 'properties.id', '=', 'transactions.property_id')
            ->select([
                'transactions.id',
                'transactions.name',
                'transactions.instansi',
                'transactions.kegiatan',
                'transactions.start',
                'transactions.end',
                'transactions.status',
                'transactions.affiliation',
                'transactions.billing_qr',
                'transactions.property_id',
                'transactions.created_at',
                'properties.name as property_name',
                'properties.type as property_type',
            ]);

        if ($statusFilter !== '') {
            $query->where('transactions.status', $statusFilter);
        }

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';

            // Petakan kata kunci status bahasa Indonesia agar pencarian teks terasa natural
            $statusKeywordMap = [
                'disetujui'           => 'approved',
                'menunggu pembayaran' => 'waiting_payment',
                'menunggu'            => 'pending',
                'ditolak'             => 'rejected',
                'dibatalkan'          => 'cancelled',
            ];
            $matchedStatuses = [];
            $lowerSearch     = mb_strtolower($search);
            foreach ($statusKeywordMap as $label => $code) {
                if (str_contains($label, $lowerSearch)) {
                    $matchedStatuses[] = $code;
                }
            }

            $query->where(function ($q) use ($like, $matchedStatuses) {
                $q->where('transactions.name', 'like', $like)
                    ->orWhere('transactions.instansi', 'like', $like)
                    ->orWhere('transactions.kegiatan', 'like', $like)
                    ->orWhere('transactions.start', 'like', $like)
                    ->orWhere('transactions.end', 'like', $like)
                    ->orWhere('transactions.status', 'like', $like)
                    ->orWhere('properties.name', 'like', $like);

                if (!empty($matchedStatuses)) {
                    $q->orWhereIn('transactions.status', $matchedStatuses);
                }
            });
        }

        $recordsFiltered = (clone $query)->count('transactions.id');

        // Sorting aman menggunakan whitelist kolom
        $sortableColumns = [
            'name'          => 'transactions.name',
            'instansi'      => 'transactions.instansi',
            'kegiatan'      => 'transactions.kegiatan',
            'property_name' => 'properties.name',
            'start'         => 'transactions.start',
            'status'        => 'transactions.status',
            'created_at'    => 'transactions.created_at',
        ];

        $orderApplied = false;
        $orderInput   = $request->input('order', []);
        $columnsInput = $request->input('columns', []);

        if (is_array($orderInput) && !empty($orderInput)) {
            $firstOrder = $orderInput[0] ?? null;
            $colIdx     = isset($firstOrder['column']) ? (int) $firstOrder['column'] : -1;
            $dir        = strtolower((string) ($firstOrder['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
            $colName    = (string) data_get($columnsInput, "{$colIdx}.name", '');

            if (isset($sortableColumns[$colName])) {
                $query->orderBy($sortableColumns[$colName], $dir)
                    ->orderByDesc('transactions.id');
                $orderApplied = true;
            }
        }

        if (!$orderApplied) {
            $query->orderByDesc('transactions.created_at')
                ->orderByDesc('transactions.id');
        }

        $rows = $query->skip($start)->take($length)->get();

        $data = $rows->map(function ($t) {
            $startDate = $t->start ? Carbon::parse($t->start)->format('Y-m-d') : '-';
            $endDate   = $t->end ? Carbon::parse($t->end)->format('Y-m-d') : '-';
            $propType  = strtolower((string) ($t->property_type ?? ''));

            return [
                'id'               => (int) $t->id,
                'name'             => (string) ($t->name ?? ''),
                'instansi'         => ucfirst((string) ($t->instansi ?? '')),
                'kegiatan'         => (string) ($t->kegiatan ?? ''),
                'property_name'    => (string) ($t->property_name ?? '-'),
                'property_type'    => $propType,
                'start'            => $startDate,
                'end'              => $endDate,
                'status'           => (string) ($t->status ?? ''),
                'affiliation'      => (string) ($t->affiliation ?? ''),
                'has_billing'      => !empty($t->billing_qr),
                'can_add_penghuni' => $t->status === 'approved' && in_array($propType, ['asrama', 'paviliun'], true),
            ];
        })->values();

        return response()->json([
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ]);
    }

    /**
     * Mengembalikan detail 1 transaksi (JSON) untuk mengisi modal Detail/Edit secara lazy-load.
     */
    public function transactionDetailJson($id)
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'supervisor'], true), 403);

        $t = Transaction::with('properties:id,name,type,capacity,price,unit')
            ->findOrFail($id);

        $jamStart = $t->jam_start ? Carbon::parse($t->jam_start)->format('H:i') : '';
        $jamEnd   = $t->jam_end ? Carbon::parse($t->jam_end)->format('H:i') : '';

        return response()->json([
            'id'                  => (int) $t->id,
            'user_id'             => (int) $t->user_id,
            'name'                => (string) ($t->name ?? ''),
            'instansi'            => (string) ($t->instansi ?? ''),
            'affiliation'         => (string) ($t->affiliation ?? ''),
            'phone_number'        => (string) ($t->phone_number ?? ''),
            'email'               => (string) ($t->email ?? ''),
            'total_harga'         => (int) ($t->total_harga ?? 0),
            'kegiatan'            => (string) ($t->kegiatan ?? ''),
            'ordered_unit'        => (int) ($t->ordered_unit ?? 1),
            'jumlah_peserta'      => $t->jumlah_peserta !== null ? (int) $t->jumlah_peserta : '',
            'description'         => (string) ($t->description ?? ''),
            'property_id'         => (int) $t->property_id,
            'property_name'       => (string) ($t->properties?->name ?? ''),
            'property_type'       => strtolower((string) ($t->properties?->type ?? '')),
            'start'               => $t->start ? Carbon::parse($t->start)->format('Y-m-d') : '',
            'end'                 => $t->end ? Carbon::parse($t->end)->format('Y-m-d') : '',
            'jam_start'           => $jamStart,
            'jam_end'             => $jamEnd,
            'payment_receipt'     => $t->payment_receipt,
            'payment_receipt_url' => $t->payment_receipt ? asset('storage/uploads/payment_receipt/' . $t->payment_receipt) : null,
            'billing_qr'          => $t->billing_qr,
            'billing_qr_url'      => $t->billing_qr ? asset('storage/uploads/billing_qr/' . $t->billing_qr) : null,
            'status'              => (string) ($t->status ?? 'pending'),
            'rejection_reason'    => (string) ($t->rejection_reason ?? ''),
            'update_url'          => route('transactions.update', $t->id),
        ]);
    }

    /**
     * Mengembalikan daftar kamar terkelompok per lantai (JSON) untuk modal Tambah Penghuni secara on-demand.
     */
    public function transactionRoomsJson($id)
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'supervisor'], true), 403);

        $t = Transaction::with([
            'properties:id,name,type',
            'properties.kamar' => function ($q) {
                $q->select('id', 'properties_id', 'nama_kamar', 'kapasitas', 'lantai')
                    ->orderBy('lantai')
                    ->orderBy('nama_kamar');
            },
        ])->findOrFail($id);

        $floors = collect($t->properties?->kamar ?? [])
            ->filter(fn($k) => isset($k->lantai) && $k->lantai !== '' && (int) $k->lantai !== 0)
            ->groupBy(fn($k) => (string) $k->lantai)
            ->map(function ($rooms, $lantai) {
                return [
                    'lantai' => (string) $lantai,
                    'rooms'  => $rooms->map(fn($k) => [
                        'id'         => (int) $k->id,
                        'nama_kamar' => (string) $k->nama_kamar,
                        'kapasitas'  => (int) ($k->kapasitas ?? 1),
                        'lantai'     => (string) $k->lantai,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'transaction' => [
                'id'            => (int) $t->id,
                'name'          => (string) ($t->name ?? ''),
                'property_name' => (string) ($t->properties?->name ?? ''),
                'ordered_unit'  => (int) ($t->ordered_unit ?? 1),
                'start'         => $t->start ? Carbon::parse($t->start)->format('Y-m-d') : '',
                'end'           => $t->end ? Carbon::parse($t->end)->format('Y-m-d') : '',
            ],
            'floors' => $floors,
        ]);
    }

    public function cancel_transaction($id)
    {
        $transaction = Transaction::findOrFail($id);
        $transaction->status = 'cancelled';
        $transaction->save();

        return redirect()->back()->with('success', 'Transaksi berhasil dibatalkan');
    }

    public function generateRequestLetterPdf($id)
    {
        $t = Transaction::with('properties')->findOrFail($id);
        $statusMap = [
            'approved'        => ['label' => 'APPROVED',        'class' => 'approved'],
            'pending'         => ['label' => 'PENDING',          'class' => 'pending'],
            'rejected'        => ['label' => 'REJECTED',         'class' => 'rejected'],
            'waiting_payment' => ['label' => 'MENUNGGU PEMBAYARAN', 'class' => 'waiting-payment'],
            'cancelled'       => ['label' => 'DIBATALKAN',       'class' => 'cancelled'],
        ];

        $statusKey  = strtolower(trim($t->status ?? ''));
        $statusInfo = $statusMap[$statusKey] ?? [
            'label' => strtoupper($t->status ?? '-'),
            'class' => 'unknown',
        ];

        $pdf = Pdf::loadView('pdf.request_letter', [
            't'          => $t,
            'statusInfo' => $statusInfo,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("E-Ticket-#{$t->id}.pdf");
    }
}
