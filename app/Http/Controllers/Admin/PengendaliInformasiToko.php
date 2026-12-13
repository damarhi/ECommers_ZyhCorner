<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PengaturanToko;
use App\Support\UnggahGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PengendaliInformasiToko extends Controller
{
    public static function defaultFeatures(): array
    {
        return [
            1 => [
                'icon' => 'fa-solid fa-truck-fast',
                'title' => 'Ambil di Toko Gratis',
                'desc' => 'Bebas ongkir ambil langsung di outlet, atau kirim via kurir',
            ],
            2 => [
                'icon' => 'fa-solid fa-headset',
                'title' => 'Layanan Pelanggan Cepat',
                'desc' => 'Siap bantu pesanan & kue kustom via WhatsApp',
            ],
            3 => [
                'icon' => 'fa-solid fa-shield-halved',
                'title' => 'Pembayaran Aman',
                'desc' => 'Transaksi Anda terlindungi',
            ],
            4 => [
                'icon' => 'fa-solid fa-box-open',
                'title' => 'Dipanggang Setiap Hari',
                'desc' => 'Kesegaran terjamin',
            ],
        ];
    }

    public static function defaultAboutStory(): array
    {
        return [
            'about_intro_badge' => 'Kisah & Tradisi Rasa',
            'about_intro_title' => 'Toko Kue Organik Terpercaya',
            'about_intro_p1' => 'Mulai dari kue ulang tahun, dessert box, hingga pastry hangat yang dipanggang segar setiap hari. Kami di Zyh Corner berkomitmen menyajikan kebahagiaan manis di setiap gigitan.',
            'about_intro_p2' => 'Didirikan dengan kecintaan mendalam pada seni pembuatan kue, kami memadukan bahan-bahan alami terbaik dengan resep klasik yang telah disempurnakan. Zyh Corner bukan sekadar toko kue, melainkan tempat di mana setiap perayaan Anda dirayakan dengan kelezatan tak terlupakan.',
            'about_intro_image' => 'image/about_cake_coffee.png',

            'about_vision_badge' => 'Filosofi & Komitmen Kami',
            'about_vision_title' => 'Tujuan, Visi & Misi Kami',
            'about_vision_lead' => 'Kami mendedikasikan seluruh kreasi pastry & bakery terbaik untuk menghadirkan kebahagiaan manis di setiap momen berharga Anda.',
            'about_vision_image' => 'image/about_cake_showcase.png',
            'about_purpose_title' => 'Tujuan Usaha',
            'about_purpose_desc' => 'Menjadi pilihan utama pelanggan dalam menikmati aneka pastry, dessert, dan kue segar berkualitas tinggi yang dibuat dengan bahan alami pilihan terbaik dan higienis.',
            'about_vision_card_title' => 'Visi Kami',
            'about_vision_card_desc' => 'Menjadi toko pastry & bakery pilihan utama yang menghadirkan kebahagiaan manis di setiap momen istimewa keluarga dan pelanggan.',
            'about_mission_title' => 'Misi Kami',
            'about_mission_1' => 'Menjaga kualitas rasa, kebersihan, dan kesegaran bahan baku terbaik.',
            'about_mission_2' => 'Memberikan layanan ramah & profesional bagi setiap pelanggan.',
            'about_mission_3' => 'Berinovasi menciptakan kreasi kue yang unik dan menarik.',
        ];
    }

    public static function defaultAboutTeam(): array
    {
        return [
            'about_delivery_badge' => 'Jaminan Layanan & Pengiriman',
            'about_delivery_title' => 'Kami Antar, Anda Tinggal Menikmati.',
            'about_delivery_desc' => 'Kami memastikan setiap pesanan Anda sampai dalam kondisi sempurna, segar, dan tepat waktu untuk melengkapi perayaan Anda.',
            'about_delivery_point_1' => 'Pengiriman cepat dan aman hingga ke tangan Anda',
            'about_delivery_point_2' => 'Kemasan kokoh, higienis, dan ramah lingkungan',
            'about_delivery_point_3' => 'Garansi penggantian jika ada cacat pengiriman',
            'about_delivery_image' => 'image/about_store_front.png',

            'about_team_badge' => 'Tim Profesional Kami',
            'about_team_title' => 'Tim Kami',
            'about_team_desc' => 'Tim pastry chef dan baker berdedikasi kami siap menyajikan produk bakery dan kue kualitas terbaik untuk Anda.',

            'about_team_1_name' => 'Jenny Wilson',
            'about_team_1_role' => 'Kepala Koki Pastri',
            'about_team_1_image' => 'https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=300&auto=format&fit=crop',

            'about_team_2_name' => 'Jane Cooper',
            'about_team_2_role' => 'Perajin Dekorasi Kue',
            'about_team_2_image' => 'https://images.unsplash.com/photo-1580489944761-15a19d654956?q=80&w=300&auto=format&fit=crop',

            'about_team_3_name' => 'Cody Fisher',
            'about_team_3_role' => 'Ahli Pembuat Roti',
            'about_team_3_image' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?q=80&w=300&auto=format&fit=crop',

            'about_team_4_name' => 'Robert Fox',
            'about_team_4_role' => 'Spesialis Resep Senior',
            'about_team_4_image' => 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?q=80&w=300&auto=format&fit=crop',
        ];
    }

    public static function resolveImageUrl(?string $value, string $defaultAsset): string
    {
        $val = trim((string) ($value ?? ''));
        if ($val === '') {
            $val = $defaultAsset;
        }
        if (str_starts_with($val, 'http://') || str_starts_with($val, 'https://')) {
            return $val;
        }
        if (str_starts_with($val, 'image/') || str_starts_with($val, 'images/')) {
            return asset($val);
        }
        return asset('storage/' . ltrim($val, '/'));
    }

    public function features()
    {
        $defaults = self::defaultFeatures();
        $features = [];
        foreach ($defaults as $idx => $item) {
            $features[$idx] = [
                'icon' => PengaturanToko::get("home_feature_{$idx}_icon", $item['icon']),
                'title' => PengaturanToko::get("home_feature_{$idx}_title", $item['title']),
                'desc' => PengaturanToko::get("home_feature_{$idx}_desc", $item['desc']),
            ];
        }

        return view('Admin.kelola-informasi.keunggulan-beranda', compact('features'));
    }

    public function updateFeatures(Request $request)
    {
        $rules = [];
        for ($i = 1; $i <= 4; $i++) {
            $rules["feature_{$i}_icon"] = 'required|string|max:100';
            $rules["feature_{$i}_title"] = 'required|string|max:120';
            $rules["feature_{$i}_desc"] = 'required|string|max:255';
        }
        $validated = $request->validate($rules);

        for ($i = 1; $i <= 4; $i++) {
            PengaturanToko::set("home_feature_{$i}_icon", trim($validated["feature_{$i}_icon"]), "Ikon Keunggulan {$i}", 'home_features');
            PengaturanToko::set("home_feature_{$i}_title", trim($validated["feature_{$i}_title"]), "Judul Keunggulan {$i}", 'home_features');
            PengaturanToko::set("home_feature_{$i}_desc", trim($validated["feature_{$i}_desc"]), "Deskripsi Keunggulan {$i}", 'home_features');
        }

        return redirect()->route('admin.store-info.features')->with('success', 'Informasi keunggulan beranda berhasil diperbarui.');
    }

    public function aboutStory()
    {
        $defaults = self::defaultAboutStory();
        $data = [];
        foreach ($defaults as $key => $defaultVal) {
            $data[$key] = PengaturanToko::get($key, $defaultVal);
        }

        return view('Admin.kelola-informasi.tentang-cerita-visi', compact('data'));
    }

    public function updateAboutStory(Request $request)
    {
        $validated = $request->validate([
            'about_intro_badge' => 'required|string|max:120',
            'about_intro_title' => 'required|string|max:180',
            'about_intro_p1' => 'required|string|max:2000',
            'about_intro_p2' => 'required|string|max:2000',
            'about_intro_image_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|extensions:jpeg,png,jpg,webp|max:5120',

            'about_vision_badge' => 'required|string|max:120',
            'about_vision_title' => 'required|string|max:180',
            'about_vision_lead' => 'required|string|max:1000',
            'about_vision_image_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|extensions:jpeg,png,jpg,webp|max:5120',
            'about_purpose_title' => 'required|string|max:120',
            'about_purpose_desc' => 'required|string|max:1000',
            'about_vision_card_title' => 'required|string|max:120',
            'about_vision_card_desc' => 'required|string|max:1000',
            'about_mission_title' => 'required|string|max:120',
            'about_mission_1' => 'required|string|max:500',
            'about_mission_2' => 'required|string|max:500',
            'about_mission_3' => 'required|string|max:500',
        ]);

        foreach (array_keys(self::defaultAboutStory()) as $key) {
            if (in_array($key, ['about_intro_image', 'about_vision_image'], true)) {
                continue;
            }
            PengaturanToko::set($key, trim((string) $validated[$key]), $key, 'about_story');
        }

        $this->handleImageUpload($request, 'about_intro_image_file', 'about_intro_image', 'about_intro', 'about_story');
        $this->handleImageUpload($request, 'about_vision_image_file', 'about_vision_image', 'about_vision', 'about_story');

        return redirect()->route('admin.store-info.about-story')->with('success', 'Konten Cerita, Visi & Misi Tentang Kami berhasil diperbarui.');
    }

    public function aboutTeam()
    {
        $defaults = self::defaultAboutTeam();
        $data = [];
        foreach ($defaults as $key => $defaultVal) {
            $data[$key] = PengaturanToko::get($key, $defaultVal);
        }

        return view('Admin.kelola-informasi.tentang-layanan-tim', compact('data'));
    }

    public function updateAboutTeam(Request $request)
    {
        $rules = [
            'about_delivery_badge' => 'required|string|max:120',
            'about_delivery_title' => 'required|string|max:180',
            'about_delivery_desc' => 'required|string|max:1000',
            'about_delivery_point_1' => 'required|string|max:255',
            'about_delivery_point_2' => 'required|string|max:255',
            'about_delivery_point_3' => 'required|string|max:255',
            'about_delivery_image_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|extensions:jpeg,png,jpg,webp|max:5120',

            'about_team_badge' => 'required|string|max:120',
            'about_team_title' => 'required|string|max:180',
            'about_team_desc' => 'required|string|max:1000',
        ];

        for ($i = 1; $i <= 4; $i++) {
            $rules["about_team_{$i}_name"] = 'required|string|max:120';
            $rules["about_team_{$i}_role"] = 'required|string|max:120';
            $rules["about_team_{$i}_image_url"] = 'nullable|string|max:500';
            $rules["about_team_{$i}_image_file"] = 'nullable|image|mimes:jpeg,png,jpg,webp|extensions:jpeg,png,jpg,webp|max:5120';
        }

        $validated = $request->validate($rules);

        $textKeys = [
            'about_delivery_badge',
            'about_delivery_title',
            'about_delivery_desc',
            'about_delivery_point_1',
            'about_delivery_point_2',
            'about_delivery_point_3',
            'about_team_badge',
            'about_team_title',
            'about_team_desc',
        ];
        foreach ($textKeys as $key) {
            PengaturanToko::set($key, trim((string) $validated[$key]), $key, 'about_team');
        }

        $this->handleImageUpload($request, 'about_delivery_image_file', 'about_delivery_image', 'about_delivery', 'about_team');

        for ($i = 1; $i <= 4; $i++) {
            PengaturanToko::set("about_team_{$i}_name", trim((string) $validated["about_team_{$i}_name"]), "Nama Tim {$i}", 'about_team');
            PengaturanToko::set("about_team_{$i}_role", trim((string) $validated["about_team_{$i}_role"]), "Jabatan Tim {$i}", 'about_team');

            if ($request->hasFile("about_team_{$i}_image_file")) {
                $this->handleImageUpload($request, "about_team_{$i}_image_file", "about_team_{$i}_image", "team_{$i}", 'about_team');
            } elseif (isset($validated["about_team_{$i}_image_url"]) && trim((string) $validated["about_team_{$i}_image_url"]) !== '') {
                $newUrl = trim((string) $validated["about_team_{$i}_image_url"]);
                if (str_starts_with($newUrl, 'http://') || str_starts_with($newUrl, 'https://')) {
                    PengaturanToko::set("about_team_{$i}_image", $newUrl, "Foto Tim {$i}", 'about_team');
                }
            }
        }

        return redirect()->route('admin.store-info.about-team')->with('success', 'Konten Layanan Pengiriman & Tim Kami berhasil diperbarui.');
    }

    private function handleImageUpload(Request $request, string $fileInput, string $settingKey, string $prefix, string $group): void
    {
        if (!$request->hasFile($fileInput)) {
            return;
        }

        $oldPath = (string) PengaturanToko::get($settingKey, '');
        $newPath = UnggahGambar::store($request->file($fileInput), 'store-info', $fileInput, $prefix);

        try {
            PengaturanToko::set($settingKey, $newPath, $settingKey, $group);
            if ($oldPath !== '' && str_starts_with($oldPath, 'store-info/')) {
                Storage::disk('public')->delete($oldPath);
            }
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($newPath);
            throw $e;
        }
    }
}
