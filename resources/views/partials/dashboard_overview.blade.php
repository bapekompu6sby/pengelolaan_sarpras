@php
    $stats = $roomStats ?? [
        'aula' => [
            'stock' => (int) ($aulaStock ?? 0),
            'rooms' => 0,
            'available' => (int) ($availableAula ?? 0),
            'occupied' => (int) ($aulaNotAvailable ?? 0),
            'occupancy_pct' => ($aulaStock ?? 0) > 0 ? min(100, (int) round((($aulaNotAvailable ?? 0) / $aulaStock) * 100)) : 0,
        ],
        'kelas' => [
            'stock' => (int) ($kelasStock ?? 0),
            'rooms' => 0,
            'available' => (int) ($availableKelas ?? 0),
            'occupied' => (int) ($kelasNotAvailable ?? 0),
            'occupancy_pct' => ($kelasStock ?? 0) > 0 ? min(100, (int) round((($kelasNotAvailable ?? 0) / $kelasStock) * 100)) : 0,
        ],
        'asrama' => [
            'stock' => (int) ($asramaStock ?? 0),
            'rooms' => 0,
            'available' => (int) ($availableAsrama ?? 0),
            'occupied' => (int) ($asramaNotAvailable ?? 0),
            'occupancy_pct' => ($asramaStock ?? 0) > 0 ? min(100, (int) round((($asramaNotAvailable ?? 0) / $asramaStock) * 100)) : 0,
        ],
        'paviliun' => [
            'stock' => (int) ($paviliunStock ?? 0),
            'rooms' => 0,
            'available' => (int) ($availablePaviliun ?? 0),
            'occupied' => (int) ($paviliunNotAvailable ?? 0),
            'occupancy_pct' => ($paviliunStock ?? 0) > 0 ? min(100, (int) round((($paviliunNotAvailable ?? 0) / $paviliunStock) * 100)) : 0,
        ],
        'fasilitas' => [
            'stock' => (int) ($fasilitasStock ?? 0),
            'rooms' => 0,
            'available' => (int) ($availableFasilitas ?? 0),
            'occupied' => (int) ($fasilitasNotAvailable ?? 0),
            'occupancy_pct' => ($fasilitasStock ?? 0) > 0 ? min(100, (int) round((($fasilitasNotAvailable ?? 0) / $fasilitasStock) * 100)) : 0,
        ],
    ];

    $summaryCards = [
        [
            'key' => 'aula',
            'label' => 'Aula',
            'unitLabel' => 'ruangan',
            'icon' => 'bx-building-house',
            'badgeClass' => 'bg-label-primary',
            'barColor' => '#003A70',
            'btnClass' => 'btn-outline-primary',
            'colClass' => 'col-12 col-sm-6',
        ],
        [
            'key' => 'kelas',
            'label' => 'Kelas',
            'unitLabel' => 'ruangan',
            'icon' => 'bx-chalkboard',
            'badgeClass' => 'bg-label-warning',
            'barColor' => '#e0a800',
            'btnClass' => 'btn-outline-warning',
            'colClass' => 'col-12 col-sm-6',
        ],
        [
            'key' => 'asrama',
            'label' => 'Asrama',
            'unitLabel' => 'unit kamar',
            'icon' => 'bx-bed',
            'badgeClass' => 'bg-label-success',
            'barColor' => '#198754',
            'btnClass' => 'btn-outline-success',
            'colClass' => 'col-12 col-sm-6',
        ],
        [
            'key' => 'paviliun',
            'label' => 'Paviliun',
            'unitLabel' => 'unit kamar',
            'icon' => 'bx-home-heart',
            'badgeClass' => 'bg-label-info',
            'barColor' => '#0dcaf0',
            'btnClass' => 'btn-outline-info',
            'colClass' => 'col-12 col-sm-6',
        ],
        [
            'key' => 'fasilitas',
            'label' => 'Fasilitas Lainnya',
            'unitLabel' => 'unit',
            'icon' => 'bx-grid-alt',
            'badgeClass' => 'bg-label-secondary',
            'barColor' => '#6c757d',
            'btnClass' => 'btn-outline-secondary',
            'colClass' => 'col-12',
        ],
    ];

    $displayDate = $todayLabel ?? now('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y');
    $eventCount = $todayEventCount ?? $events->count();
@endphp

