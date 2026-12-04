<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode Verifikasi Zyh Corner</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f6f9f6; font-family: 'Poppins', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: #1a1a1a;">
    <table align="center" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; margin: 40px auto; background-color: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #e8ede8; overflow: hidden;">
        <!-- Header -->
        <tr>
            <td style="padding: 30px 40px; background-color: #00b207; text-align: center; color: white;">
                <h1 style="margin: 0; font-size: 24px; font-weight: 600; letter-spacing: 0.5px;">Zyh Corner</h1>
                <p style="margin: 5px 0 0 0; font-size: 14px; opacity: 0.9;">eCommerce & Bakery</p>
            </td>
        </tr>
        
        <!-- Content -->
        <tr>
            <td style="padding: 40px 40px 30px 40px;">
                <h2 style="margin-top: 0; font-size: 18px; font-weight: 600; color: #1a1a1a;">Halo Pelanggan Zyh Corner,</h2>
                <p style="font-size: 14px; line-height: 1.6; color: #555;">Kami menerima permintaan masuk untuk akun Anda. Silakan gunakan kode verifikasi sekali pakai (OTP) di bawah ini untuk melanjutkan proses login/registrasi:</p>
                
                <!-- OTP Box -->
                <div style="margin: 30px 0; text-align: center;">
                    <div style="display: inline-block; background-color: #f0faf1; border: 2px dashed #00b207; border-radius: 8px; padding: 15px 40px; font-size: 32px; font-weight: 700; letter-spacing: 6px; color: #00b207;">
                        {{ $otp }}
                    </div>
                    <p style="margin: 10px 0 0 0; font-size: 12px; color: #888;">Kode ini hanya berlaku selama <strong>5 menit</strong>.</p>
                </div>
                
                <p style="font-size: 14px; line-height: 1.6; color: #555;">Jika Anda tidak meminta kode ini, silakan abaikan email ini atau hubungi layanan pelanggan kami jika Anda memiliki kekhawatiran tentang keamanan akun Anda.</p>
            </td>
        </tr>
        
        <!-- Divider -->
        <tr>
            <td style="padding: 0 40px;">
                <hr style="border: 0; border-top: 1px solid #e8ede8; margin: 0;">
            </td>
        </tr>
        
        <!-- Footer -->
        <tr>
            <td style="padding: 30px 40px; text-align: center; font-size: 12px; color: #999;">
                <p style="margin: 0 0 5px 0;">Terima kasih telah berbelanja di Zyh Corner.</p>
                <p style="margin: 0;">ZyhCorner eCommerce © 2026. All Rights Reserved.</p>
            </td>
        </tr>
    </table>
</body>
</html>
