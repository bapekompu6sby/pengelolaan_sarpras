{{-- ============================================================
    1) MODAL TAMBAH PENGHUNI (Single Reusable, Lazy-Loaded AJAX)
============================================================ --}}
<div class="modal fade" id="modalTambahPenghuni" tabindex="-1" aria-labelledby="modalTambahPenghuniLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-modern">
        <div class="modal-content">
            <form action="{{ route('transactions.DetailTransaction.store') }}" method="POST" id="formTambahPenghuni">
                @csrf

                <div class="modal-header">
                    <div class="d-flex flex-column">
                        <h5 class="modal-title d-flex align-items-center gap-2 m-0" id="modalTambahPenghuniLabel">
                            Pilih Kamar &amp; Input Penghuni
                        </h5>
                        <small class="text-muted mt-1" id="penghuniOrderedUnitText">Ordered unit: -</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="transaction_id" id="penghuniTxId">
                    <input type="hidden" name="start" id="penghuniStart">
                    <input type="hidden" name="end" id="penghuniEnd">

                    <div id="penghuniLoading" class="text-center py-5 d-none">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="text-muted mt-2 mb-0 small">Memuat daftar kamar...</p>
                    </div>

                    <div id="penghuniError" class="alert alert-danger d-none mb-3"></div>

                    <div id="penghuniFloorsContainer"></div>

                    <small class="text-muted d-block mt-3">
                        Centang kamar yang akan dipakai, lalu isi nama penghuni (maksimal sesuai kapasitas kamar).
                    </small>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-modern"
                        data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-primary btn-modern" id="btnSubmitPenghuni" disabled>
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ============================================================
    2) MODAL EXPORT REKAP MATRIX (Single Instance)
============================================================ --}}
<div class="modal fade" id="exportRuanganModal" tabindex="-1" aria-labelledby="exportRuanganLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-3">
            <div class="modal-header">
                <h5 class="modal-title" id="exportRuanganLabel">Export Rekap Peminjaman Ruangan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <form id="exportRuanganForm" action="{{ route('transactions.ruangan.export.matrix') }}" method="GET"
                class="needs-validation" novalidate>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="startMonth" class="form-label mb-1">Bulan awal</label>
                            <input type="month" id="startMonth" name="start_month"
                                class="form-control form-control-sm" required
                                value="{{ request('start_month', now()->format('Y-m')) }}">
                            <div class="invalid-feedback">Pilih bulan awal (format YYYY-MM).</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="endMonth" class="form-label mb-1">Bulan akhir</label>
                            <input type="month" id="endMonth" name="end_month"
                                class="form-control form-control-sm" required
                                value="{{ request('end_month', now()->format('Y-m')) }}">
                            <div class="invalid-feedback">Pilih bulan akhir (format YYYY-MM).</div>
                        </div>
                    </div>

                    <small class="text-muted d-block mt-3">
                        * Sistem akan otomatis menukar rentang jika bulan akhir &lt; bulan awal.
                    </small>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="btnExportSubmit" class="btn btn-success">
                        <i class="bx bx-cloud-download"></i> Export
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ============================================================
    3) MODAL DETAIL / EDIT TRANSAKSI (Single Reusable, Lazy-Loaded AJAX)
