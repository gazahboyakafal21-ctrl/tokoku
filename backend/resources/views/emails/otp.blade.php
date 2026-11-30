<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode OTP SiTOKO - Serba Ada</title>
</head>
<body style="margin:0;padding:30px 12px;background:#f4f6f8;font-family:Arial,sans-serif;color:#20252b;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;">
        <div style="padding:28px;text-align:center;background:#172554;color:#ffffff;">
            <h1 style="margin:0;font-size:27px;">SiTOKO - Serba Ada</h1>
            <p style="margin:8px 0 0;color:#dbeafe;font-size:13px;">Serba Ada</p>
        </div>

        <div style="padding:32px 26px;text-align:center;">
            <h2 style="margin:0 0 12px;font-size:21px;">Verifikasi Akun</h2>

            <p style="font-size:14px;line-height:1.7;color:#596273;">
                Halo! Gunakan kode berikut untuk {{ $purposeLabel }} SiTOKO - Serba Ada.
            </p>

            <div style="margin:26px 0;padding:18px;background:#eff6ff;border-radius:10px;">
                <div style="font-size:32px;font-weight:bold;letter-spacing:9px;color:#1d4ed8;">
                    {{ $code }}
                </div>
            </div>

            <p style="font-size:13px;color:#596273;">
                Kode ini berlaku selama <strong>5 menit</strong>.
            </p>

            <p style="font-size:13px;line-height:1.7;color:#596273;">
                Jangan berikan kode ini kepada siapa pun, termasuk pihak yang
                mengaku sebagai tim SiTOKO - Serba Ada.
            </p>

            <p style="margin-top:28px;font-size:12px;color:#9299a5;">
                Jika kamu tidak merasa melakukan permintaan ini, abaikan email ini.
            </p>
        </div>

        <div style="padding:18px;text-align:center;background:#f8fafc;color:#9299a5;font-size:11px;">
            © {{ date('Y') }} SiTOKO - Serba Ada
        </div>
    </div>
</body>
</html>
