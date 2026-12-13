@extends('tata-letak.admin')

@section('title', 'Tentang Kami: Cerita & Visi Misi - Kelola Informasi Toko')

@section('content')
@php
    use App\Http\Controllers\Admin\PengendaliInformasiToko;
@endphp
<div class="content-wrapper">
    <div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <h3 class="page-title m-0 d-flex align-items-center">
            <span class="page-title-icon bg-gradient-primary text-white me-2">
                <i class="mdi mdi-book-open-page-variant-outline"></i>
            </span> Tentang Kami: Cerita, Tujuan, Visi &amp; Misi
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

    <form action="{{ route('admin.store-info.about-story.update') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <!-- Bagian 1: Intro Story -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom py-3" style="border-radius: 12px 12px 0 0;">
                <h5 class="mb-0 fw-bold text-dark">Bagian 1: Kisah &amp; Pengenalan Toko</h5>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Teks Badge</label>
                        <input type="text" name="about_intro_badge" class="form-control" value="{{ old('about_intro_badge', $data['about_intro_badge']) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Judul Utama</label>
                        <input type="text" name="about_intro_title" class="form-control" value="{{ old('about_intro_title', $data['about_intro_title']) }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Paragraf 1</label>
                        <textarea name="about_intro_p1" class="form-control" rows="4" required>{{ old('about_intro_p1', $data['about_intro_p1']) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Paragraf 2</label>
                        <textarea name="about_intro_p2" class="form-control" rows="4" required>{{ old('about_intro_p2', $data['about_intro_p2']) }}</textarea>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Foto Intro (Opsional — unggah jika ingin mengganti)</label>
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                            <img src="{{ PengendaliInformasiToko::resolveImageUrl($data['about_intro_image'], 'image/about_cake_coffee.png') }}"
                                alt="Foto Intro" style="width: 110px; height: 75px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0;">
                            <div class="flex-grow-1">
                                <input type="file" name="about_intro_image_file" class="form-control" accept="image/jpeg,image/png,image/jpg,image/webp">
                                <small class="text-muted">Format JPG, PNG, WEBP maksimal 5MB.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bagian 2: Tujuan, Visi & Misi -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom py-3" style="border-radius: 12px 12px 0 0;">
                <h5 class="mb-0 fw-bold text-dark">Bagian 2: Tujuan, Visi &amp; Misi</h5>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Teks Badge</label>
                        <input type="text" name="about_vision_badge" class="form-control" value="{{ old('about_vision_badge', $data['about_vision_badge']) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Judul Bagian</label>
                        <input type="text" name="about_vision_title" class="form-control" value="{{ old('about_vision_title', $data['about_vision_title']) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Kalimat Pengantar</label>
                        <textarea name="about_vision_lead" class="form-control" rows="2" required>{{ old('about_vision_lead', $data['about_vision_lead']) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Judul Kartu Tujuan</label>
                        <input type="text" name="about_purpose_title" class="form-control mb-2" value="{{ old('about_purpose_title', $data['about_purpose_title']) }}" required>
                        <label class="form-label fw-semibold">Isi Tujuan Usaha</label>
                        <textarea name="about_purpose_desc" class="form-control" rows="3" required>{{ old('about_purpose_desc', $data['about_purpose_desc']) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Judul Kartu Visi</label>
                        <input type="text" name="about_vision_card_title" class="form-control mb-2" value="{{ old('about_vision_card_title', $data['about_vision_card_title']) }}" required>
                        <label class="form-label fw-semibold">Isi Visi Kami</label>
                        <textarea name="about_vision_card_desc" class="form-control" rows="3" required>{{ old('about_vision_card_desc', $data['about_vision_card_desc']) }}</textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Judul Kartu Misi</label>
                        <input type="text" name="about_mission_title" class="form-control" value="{{ old('about_mission_title', $data['about_mission_title']) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">3 Poin Misi</label>
                        <input type="text" name="about_mission_1" class="form-control mb-2" placeholder="Poin Misi 1" value="{{ old('about_mission_1', $data['about_mission_1']) }}" required>
                        <input type="text" name="about_mission_2" class="form-control mb-2" placeholder="Poin Misi 2" value="{{ old('about_mission_2', $data['about_mission_2']) }}" required>
                        <input type="text" name="about_mission_3" class="form-control" placeholder="Poin Misi 3" value="{{ old('about_mission_3', $data['about_mission_3']) }}" required>
                    </div>
                    <div class="col-12 mt-3">
                        <label class="form-label fw-semibold">Foto Etalase Visi &amp; Misi (Opsional — unggah jika ingin mengganti)</label>
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                            <img src="{{ PengendaliInformasiToko::resolveImageUrl($data['about_vision_image'], 'image/about_cake_showcase.png') }}"
                                alt="Foto Visi Misi" style="width: 110px; height: 75px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0;">
                            <div class="flex-grow-1">
                                <input type="file" name="about_vision_image_file" class="form-control" accept="image/jpeg,image/png,image/jpg,image/webp">
                                <small class="text-muted">Format JPG, PNG, WEBP maksimal 5MB.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-gradient-primary px-4 py-2">
                <i class="mdi mdi-content-save me-1"></i> Simpan Cerita &amp; Visi Misi
            </button>
        </div>
    </form>
</div>
@endsection