@once
    <style>
        .dash-card {
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .dash-room-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 26px rgba(0, 58, 112, 0.09);
        }

        .dash-header-strip {
            border-left: 4px solid #003A70;
            border-radius: 14px;
            background: #fff;
            border-top: 1px solid rgba(15, 23, 42, 0.06);
            border-right: 1px solid rgba(15, 23, 42, 0.06);
            border-bottom: 1px solid rgba(15, 23, 42, 0.06);
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
        }

        .dash-metric-box {
            background: #f8fafc;
            border: 1px solid #eef2f7;
            border-radius: 12px;
            padding: 0.55rem 0.4rem;
        }

        .dash-metric-label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            font-weight: 600;
        }

        .dash-metric-value {
            font-size: 1.35rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .dash-progress {
            height: 6px;
            border-radius: 999px;
            background: #edf2f7;
            overflow: hidden;
        }

        .dash-event-table th {
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }

        .dash-event-table td {
            vertical-align: middle;
            font-size: 0.88rem;
        }

        .dash-icon-box {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
    </style>
@endonce

{{-- Top Header Bar --}}
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="h3 fw-bold text-dark mb-1">Dashboard</h1>
        <div class="text-muted small d-flex align-items-center gap-1">
            <i class="bx bx-calendar-event text-primary"></i>
            <span>Ringkasan ketersediaan &amp; kegiatan hari ini — <strong class="text-dark">{{ $displayDate }}</strong></span>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2">
        @if (!auth()->check() || auth()->user()->role !== 'supervisor')
            <a href="{{ route('bookings') }}" class="btn btn-primary btn-sm rounded-3 d-inline-flex align-items-center gap-1 px-3">
                <i class="bx bx-plus-circle"></i>
                <span>Pesan Ruangan</span>
            </a>
        @endif
    </div>
</div>

{{-- Row 1: Kegiatan Hari Ini + Ruangan Per Hari Ini --}}
<div class="row g-3 align-items-stretch mb-4">
    {{-- Kiri: Kegiatan Hari Ini --}}
    <div class="col-lg-5 d-flex">
        <div class="card dash-card w-100 d-flex flex-column" id="kegiatan">
            <div class="card-body d-flex flex-column">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="dash-icon-box bg-label-success">
                            <i class="bx bx-task"></i>
                        </span>
                        <div>
                            <h5 class="fw-bold text-dark mb-0">Kegiatan Hari Ini</h5>
                            <small class="text-muted">Status disetujui (approved)</small>
                        </div>
                    </div>
                    <span class="badge rounded-pill bg-label-success px-3 py-2">
                        {{ $eventCount }} Kegiatan
                    </span>
                </div>

                <div class="flex-grow-1">
                    @if ($events->isEmpty())
                        <div class="text-center py-5 px-3 bg-light rounded-3 border border-dashed">
                            <i class="bx bx-calendar-check fs-1 text-muted d-block mb-2"></i>
                            <div class="fw-semibold text-dark mb-1">Belum ada kegiatan hari ini</div>
                            <small class="text-muted">Semua ruangan aktif siap dijadwalkan untuk peminjaman.</small>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover dash-event-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Kegiatan</th>
                                        <th>Tanggal</th>
                                        <th>Ruangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($events as $e)
                                        @php
                                            $sDate = \Carbon\Carbon::parse($e->start)->locale('id');
                                            $eDate = \Carbon\Carbon::parse($e->end)->locale('id');
                                            $dateText = $sDate->isSameDay($eDate)
                                                ? $sDate->translatedFormat('d M Y')
                                                : $sDate->translatedFormat('d M') . ' – ' . $eDate->translatedFormat('d M Y');
                                            $propName = optional($e->properties)->name ?? '-';
                                            $propType = strtoupper((string) (optional($e->properties)->type ?? ''));
                                        @endphp
                                        <tr>
                                            <td class="text-break fw-semibold text-dark">{{ ucfirst($e->kegiatan) }}</td>
                                            <td class="text-nowrap text-muted small">{{ $dateText }}</td>
                                            <td>
                                                <div class="fw-medium text-dark">{{ $propName }}</div>
                                                @if ($propType)
                                                    <span class="badge bg-label-primary" style="font-size: 0.65rem;">{{ $propType }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="mt-auto pt-3 border-top d-flex flex-wrap gap-2">
                    <a href="{{ route('tabelKegiatan') }}" class="btn btn-outline-primary btn-sm flex-grow-1 rounded-3">
                        <i class="bx bx-list-ul me-1"></i>Daftar Kegiatan
                    </a>
                    @if (auth()->check() && in_array(auth()->user()->role, ['admin', 'supervisor']))
                        <a href="{{ route('transactions') }}" class="btn btn-success btn-sm flex-grow-1 rounded-3">
                            <i class="bx bx-spreadsheet me-1"></i>Kelola Transaksi
                        </a>
                    @else
                        <a href="{{ route('bookings') }}" class="btn btn-success btn-sm flex-grow-1 rounded-3">
                            <i class="bx bx-calendar-plus me-1"></i>Lihat Ruangan
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Kanan: Ringkasan Ruangan Per Hari Ini --}}
    <div class="col-lg-7 d-flex flex-column">
        <div class="dash-header-strip px-3 py-2 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bx bx-buildings text-primary fs-5"></i>
                <span class="fw-bold text-dark fs-6">Ruangan Per Hari Ini</span>
            </div>
            <span class="badge bg-label-primary rounded-pill">
                <i class="bx bx-check-shield me-1"></i>Real-time · Properti Aktif
            </span>
        </div>

        <div class="row g-3 flex-grow-1">
            @foreach ($summaryCards as $card)
                @php
                    $st = $stats[$card['key']] ?? ['stock' => 0, 'rooms' => 0, 'available' => 0, 'occupied' => 0, 'occupancy_pct' => 0];
                    $isFull = $st['stock'] > 0 && $st['available'] === 0;
                    $isPartial = $st['occupied'] > 0 && !$isFull;
                    $statusText = $isFull ? 'Penuh' : ($isPartial ? $st['occupancy_pct'] . '% terisi' : 'Tersedia');
                    $statusPill = $isFull ? 'bg-label-danger' : ($isPartial ? 'bg-label-warning' : 'bg-label-success');
                    $occupiedColor = $isFull ? 'text-danger' : ($st['occupied'] > 0 ? 'text-warning' : 'text-muted');
                @endphp

                <div class="{{ $card['colClass'] }}">
                    <div class="card dash-card dash-room-card h-100" id="summary-{{ Str::slug($card['label']) }}">
                        <div class="card-body d-flex flex-column justify-content-between p-3">
                            {{-- Header Kartu --}}
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="dash-icon-box {{ $card['badgeClass'] }}">
                                        <i class="bx {{ $card['icon'] }}"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold text-dark mb-0 text-truncate">{{ $card['label'] }}</h6>
                                        <small class="text-muted">
                                            {{ $st['stock'] }} {{ $card['unitLabel'] }}
                                        </small>
                                    </div>
                                </div>
                                <span class="badge rounded-pill {{ $statusPill }}">{{ $statusText }}</span>
                            </div>

                            {{-- 3 Metrik dengan warna semantik yang jelas --}}
                            <div class="row g-2 text-center mb-3">
                                <div class="col-4">
                                    <div class="dash-metric-box">
                                        <div class="dash-metric-label">Kapasitas</div>
                                        <div class="dash-metric-value text-dark">{{ $st['stock'] }}</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="dash-metric-box">
                                        <div class="dash-metric-label">Kosong</div>
                                        <div class="dash-metric-value text-success">{{ $st['available'] }}</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="dash-metric-box">
                                        <div class="dash-metric-label">Terisi</div>
                                        <div class="dash-metric-value {{ $occupiedColor }}">{{ $st['occupied'] }}</div>
                                    </div>
                                </div>
                            </div>

                            {{-- Progress Bar Okupansi + CTA --}}
                            <div>
                                <div class="dash-progress mb-2">
                                    <div role="progressbar"
                                        style="width: {{ $st['occupancy_pct'] }}%; height: 100%; background: {{ $isFull ? '#dc3545' : $card['barColor'] }}; border-radius: 999px;"
                                        aria-valuenow="{{ $st['occupancy_pct'] }}" aria-valuemin="0" aria-valuemax="100">
                                    </div>
                                </div>
                                <div class="d-flex align-items-center justify-content-between">
                                    <small class="text-muted">Okupansi: <strong>{{ $st['occupancy_pct'] }}%</strong></small>
                                    <a href="{{ route('bookings') }}" class="btn btn-sm {{ $card['btnClass'] }} py-1 px-2 rounded-3">
                                        Selengkapnya <i class="bx bx-right-arrow-alt"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
