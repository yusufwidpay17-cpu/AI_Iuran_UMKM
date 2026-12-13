<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pengingat Kewajiban Retribusi Lapak - {{ config('app.name', 'AmanahLedger') }}</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 24px; color: #1e293b;">
    <div style="max-width: 540px; margin: 0 auto; background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 32px; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
        <div style="text-align: center; margin-bottom: 24px;">
            <h2 style="color: #0b5331; margin: 0; font-size: 22px;">{{ config('app.name', 'AmanahLedger') }}</h2>
            <p style="color: #64748b; font-size: 13px; margin-top: 4px;">Sistem Informasi Retribusi UMKM Pesantren (BUMPes)</p>
        </div>

        <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;">

        <p style="font-size: 15px; line-height: 1.5;">Assalamu’alaikum Wr. Wb.,</p>
        <p style="font-size: 15px; line-height: 1.5;">Yth. Bapak/Ibu <strong>{{ $pedagang->nama_pedagang }}</strong> (Kios <strong>{{ $pedagang->no_kios ?? '-' }}</strong>),</p>

        <p style="font-size: 14px; line-height: 1.6; color: #334155;">
            Melalui pesan ini kami informasikan rekapitulasi kewajiban retribusi lapak Anda per tanggal <strong>{{ $tanggalSekarang }}</strong> yang masih tercatat belum lunas:
        </p>

        <div style="background: #fffbeb; border: 1.5px solid #fde68a; border-radius: 10px; padding: 18px; margin: 20px 0; text-align: center;">
            <div style="font-size: 12px; font-weight: bold; color: #b45309; text-transform: uppercase;">Total Sisa Kewajiban ({{ $jumlahHari }} Hari Tagihan)</div>
            <div style="font-size: 28px; font-weight: 800; color: #dc2626; margin-top: 6px;">Rp {{ number_format($totalTunggakan, 0, ',', '.') }}</div>
        </div>

        <p style="font-size: 14px; line-height: 1.6; color: #334155;">
            Mohon kesediaannya untuk menyelesaikan pembayaran retribusi kepada petugas penagih atau langsung melalui pengelola pasar. Anda juga dapat memantau rincian tagihan secara transparan melalui Portal Pedagang.
        </p>

        <p style="font-size: 13px; color: #64748b; margin-top: 24px;">
            Terima kasih atas perhatian dan kerja samanya.<br>
            Wassalamu’alaikum Wr. Wb.
        </p>

        <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 24px 0;">
        <p style="font-size: 12px; color: #94a3b8; text-align: center; margin: 0;">
            &copy; {{ date('Y') }} {{ config('app.name', 'AmanahLedger') }} &bull; BUMPes Digital
        </p>
    </div>
</body>
</html>
