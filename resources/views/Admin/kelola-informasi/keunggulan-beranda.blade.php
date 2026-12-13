@extends('tata-letak.admin')

@section('title', 'Keunggulan Beranda - Kelola Informasi Toko')

@section('styles')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    .feature-icon-preview-box {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 5px 12px;
        border-radius: 999px;
        background: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
        font-size: 12px;
        font-weight: 600;
    }
    .feature-icon-preview-box i {
        font-size: 15px;
    }
    .icon-preset-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 8px;
    }
    .icon-preset-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 9px;
        font-size: 11.5px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .icon-preset-btn:hover {
        background: #e2e8f0;
        border-color: #94a3b8;
        color: #0f172a;
    }
    .icon-preset-btn.active {
        background: #ecfdf5;
        border-color: #10b981;
        color: #047857;
        font-weight: 600;
    }
</style>
@endsection

@section('content')
@php
    $presetIcons = [
        'fa-solid fa-truck-fast' => 'Pengiriman',
        'fa-solid fa-store' => 'Toko',
        'fa-solid fa-headset' => 'CS / WA',
        'fa-solid fa-shield-halved' => 'Aman',
        'fa-solid fa-box-open' => 'Segar',
        'fa-solid fa-cake-candles' => 'Kue',
        'fa-solid fa-clock' => 'Cepat',
        'fa-solid fa-award' => 'Kualitas',
        'fa-solid fa-credit-card' => 'Bayar',
        'fa-solid fa-heart' => 'Favorit',
    ];
@endphp
<div class="content-wrapper">
    <div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <h3 class="page-title m-0 d-flex align-items-center">
            <span class="page-title-icon bg-gradient-primary text-white me-2">
                <i class="mdi mdi-star-circle-outline"></i>
            </span> Keunggulan Beranda (Di Bawah Hero Banner)
        </h3>
        <a href="{{ route('home') }}" target="_blank" class="btn btn-outline-primary btn-sm px-3">
            <i class="mdi mdi-open-in-new me-1"></i> Lihat Halaman Beranda
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <i class="mdi mdi-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm mb-4">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.store-info.features.update') }}" method="POST">
        @csrf
        <div class="row g-4">
            @foreach($features as $idx => $item)
                @php
                    $currentIcon = old("feature_{$idx}_icon", $item['icon']);
                @endphp
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2" style="border-radius: 12px 12px 0 0;">
                            <h5 class="mb-0 fw-bold text-dark">Kartu Keunggulan #{{ $idx }}</h5>
                            <span class="feature-icon-preview-box">
                                <i id="iconPreview{{ $idx }}" class="{{ $currentIcon }}"></i>
                                <span>Pratinjau Ikon</span>
                            </span>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Class Ikon FontAwesome</label>
                                <input type="text" id="iconInput{{ $idx }}" name="feature_{{ $idx }}_icon" class="form-control"
                                    value="{{ $currentIcon }}" oninput="updateFeatureIconPreview({{ $idx }}, this.value)" required>
                                <div class="icon-preset-grid" id="iconPresetGrid{{ $idx }}">
                                    @foreach($presetIcons as $cls => $label)
                                        <button type="button"
                                            class="icon-preset-btn {{ trim($currentIcon) === $cls ? 'active' : '' }}"
                                            data-icon="{{ $cls }}"
                                            onclick="selectPresetIcon({{ $idx }}, '{{ $cls }}')">
                                            <i class="{{ $cls }}"></i> {{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Judul</label>
                                <input type="text" name="feature_{{ $idx }}_title" class="form-control"
                                    value="{{ old("feature_{$idx}_title", $item['title']) }}" required>
                            </div>
                            <div class="mb-0">
                                <label class="form-label fw-semibold">Deskripsi Singkat</label>
                                <textarea name="feature_{{ $idx }}_desc" class="form-control" rows="2" required>{{ old("feature_{$idx}_desc", $item['desc']) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4 d-flex justify-content-end">
            <button type="submit" class="btn btn-gradient-primary px-4 py-2">
                <i class="mdi mdi-content-save me-1"></i> Simpan Keunggulan Beranda
            </button>
        </div>
    </form>
</div>

<script>
    function updateFeatureIconPreview(idx, iconClass) {
        const preview = document.getElementById('iconPreview' + idx);
        const clean = (iconClass || '').trim() || 'fa-solid fa-star';
        if (preview) {
            preview.className = clean;
        }
        const grid = document.getElementById('iconPresetGrid' + idx);
        if (grid) {
            grid.querySelectorAll('.icon-preset-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.icon === clean);
            });
        }
    }

    function selectPresetIcon(idx, iconClass) {
        const input = document.getElementById('iconInput' + idx);
        if (input) {
            input.value = iconClass;
        }
        updateFeatureIconPreview(idx, iconClass);
    }
</script>
@endsection
