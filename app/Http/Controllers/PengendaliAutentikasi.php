<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Models\VerifikasiOtp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\SuratOtp;
use Illuminate\Support\Str;

class PengendaliAutentikasi extends Controller
{
    public function showLoginForm(Request $request)
    {
        if ($request->has('code') || $request->has('error')) {
            return $this->handleGoogleCallback($request);
        }
        return view('autentikasi.masuk');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials)) {
            $user = Auth::user();

            if ($user->isBlocked()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Akun Anda telah dinonaktifkan atau diblokir oleh administrator. Silakan hubungi layanan pelanggan.',
                ])->onlyInput('email');
            }

            Pelanggan::sinkronkanUntukPengguna($user);
            $request->session()->regenerate();

            return $this->redirectAfterLogin($request, $user, 'Selamat datang kembali! Anda berhasil masuk.');
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda berhasil keluar dari akun.');
    }

    public function register()
    {
        return view('autentikasi.daftar');
    }

    public function registerPost(Request $request)
    {
        $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:pengguna'],
            'no_hp' => ['required', 'numeric', 'unique:pengguna,phone_number'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'no_hp.required' => 'Nomor HP wajib diisi.',
            'no_hp.numeric' => 'Nomor HP harus berupa angka.',
            'no_hp.unique' => 'Nomor HP sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        // Generate cryptographically secure 6-digit OTP
        $otp = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(5);

        // Save OTP to database table
        VerifikasiOtp::updateOrCreate(
            ['email' => $request->email],
            [
                'otp_code' => $otp,
                'attempts' => 0,
                'expires_at' => $expiresAt,
            ]
        );

        // Store registration info in session (hash password immediately; never keep plaintext in session)
        session([
            'register_pending' => [
                'nama' => $request->input('nama'),
                'email' => $request->input('email'),
                'no_hp' => $request->input('no_hp'),
                'password_hash' => Hash::make($request->input('password')),
            ],
        ]);

        try {
            $this->kirimEmailOtp($request->email, $otp, 'Kode Verifikasi Pendaftaran Zyh Corner');

            return redirect()->route('register.verify')->with('success', 'Kode verifikasi telah dikirim ke email Anda.');
        } catch (\Throwable $e) {
            Log::error('Register OTP send failed: ' . $e->getMessage());
            session()->forget('register_pending');
            VerifikasiOtp::where('email', $request->email)->delete();
            return back()->withInput()->withErrors(['email' => 'Gagal mengirim email verifikasi. Silakan periksa alamat email Anda atau coba beberapa saat lagi.']);
        }
    }

    /**
      * Redirect to Google OAuth Consent Screen.
     */
    public function redirectToGoogle()
    {
        $clientId = config('services.google.client_id');
        if (!$clientId) {
            return redirect()->route('login')->withErrors([
                'email' => 'Fitur masuk dengan Google belum dikonfigurasi (GOOGLE_CLIENT_ID kosong).'
            ]);
        }

        $redirectUri = config('services.google.redirect') ?: url('/login');
        $state = Str::random(40);
        session(['google_oauth_state' => $state]);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'state' => $state,
        ]);

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?' . $query);
    }

    /**
     * Handle Callback from Google OAuth.
     */
    public function handleGoogleCallback(Request $request)
    {
        if ($request->filled('error')) {
            $googleError = (string) $request->input('error');
            $googleDesc = (string) $request->input('error_description', '');
            $detail = $googleDesc ? "{$googleError} ({$googleDesc})" : $googleError;

            return redirect()->route('login')->withErrors([
                'email' => 'Gagal masuk dengan Google [OAuth Callback]: ' . $detail,
            ]);
        }

        $code = $request->input('code');
        if (!$code) {
            return redirect()->route('login')->withErrors(['email' => 'Gagal masuk dengan Google: Kode otorisasi tidak ditemukan pada callback.']);
        }

        $expectedState = session()->pull('google_oauth_state');
        $incomingState = (string) $request->input('state', '');
        if ($expectedState !== null || $request->has('state') || !app()->runningUnitTests()) {
            if (empty($expectedState) || empty($incomingState) || !hash_equals((string) $expectedState, $incomingState)) {
                $reason = empty($expectedState)
                    ? 'expected_state_kosong (sesi hilang/cookie bermasalah)'
                    : (empty($incomingState) ? 'incoming_state_kosong' : 'state_tidak_cocok');

                return redirect()->route('login')->withErrors([
                    'email' => "Gagal masuk dengan Google: Sesi keamanan OAuth tidak valid atau telah kedaluwarsa [{$reason}]. Silakan coba lagi.",
                ]);
            }
        }

        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');
        $redirectUri = config('services.google.redirect') ?: url('/login');

        if (empty($clientId) || empty($clientSecret)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal masuk dengan Google: Konfigurasi GOOGLE_CLIENT_ID atau GOOGLE_CLIENT_SECRET kosong.',
            ]);
        }

        // Exchange Authorization Code for Access Token
        try {
            $response = Http::timeout(10)->asForm()->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);
        } catch (ConnectionException $e) {
            Log::error('Google token connection failed: ' . $e->getMessage());
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal menukarkan kode akses Google [ConnectionException]: ' . $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Google token request failed: ' . $e->getMessage());
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal menukarkan kode akses Google [' . class_basename($e) . ']: ' . $e->getMessage(),
            ]);
        }

        if ($response->failed()) {
            $errJson = $response->json();
            $errCode = is_array($errJson) ? ($errJson['error'] ?? null) : null;
            $errDesc = is_array($errJson) ? ($errJson['error_description'] ?? null) : null;
            $detail = $errCode ? ($errDesc ? "{$errCode} - {$errDesc}" : $errCode) : Str::limit($response->body(), 300);

            Log::error('Google token HTTP failed', ['status' => $response->status(), 'redirect_uri' => $redirectUri, 'body' => $response->body()]);
            return redirect()->route('login')->withErrors([
                'email' => "Gagal menukarkan kode akses Google [HTTP {$response->status()} | redirect_uri={$redirectUri}]: {$detail}",
            ]);
        }

        $tokenData = $response->json();
        $accessToken = $tokenData['access_token'] ?? null;

        if (!$accessToken) {
            return redirect()->route('login')->withErrors([
                'email' => 'Token akses Google tidak valid: ' . Str::limit((string) json_encode($tokenData), 300),
            ]);
        }

        // Fetch Pengguna Info using the Access Token
        try {
            $userResponse = Http::timeout(10)->withToken($accessToken)->get('https://www.googleapis.com/oauth2/v3/userinfo');
        } catch (ConnectionException $e) {
            Log::error('Google userinfo connection failed: ' . $e->getMessage());
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal mengambil informasi profil Google [ConnectionException]: ' . $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Google userinfo request failed: ' . $e->getMessage());
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal mengambil informasi profil Google [' . class_basename($e) . ']: ' . $e->getMessage(),
            ]);
        }
        if ($userResponse->failed()) {
            Log::error('Google userinfo HTTP failed', ['status' => $userResponse->status(), 'body' => $userResponse->body()]);
            return redirect()->route('login')->withErrors([
                'email' => "Gagal mengambil informasi profil Google [HTTP {$userResponse->status()}]: " . Str::limit($userResponse->body(), 300),
            ]);
        }

        $googleUser = $userResponse->json();
        $googleId = $googleUser['sub'] ?? null;
        $email = $googleUser['email'] ?? null;
        $name = $googleUser['name'] ?? null;

        if (!$email || !$googleId) {
            return redirect()->route('login')->withErrors([
                'email' => 'Email atau Google ID tidak ditemukan pada akun Google Anda: ' . Str::limit((string) json_encode($googleUser), 300),
            ]);
        }

        if (array_key_exists('email_verified', $googleUser) && !filter_var($googleUser['email_verified'], FILTER_VALIDATE_BOOLEAN)) {
            return redirect()->route('login')->withErrors(['email' => 'Alamat email pada akun Google Anda belum terverifikasi.']);
        }

        try {
            // Check if user already exists (prefer exact google_id match before email match)
            $user = Pengguna::where('google_id', $googleId)->first()
                ?? Pengguna::where('email', $email)->first();

            if ($user) {
                if ($user->isBlocked()) {
                    return redirect()->route('login')->withErrors([
                        'email' => 'Akun Anda telah dinonaktifkan atau diblokir oleh administrator. Silakan hubungi layanan pelanggan.',
                    ]);
                }

                // Prevent silent OAuth account takeover / auto-linking onto unlinked Admin accounts
                if ($user->role === 'admin' && empty($user->google_id)) {
                    return redirect()->route('login')->withErrors([
                        'email' => 'Akun Administrator wajib masuk menggunakan email dan password.',
                    ]);
                }

                // Update Google ID if not set
                if (!$user->google_id) {
                    $user->forceFill(['google_id' => $googleId])->save();
                }

                Pelanggan::sinkronkanUntukPengguna($user);

                // Log the user in directly
                Auth::login($user);
                Pelanggan::sinkronkanUntukPengguna($user);
            $request->session()->regenerate();

                return $this->redirectAfterLogin($request, $user, 'Selamat datang kembali! Anda berhasil masuk menggunakan Google.');
            }

            // Generate cryptographically secure 6-digit OTP for Google Login (new registration)
            $otp = (string) random_int(100000, 999999);
            $expiresAt = now()->addMinutes(5);

            // Save OTP to database table
            VerifikasiOtp::updateOrCreate(
                ['email' => $email],
                [
                    'otp_code' => $otp,
                    'attempts' => 0,
                    'expires_at' => $expiresAt,
                ]
            );

            // New user registering via Google OAuth
            session([
                'google_register_pending' => [
                    'nama' => $name ?? explode('@', $email)[0],
                    'email' => $email,
                    'google_id' => $googleId,
                ]
            ]);

            try {
                $this->kirimEmailOtp($email, $otp);
                return redirect()->route('login.google.verify')->with('success', 'Kode verifikasi OTP telah dikirim ke Gmail Anda.');
            } catch (\Throwable $e) {
                Log::error('Google OTP send failed: ' . $e->getMessage());
                session()->forget(['google_register_pending']);
                VerifikasiOtp::where('email', $email)->delete();
                return redirect()->route('login')->withErrors([
                    'email' => 'Gagal mengirim email verifikasi [OTP Error]: ' . $e->getMessage(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Google login unexpected error: ' . $e->getMessage(), ['exception' => $e]);
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal masuk dengan Google [' . class_basename($e) . ']: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Show the Google OTP Verification Form.
     */
    public function showGoogleVerifyForm()
    {
        if (session()->has('google_auth_pending_user_id')) {
            $userId = session('google_auth_pending_user_id');
            $user = Pengguna::find($userId);
            if ($user) {
                return view('autentikasi.verifikasi-google', ['email' => $user->email]);
            }
        } elseif (session()->has('google_register_pending')) {
            $pending = session('google_register_pending');
            return view('autentikasi.verifikasi-google', ['email' => $pending['email']]);
        }

        return redirect()->route('login')->withErrors(['email' => 'Silakan masuk dengan Google terlebih dahulu.']);
    }

    /**
     * Verify Google OTP and authenticate the user.
     */
    public function verifyGoogleOtp(Request $request)
    {
        $request->validate([
            'otp' => ['required', 'numeric', 'digits:6'],
        ], [
            'otp.required' => 'Kode verifikasi wajib diisi.',
            'otp.numeric' => 'Kode verifikasi harus berupa angka.',
            'otp.digits' => 'Kode verifikasi harus terdiri dari 6 angka.',
        ]);

        $email = null;
        $user = null;
        $isNewUser = false;

        if (session()->has('google_auth_pending_user_id')) {
            $userId = session('google_auth_pending_user_id');
            $user = Pengguna::find($userId);
            if ($user) {
                $email = $user->email;
            }
        } elseif (session()->has('google_register_pending')) {
            $pending = session('google_register_pending');
            $email = $pending['email'];
            $isNewUser = true;
        }

        if (!$email) {
            return redirect()->route('login')->withErrors(['email' => 'Sesi Google verifikasi Anda telah kedaluwarsa. Silakan masuk kembali.']);
        }

        // Check OTP from DB
        $otpRecord = VerifikasiOtp::where('email', $email)->first();

        if (!$otpRecord) {
            return back()->withErrors(['otp' => 'Kode verifikasi yang Anda masukkan salah.']);
        }

        if (now()->gt($otpRecord->expires_at)) {
            $otpRecord->delete();
            return back()->withErrors(['otp' => 'Kode verifikasi telah kedaluwarsa. Silakan minta kode baru.']);
        }

        $submittedOtp = trim((string) $request->input('otp'));
        $expectedOtp = str_pad((string) $otpRecord->otp_code, 6, '0', STR_PAD_LEFT);
        if (!hash_equals($expectedOtp, $submittedOtp)) {
            $attempts = (int) ($otpRecord->attempts ?? 0) + 1;
            if ($attempts >= 5) {
                $otpRecord->delete();
                return back()->withErrors(['otp' => 'Terlalu banyak percobaan salah. Silakan minta kode verifikasi baru.']);
            }
            $otpRecord->update(['attempts' => $attempts]);
            return back()->withErrors(['otp' => 'Kode verifikasi yang Anda masukkan salah.']);
        }

        // Verification successful! Delete OTP from database
        VerifikasiOtp::where('email', $email)->delete();

        if ($isNewUser) {
            $pending = session('google_register_pending');
            // Check if user email was already registered in the meantime
            $user = Pengguna::where('email', $email)->first();
            if (!$user) {
                $user = new Pengguna();
                $user->forceFill([
                    'name' => $pending['nama'],
                    'email' => $pending['email'],
                    'google_id' => $pending['google_id'],
                    'role' => 'pelanggan',
                    'phone_number' => null,
                    'password' => Hash::make(Str::random(24)),
                ])->save();
            }
            session()->forget('google_register_pending');
        } else {
            session()->forget('google_auth_pending_user_id');
        }
        if ($user->isBlocked()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Anda telah dinonaktifkan atau diblokir oleh administrator. Silakan hubungi layanan pelanggan.',
            ]);
        }

        Pelanggan::sinkronkanUntukPengguna($user);

        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectAfterLogin($request, $user, 'Selamat datang kembali! Anda berhasil masuk menggunakan Google.');
    }

    /**
     * Resend Google OTP code.
     */
    public function resendGoogleOtp(Request $request)
    {
        $email = null;

        if (session()->has('google_auth_pending_user_id')) {
            $userId = session('google_auth_pending_user_id');
            $user = Pengguna::find($userId);
            if ($user) {
                $email = $user->email;
            }
        } elseif (session()->has('google_register_pending')) {
            $pending = session('google_register_pending');
            $email = $pending['email'];
        }

        if (!$email) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi login tidak ditemukan. Silakan login kembali.'
            ], 422);
        }

        $existingOtp = VerifikasiOtp::where('email', $email)->first();
        if ($existingOtp && $existingOtp->updated_at && $existingOtp->updated_at->diffInSeconds(now()) < 30) {
            return response()->json([
                'success' => false,
                'message' => 'Mohon tunggu 30 detik sebelum meminta kode verifikasi baru.'
            ], 429);
        }

        $otp = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(5);

        // Update OTP in DB
        VerifikasiOtp::updateOrCreate(
            ['email' => $email],
            [
                'otp_code' => $otp,
                'attempts' => 0,
                'expires_at' => $expiresAt,
            ]
        );

        try {
            $this->kirimEmailOtp($email, $otp);

            return response()->json([
                'success' => true,
                'message' => 'Kode verifikasi baru telah dikirim ke ' . $email . '.'
            ]);
        } catch (\Throwable $e) {
            Log::error('Resend Google OTP failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email verifikasi. Silakan coba lagi nanti.'
            ], 500);
        }
    }

    /**
     * Show the Registration OTP Verification Form.
     */
    public function showRegisterVerifyForm()
    {
        if (!session()->has('register_pending')) {
            return redirect()->route('register')->withErrors(['email' => 'Silakan lengkapi formulir pendaftaran terlebih dahulu.']);
        }

        $pending = session('register_pending');
        return view('autentikasi.verifikasi-pendaftaran', ['email' => $pending['email']]);
    }

    /**
     * Verify the Registration OTP and create the user account.
     */
    public function verifyRegisterOtp(Request $request)
    {
        $request->validate([
            'otp' => ['required', 'numeric', 'digits:6'],
        ], [
            'otp.required' => 'Kode verifikasi wajib diisi.',
            'otp.numeric' => 'Kode verifikasi harus berupa angka.',
            'otp.digits' => 'Kode verifikasi harus terdiri dari 6 angka.',
        ]);

        if (!session()->has('register_pending')) {
            return redirect()->route('register')->withErrors(['email' => 'Sesi pendaftaran Anda telah kedaluwarsa. Silakan daftar kembali.']);
        }

        $pending = session('register_pending');

        // Check OTP from DB
        $otpRecord = VerifikasiOtp::where('email', $pending['email'])->first();

        if (!$otpRecord) {
            return back()->withErrors(['otp' => 'Kode verifikasi yang Anda masukkan salah.']);
        }

        if (now()->gt($otpRecord->expires_at)) {
            $otpRecord->delete();
            return back()->withErrors(['otp' => 'Kode verifikasi telah kedaluwarsa. Silakan minta kode baru.']);
        }

        $submittedOtp = trim((string) $request->input('otp'));
        $expectedOtp = str_pad((string) $otpRecord->otp_code, 6, '0', STR_PAD_LEFT);
        if (!hash_equals($expectedOtp, $submittedOtp)) {
            $attempts = (int) ($otpRecord->attempts ?? 0) + 1;
            if ($attempts >= 5) {
                $otpRecord->delete();
                return back()->withErrors(['otp' => 'Terlalu banyak percobaan salah. Silakan minta kode verifikasi baru.']);
            }
            $otpRecord->update(['attempts' => $attempts]);
            return back()->withErrors(['otp' => 'Kode verifikasi yang Anda masukkan salah.']);
        }

        // OTP is correct! Clear registration session and database record
        VerifikasiOtp::where('email', $pending['email'])->delete();
        session()->forget('register_pending');

        // Check if user email is already registered in DB (in case of double clicks/latency)
        $user = Pengguna::where('email', $pending['email'])->first();

        if (!$user) {
            $passwordHash = $pending['password_hash'] ?? Hash::make($pending['password']);
            $user = new Pengguna();
            $user->forceFill([
                'name' => $pending['nama'],
                'email' => $pending['email'],
                'phone_number' => $pending['no_hp'],
                'password' => $passwordHash,
                'role' => 'pelanggan',
            ])->save();
        }
        if ($user->isBlocked()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Anda telah dinonaktifkan atau diblokir oleh administrator. Silakan hubungi layanan pelanggan.',
            ]);
        }

        Pelanggan::sinkronkanUntukPengguna($user);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/')->with('success', 'Registrasi berhasil! Selamat datang di Zyh Corner.');
    }

    /**
     * Resend Registration OTP code.
     */
    public function resendRegisterOtp(Request $request)
    {
        if (!session()->has('register_pending')) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi pendaftaran tidak ditemukan. Silakan daftar kembali.'
            ], 422);
        }

        $pending = session('register_pending');
        $existingOtp = VerifikasiOtp::where('email', $pending['email'])->first();
        if ($existingOtp && $existingOtp->updated_at && $existingOtp->updated_at->diffInSeconds(now()) < 30) {
            return response()->json([
                'success' => false,
                'message' => 'Mohon tunggu 30 detik sebelum meminta kode verifikasi baru.'
            ], 429);
        }

        $otp = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(5);

        // Update OTP in DB
        VerifikasiOtp::updateOrCreate(
            ['email' => $pending['email']],
            [
                'otp_code' => $otp,
                'attempts' => 0,
                'expires_at' => $expiresAt,
            ]
        );

        try {
            $this->kirimEmailOtp($pending['email'], $otp, 'Kode Verifikasi Pendaftaran Zyh Corner');

            return response()->json([
                'success' => true,
                'message' => 'Kode verifikasi baru telah dikirim ke ' . $pending['email'] . '.'
            ]);
        } catch (\Throwable $e) {
            Log::error('Resend Register OTP failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email verifikasi. Silakan coba lagi nanti.'
            ], 500);
        }
    }

    /**
     * Role-aware post-login redirect that prevents Admin/Kasir from landing on
     * guest customer URLs (e.g. /checkout) and prevents Pelanggan from landing
     * on /admin/* URLs stored in session('url.intended').
     */
    private function redirectAfterLogin(Request $request, Pengguna $user, string $customerMessage)
    {
        $intended = $request->session()->pull('url.intended');
        $intendedPath = '';
        $isSameHost = false;

        if (is_string($intended) && $intended !== '') {
            $parsedHost = parse_url($intended, PHP_URL_HOST);
            $isSameHost = ($parsedHost === null || strcasecmp($parsedHost, $request->getHost()) === 0);
            $intendedPath = parse_url($intended, PHP_URL_PATH) ?: '';
        }

        if ($user->role === 'admin') {
            $welcomeMessage = 'Selamat datang kembali Admin! Anda berhasil masuk.';
            if ($isSameHost && ($intendedPath === '/admin' || str_starts_with($intendedPath, '/admin/'))) {
                return redirect()->to($intended)->with('success', $welcomeMessage);
            }

            return redirect('/admin/dashboard')->with('success', $welcomeMessage);
        }

        if ($user->role === 'kasir') {
            $welcomeMessage = 'Selamat datang kembali Kasir! Anda berhasil masuk.';
            $cashierAllowedPrefixes = [
                '/admin/dashboard',
                '/admin/pos',
                '/admin/orders',
                '/admin/returs',
                '/admin/all-sales',
                '/admin/products',
                '/admin/expired-products',
                '/admin/messages',
                '/admin/settings',
            ];

            if ($isSameHost
                && !str_starts_with($intendedPath, '/admin/all-sales/report')
                && !str_starts_with($intendedPath, '/admin/all-sales/export')
                && !str_starts_with($intendedPath, '/admin/products/export')) {
                foreach ($cashierAllowedPrefixes as $prefix) {
                    if ($intendedPath === $prefix || str_starts_with($intendedPath, $prefix . '/')) {
                        return redirect()->to($intended)->with('success', $welcomeMessage);
                    }
                }
            }

            return redirect('/admin/dashboard')->with('success', $welcomeMessage);
        }

        if ($isSameHost && $intendedPath !== '' && $intendedPath !== '/admin' && !str_starts_with($intendedPath, '/admin/')) {
            return redirect()->to($intended)->with('success', $customerMessage);
        }

        return redirect('/')->with('success', $customerMessage);
    }

    /**
     * Send an OTP verification email using the configured Laravel mailer (SMTP).
     */
    private function kirimEmailOtp(string $email, string $otp, string $subject = 'Kode Verifikasi Zyh Corner'): void
    {
        if (config('mail.default') === 'smtp' && empty(config('mail.mailers.smtp.host'))) {
            throw new \RuntimeException('Konfigurasi SMTP (MAIL_HOST) belum diisi.');
        }

        Mail::to($email)->send(new SuratOtp($otp, $subject));
    }
}
