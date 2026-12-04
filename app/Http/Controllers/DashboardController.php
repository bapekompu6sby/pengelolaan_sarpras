<?php

namespace App\Http\Controllers;


use Carbon\Carbon;

use App\Models\Properties;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Exports\PropertyUsageExport;
use Maatwebsite\Excel\Facades\Excel;

class DashboardController extends Controller
{

    public function bukuPanduan()
    {
        return view('components.user_guide');
    }
    /**
     * Hitung ringkasan ketersediaan ruangan per hari ini (hanya properti aktif status = 'ative')
     * dan daftar kegiatan approved yang sedang berlangsung hari ini.
     */
    private function getTodayDashboardSummary(string $today): array
    {
        $types = ['aula', 'kelas', 'asrama', 'paviliun', 'fasilitas'];

        // 1) Total unit per tipe (hanya properti aktif)
        $stockByType = Properties::query()
            ->where('status', 'ative')
            ->selectRaw('LOWER(type) as prop_type, COALESCE(SUM(COALESCE(unit, 0)), 0) as total_unit, COUNT(*) as total_rooms')
            ->groupByRaw('LOWER(type)')
            ->get()
            ->keyBy('prop_type');

        // 2) Total unit terpakai hari ini (transaksi approved pada properti aktif)
        $usedByType = Transaction::query()
            ->join('properties', 'properties.id', '=', 'transactions.property_id')
            ->where('properties.status', 'ative')
            ->where('transactions.status', 'approved')
            ->whereDate('transactions.start', '<=', $today)
            ->whereDate('transactions.end', '>=', $today)
            ->selectRaw('LOWER(properties.type) as prop_type, COALESCE(SUM(GREATEST(COALESCE(transactions.ordered_unit, 1), 1)), 0) as used_unit')
            ->groupByRaw('LOWER(properties.type)')
            ->get()
            ->keyBy('prop_type');

        $roomStats = [];
        foreach ($types as $type) {
            $stock = (int) ($stockByType[$type]->total_unit ?? 0);
            $rooms = (int) ($stockByType[$type]->total_rooms ?? 0);
            $used  = (int) ($usedByType[$type]->used_unit ?? 0);
            $avail = max(0, $stock - $used);
            $pct   = $stock > 0 ? min(100, (int) round(($used / $stock) * 100)) : 0;

            $roomStats[$type] = [
                'stock'         => $stock,
                'rooms'         => $rooms,
                'occupied'      => $used,
                'available'     => $avail,
                'occupancy_pct' => $pct,
            ];
        }

        // 3) Daftar kegiatan approved hari ini (eager load properties untuk hindari N+1)
        $eventsQuery = Transaction::query()
            ->with('properties:id,name,type')
            ->where('status', 'approved')
            ->whereDate('start', '<=', $today)
            ->whereDate('end', '>=', $today);

        $todayEventCount = (clone $eventsQuery)->count();
        $events = $eventsQuery
            ->orderByDesc('start')
            ->orderByDesc('id')
            ->take(10)
            ->get();

        return [
            'todayLabel'            => Carbon::parse($today, 'Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y'),
            'roomStats'             => $roomStats,
            'todayEventCount'       => $todayEventCount,
            'events'                => $events,
            // Pertahankan key lama untuk kompatibilitas backward
            'aulaStock'             => $roomStats['aula']['stock'],
            'availableAula'         => $roomStats['aula']['available'],
            'aulaNotAvailable'      => $roomStats['aula']['occupied'],
            'kelasStock'            => $roomStats['kelas']['stock'],
            'availableKelas'        => $roomStats['kelas']['available'],
            'kelasNotAvailable'     => $roomStats['kelas']['occupied'],
            'asramaStock'           => $roomStats['asrama']['stock'],
            'availableAsrama'       => $roomStats['asrama']['available'],
            'asramaNotAvailable'    => $roomStats['asrama']['occupied'],
            'paviliunStock'         => $roomStats['paviliun']['stock'],
            'availablePaviliun'     => $roomStats['paviliun']['available'],
            'paviliunNotAvailable'  => $roomStats['paviliun']['occupied'],
            'fasilitasStock'        => $roomStats['fasilitas']['stock'],
            'availableFasilitas'    => $roomStats['fasilitas']['available'],
            'fasilitasNotAvailable' => $roomStats['fasilitas']['occupied'],
        ];
    }

