@extends('layout.admin_layout')

@section('sidebar')
    @include('layout.sidebar')
@endsection

@section('nav')
    @include('layout.navbar')
@endsection

@section('head')
    <link href="{{ asset('/assets/vendor/libs/datatables/datatables.min.css') }}" rel="stylesheet">
@endsection

@section('content')
    @if (session('success'))
        <x-toast bgColor="bg-success" title="Success">
            {{ session('success') }}
        </x-toast>
    @endif

    @if (session('failed'))
        <x-toast bgColor="bg-danger" title="Failed">
            {{ session('failed') }}
        </x-toast>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $matrixData = $matrixData ?? null;
        $matrixMode = $matrixMode ?? 'embed';
        $showMatrixOnly = $showMatrixOnly ?? false;
    @endphp

    <div class="container-fluid flex-grow-1 p-0">
        <div class="row g-0">
            <div class="col-12 px-3 py-3">
                <div class="card card-modern @if ($showMatrixOnly) d-none @endif" id="transactionsListWrapper">
                    {{-- Header card pakai aksen border-bottom biru dari .card-modern --}}
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h5 class="mb-0 text-brand">Peminjaman Ruangan</h5>

                        <div class="d-flex align-items-center gap-2">
                            <a href="{{ route('transactions.ruangan.matrix') }}"
                                class="btn btn-outline-primary btn-modern d-flex align-items-center js-show-matrix"
                                data-matrix-url="{{ route('transactions.ruangan.matrix') }}">
                                <i class="bx bx-table bx-sm me-1"></i>
                                Lihat Rekap Tabel
                            </a>
                            <button class="btn btn-success btn-modern d-flex align-items-center" data-bs-toggle="modal"
                                data-bs-target="#exportRuanganModal" data-bs-html="true"
                                data-bs-original-title="<i class='bx bx-spreadsheet bx-xs'></i> <span>Export to Excel</span>">
                                <i class="bx bx-cloud-download bx-sm me-1"></i>
                                Export
                            </button>
                            <button class="btn btn-outline-success btn-modern d-flex align-items-center"
                                data-bs-toggle="modal" data-bs-target="#exportRuanganBaruModal">
                                <i class="bx bx-file-export bx-sm me-1"></i>
                                Export Rekap
                            </button>
                        </div>
                    </div>

                    <div class="card-body mt-3">
                        {{-- Filter ringkas di atas tabel --}}
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <label for="filterStatusTransaksi" class="form-label mb-0 small fw-semibold text-muted">
                                    Filter Status:
                                </label>
                                <select id="filterStatusTransaksi" class="form-select form-select-sm" style="width: auto; min-width: 190px;">
                                    <option value="">Semua Status</option>
                                    <option value="pending">Menunggu</option>
                                    <option value="waiting_payment">Menunggu Pembayaran</option>
                                    <option value="approved">Disetujui</option>
                                    <option value="rejected">Ditolak</option>
                                    <option value="cancelled">Dibatalkan</option>
                                </select>
                            </div>
                        </div>

                        {{-- Table (DataTables Server-Side AJAX) --}}
                        <div class="table-responsive text-nowrap">
                            <table id="adminTransactionsTable" class="table table-modern table-hover align-middle mb-0 w-100">
                                <thead>
                                    <tr>
                                        @if (Auth::user()->role == 'admin')
                                            <th style="width:36px">✔</th>
                                        @endif
                                        <th>Nama Pemesan</th>
                                        <th>Instansi</th>
                                        <th>Kegiatan</th>
                                        <th>Ruangan</th>
                                        <th>Tanggal</th>
                                        <th>Status</th>
                                        <th style="width:120px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="table-border-bottom-0"></tbody>
                            </table>
                        </div>

                        {{-- Bulk delete --}}
                        <form action="{{ route('transactions.ruangan.destroy') }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <input type="text" class="d-none" id="selected" name="selected">
                            <input type="button" class="btn btn-danger d-none" id="delete" value="Delete"
                                data-bs-toggle="modal" data-bs-target="#modalDeleteRooms">

                            <!-- Confirm modal -->
                            <div class="modal fade modal-modern" id="modalDeleteRooms" data-bs-backdrop="static"
                                tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Hapus ruangan</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p>Apakah anda yakin ingin menghapus data ini?</p>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary"
                                                data-bs-dismiss="modal">Close</button>
                                            <button type="submit" class="btn btn-danger">Delete</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>

                    </div> {{-- /card-body --}}
                </div>

                <div id="matrixPanelWrapper" class="{{ $matrixData ? '' : 'd-none' }}">
                    @if ($matrixData)
                        @include(
                            'admin.transactions.matrix_panel',
                            array_merge($matrixData, ['mode' => $matrixMode ?? 'embed']))
                    @endif
                </div>

                {{-- Modal reusable (1 instance saja: Tambah Penghuni, Export Matrix, Detail/Edit) --}}
                @include('admin.transactions.modal')

                {{--
    ============================================================
    MODAL — taruh di luar card, sebelum @endpush atau @endsection
    ============================================================
--}}
                <div class="modal fade modal-modern" id="exportRuanganBaruModal" data-bs-backdrop="static" tabindex="-1"
                    aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">

                            <div class="modal-header">
                                <h5 class="modal-title d-flex align-items-center gap-2">
                                    <i class="bx bx-file-export text-success"></i>
                                    Export Rekap Ruangan
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"
                                    aria-label="Close"></button>
                            </div>

                            <form id="exportRuanganBaruForm" action="{{ route('transactions.ruangan.export-simple') }}"
                                method="GET" novalidate>
                                @csrf

                                <div class="modal-body">
                                    <p class="text-muted small mb-3">
                                        Pilih rentang bulan data yang ingin diekspor.
                                    </p>

                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label for="startMonthBaru" class="form-label fw-semibold">
                                                Bulan Awal <span class="text-danger">*</span>
                                            </label>
                                            <input type="month" id="startMonthBaru" name="start_month"
                                                class="form-control" required>
                                            <div class="invalid-feedback">Pilih bulan awal.</div>
                                        </div>

                                        <div class="col-6">
                                            <label for="endMonthBaru" class="form-label fw-semibold">
                                                Bulan Akhir <span class="text-danger">*</span>
                                            </label>
                                            <input type="month" id="endMonthBaru" name="end_month"
                                                class="form-control" required>
                                            <div class="invalid-feedback">Pilih bulan akhir.</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary"
                                        data-bs-dismiss="modal">Batal</button>
                                    <button type="submit" id="btnExportBaruSubmit"
                                        class="btn btn-success d-flex align-items-center gap-2">
                                        <i class="bx bx-download"></i>
                                        Download Excel
                                    </button>
                                </div>
                            </form>

                        </div>
                    </div>
                </div>
            </div>
        </div>

        @push('scripts')
            <script>
                (function() {
                    const modalEl = document.getElementById('exportRuanganBaruModal');
                    const form = document.getElementById('exportRuanganBaruForm');
                    const startEl = document.getElementById('startMonthBaru');
                    const endEl = document.getElementById('endMonthBaru');
                    const submitBtn = document.getElementById('btnExportBaruSubmit');

                    // Fokus ke bulan awal saat modal dibuka
                    modalEl.addEventListener('shown.bs.modal', function() {
                        startEl.focus();
                    });

                    // Reset state tombol & validasi saat modal ditutup
                    modalEl.addEventListener('hidden.bs.modal', function() {
                        form.classList.remove('was-validated');
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<i class="bx bx-download"></i> Download Excel';
                    });

                    form.addEventListener('submit', function(e) {
                        if (!form.checkValidity()) {
                            e.preventDefault();
                            e.stopPropagation();
                            form.classList.add('was-validated');
                            return;
                        }

                        form.classList.add('was-validated');

                        // Swap jika end < start
                        const s = startEl.value;
                        const en = endEl.value;
                        if (s && en && en < s) {
                            endEl.value = s;
                            startEl.value = en;
                        }

                        // UX: disable + spinner
                        submitBtn.disabled = true;
                        submitBtn.innerHTML =
                            '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Mempersiapkan...';
                    });
                })();
            </script>
            <script>
                (function() {
                    const isAdmin = @json(Auth::user()->role === 'admin');
                    const showMatrixOnly = @json((bool) $showMatrixOnly);
                    const tableEl = document.getElementById('adminTransactionsTable');
                    const deleteBtn = document.getElementById('delete');
                    const selectedEl = document.getElementById('selected');
                    const statusFilterEl = document.getElementById('filterStatusTransaksi');
                    let selected = [];

                    function escapeHtml(str) {
                        return String(str ?? '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#039;');
                    }

                    function renderStatusBadge(row) {
                        switch (row.status) {
                            case 'rejected':
                                return '<span class="badge bg-danger">Ditolak</span>';
                            case 'waiting_payment':
                                return '<span class="badge bg-info">Menunggu Pembayaran</span>';
                            case 'pending':
                                return '<span class="badge bg-warning">Menunggu</span>';
                            case 'cancelled':
                                return '<span class="badge bg-danger">Dibatalkan</span>';
                            case 'approved':
                                if (row.affiliation !== 'internal_pu' && !row.has_billing) {
                                    return '<span class="badge bg-warning">Disetujui tapi belum bayar</span>';
                                }
                                return '<span class="badge bg-success">Disetujui</span>';
                            default:
                                return '<span class="badge bg-secondary">-</span>';
                        }
                    }

                    function syncBulkCheckboxes() {
                        if (!tableEl) return;
                        tableEl.querySelectorAll('.js-bulk-check').forEach(cb => {
                            const id = parseInt(cb.value, 10);
                            cb.checked = selected.includes(id);
                        });
                        if (selectedEl) selectedEl.value = selected.join(',');
                        if (deleteBtn) deleteBtn.classList.toggle('d-none', selected.length === 0);
                    }

                    if (tableEl) {
                        // Checkbox bulk (delegated – aman walau DataTables redraw / pindah halaman)
                        tableEl.addEventListener('change', function(e) {
                            if (!e.target.classList.contains('js-bulk-check')) return;

                            const id = parseInt(e.target.value, 10);
                            if (e.target.checked) {
                                if (!selected.includes(id)) selected.push(id);
                            } else {
                                selected = selected.filter(s => s !== id);
                            }

                            syncBulkCheckboxes();
                        });
                    }

                    // Inisialisasi DataTables Server-Side hanya saat daftar transaksi aktif
                    if (tableEl && !showMatrixOnly && window.jQuery && jQuery.fn.DataTable) {
                        const columns = [];

                        if (isAdmin) {
                            columns.push({
                                data: 'id',
                                name: 'id',
                                orderable: false,
                                searchable: false,
                                render: function(id) {
                                    const checked = selected.includes(Number(id)) ? 'checked' : '';
                                    return `<input type="checkbox" class="form-check-input js-bulk-check" value="${Number(id)}" ${checked}>`;
                                }
                            });
                        }

                        columns.push(
                            {
                                data: 'name',
                                name: 'name',
                                render: function(val) {
                                    return escapeHtml(val);
                                }
                            },
                            {
                                data: 'instansi',
                                name: 'instansi',
                                render: function(val) {
                                    return `<strong>${escapeHtml(val)}</strong>`;
                                }
                            },
                            {
                                data: 'kegiatan',
                                name: 'kegiatan',
                                render: function(val) {
                                    return escapeHtml(val);
                                }
                            },
                            {
                                data: 'property_name',
                                name: 'property_name',
                                className: 'text-nowrap',
                                render: function(val, type, row) {
                                    const btnPenghuni = (isAdmin && row.can_add_penghuni) ?
                                        `<button type="button"
                                            class="btn btn-sm btn-outline-primary btn-modern rounded-pill px-3 ms-2 js-open-penghuni-modal"
                                            data-tx-id="${Number(row.id)}"
                                            title="Tambah penghuni">
                                            <i class="bi bi-people-fill"></i>
                                        </button>` : '';
                                    return `<div class="d-flex justify-content-between align-items-center">
                                        <span>${escapeHtml(val)}</span>${btnPenghuni}
                                    </div>`;
                                }
                            },
                            {
                                data: 'start',
                                name: 'start',
                                render: function(val, type, row) {
                                    return `<span class="me-1">${escapeHtml(row.start)} | ${escapeHtml(row.end)}</span>`;
                                }
                            },
                            {
                                data: 'status',
                                name: 'status',
                                render: function(val, type, row) {
                                    return renderStatusBadge(row);
                                }
                            },
                            {
                                data: 'id',
                                name: 'actions',
                                orderable: false,
                                searchable: false,
                                render: function(id) {
                                    return `<button type="button"
                                        class="btn btn-warning btn-sm btn-modern js-open-edit-modal"
                                        data-tx-id="${Number(id)}">
                                        <i class="bx bx-edit-alt"></i>Detail/Edit
                                    </button>`;
                                }
                            }
                        );

                        const dt = jQuery(tableEl).DataTable({
                            processing: true,
                            serverSide: true,
                            deferRender: true,
                            searchDelay: 350,
                            pageLength: 10,
                            lengthMenu: [
                                [10, 25, 50, 100],
                                [10, 25, 50, 100]
                            ],
                            order: [],
                            ajax: {
                                url: "{{ route('transactions.data') }}",
                                type: 'GET',
                                data: function(d) {
                                    d.status = statusFilterEl ? statusFilterEl.value : '';
                                }
                            },
                            columns: columns,
                            language: {
                                processing: '<div class="d-inline-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm text-primary"></span><span>Memuat data...</span></div>',
                                search: 'Search:',
                                lengthMenu: 'Show _MENU_ entries',
                                info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                                infoEmpty: 'Showing 0 to 0 of 0 entries',
                                infoFiltered: '(filtered from _MAX_ total entries)',
                                zeroRecords: 'Tidak ada data transaksi yang cocok.',
                                emptyTable: 'Belum ada data transaksi.',
                                paginate: {
                                    previous: 'Previous',
                                    next: 'Next'
                                }
                            },
                            drawCallback: function() {
                                syncBulkCheckboxes();
                            }
                        });

                        if (statusFilterEl) {
                            statusFilterEl.addEventListener('change', function() {
                                dt.ajax.reload();
                            });
                        }
                    }
                })();
            </script>
            <script>
                (function() {
                    const form = document.getElementById('exportRuanganForm');
                    const startEl = document.getElementById('startMonth');
                    const endEl = document.getElementById('endMonth');
                    const submitBtn = document.getElementById('btnExportSubmit');

                    // set default saat modal ditampilkan (optional)
                    const modalEl = document.getElementById('exportRuanganModal');
                    modalEl.addEventListener('shown.bs.modal', function() {
                        // fokus ke bulan awal
                        startEl.focus();
                    });

                    form.addEventListener('submit', function(e) {
                        // Bootstrap validation
                        if (!form.checkValidity()) {
                            e.preventDefault();
                            e.stopPropagation();
                        } else {
                            // Normalisasi: tukar jika end < start
                            const s = startEl.value; // 'YYYY-MM'
                            const eMonth = endEl.value;
                            if (s && eMonth && eMonth < s) {
                                // swap
                                endEl.value = s;
                                startEl.value = eMonth;
                            }

                            // UX: disable tombol + spinner
                            submitBtn.disabled = true;
                            submitBtn.innerHTML =
                                '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Mempersiapkan...';
                        }
                        form.classList.add('was-validated');
                    }, false);
                })();
            </script>
            <script>
                (function() {
                    const trigger = document.querySelector('.js-show-matrix');
                    const listWrapper = document.getElementById('transactionsListWrapper');
                    const matrixWrapper = document.getElementById('matrixPanelWrapper');

                    if (!trigger || !listWrapper || !matrixWrapper) {
                        return;
                    }

                    const toggleView = (showMatrix) => {
                        if (showMatrix) {
                            listWrapper.classList.add('d-none');
                            matrixWrapper.classList.remove('d-none');
                        } else {
                            matrixWrapper.classList.add('d-none');
                            listWrapper.classList.remove('d-none');
                        }
                    };

                    const setLoading = () => {
                        matrixWrapper.innerHTML =
                            '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-3 mb-0">Memuat rekap ruangan...</p></div>';
                    };

                    const loadMatrix = (url, params = '') => {
                        if (!url) return;
                        toggleView(true);
                        setLoading();
                        const finalUrl = params ? `${url}?${params}` : url;
                        fetch(finalUrl, {
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json'
                                }
                            })
                            .then((res) => {
                                if (!res.ok) throw new Error('Request failed');
                                return res.json();
                            })
                            .then((data) => {
                                matrixWrapper.innerHTML = data.html || '';
                                attachMatrixEvents();
                            })
                            .catch(() => {
                                matrixWrapper.innerHTML =
                                    `<div class="alert alert-danger m-4">Gagal memuat rekap. <a href="${url}" class="alert-link">Buka di tab baru</a> atau coba lagi.</div><div class="mt-3 text-center"><button type="button" class="btn btn-outline-secondary js-matrix-error-back">Kembali</button></div>`;
                                const errBack = matrixWrapper.querySelector('.js-matrix-error-back');
                                if (errBack) {
                                    errBack.addEventListener('click', () => toggleView(false), {
                                        once: true
                                    });
                                }
                            });
                    };

                    const attachMatrixEvents = () => {
                        const closeBtn = matrixWrapper.querySelector('.js-matrix-close');
                        if (closeBtn) {
                            closeBtn.addEventListener('click', () => toggleView(false), {
                                once: true
                            });
                        }

                        const form = matrixWrapper.querySelector('[data-matrix-form="embed"]');
                        if (form) {
                            form.addEventListener('submit', (e) => {
                                e.preventDefault();
                                const params = new URLSearchParams(new FormData(form)).toString();
                                loadMatrix(form.getAttribute('action'), params);
                            });
                        }

                        const resetBtn = matrixWrapper.querySelector('.js-matrix-reset');
                        if (resetBtn) {
                            resetBtn.addEventListener('click', () => {
                                const url = resetBtn.dataset.url || trigger.dataset.matrixUrl;
                                loadMatrix(url);
                            });
                        }
                    };

                    trigger.addEventListener('click', function(e) {
                        e.preventDefault();
                        const url = this.dataset.matrixUrl || this.getAttribute('href');
                        loadMatrix(url);
                    });
                })();
            </script>
        @endpush
    </div>
@endsection
