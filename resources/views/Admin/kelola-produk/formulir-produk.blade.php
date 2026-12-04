@extends('tata-letak.admin')

@section('title', $product->exists ? 'Edit Produk' : 'Tambah Produk')

@section('content')
    <div class="content-wrapper">
@php
    $isAdminProductForm = auth()->check() && auth()->user()->role === 'admin';
    $currentType = $isAdminProductForm
        ? old('jenis_produk', $product->product_type ?? request('jenis', 'showcase'))
        : 'showcase';
    $backRoute = ($currentType === 'kustom') ? route('products.custom') : route('products.index');
    $isCustom = ($currentType === 'kustom');
    $stockValue = old('status_produk', $product->product_status);
    if (!$isCustom && $stockValue === 'Tersedia') {
        $stockValue = '0';
    }
@endphp

        <div class="page-header d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
            <h3 class="page-title m-0">
                <span class="page-title-icon bg-gradient-primary text-white me-2">
                    <i class="mdi mdi-cube-outline"></i>
                </span> {{ $product->exists ? 'Edit Produk' : 'Tambah Produk' }}
            </h3>
            <nav aria-label="Jejak navigasi">
                <a href="{{ $backRoute }}" class="btn btn-sm btn-outline-secondary w-100 w-sm-auto">
                    <i class="mdi mdi-arrow-left"></i> Kembali ke Produk
                </a>
            </nav>
        </div>

        <form action="{{ $product->exists ? route('products.update', $product->product_id) : route('products.store') }}"
            method="POST" enctype="multipart/form-data" class="forms-sample {{ $product->exists ? 'edit-form' : '' }}">
            @csrf
            @if ($product->exists)
                @method('PUT')
            @endif

            <div class="row">
                <!-- Left Column -->
                <div class="col-lg-8">
                    <div class="card mb-2">
                        <div class="card-body">
                            <h4 class="card-title">Informasi</h4>
                            <div class="form-group">
                                <label>Nama Produk</label>
                                <input type="text" name="nama_produk" class="form-control" placeholder="Masukkan Nama"
                                    value="{{ old('nama_produk', $product->product_name) }}" required>
                            </div>
                            <div class="form-group mb-0">
                                <label>Deskripsi Produk</label>
                                <textarea name="deskripsi" class="form-control" placeholder="Deskripsi produk" rows="4">{{ old('deskripsi', $product->description) }}</textarea>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <h4 class="card-title">Kuantitas</h4>
                            <div class="form-group mb-0">
                                <label>Stok Produk</label>
                                <input type="{{ $isCustom ? 'text' : 'number' }}" name="status_produk" id="status_produk_input" class="form-control" placeholder="Masukkan Stok (misal: 10)"
                                    value="{{ $stockValue }}" min="0" step="1" required>
                                <small id="stok_help_text" class="form-text text-muted mt-1" style="display: none; font-size: 12px;"></small>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <h4 class="card-title">Gambar</h4>
                            <p class="text-muted" style="font-size:12px;"><strong>Catatan:</strong> Format foto SVG, PNG,
                                atau JPG (Ukuran maks 4MB)</p>
                            @if ($errors->any())
                                <p class="text-muted">Pilih ulang foto jika sebelumnya sudah memilih file; pilihan file tidak dapat dipertahankan setelah validasi gagal.</p>
                            @endif

                            <div class="row">
                                @for ($i = 1; $i <= 4; $i++)
                                    @php $photo = 'photo_' . $i; @endphp
                                    <div class="col-md-6 mb-3">
                                        <label class="image-upload-box d-flex align-items-center justify-content-center"
                                            style="cursor: pointer; position: relative; overflow: hidden; min-height: 120px; border: 1px dashed #cbd5e1; border-radius: 8px; background: #f8f9fa;">
                                            <input type="file" name="foto_{{ $i }}" accept="image/*"
                                                style="display: none;"
                                                onchange="previewImage(this, 'preview_{{ $i }}', 'icon_{{ $i }}')">
                                            @if ($product->$photo)
                                                <img id="preview_{{ $i }}"
                                                    src="{{ asset('storage/' . $product->$photo) }}"
                                                    style="width: 100%; height: 100%; object-fit: cover; position: absolute; top: 0; left: 0; z-index: 1;">
                                                <div id="icon_{{ $i }}"
                                                    style="z-index: 2; background: rgba(255,255,255,0.7); width: 100%; height: 100%; position: absolute; top: 0; left: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.3s;"
                                                    onmouseover="this.style.opacity=1" onmouseout="this.style.opacity=0">
                                                    <i class="mdi mdi-image-outline text-primary"
                                                        style="font-size: 24px;"></i>
                                                    <span class="text-primary mt-1">Ganti Photo {{ $i }}</span>
                                                </div>
                                            @else
                                                <img id="preview_{{ $i }}" src=""
                                                    style="width: 100%; height: 100%; object-fit: cover; position: absolute; top: 0; left: 0; z-index: 1; display: none;">
                                                <div id="icon_{{ $i }}"
                                                    style="z-index: 2; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                                    <i class="mdi mdi-image-outline text-muted"
                                                        style="font-size: 32px;"></i>
                                                    <span class="text-muted mt-1">Photo {{ $i }}</span>
                                                </div>
                                            @endif
                                        </label>
                                    </div>
                                @endfor
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-lg-4">
                    <div class="card mb-2">
                        <div class="card-body">
                            <h4 class="card-title">Jenis Produk</h4>
                            <div class="form-group mb-0">
                                <label>Pilih Jenis Produk</label>
                                <select name="jenis_produk" class="form-select" required>
                                    <option value="showcase" {{ $currentType == 'showcase' ? 'selected' : '' }}>Produk Etalase</option>
                                    @if($isAdminProductForm)
                                        <option value="kustom" {{ $currentType == 'kustom' ? 'selected' : '' }}>Produk Kustom</option>
                                    @endif
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <h4 class="card-title">Kategori</h4>
                            <div class="form-group mb-0">
                                <label>Pilih Kategori</label>
                                <select name="id_kategori" class="form-select">
                                    <option value="">-- Pilih Kategori --</option>
                                    @foreach ($categories as $k)
                                        <option value="{{ $k->category_id }}"
                                            {{ old('id_kategori', $product->category_id) == $k->category_id ? 'selected' : '' }}>
                                            {{ $k->category_name }}
                                        </option>
                                    @endforeach
                                </select>
                                @if($isAdminProductForm)
                                <div class="text-end mt-2">
                                    <a href="{{ route('categories.index') }}" class="text-primary text-decoration-none"
                                        style="font-size: 13px;">Buat Baru</a>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <h4 class="card-title">Harga</h4>
                            <!-- Single Price (Showcase) -->
                            <div id="single-harga-container" class="form-group mb-0">
                                <label>Harga Produk</label>
                                <div class="input-group">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text">Rp</span>
                                    </div>
                                    <input type="number" id="single_harga_input" name="harga" class="form-control"
                                        placeholder="Masukkan harga" value="{{ old('harga', $product->price) }}"
                                        min="0">
                                </div>
                            </div>

                            <!-- Range Price (Kustom) -->
                            <div id="range-harga-container" class="form-group mb-0" style="display: none;">
                                <label>Range Harga Produk Kustom</label>
                                <div class="row">
                                    <div class="col-6">
                                        <label style="font-size: 12px;" class="text-muted mb-1">Harga Min (Rp)</label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text" style="padding: 0 8px; font-size: 13px;">Rp</span>
                                            </div>
                                            <input type="number" id="range_harga_min_input" name="harga" class="form-control"
                                                placeholder="Min" value="{{ old('harga', $product->price) }}" min="0">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <label style="font-size: 12px;" class="text-muted mb-1">Harga Max (Rp)</label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text" style="padding: 0 8px; font-size: 13px;">Rp</span>
                                            </div>
                                            <input type="number" id="range_harga_max_input" name="harga_max" class="form-control"
                                                placeholder="Max" value="{{ old('harga_max', $product->max_price) }}" min="0">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3">
                        <div class="card-body">
                            <h4 class="card-title">Tanggal Kedaluwarsa</h4>
                            <div class="form-group mb-0">
                                <label for="tanggal_expired_input">Tanggal Kedaluwarsa <span id="expiry_requirement">{{ $isCustom ? '(Opsional / Tidak Berlaku)' : '(Wajib)' }}</span></label>
                                <input type="date" name="tanggal_expired" id="tanggal_expired_input" class="form-control @error('tanggal_expired') is-invalid @enderror"
                                    aria-describedby="expired_help_text tanggal_expired_error"
                                    @error('tanggal_expired') aria-invalid="true" @enderror
                                    {{ $isCustom ? 'disabled' : 'required' }}
                                    data-today="{{ now(config('app.timezone'))->toDateString() }}"
                                    value="{{ old('tanggal_expired', $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('Y-m-d') : '') }}">
                                <small id="expired_help_text" class="form-text text-muted mt-1" style="display: none; font-size: 12px;"></small>
                                <div id="tanggal_expired_error" class="invalid-feedback" role="alert">{{ $errors->first('tanggal_expired') }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-2" id="signature-container">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h4 class="card-title mb-0">Produk Signature</h4>
                                <span class="badge" style="background: rgba(217, 119, 6, 0.12); color: #d97706; font-size: 11px; font-weight: 600; padding: 4px 8px; border-radius: 4px;">
                                    <i class="mdi mdi-crown me-1"></i> Resep Unggulan
                                </span>
                            </div>
                            <div class="form-check form-switch d-flex align-items-center mb-2 p-0">
                                <input class="form-check-input m-0 me-2" type="checkbox" name="is_signature" id="is_signature" value="1" {{ old('is_signature', $product->is_signature) ? 'checked' : '' }} role="switch" style="cursor: pointer; width: 2.25em; height: 1.15em; float: none; opacity: 1; position: relative; top: 0; left: 0;">
                                <label class="form-check-label font-weight-bold mb-0" for="is_signature" style="cursor: pointer; user-select: none; margin-left: 0;">
                                    Tandai sebagai Zyh Signature
                                </label>
                            </div>
                            <small class="form-text text-muted" style="font-size: 12px; line-height: 1.4; display: block;">
                                Produk ini akan diprioritaskan tampil pada kolom <strong>Zyh Signatures</strong> di halaman utama toko.
                            </small>
                        </div>
                    </div>

                    <div class="card mb-3">
                        <div class="card-body">
                            <h4 class="card-title">Kustomisasi Tulisan Kue</h4>
                            <div class="form-check form-switch d-flex align-items-center mb-2 p-0">
                                <input class="form-check-input m-0 me-2" type="checkbox" name="bisa_custom_teks" id="bisa_custom_teks" value="1" {{ old('bisa_custom_teks', $product->allows_custom_text) ? 'checked' : '' }} role="switch" style="cursor: pointer; width: 2.25em; height: 1.15em; float: none; opacity: 1; position: relative; top: 0; left: 0;">
                                <label class="form-check-label font-weight-bold mb-0" for="bisa_custom_teks" style="cursor: pointer; user-select: none; margin-left: 0;">
                                    Bisa Tambah Tulisan di Atas Kue
                                </label>
                            </div>
                            <small class="form-text text-muted" style="font-size: 12px; line-height: 1.4; display: block;">
                                Aktifkan jika produk ini dapat diberi ucapan/tulisan di atas kue oleh pembeli saat checkout.
                            </small>
                            <div class="alert alert-warning p-2 mt-2 mb-0" style="font-size: 11.5px; border-radius: 6px; line-height: 1.4;">
                                <i class="mdi mdi-alert-circle-outline me-1"></i> <strong>Aturan Toko:</strong> Tidak menerima request tulisan ucapan <em>HBD, Ultah, Barakallah Fii Umrik, Anniv & angka</em> dalam bentuk apa pun.
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mb-4">
                        <a href="{{ $backRoute }}" class="btn btn-light me-2">Batal</a>
                        <button type="submit" class="btn btn-gradient-primary">Simpan Produk</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var typeSelect = document.querySelector('select[name="jenis_produk"]');
            var statusInput = document.getElementById('status_produk_input');
            var stockHelp = document.getElementById('stok_help_text');
            var singleContainer = document.getElementById('single-harga-container');
            var rangeContainer = document.getElementById('range-harga-container');
            var singleInput = document.getElementById('single_harga_input');
            var minInput = document.getElementById('range_harga_min_input');
            var maxInput = document.getElementById('range_harga_max_input');
            var expiredInput = document.getElementById('tanggal_expired_input');
            var expiredHelp = document.getElementById('expired_help_text');
            var signatureContainer = document.getElementById('signature-container');
            var signatureInput = document.getElementById('is_signature');
            var expiredError = document.getElementById('tanggal_expired_error');

            function updateExpiryFeedback() {
                expiredInput.required = !expiredInput.disabled;
                document.getElementById('expiry_requirement').textContent = expiredInput.disabled
                    ? '(Opsional / Tidak Berlaku)' : '(Wajib)';
                var message = expiredInput.disabled ? '' : !expiredInput.value
                    ? 'Tanggal kedaluwarsa wajib diisi untuk produk etalase.'
                    : expiredInput.value <= expiredInput.dataset.today
                        ? 'Tanggal kedaluwarsa harus setelah hari ini.' : '';
                var invalid = message !== '';
                expiredInput.setCustomValidity(message);
                expiredInput.classList.toggle('is-invalid', invalid);
                if (invalid) {
                    expiredInput.setAttribute('aria-invalid', 'true');
                } else {
                    expiredInput.removeAttribute('aria-invalid');
                }
                expiredError.textContent = message;
            }

            expiredInput.addEventListener('input', updateExpiryFeedback);
            expiredInput.addEventListener('change', updateExpiryFeedback);
            expiredInput.form.addEventListener('submit', function(event) {
                updateExpiryFeedback();
                if (!expiredInput.form.reportValidity()) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            }, true);

            function updateFormFields() {
                var type = typeSelect.value;

                if (type === 'kustom') {
                    // Disable & Readonly Kuantitas / Stok
                    if (statusInput) {
                        statusInput.type = 'text';
                        statusInput.readOnly = true;
                        statusInput.style.backgroundColor = '#e9ecef';
                        statusInput.style.cursor = 'not-allowed';
                        if (!statusInput.value || statusInput.value === 'Tersedia' || !isNaN(statusInput.value)) {
                            statusInput.value = 'Berdasarkan Pesanan';
                        }
                    }
                    if (stockHelp) {
                        stockHelp.innerText = '*Kuantitas produk kustom dibuat berdasarkan pesanan (tidak dapat diisi).';
                        stockHelp.style.display = 'block';
                        stockHelp.style.color = '#6c757d';
                    }

                    // Price Range Setup
                    singleContainer.style.display = 'none';
                    singleInput.disabled = true;

                    rangeContainer.style.display = 'block';
                    minInput.disabled = false;
                    maxInput.disabled = false;

                    // Disable Tanggal Kedaluwarsa
                    if (expiredInput) {
                        expiredInput.readOnly = true;
                        expiredInput.disabled = true;
                        expiredInput.style.backgroundColor = '#e9ecef';
                        expiredInput.style.cursor = 'not-allowed';
                    }
                    if (expiredHelp) {
                        expiredHelp.innerText = '*Tanggal kedaluwarsa tidak berlaku untuk produk kustom.';
                        expiredHelp.style.display = 'block';
                        expiredHelp.style.color = '#6c757d';
                    }

                    // Hide signature container for custom products
                    if (signatureContainer) {
                        signatureContainer.style.display = 'none';
                        if (signatureInput) signatureInput.disabled = true;
                    }
                } else {
                    // Showcase product
                    if (statusInput) {
                        statusInput.type = 'number';
                        statusInput.min = '0';
                        statusInput.step = '1';
                        statusInput.readOnly = false;
                        statusInput.style.backgroundColor = '';
                        statusInput.style.cursor = '';
                        if (statusInput.value === 'Berdasarkan Pesanan' || statusInput.value === 'Tersedia') {
                            statusInput.value = '10';
                        }
                    }
                    if (stockHelp) {
                        stockHelp.style.display = 'none';
                    }

                    // Single Price Setup
                    rangeContainer.style.display = 'none';
                    minInput.disabled = true;
                    maxInput.disabled = true;

                    singleContainer.style.display = 'block';
                    singleInput.disabled = false;

                    // Enable Tanggal Kedaluwarsa
                    if (expiredInput) {
                        expiredInput.readOnly = false;
                        expiredInput.disabled = false;
                        expiredInput.style.backgroundColor = '';
                        expiredInput.style.cursor = '';
                    }
                    if (expiredHelp) {
                        expiredHelp.style.display = 'none';
                    }

                    if (signatureContainer) {
                        signatureContainer.style.display = 'block';
                        if (signatureInput) signatureInput.disabled = false;
                    }
                }
                updateExpiryFeedback();
            }

            if (typeSelect) {
                typeSelect.addEventListener('change', updateFormFields);
                updateFormFields();
            }
        });

        function previewImage(input, previewId, iconId) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var img = document.getElementById(previewId);
                    img.src = e.target.result;
                    img.style.display = 'block';

                    var icon = document.getElementById(iconId);
                    icon.style.position = 'absolute';
                    icon.style.top = '0';
                    icon.style.left = '0';
                    icon.style.width = '100%';
                    icon.style.height = '100%';
                    icon.style.background = 'rgba(255,255,255,0.7)';
                    icon.style.opacity = '0';
                    icon.onmouseover = function() {
                        this.style.opacity = 1;
                    };
                    icon.onmouseout = function() {
                        this.style.opacity = 0;
                    };
                    icon.querySelector('span').innerText = 'Ganti Photo';
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
@endsection
