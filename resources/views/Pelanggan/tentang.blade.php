@extends('tata-letak.pelanggan')

@section('title', 'Tentang Kami - Zyh Corner')

@section('breadcrumb')
    <span style="color: #00b207;">Tentang Kami</span>
@endsection

@section('content')
    @php
        $storyDefaults = \App\Http\Controllers\Admin\PengendaliInformasiToko::defaultAboutStory();
        $teamDefaults = \App\Http\Controllers\Admin\PengendaliInformasiToko::defaultAboutTeam();
        $aboutVal = function (string $key) use ($storeSettings, $storyDefaults, $teamDefaults): string {
            $fallback = $storyDefaults[$key] ?? $teamDefaults[$key] ?? '';
            $val = $storeSettings[$key] ?? '';
            return $val !== '' ? (string) $val : (string) $fallback;
        };
        $aboutImg = function (string $key, string $defaultAsset) use ($storeSettings): string {
            return \App\Http\Controllers\Admin\PengendaliInformasiToko::resolveImageUrl($storeSettings[$key] ?? null, $defaultAsset);
        };
    @endphp
    <div class="about-container">
        
        <!-- Section 1: Intro Story -->
        <section class="about-intro">
            <div class="intro-text">
                <div class="about-section-badge">
                    <i class="fa-solid fa-cake-candles"></i> {{ $aboutVal('about_intro_badge') }}
                </div>
                <h2>{{ $aboutVal('about_intro_title') }}</h2>
                <p>{{ $aboutVal('about_intro_p1') }}</p>
                <p>{{ $aboutVal('about_intro_p2') }}</p>
            </div>
            <div class="intro-image">
                <img src="{{ $aboutImg('about_intro_image', 'image/about_cake_coffee.png') }}" alt="{{ $aboutVal('about_intro_title') }}" class="about-hero-img">
            </div>
        </section>

        <!-- Section 2: Tujuan, Visi & Misi Toko -->
        <section class="about-features">
            <div class="features-image">
                <img src="{{ $aboutImg('about_vision_image', 'image/about_cake_showcase.png') }}" alt="{{ $aboutVal('about_vision_title') }}" class="about-hero-img">
            </div>
            <div class="features-content">
                <div class="about-section-badge">
                    <i class="fa-solid fa-compass"></i> {{ $aboutVal('about_vision_badge') }}
                </div>
                <h2>{{ $aboutVal('about_vision_title') }}</h2>
                <p class="features-lead">{{ $aboutVal('about_vision_lead') }}</p>
                
                <div class="about-values-cards">
                    <!-- Kartu Tujuan Usaha -->
                    <div class="about-value-card card-tujuan">
                        <div class="value-card-header">
                            <div class="value-icon"><i class="fa-solid fa-bullseye"></i></div>
                            <div class="value-title-wrap">
                                <span class="value-pill">Tujuan Utama</span>
                                <h3>{{ $aboutVal('about_purpose_title') }}</h3>
                            </div>
                        </div>
                        <p class="value-desc">{{ $aboutVal('about_purpose_desc') }}</p>
                    </div>

                    <!-- Kartu Visi Kami -->
                    <div class="about-value-card card-visi">
                        <div class="value-card-header">
                            <div class="value-icon"><i class="fa-solid fa-eye"></i></div>
                            <div class="value-title-wrap">
                                <span class="value-pill">Arah Masa Depan</span>
                                <h3>{{ $aboutVal('about_vision_card_title') }}</h3>
                            </div>
                        </div>
                        <p class="value-desc">{{ $aboutVal('about_vision_card_desc') }}</p>
                    </div>

                    <!-- Kartu Misi Kami -->
                    <div class="about-value-card card-misi">
                        <div class="value-card-header">
                            <div class="value-icon"><i class="fa-solid fa-list-check"></i></div>
                            <div class="value-title-wrap">
                                <span class="value-pill">Langkah Nyata</span>
                                <h3>{{ $aboutVal('about_mission_title') }}</h3>
                            </div>
                        </div>
                        <div class="mission-steps-list">
                            <div class="mission-step-item">
                                <span class="step-num">1</span>
                                <span class="step-text">{{ $aboutVal('about_mission_1') }}</span>
                            </div>
                            <div class="mission-step-item">
                                <span class="step-num">2</span>
                                <span class="step-text">{{ $aboutVal('about_mission_2') }}</span>
                            </div>
                            <div class="mission-step-item">
                                <span class="step-num">3</span>
                                <span class="step-text">{{ $aboutVal('about_mission_3') }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Section 3: Delivery Promo -->
        <section class="about-delivery">
            <div class="delivery-content">
                <div class="about-section-badge">
                    <i class="fa-solid fa-truck-fast"></i> {{ $aboutVal('about_delivery_badge') }}
                </div>
                <h2>{{ $aboutVal('about_delivery_title') }}</h2>
                <p>{{ $aboutVal('about_delivery_desc') }}</p>
                <ul class="delivery-list">
                    <li><i class="fa-solid fa-circle-check"></i> {{ $aboutVal('about_delivery_point_1') }}</li>
                    <li><i class="fa-solid fa-circle-check"></i> {{ $aboutVal('about_delivery_point_2') }}</li>
                    <li><i class="fa-solid fa-circle-check"></i> {{ $aboutVal('about_delivery_point_3') }}</li>
                </ul>
                <a href="{{ route('shop') }}" class="btn-shop-now">Belanja Sekarang <i class="fa-solid fa-arrow-right ms-1"></i></a>
            </div>
            <div class="delivery-image">
                <img src="{{ $aboutImg('about_delivery_image', 'image/about_store_front.png') }}" alt="{{ $aboutVal('about_delivery_title') }}" class="about-hero-img">
            </div>
        </section>

        <!-- Section 4: Team Section -->
        <section class="about-team">
            <div class="team-header text-center">
                <div class="about-section-badge mx-auto">
                    <i class="fa-solid fa-users"></i> {{ $aboutVal('about_team_badge') }}
                </div>
                <h2>{{ $aboutVal('about_team_title') }}</h2>
                <p>{{ $aboutVal('about_team_desc') }}</p>
            </div>
            <div class="team-grid-container">
                <div class="team-grid">
                    @for($tIdx = 1; $tIdx <= 4; $tIdx++)
                        <div class="team-card">
                            <img src="{{ $aboutImg("about_team_{$tIdx}_image", $teamDefaults["about_team_{$tIdx}_image"]) }}" alt="{{ $aboutVal("about_team_{$tIdx}_name") }}">
                            <h3>{{ $aboutVal("about_team_{$tIdx}_name") }}</h3>
                            <p class="team-role">{{ $aboutVal("about_team_{$tIdx}_role") }}</p>
                        </div>
                    @endfor
                </div>
            </div>
        </section>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof gsap !== 'undefined') {
                gsap.from('.about-intro .intro-text h2, .about-intro .intro-text p, .about-intro .about-section-badge', {
                    y: 25,
                    opacity: 0,
                    duration: 0.8,
                    stagger: 0.12,
                    ease: 'power3.out',
                    clearProps: 'all'
                });

                gsap.from('.about-intro .intro-image', {
                    y: 25,
                    opacity: 0,
                    scale: 0.98,
                    duration: 0.85,
                    ease: 'power3.out',
                    delay: 0.15,
                    clearProps: 'all'
                });
            }
        });
    </script>
@endsection

