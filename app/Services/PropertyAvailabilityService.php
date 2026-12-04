<?php

namespace App\Services;

use App\Models\Properties;
use App\Models\Transaction;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class PropertyAvailabilityService
{
    /**
     * Status transaksi yang dianggap mengunci/memblokir slot ruangan.
     * Pesanan berstatus 'pending', 'rejected', dan 'cancelled' tidak memblokir.
     *
     * @var array<int, string>
     */
    public const BLOCKING_STATUSES = [
        'waiting_payment',
        'approved',
    ];

    /**
     * Mengecek apakah suatu status transaksi termasuk status yang memblokir ketersediaan.
     */
    public function isBlockingStatus(?string $status): bool
    {
        return in_array(strtolower((string) $status), self::BLOCKING_STATUSES, true);
    }

    /**
     * Cek ketersediaan properti pada rentang tanggal (dan jam untuk tipe fasilitas).
     *
     * @return array{
     *     available: bool,
     *     avail_count: int,
     *     used_count: int,
     *     total_unit: int,
     *     checked_type: string,
     *     conflicting_ids: array<int, int>
     * }
     */
    public function check(
        Properties $property,
        string $startDate,
        string $endDate,
        int $orderedUnit = 1,
        ?string $jamStart = null,
        ?string $jamEnd = null,
        ?int $excludeTransactionId = null
    ): array {
        $type = strtolower((string) ($property->type ?? ''));
        $isFasilitas = $type === 'fasilitas';
        $totalUnit = max(0, (int) ($property->unit ?? 0));

        $reqStart = Carbon::parse($startDate)->startOfDay();
        $reqEnd = Carbon::parse($endDate)->startOfDay();

        if ($reqEnd->lt($reqStart) || $orderedUnit < 1) {
            return [
                'available'       => false,
                'avail_count'     => 0,
                'used_count'      => 0,
                'total_unit'      => $totalUnit,
                'checked_type'    => $type,
                'conflicting_ids' => [],
            ];
        }

        // Ambil semua transaksi yang overlap tanggal: existing.start <= reqEnd AND existing.end >= reqStart
        $query = Transaction::query()
            ->where('property_id', $property->id)
            ->whereIn('status', self::BLOCKING_STATUSES)
            ->whereDate('start', '<=', $reqEnd->toDateString())
            ->whereDate('end', '>=', $reqStart->toDateString());

        if ($excludeTransactionId !== null) {
            $query->where('id', '!=', $excludeTransactionId);
        }

        $candidates = $query->get([
            'id',
            'start',
            'end',
            'jam_start',
            'jam_end',
            'ordered_unit',
            'status',
        ]);

        // Filter overlap jam HANYA untuk tipe 'fasilitas'
        $overlapping = $candidates->filter(function (Transaction $tx) use ($isFasilitas, $jamStart, $jamEnd) {
            if (!$isFasilitas) {
                return true;
            }

            // Jika request tidak menyertakan jam atau transaksi existing tidak memiliki jam (full-day),
            // anggap bentrok secara defensif.
            if (empty($jamStart) || empty($jamEnd) || empty($tx->jam_start) || empty($tx->jam_end)) {
                return true;
            }

            return $this->timeRangesOverlap($tx->jam_start, $tx->jam_end, $jamStart, $jamEnd);
        })->values();

        // Hitung pemakaian maksimum per hari (peak daily usage) dalam rentang yang diminta
        // agar akurat baik untuk single-unit (aula/kelas) maupun multi-unit (asrama/paviliun).
        $maxUsedUnit = 0;

        if ($overlapping->isNotEmpty()) {
            $dailyUsage = [];

            foreach ($overlapping as $tx) {
                $txStart = Carbon::parse($tx->start)->startOfDay()->max($reqStart);
                $txEnd = Carbon::parse($tx->end)->startOfDay()->min($reqEnd);

                if ($txEnd->lt($txStart)) {
                    continue;
                }

                $txUnit = max(1, (int) ($tx->ordered_unit ?? 1));

                foreach (CarbonPeriod::create($txStart, $txEnd) as $day) {
                    $key = $day->toDateString();
                    $dailyUsage[$key] = ($dailyUsage[$key] ?? 0) + $txUnit;

                    if ($dailyUsage[$key] > $maxUsedUnit) {
                        $maxUsedUnit = $dailyUsage[$key];
                    }
                }
            }
        }

        $availUnit = max(0, $totalUnit - $maxUsedUnit);
        $available = $availUnit >= $orderedUnit;

        return [
            'available'       => $available,
            'avail_count'     => $availUnit,
            'used_count'      => $maxUsedUnit,
            'total_unit'      => $totalUnit,
            'checked_type'    => $type,
            'conflicting_ids' => $overlapping->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    /**
     * Mengecek apakah dua rentang jam [startA, endA) dan [startB, endB) saling beririsan.
     * Mendukung rentang normal maupun lintas tengah malam (misal 22:00 - 02:00).
     */
    public function timeRangesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        $intervalsA = $this->toMinuteIntervals($startA, $endA);
        $intervalsB = $this->toMinuteIntervals($startB, $endB);

        foreach ($intervalsA as [$aStart, $aEnd]) {
            foreach ($intervalsB as [$bStart, $bEnd]) {
                if ($aStart < $bEnd && $aEnd > $bStart) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Konversi string waktu ("HH:MM" atau "HH:MM:SS") ke daftar interval menit dalam rentang [0, 1440].
     *
     * @return array<int, array{0: int, 1: int}>
     */
    protected function toMinuteIntervals(string $start, string $end): array
    {
        $s = $this->timeToMinutes($start);
        $e = $this->timeToMinutes($end);

        if ($e > $s) {
            return [[$s, $e]];
        }

        // Jika start == end, anggap 24 jam penuh (defensif)
        if ($e === $s) {
            return [[0, 1440]];
        }

        // Lintas tengah malam: [start, 24:00) dan [00:00, end)
        return [
            [$s, 1440],
            [0, $e],
        ];
    }

    /**
     * Konversi "HH:MM" atau "HH:MM:SS" menjadi jumlah menit sejak 00:00.
     */
    protected function timeToMinutes(string $time): int
    {
        $parts = explode(':', trim($time));
        $hours = isset($parts[0]) ? (int) $parts[0] : 0;
        $minutes = isset($parts[1]) ? (int) $parts[1] : 0;

        return ($hours * 60) + $minutes;
    }
}