    public function index()
    {
        $today = now('Asia/Jakarta')->toDateString();

        return view('welcome', $this->getTodayDashboardSummary($today));
    }

    // tabel kegiatan
    public function tabelKegiatan()
    {

        $today = now('Asia/Jakarta')->toDateString();

        $events = Transaction::where('status', 'approved')
            ->where(function ($q) use ($today) {
                $q->where(function ($q2) use ($today) {

                    $q2->where('start', '<=', $today)
                        ->where('end', '>=', $today);
                });
            })
            ->orderBy('start', 'desc')
            ->take(10)
            ->get();



        return view('tabel_kegiatan', [
            'events' => $events,
        ]);
    }

    public function show_event()
    {
        $today = now('Asia/Jakarta')->toDateString();

        $events = Transaction::where('status', 'approved')
            ->where(function ($q) use ($today) {
                $q->where(function ($q2) use ($today) {

                    $q2->where('start', '<=', $today)
                        ->where('end', '>=', $today);
                });
            })
            ->orderBy('start', 'desc')
            ->take(10)
            ->get();

        return response()->json($events);
    }

    public function dashboardAdmin(Request $request)
    {
        // ====== FILTERS ======
        $useRange = $request->has('use_range') && (string)$request->input('use_range') === '1';
        $year  = (int) $request->input('year', now()->year);
        $month = (int) $request->input('month', 0); // 0 = semua bulan

        // ====== Tahun (fallback 5 tahun terakhir) ======
        $years = Transaction::query()
            ->selectRaw('YEAR(`start`) as y')
            ->whereNotNull('start')
            ->distinct()
            ->orderByDesc('y')
            ->pluck('y')
            ->toArray();

        if (empty($years)) {
            $yNow  = now()->year;
            $years = range($yNow, $yNow - 4);
        }

        // ====== Formatter aman (tanpa locale) ======
        $fmtMY = fn($c) => $c->format('F Y');

        // ====== PERIODE HITUNG ======
        if ($useRange) {
            $startMonthStr = $request->input('start_month');
            if (!$startMonthStr || !preg_match('/^\d{4}-\d{2}$/', $startMonthStr)) {
                $startMonthStr = now()->format('Y-m');
            }

            $endMonthStr = $request->input('end_month', $startMonthStr);
            $startMonth = \Carbon\Carbon::createFromFormat('Y-m', $startMonthStr)->startOfMonth();
            $endMonth   = \Carbon\Carbon::createFromFormat('Y-m', $endMonthStr)->endOfMonth();

            // Tukar kalau kebalik
            if ($endMonth->lt($startMonth)) {
                [$startMonth, $endMonth] = [$endMonth->copy()->startOfMonth(), $startMonth->copy()->endOfMonth()];
            }

            $periodStart = $startMonth->copy()->startOfDay();
            $periodEnd   = $endMonth->copy()->endOfDay();

            $periodLabel = $startMonth->isSameMonth($endMonth)
                ? $fmtMY($startMonth)
                : $fmtMY($startMonth) . ' – ' . $fmtMY($endMonth);

            $month = 0;
            $year  = $startMonth->year;
        } else {
            if ($month >= 1 && $month <= 12) {
                $periodStart = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
                $periodEnd   = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->endOfDay();
                $periodLabel = $fmtMY($periodStart);
            } else {
                $periodStart = \Carbon\Carbon::create($year, 1, 1)->startOfDay();
                $periodEnd   = \Carbon\Carbon::create($year, 12, 31)->endOfDay();
                $periodLabel = 'Jan–Des ' . $year;
            }
        }

        // ====== MASTER PROPERTIES ======
        $typesWanted = ['aula', 'paviliun', 'kelas', 'asrama', 'fasilitas'];

        $props = DB::table('properties')
            ->selectRaw('LOWER(`type`) as prop_type, `id`, `name`')
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->groupBy('prop_type');

        $charts = [];
        foreach ($typesWanted as $t) {
            $labels = ($props->has($t) ? $props[$t]->pluck('name')->all() : []);
            $ids    = ($props->has($t) ? $props[$t]->pluck('id')->all()   : []);
            $charts[$t] = [
                'labels' => $labels,
                'ids'    => $ids,
                'data'   => array_fill(0, count($labels), 0),
            ];
        }

        // ====== HITUNG HARI TERPESAN (clamp ke rentang periode agar transaksi lintas bulan/tahun akurat) ======
        $pStartStr = $periodStart->toDateString();
        $pEndStr   = $periodEnd->toDateString();

        $counts = Transaction::query()
            ->join('properties', 'properties.id', '=', 'transactions.property_id')
            ->where('transactions.status', 'approved')
            ->whereDate('transactions.start', '<=', $pEndStr)
            ->whereDate('transactions.end', '>=', $pStartStr)
            ->selectRaw("
                LOWER(properties.type) as prop_type,
                properties.id as property_id,
                SUM(
                    CASE
                        WHEN LEAST(DATE(transactions.`end`), ?) < GREATEST(DATE(transactions.`start`), ?) THEN 0
                        ELSE DATEDIFF(LEAST(DATE(transactions.`end`), ?), GREATEST(DATE(transactions.`start`), ?)) + 1
                    END
                ) as total_days
            ", [$pEndStr, $pStartStr, $pEndStr, $pStartStr])
            ->groupBy(DB::raw('LOWER(properties.type)'), DB::raw('properties.id'))
            ->get();


        foreach ($counts as $row) {
            $t = $row->prop_type;
            if (!isset($charts[$t])) continue;
            $idx = array_search((int)$row->property_id, $charts[$t]['ids'], true);
            if ($idx !== false) {
                $charts[$t]['data'][$idx] = (int) $row->total_days;
            }
        }

        foreach ($charts as $k => $v) unset($charts[$k]['ids']);

        // ====== DATA TAMBAHAN & RINGKASAN HARI INI ======
        $items = Transaction::with('properties:id,name,type')
            ->where('status', 'approved')
            ->latest('start')
            ->take(10)
            ->get();

        $today        = now('Asia/Jakarta')->toDateString();
        $todaySummary = $this->getTodayDashboardSummary($today);

        // ====== REKAP PER BULAN / PIVOT (akurat untuk transaksi lintas bulan & lintas tahun) ======
        $pivotYear  = (int) $request->input('pivot_year', now('Asia/Jakarta')->year);
        $yearStart  = Carbon::create($pivotYear, 1, 1)->toDateString();
        $yearEnd    = Carbon::create($pivotYear, 12, 31)->toDateString();

        $monthCols = [
            1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr',
            5 => 'mei', 6 => 'jun', 7 => 'jul', 8 => 'agu',
            9 => 'sep', 10 => 'okt', 11 => 'nov', 12 => 'des',
        ];

        $selectParts = ['p.name as properti', 'LOWER(p.type) as jenis'];
        $bindings    = [];

        foreach ($monthCols as $m => $alias) {
            $mStart = Carbon::create($pivotYear, $m, 1)->toDateString();
            $mEnd   = Carbon::create($pivotYear, $m, 1)->endOfMonth()->toDateString();
            $selectParts[] = "COALESCE(SUM(CASE WHEN t.id IS NOT NULL AND LEAST(DATE(t.end), ?) >= GREATEST(DATE(t.start), ?) THEN DATEDIFF(LEAST(DATE(t.end), ?), GREATEST(DATE(t.start), ?)) + 1 ELSE 0 END), 0) as {$alias}";
            array_push($bindings, $mEnd, $mStart, $mEnd, $mStart);
        }

        $selectParts[] = 'COALESCE(SUM(CASE WHEN t.id IS NOT NULL AND LEAST(DATE(t.end), ?) >= GREATEST(DATE(t.start), ?) THEN DATEDIFF(LEAST(DATE(t.end), ?), GREATEST(DATE(t.start), ?)) + 1 ELSE 0 END), 0) as total';
        array_push($bindings, $yearEnd, $yearStart, $yearEnd, $yearStart);

        $rekapBulanan = DB::table('properties as p')
            ->leftJoin('transactions as t', function ($join) use ($yearStart, $yearEnd) {
                $join->on('p.id', '=', 't.property_id')
                    ->where('t.status', '=', 'approved')
                    ->whereDate('t.start', '<=', $yearEnd)
                    ->whereDate('t.end', '>=', $yearStart);
            })
            ->selectRaw(implode(",\n", $selectParts), $bindings)
            ->groupBy('p.id', 'p.name', 'p.type')
            ->orderBy('p.type')
            ->orderBy('p.name')
            ->get();

        // Jika AJAX → kirim HTML partial aja
        if ($request->ajax()) {
            return response()->json([
                'html' => view('admin.pivot', [
                    'rekapBulanan' => $rekapBulanan,
                    'pivotYear' => $pivotYear
                ])->render()
            ]);
        }

        // ====== RETURN VIEW ======
        return view('admin.dashboard', array_merge($todaySummary, [
            'charts'               => $charts,
            'types'                => $typesWanted,
            'periodLabel'          => $periodLabel,
            'useRange'             => $useRange,
            'year'                 => $year,
            'years'                => $years,
            'month'                => $month,
            'monthOptions'         => [
                0 => 'Semua Bulan',
                1 => 'Jan',
                2 => 'Feb',
                3 => 'Mar',
                4 => 'Apr',
                5 => 'Mei',
                6 => 'Jun',
                7 => 'Jul',
                8 => 'Agu',
                9 => 'Sep',
                10 => 'Okt',
                11 => 'Nov',
                12 => 'Des',
            ],
            'items'                => $items,
            'rekapBulanan'         => $rekapBulanan,
            'pivotYear'            => $pivotYear,
        ]));
    }




    public function exportPerTahun(Request $request)
    {
        $year = (int) $request->input('year', now()->year);

        // Ambil semua properti
        $properties = Properties::select('id', 'name')
            ->orderBy('name')
            ->get();

        $months = range(1, 12);
        $report = [];

        foreach ($properties as $prop) {
            $row = [$prop->name]; // kolom pertama: Nama Fasilitas

            foreach ($months as $m) {
                $startOfMonth = Carbon::create($year, $m, 1)->startOfDay();
                $endOfMonth   = Carbon::create($year, $m, 1)->endOfMonth()->endOfDay();

                // Hitung total hari terpakai (sum overlap hari)
                $daysUsed = DB::table('transactions')
                    ->where('property_id', $prop->id)
                    ->where('status', 'approved')
                    ->whereDate('start', '<=', $endOfMonth)
                    ->whereDate('end', '>=', $startOfMonth)
                    ->selectRaw("
                    SUM(
                        CASE
                            WHEN LEAST(`end`, ?) < GREATEST(`start`, ?) THEN 0
                            ELSE DATEDIFF(LEAST(`end`, ?), GREATEST(`start`, ?)) + 1
                        END
                    ) AS total_days
                ", [$endOfMonth, $startOfMonth, $endOfMonth, $startOfMonth])
                    ->value('total_days') ?? 0;

                $row[] = (int) $daysUsed;
            }

            $report[] = $row;
        }

        return Excel::download(
            new PropertyUsageExport($report, $year),
            "Rekap_Penggunaan_{$year}.xlsx"
        );
    }
}
