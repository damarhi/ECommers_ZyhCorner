@extends('tata-letak.admin')

@section('title', 'Tentang Kami: Layanan & Tim - Kelola Informasi Toko')

@section('content')
@php
    use App\Http\Controllers\Admin\PengendaliInformasiToko;
@endphp
<div class="content-wrapper">
    <div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <h3 class="page-title m-0 d-flex align-items-center">
            <span class="page-title-icon bg-gradient-primary text-white me-2">
                <i class="mdi mdi-account-group-outline"></i>
            </span> Tentang Kami: Jaminan Layanan &amp; Tim Kami
        </h3>
        <a href="{{ route('about') }}" target="_blank" class="btn btn-outline-primary btn-sm px-3">
            <i class="mdi mdi-open-in-new me-1"></i> Lihat Halaman Tentang Kami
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

    <form action="{{ route('admin.store-info.about-team.update') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <!-- Bagian 3: Jaminan Layanan & Pengiriman -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom py-3" style="border-radius: 12px 12px 0 0;">
                <h5 class="mb-0 fw-bold text-dark">Bagian 3: Jaminan Layanan &amp; Pengiriman</h5>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Teks Badge</label>
                        <input type="text" name="about_delivery_badge" class="form-control" value="{{ old('about_delivery_badge', $data['about_delivery_badge']) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Judul Bagian</label>
                        <input type="text" name="about_delivery_title" class="form-control" value="{{ old('about_delivery_title', $data['about_delivery_title']) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Deskripsi</label>
                        <textarea name="about_delivery_desc" class="form-control" rows="2" required>{{ old('about_delivery_desc', $data['about_delivery_desc']) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">3 Poin Keunggulan Layanan</label>
                        <input type="text" name="about_delivery_point_1" class="form-control mb-2" value="{{ old('about_delivery_point_1', $data['about_delivery_point_1']) }}" required>
                        <input type="text" name="about_delivery_point_2" class="form-control mb-2" value="{{ old('about_delivery_point_2', $data['about_delivery_point_2']) }}" required>
                        <input type="text" name="about_delivery_point_3" class="form-control" value="{{ old('about_delivery_point_3', $data['about_delivery_point_3']) }}" required>
                    </div>
                    <div class="col-12 mt-3">
                        <label class="form-label fw-semibold">Foto Toko / Pengiriman (Opsional — unggah jika ingin mengganti)</label>
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                            <img src="{{ PengendaliInformasiToko::resolveImageUrl($data['about_delivery_image'], 'image/about_store_front.png') }}"
                                alt="Foto Toko" style="width: 110px; height: 75px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0;">
                            <div class="flex-grow-1">
                                <input type="file" name="about_delivery_image_file" class="form-control" accept="image/jpeg,image/png,image/jpg,image/webp">
                                <small class="text-muted">Format JPG, PNG, WEBP maksimal 5MB.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bagian 4: Tim Kami -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom py-3" style="border-radius: 12px 12px 0 0;">
                <h5 class="mb-0 fw-bold text-dark">Bagian 4: Tim Profesional Kami</h5>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Teks Badge</label>
                        <input type="text" name="about_team_badge" class="form-control" value="{{ old('about_team_badge', $data['about_team_badge']) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Judul Bagian</label>
                        <input type="text" name="about_team_title" class="form-control" value="{{ old('about_team_title', $data['about_team_title']) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Deskripsi Tim</label>
                        <textarea name="about_team_desc" class="form-control" rows="2" required>{{ old('about_team_desc', $data['about_team_desc']) }}</textarea>
                    </div>
                </div>

                <div class="row g-3">
                    @for($i = 1; $i <= 4; $i++)
                        @php
                            $tName = $data["about_team_{$i}_name"];
                            $tRole = $data["about_team_{$i}_role"];
                            $tImg = $data["about_team_{$i}_image"];
                        @endphp
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100 bg-light">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    <img src="{{ PengendaliInformasiToko::resolveImageUrl($tImg, 'image/logo.jpg') }}"
                                        alt="{{ $tName }}" style="width: 56px; height: 56px; object-fit: cover; border-radius: 50%; border: 2px solid #cbd5e1;">
                                    <div class="fw-bold text-dark">Anggota Tim #{{ $i }}</div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold small mb-1">Nama</label>
                                    <input type="text" name="about_team_{{ $i }}_name" class="form-control form-control-sm" value="{{ old("about_team_{$i}_name", $tName) }}" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold small mb-1">Jabatan</label>
                                    <input type="text" name="about_team_{{ $i }}_role" class="form-control form-control-sm" value="{{ old("about_team_{$i}_role", $tRole) }}" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold small mb-1">Upload Foto Baru (Opsional)</label>
                                    <input type="file" name="about_team_{{ $i }}_image_file" class="form-control form-control-sm" accept="image/jpeg,image/png,image/jpg,image/webp">
                                </div>
                                <div>
                                    <label class="form-label fw-semibold small mb-1">Atau URL Foto (https://...)</label>
                                    <input type="text" name="about_team_{{ $i }}_image_url" class="form-control form-control-sm"
                                        value="{{ str_starts_with((string) $tImg, 'http') ? $tImg : '' }}" placeholder="https://...">
                                </div>
                            </div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-gradient-primary px-4 py-2">
                <i class="mdi mdi-content-save me-1"></i> Simpan Layanan &amp; Tim Kami
            </button>
        </div>
    </form>
</div>
@endsection
