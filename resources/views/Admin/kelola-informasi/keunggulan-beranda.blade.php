@extends('tata-letak.admin')

@section('title', 'Keunggulan Beranda - Kelola Informasi Toko')

@section('content')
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
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between" style="border-radius: 12px 12px 0 0;">
                            <h5 class="mb-0 fw-bold text-dark">Kartu Keunggulan #{{ $idx }}</h5>
                            <span class="badge bg-light text-primary border px-2 py-1">
                                <i class="{{ $item['icon'] }} me-1"></i> Pratinjau Ikon
                            </span>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Class Ikon FontAwesome</label>
                                <input type="text" name="feature_{{ $idx }}_icon" class="form-control"
                                    value="{{ old("feature_{$idx}_icon", $item['icon']) }}" required>
                                <small class="text-muted">Contoh: <code>fa-solid fa-truck-fast</code>, <code>fa-solid fa-headset</code>, <code>fa-solid fa-shield-halved</code>, <code>fa-solid fa-box-open</code></small>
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
@endsection
