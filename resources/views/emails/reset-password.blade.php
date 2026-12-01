<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Atur Ulang Password SIPKOM</title>
</head>
<body style="margin:0; padding:0; background:#eef5f1; font-family:Arial,Helvetica,sans-serif; color:#1d2b24;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef5f1; padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                    style="max-width:560px; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 10px 30px rgba(20,72,47,.12);">
                    <tr>
                        <td style="background:linear-gradient(120deg,#226b4b,#1d5c3f); padding:26px 28px;">
                            <p style="margin:0; color:#ffffff; font-size:20px; font-weight:bold; letter-spacing:1px;">SIPKOM</p>
                            <p style="margin:4px 0 0; color:#e2c46a; font-size:11px; letter-spacing:1px; text-transform:uppercase;">
                                Sistem Pengelolaan Kompensasi Mahasiswa
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 14px; font-size:15px;">Halo,</p>
                            <p style="margin:0 0 16px; font-size:14px; line-height:1.65;">
                                Kami menerima permintaan untuk mengatur ulang password akun SIPKOM Anda.
                                Tekan tombol di bawah untuk membuat password baru.
                            </p>

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:6px 0 22px;">
                                <tr>
                                    <td style="background:#0f8a50; border-radius:9px;">
                                        <a href="{{ $url }}"
                                            style="display:inline-block; padding:13px 26px; color:#ffffff; font-size:14px; font-weight:bold; text-decoration:none;">
                                            Atur Password Baru
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 14px; font-size:13px; color:#5b6b63; line-height:1.6;">
                                Tautan ini berlaku selama {{ $menit }} menit. Setelah kedaluwarsa, minta tautan baru
                                dari halaman Lupa Password.
                            </p>
                            <p style="margin:0 0 20px; font-size:13px; color:#5b6b63; line-height:1.6;">
                                Abaikan email ini bila Anda tidak meminta pengaturan ulang password.
                            </p>

                            <p style="margin:0 0 6px; font-size:12px; color:#8aa79a;">Bila tombol tidak bisa dibuka, salin tautan berikut ke browser:</p>
                            <p style="margin:0; font-size:12px; color:#0f8a50; word-break:break-all;">{{ $url }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#f4faf6; padding:16px 28px; border-top:1px solid #d9e9df;">
                            <p style="margin:0; font-size:11px; color:#5b6b63; line-height:1.6;">
                                Jurusan Teknik Informatika, Politeknik Negeri Bengkalis
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