============================================================ --}}
<div class="modal fade" id="modalDetailEdit" tabindex="-1" data-bs-backdrop="static" role="dialog"
    aria-labelledby="editEventLabel" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg modal-modern" role="document">
        <div class="modal-content">
            <form id="formDetailEdit" action="#" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="user_id" id="edit_user_id" value="">

                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="editEventLabel">Edit Transaksi</h5>
                        <small class="text-muted">Sesuaikan data pemohon, kegiatan, dokumen, atau status</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div id="editModalLoading" class="text-center py-5 d-none">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="text-muted mt-2 mb-0 small">Memuat detail transaksi...</p>
                    </div>

                    <div id="editModalError" class="alert alert-danger d-none"></div>

                    <div id="editModalContent">
                        {{-- Tabs --}}
                        <ul class="nav nav-tabs border-0" id="editTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button
                                    class="nav-link active border-0 border-bottom border-3 border-primary fw-semibold text-primary"
                                    id="pemohon-tab" data-bs-toggle="tab" data-bs-target="#pemohon-pane"
                                    type="button" role="tab">
                                    Data Pemohon
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link border-0 fw-semibold text-secondary" id="kegiatan-tab"
                                    data-bs-toggle="tab" data-bs-target="#kegiatan-pane" type="button" role="tab">
                                    Detail Kegiatan
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link border-0 fw-semibold text-secondary" id="dokumen-tab"
                                    data-bs-toggle="tab" data-bs-target="#dokumen-pane" type="button" role="tab">
                                    Dokumen
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link border-0 fw-semibold text-secondary" id="status-tab"
                                    data-bs-toggle="tab" data-bs-target="#status-pane" type="button" role="tab">
                                    Status
                                </button>
                            </li>
                        </ul>

                        {{-- Tab Content --}}
                        <div class="tab-content mt-3">
                            {{-- Data Pemohon --}}
                            <div class="tab-pane fade show active" id="pemohon-pane" role="tabpanel">
                                <div class="mb-3">
                                    <label for="edit_office" class="form-label">Instansi</label>
                                    <input type="text" class="form-control" id="edit_office" name="office" required>
                                </div>

                                <div class="mb-3">
                                    <label for="edit_affiliation" class="form-label">Affiliation</label>
                                    <select class="form-select" id="edit_affiliation" name="affiliation" required>
                                        <option value="internal_pu">internal PU</option>
                                        <option value="external_pu">external PU</option>
                                    </select>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="edit_phone_number" class="form-label">Phone</label>
                                        <input type="text" class="form-control" id="edit_phone_number"
                                            name="phone_number" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_email" class="form-label">Email</label>
                                        <input type="email" class="form-control" id="edit_email" name="email"
                                            required>
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <label for="edit_total_harga" class="form-label">
                                        Total Harga
                                        <small class="text-muted" id="edit_total_harga_prev"></small>
                                    </label>
                                    <input type="number" class="form-control" id="edit_total_harga"
                                        name="total_harga" min="0" required>
                                </div>
                            </div>

                            {{-- Detail Kegiatan --}}
                            <div class="tab-pane fade" id="kegiatan-pane" role="tabpanel">
                                <div class="mb-3">
                                    <label for="edit_event" class="form-label">Kegiatan</label>
                                    <input type="text" class="form-control" id="edit_event" name="event" required>
                                </div>

                                <div class="mb-3">
                                    <label for="edit_ordered_unit" class="form-label">Jumlah Unit</label>
                                    <input type="number" class="form-control" id="edit_ordered_unit"
                                        name="ordered_unit" min="1" required>
                                    <div class="form-text">Untuk tipe Aula dan Kelas, hanya tersedia 1 ruangan.</div>
                                </div>

                                <div class="mb-3">
                                    <label for="edit_jumlah_peserta" class="form-label">Jumlah Peserta</label>
                                    <input type="number" class="form-control" id="edit_jumlah_peserta"
                                        name="jumlah_peserta" min="1">
                                    <div class="form-text">Isi jumlah peserta yang mengikuti kegiatan.</div>
                                </div>

                                <div class="mb-3">
                                    <label for="edit_description" class="form-label">Deskripsi</label>
                                    <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                                </div>

                                <div class="mb-3">
                                    <label for="edit_ruangan_id" class="form-label">Ruangan</label>
                                    <select name="ruangan_id" class="form-select" id="edit_ruangan_id" required>
                                        @foreach ($ruangan as $r)
                                            <option value="{{ $r->id }}"
                                                data-price="{{ (int) ($r->price ?? 0) }}"
                                                data-type="{{ strtolower((string) ($r->type ?? '')) }}">
                                                {{ $r->name }} ({{ $r->capacity }} orang) — Rp
                                                {{ number_format((float) ($r->price ?? 0)) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="edit_start" class="form-label">Mulai</label>
                                        <input type="date" class="form-control" id="edit_start" name="start"
                                            required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_end" class="form-label">Selesai</label>
                                        <input type="date" class="form-control" id="edit_end" name="end"
                                            required>
                                    </div>
                                </div>

                                {{-- Jam khusus fasilitas --}}
                                <div class="row g-3 mt-1 d-none" id="edit_jam_container">
                                    <div class="col-md-6">
                                        <label for="edit_jam_start" class="form-label">Jam Mulai</label>
                                        <input type="time" class="form-control" id="edit_jam_start"
                                            name="jam_start" step="60">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_jam_end" class="form-label">Jam Selesai</label>
                                        <input type="time" class="form-control" id="edit_jam_end" name="jam_end"
                                            step="60">
                                    </div>
                                </div>
                            </div>

                            {{-- Dokumen --}}
                            <div class="tab-pane fade" id="dokumen-pane" role="tabpanel">
                                {{-- Bukti Pembayaran --}}
                                <div class="mb-3 min-w-0">
                                    <p class="mb-1 fw-semibold">Bukti Pembayaran</p>
                                    <div id="edit_payment_receipt_info">
                                        <em class="text-muted">Tidak ada</em>
                                    </div>
                                    <input type="hidden" name="old_payment_receipt" id="edit_old_payment_receipt"
                                        value="">
                                    <input type="file" name="payment_receipt" id="edit_payment_receipt"
                                        class="form-control mt-2" accept=".pdf,.jpg,.jpeg,.png">
                                </div>

                                {{-- Kode Pembayaran (Billing QR/File) --}}
                                <div class="mb-3 min-w-0">
                                    <p class="mb-1 fw-semibold">Kode Pembayaran</p>
                                    <div id="edit_billing_qr_doc_info">
                                        <em class="text-muted">Tidak ada</em>
                                    </div>
                                    <input type="hidden" name="old_billing_qr" id="edit_old_billing_qr"
                                        value="">
                                    <input type="file" id="edit_billing_qr_doc" name="billing_qr"
                                        class="form-control mt-2" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                </div>
                            </div>

                            {{-- Status --}}
                            <div class="tab-pane fade" id="status-pane" role="tabpanel">
                                <div class="mb-3">
                                    <label for="edit_status" class="form-label">Status</label>
                                    <select class="form-select" id="edit_status" name="status">
                                        <option class="text-warning" value="pending">Menunggu</option>
                                        <option class="text-success" value="approved">Disetujui</option>
                                        <option class="text-info" value="waiting_payment">Menunggu Pembayaran</option>
                                        <option class="text-danger" value="cancelled">Dibatalkan</option>
                                        <option class="text-danger" value="rejected">Ditolak</option>
                                    </select>
                                </div>

                                {{-- Alasan Penolakan --}}
                                <div id="edit_rejection_form" style="display:none" class="mt-3">
                                    <label for="edit_rejection_reason" class="form-label">Alasan Penolakan</label>
                                    <textarea id="edit_rejection_reason" name="rejection_reason" class="form-control"></textarea>
                                </div>

                                {{-- Upload billing saat Waiting Payment --}}
                                <div id="edit_waiting_payment_form" style="display:none" class="mt-3">
                                    <div class="mb-3">
                                        <label for="edit_billing_qr_status" class="form-label">File kode
                                            pembayaran</label>
                                        <input type="file" class="form-control" id="edit_billing_qr_status"
                                            name="billing_qr" accept=".pdf,image/*">
                                        <div id="edit_billing_qr_status_info" class="mt-2"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if (auth()->user()->role != 'supervisor')
                    <div class="modal-footer" id="editModalFooter">
                        <button type="button" class="btn btn-outline-secondary btn-modern"
                            data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-modern" id="btnSubmitEdit">Simpan</button>
                    </div>
                @endif
            </form>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function() {
                const detailUrlTemplate = "{{ route('transactions.detail.json', ['id' => '__ID__']) }}";
                const roomsUrlTemplate = "{{ route('transactions.rooms.json', ['id' => '__ID__']) }}";
                const kamarCheckTemplate = "{{ route('kamar.check', [':tx', ':kamar']) }}";

                function escapeHtml(str) {
                    return String(str ?? '')
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#039;');
                }

                /* =====================================================
                   A. SINGLE MODAL DETAIL / EDIT (LAZY-LOADED)
                ===================================================== */
                const editModalEl = document.getElementById('modalDetailEdit');
                const editForm = document.getElementById('formDetailEdit');
                const editLoading = document.getElementById('editModalLoading');
                const editError = document.getElementById('editModalError');
                const editContent = document.getElementById('editModalContent');
                const editSubmitBtn = document.getElementById('btnSubmitEdit');

                const editTitle = document.getElementById('editEventLabel');
                const editUserId = document.getElementById('edit_user_id');
                const editOffice = document.getElementById('edit_office');
                const editAffiliation = document.getElementById('edit_affiliation');
                const editPhone = document.getElementById('edit_phone_number');
                const editEmail = document.getElementById('edit_email');
                const editTotalHarga = document.getElementById('edit_total_harga');
                const editTotalHargaPrev = document.getElementById('edit_total_harga_prev');
                const editEvent = document.getElementById('edit_event');
                const editOrderedUnit = document.getElementById('edit_ordered_unit');
                const editJumlahPeserta = document.getElementById('edit_jumlah_peserta');
                const editDescription = document.getElementById('edit_description');
                const editRuangan = document.getElementById('edit_ruangan_id');
                const editStart = document.getElementById('edit_start');
                const editEnd = document.getElementById('edit_end');
                const editJamContainer = document.getElementById('edit_jam_container');
                const editJamStart = document.getElementById('edit_jam_start');
                const editJamEnd = document.getElementById('edit_jam_end');

                const editPaymentReceipt = document.getElementById('edit_payment_receipt');
                const editOldPaymentReceipt = document.getElementById('edit_old_payment_receipt');
                const editPaymentReceiptInfo = document.getElementById('edit_payment_receipt_info');

                const editOldBillingQr = document.getElementById('edit_old_billing_qr');
                const editBillingQrDoc = document.getElementById('edit_billing_qr_doc');
                const editBillingQrDocInfo = document.getElementById('edit_billing_qr_doc_info');

                const editStatus = document.getElementById('edit_status');
                const editRejectionForm = document.getElementById('edit_rejection_form');
                const editRejectionReason = document.getElementById('edit_rejection_reason');
                const editWaitingForm = document.getElementById('edit_waiting_payment_form');
                const editBillingQrStatus = document.getElementById('edit_billing_qr_status');
                const editBillingQrStatusInfo = document.getElementById('edit_billing_qr_status_info');

                // Styling aktif tab di modal Edit
                const editTabs = document.querySelectorAll('#editTab .nav-link');
                editTabs.forEach(tab => {
                    tab.addEventListener('shown.bs.tab', function(e) {
                        editTabs.forEach(btn => {
                            btn.classList.remove('border-bottom', 'border-3', 'border-primary',
                                'text-primary');
                            btn.classList.add('text-secondary');
                        });
                        e.target.classList.add('border-bottom', 'border-3', 'border-primary',
                            'text-primary');
                        e.target.classList.remove('text-secondary');
                    });
                });

                function resetToFirstEditTab() {
                    const firstTab = document.getElementById('pemohon-tab');
                    if (firstTab && window.bootstrap) {
                        bootstrap.Tab.getOrCreateInstance(firstTab).show();
                    }
                }

                function toggleJamFieldsBySelectedRuangan() {
                    const selected = editRuangan?.options[editRuangan.selectedIndex];
                    const isFasilitas = (selected?.dataset?.type || '').toLowerCase() === 'fasilitas';
                    if (editJamContainer) {
                        editJamContainer.classList.toggle('d-none', !isFasilitas);
                    }
                    if (editJamStart) editJamStart.required = isFasilitas;
                    if (editJamEnd) editJamEnd.required = isFasilitas;
                }

                function syncEditStatusUI() {
                    if (!editStatus) return;
                    const isRejected = editStatus.value === 'rejected';
                    const isWaiting = editStatus.value === 'waiting_payment';

                    if (editRejectionForm) editRejectionForm.style.display = isRejected ? 'block' : 'none';
                    if (editWaitingForm) editWaitingForm.style.display = isWaiting ? 'block' : 'none';

                    if (editBillingQrDoc) {
                        editBillingQrDoc.disabled = isWaiting;
                        if (isWaiting) editBillingQrDoc.value = '';
                    }
                    if (editBillingQrStatus) {
                        editBillingQrStatus.disabled = !isWaiting;
                        if (!isWaiting) editBillingQrStatus.value = '';
                    }
                }

                function calculateEditTotal() {
                    if (!editAffiliation || !editStart || !editEnd || !editOrderedUnit || !editRuangan || !editTotalHarga) {
                        return;
                    }
                    if (editAffiliation.value === 'internal_pu') {
                        editTotalHarga.value = 0;
                        return;
                    }
                    const start = new Date(editStart.value);
                    const end = new Date(editEnd.value);
                    const unit = parseInt(editOrderedUnit.value, 10) || 1;
                    const selected = editRuangan.options[editRuangan.selectedIndex];
                    const pricePerDay = parseInt(selected?.dataset?.price || '0', 10) || 0;

                    if (isNaN(start.getTime()) || isNaN(end.getTime()) || end < start) {
                        return;
                    }
                    const diffDays = Math.round((end - start) / (1000 * 60 * 60 * 24)) + 1;
                    editTotalHarga.value = diffDays * pricePerDay * unit;
                }

                if (editStatus) editStatus.addEventListener('change', syncEditStatusUI);
                if (editBillingQrDoc) {
                    editBillingQrDoc.addEventListener('change', function() {
                        if (this.files && this.files.length > 0 && editBillingQrStatus) {
                            editBillingQrStatus.disabled = true;
                            editBillingQrStatus.value = '';
                            this.disabled = false;
                        }
                    });
                }
                if (editBillingQrStatus) {
                    editBillingQrStatus.addEventListener('change', function() {
                        if (this.files && this.files.length > 0 && editBillingQrDoc) {
                            editBillingQrDoc.disabled = true;
                            editBillingQrDoc.value = '';
                            this.disabled = false;
                        }
                    });
                }

                if (editStart) editStart.addEventListener('change', calculateEditTotal);
                if (editEnd) editEnd.addEventListener('change', calculateEditTotal);
                if (editOrderedUnit) editOrderedUnit.addEventListener('input', calculateEditTotal);
                if (editAffiliation) editAffiliation.addEventListener('change', calculateEditTotal);
                if (editRuangan) {
                    editRuangan.addEventListener('change', function() {
                        toggleJamFieldsBySelectedRuangan();
                        calculateEditTotal();
                    });
                }

                if (editForm) {
                    editForm.addEventListener('submit', function() {
                        const hasDoc = editBillingQrDoc && editBillingQrDoc.files && editBillingQrDoc.files.length > 0;
                        const hasStatus = editBillingQrStatus && editBillingQrStatus.files && editBillingQrStatus.files.length > 0;

                        if (hasDoc && hasStatus) {
                            editBillingQrDoc.disabled = true;
                            editBillingQrStatus.disabled = false;
                        } else if (hasDoc) {
                            editBillingQrDoc.disabled = false;
                            if (editBillingQrStatus) editBillingQrStatus.disabled = true;
                        } else if (hasStatus) {
                            editBillingQrStatus.disabled = false;
                            if (editBillingQrDoc) editBillingQrDoc.disabled = true;
                        } else {
                            if (editBillingQrDoc) editBillingQrDoc.disabled = true;
                            if (editBillingQrStatus) editBillingQrStatus.disabled = true;
                        }
                    });
                }

                async function openDetailEditModal(txId) {
                    if (!editModalEl || !window.bootstrap) return;

                    resetToFirstEditTab();
                    editError.classList.add('d-none');
                    editContent.classList.add('d-none');
                    editLoading.classList.remove('d-none');
                    if (editSubmitBtn) editSubmitBtn.disabled = true;
                    editTitle.textContent = 'Edit Transaksi';

                    const modalInstance = bootstrap.Modal.getOrCreateInstance(editModalEl);
                    modalInstance.show();

                    try {
                        const url = detailUrlTemplate.replace('__ID__', encodeURIComponent(txId));
                        const res = await fetch(url, {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json'
                            }
                        });
                        if (!res.ok) throw new Error('Gagal memuat detail transaksi.');
                        const d = await res.json();

                        editForm.action = d.update_url;
                        editTitle.textContent = `Edit Transaksi — ${d.name || '-'}`;
                        editUserId.value = d.user_id ?? '';
                        editOffice.value = d.instansi ?? '';
                        editAffiliation.value = d.affiliation || 'internal_pu';
                        editPhone.value = d.phone_number ?? '';
                        editEmail.value = d.email ?? '';
                        editTotalHarga.value = d.total_harga ?? 0;
                        editTotalHargaPrev.textContent =
                            `(sebelumnya: Rp ${Number(d.total_harga || 0).toLocaleString('id-ID')})`;

                        editEvent.value = d.kegiatan ?? '';
                        editOrderedUnit.value = d.ordered_unit ?? 1;
                        editJumlahPeserta.value = d.jumlah_peserta ?? '';
                        editDescription.value = d.description ?? '';
                        editRuangan.value = String(d.property_id ?? '');
                        editStart.value = d.start ?? '';
                        editEnd.value = d.end ?? '';
                        editJamStart.value = d.jam_start ?? '';
                        editJamEnd.value = d.jam_end ?? '';
                        toggleJamFieldsBySelectedRuangan();

                        // Reset file inputs
                        if (editPaymentReceipt) editPaymentReceipt.value = '';
                        if (editBillingQrDoc) editBillingQrDoc.value = '';
                        if (editBillingQrStatus) editBillingQrStatus.value = '';

                        editOldPaymentReceipt.value = d.payment_receipt || '';
                        editPaymentReceiptInfo.innerHTML = d.payment_receipt_url ?
                            `<a href="${escapeHtml(d.payment_receipt_url)}" target="_blank" class="text-break text-wrap d-inline-block">Download</a>` :
                            '<em class="text-muted">Tidak ada</em>';

                        editOldBillingQr.value = d.billing_qr || '';
                        editBillingQrDocInfo.innerHTML = d.billing_qr_url ?
                            `<a href="${escapeHtml(d.billing_qr_url)}" target="_blank" class="text-break text-wrap d-inline-block">Download</a>` :
                            '<em class="text-muted">Tidak ada</em>';

                        editBillingQrStatusInfo.innerHTML = d.billing_qr_url ?
                            `<p class="mb-0">File saat ini: <a href="${escapeHtml(d.billing_qr_url)}" target="_blank">Download</a></p>` :
                            '';

                        editStatus.value = d.status || 'pending';
                        editRejectionReason.value = d.rejection_reason ?? '';
                        syncEditStatusUI();

                        editLoading.classList.add('d-none');
                        editContent.classList.remove('d-none');
                        if (editSubmitBtn) editSubmitBtn.disabled = false;
                    } catch (err) {
                        console.error(err);
                        editLoading.classList.add('d-none');
                        editError.textContent = err.message || 'Terjadi kesalahan saat memuat data transaksi.';
                        editError.classList.remove('d-none');
                    }
                }

                /* =====================================================
                   B. SINGLE MODAL TAMBAH PENGHUNI (LAZY-LOADED)
                ===================================================== */
                const penghuniModalEl = document.getElementById('modalTambahPenghuni');
                const penghuniForm = document.getElementById('formTambahPenghuni');
                const penghuniTitle = document.getElementById('modalTambahPenghuniLabel');
                const penghuniOrderedUnit = document.getElementById('penghuniOrderedUnitText');
                const penghuniTxId = document.getElementById('penghuniTxId');
                const penghuniStart = document.getElementById('penghuniStart');
                const penghuniEnd = document.getElementById('penghuniEnd');
                const penghuniLoading = document.getElementById('penghuniLoading');
                const penghuniError = document.getElementById('penghuniError');
                const penghuniFloorsContainer = document.getElementById('penghuniFloorsContainer');
                const penghuniSubmitBtn = document.getElementById('btnSubmitPenghuni');

                function badgeHtml(text, type = 'secondary') {
                    return `<span class="badge bg-${type}">${escapeHtml(text)}</span>`;
                }

                function togglePenghuniSubmit() {
                    if (!penghuniModalEl || !penghuniSubmitBtn) return;
                    const anyChecked = penghuniModalEl.querySelectorAll('.room-check:checked').length > 0;
                    penghuniSubmitBtn.disabled = !anyChecked;
                }

                async function openTambahPenghuniModal(txId) {
                    if (!penghuniModalEl || !window.bootstrap) return;

                    penghuniError.classList.add('d-none');
                    penghuniFloorsContainer.innerHTML = '';
                    penghuniLoading.classList.remove('d-none');
                    if (penghuniSubmitBtn) penghuniSubmitBtn.disabled = true;

                    bootstrap.Modal.getOrCreateInstance(penghuniModalEl).show();

                    try {
                        const url = roomsUrlTemplate.replace('__ID__', encodeURIComponent(txId));
                        const res = await fetch(url, {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json'
                            }
                        });
                        if (!res.ok) throw new Error('Gagal memuat daftar kamar.');
                        const payload = await res.json();
                        const tx = payload.transaction || {};
                        const floors = Array.isArray(payload.floors) ? payload.floors : [];

                        penghuniTitle.textContent =
                            `Pilih Kamar & Input Penghuni — ${tx.property_name || '-'} (${tx.name || '-'})`;
                        penghuniOrderedUnit.textContent = `Ordered unit: ${tx.ordered_unit ?? 1}`;
                        penghuniTxId.value = tx.id ?? '';
                        penghuniStart.value = tx.start ?? '';
                        penghuniEnd.value = tx.end ?? '';

                        if (floors.length === 0) {
                            penghuniFloorsContainer.innerHTML = `
                                <div class="alert alert-warning small mb-3">
                                    Tidak ada kamar dengan data lantai. Lengkapi kolom <em>lantai</em> pada data kamar.
                                </div>`;
                        } else {
                            const tabsHtml = floors.map((f, idx) => `
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link ${idx === 0 ? 'active' : ''} fw-semibold"
                                        id="lantai-tab-${idx}" data-bs-toggle="tab"
                                        data-bs-target="#lantai-pane-${idx}" type="button" role="tab"
                                        aria-controls="lantai-pane-${idx}" aria-selected="${idx === 0 ? 'true' : 'false'}">
                                        Lantai ${escapeHtml(f.lantai)}
                                        <span class="badge bg-secondary ms-1">${f.rooms.length}</span>
                                    </button>
                                </li>
                            `).join('');

                            const panesHtml = floors.map((f, idx) => {
                                const cardsHtml = f.rooms.map(k => `
                                    <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                                        <div class="card card-modern h-100">
                                            <div class="card-body p-3">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div class="min-w-0">
                                                        <div class="fw-bold text-truncate">${escapeHtml(k.nama_kamar)}</div>
                                                        <div class="text-muted small">
                                                            Kapasitas: ${escapeHtml(k.kapasitas)} · Lantai ${escapeHtml(k.lantai)}
                                                        </div>
                                                    </div>
                                                    <div class="form-check ms-2">
                                                        <input class="form-check-input room-check" type="checkbox"
                                                            id="room-${tx.id}-${k.id}" name="kamar_id[]" value="${k.id}"
                                                            data-capacity="${parseInt(k.kapasitas || 1, 10)}"
                                                            data-target="#penghuni-wrap-${tx.id}-${k.id}">
                                                    </div>
                                                </div>
                                                <div id="status-${tx.id}-${k.id}" class="small mt-2"></div>
                                                <div id="penghuni-wrap-${tx.id}-${k.id}" class="mt-2"></div>
                                            </div>
                                        </div>
                                    </div>
                                `).join('');

                                return `
                                    <div class="tab-pane fade ${idx === 0 ? 'show active' : ''}"
                                        id="lantai-pane-${idx}" role="tabpanel"
                                        aria-labelledby="lantai-tab-${idx}" tabindex="0">
                                        <div class="row g-3">${cardsHtml}</div>
                                    </div>`;
                            }).join('');

                            penghuniFloorsContainer.innerHTML = `
                                <ul class="nav nav-tabs mb-3 border-0" id="lantaiTab" role="tablist">${tabsHtml}</ul>
                                <div class="tab-content" id="lantaiTabContent">${panesHtml}</div>`;
                        }

                        penghuniLoading.classList.add('d-none');
                        togglePenghuniSubmit();
                    } catch (err) {
                        console.error(err);
                        penghuniLoading.classList.add('d-none');
                        penghuniError.textContent = err.message || 'Gagal memuat data kamar.';
                        penghuniError.classList.remove('d-none');
                    }
                }

                // Cek ketersediaan kamar secara async saat checkbox kamar dicentang
                if (penghuniModalEl) {
                    penghuniModalEl.addEventListener('change', async function(e) {
                        if (!e.target.classList.contains('room-check')) return;

                        const txId = penghuniTxId.value;
                        const start = penghuniStart.value;
                        const end = penghuniEnd.value;
                        const kamarId = e.target.value;
                        const cap = Math.max(1, parseInt(e.target.dataset.capacity || '1', 10));
                        const wrap = penghuniModalEl.querySelector(e.target.dataset.target);
                        const statusEl = penghuniModalEl.querySelector(`#status-${txId}-${kamarId}`);

                        if (wrap) wrap.innerHTML = '';
                        if (statusEl) statusEl.innerHTML = '';

                        if (!e.target.checked) {
                            togglePenghuniSubmit();
                            return;
                        }

                        const url = kamarCheckTemplate
                            .replace(':tx', encodeURIComponent(txId))
                            .replace(':kamar', encodeURIComponent(kamarId)) +
                            `?start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`;

                        if (statusEl) statusEl.innerHTML = badgeHtml('Cek...', 'light');

                        try {
                            const res = await fetch(url, {
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json'
                                }
                            });
                            const data = await res.json();

                            if (!data.ok) {
                                if (statusEl) statusEl.innerHTML = badgeHtml(data.message || 'Gagal cek', 'danger');
                                e.target.checked = false;
                                togglePenghuniSubmit();
                                return;
                            }

                            if (data.available) {
                                if (wrap) {
                                    for (let i = 1; i <= cap; i++) {
                                        const group = document.createElement('div');
                                        group.className = 'input-group input-group-sm mb-2';

                                        const span = document.createElement('span');
                                        span.className = 'input-group-text';
                                        span.textContent = `#${i}`;

                                        const input = document.createElement('input');
                                        input.type = 'text';
                                        input.name = `nama_penghuni[${kamarId}][]`;
                                        input.className = 'form-control';
                                        input.placeholder = `Nama penghuni ${i}`;
                                        input.setAttribute('form', penghuniForm.id);

                                        group.appendChild(span);
                                        group.appendChild(input);
                                        wrap.appendChild(group);
                                    }
                                }
                                if (statusEl) statusEl.innerHTML = badgeHtml('Tersedia', 'success');
                            } else {
                                const bentroks = (data.conflicts || [])
                                    .map(c => `${escapeHtml(c.start)}–${escapeHtml(c.end)}`)
                                    .join(', ');
                                if (statusEl) {
                                    statusEl.innerHTML = badgeHtml('Bentrok', 'danger') +
                                        (bentroks ? ` <div class="text-muted mt-1">(${bentroks})</div>` : '');
                                }
                                e.target.checked = false;
                            }
                        } catch (err) {
                            console.error(err);
                            if (statusEl) statusEl.innerHTML = badgeHtml('Error cek ruangan', 'danger');
                            e.target.checked = false;
                        }

                        togglePenghuniSubmit();
                    });
                }

                /* =====================================================
                   C. EVENT DELEGATION UNTUK TOMBOL DI TABEL DATATABLES
                ===================================================== */
                document.addEventListener('click', function(e) {
                    const editBtn = e.target.closest('.js-open-edit-modal');
                    if (editBtn) {
                        const txId = editBtn.dataset.txId;
                        if (txId) openDetailEditModal(txId);
                        return;
                    }

                    const penghuniBtn = e.target.closest('.js-open-penghuni-modal');
                    if (penghuniBtn) {
                        const txId = penghuniBtn.dataset.txId;
                        if (txId) openTambahPenghuniModal(txId);
                    }
                });
            })();
        </script>
    @endpush
@endonce
