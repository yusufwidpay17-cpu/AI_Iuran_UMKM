<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Pedagang;
use App\Models\Tagihan;
use App\Models\LogPengiriman;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Carbon\Carbon;

class PengingatController extends Controller
{
    public function index(Request $request)
    {
        // 1. Aggregate unpaid bills per merchant
        $arrearsMap = Tagihan::whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])
            ->selectRaw('pedagang_id, COUNT(*) as jumlah_hari, COALESCE(SUM(nominal_tagihan - nominal_dibayar), 0) as total_tunggakan, MAX(tanggal_tagihan) as tanggal_terakhir')
            ->groupBy('pedagang_id')
            ->get()
            ->keyBy('pedagang_id');

        $pedagangIds = $arrearsMap->keys()->filter()->values();

        $pedagangsQuery = Pedagang::with(['tarif', 'user'])
            ->whereIn('id', $pedagangIds);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $pedagangsQuery->where(function ($q) use ($search) {
                $q->where('nama_pedagang', 'like', "%{$search}%")
                  ->orWhere('no_kios', 'like', "%{$search}%")
                  ->orWhere('nama_usaha', 'like', "%{$search}%");
            });
        }

        $penunggaks = $pedagangsQuery->orderBy('no_kios', 'asc')->get()->map(function ($p) use ($arrearsMap) {
            $info = $arrearsMap->get($p->id);
            $p->total_tunggakan_aktif = $info ? max(0, (float) $info->total_tunggakan) : 0.0;
            $p->jumlah_hari_tunggakan = $info ? (int) $info->jumlah_hari : 0;
            $p->tanggal_tagihan_terakhir = $info ? $info->tanggal_terakhir : null;
            return $p;
        })->sortByDesc('total_tunggakan_aktif')->values();

        // 2. Fetch dispatch history logs
        $logs = LogPengiriman::orderBy('waktu_kirim', 'desc')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'jumlah_penunggak' => $penunggaks->count(),
            'total_piutang' => $penunggaks->sum('total_tunggakan_aktif'),
            'total_terkirim' => LogPengiriman::where('status', 'terkirim')->count(),
            'total_gagal' => LogPengiriman::where('status', 'gagal')->count(),
        ];

        return view('pengingat.index', compact('penunggaks', 'logs', 'stats'));
    }

    public function kirim(Request $request, $pedagangId)
    {
        $request->validate([
            'channel' => 'required|in:whatsapp,email',
        ]);

        $channel = $request->input('channel');
        $pedagang = Pedagang::with(['tarif', 'user'])->findOrFail($pedagangId);

        $unpaidBills = Tagihan::where('pedagang_id', $pedagang->id)
            ->whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])
            ->orderBy('tanggal_tagihan', 'asc')
            ->get();

        $totalTunggakan = (float) $unpaidBills->sum(fn($b) => max(0, $b->nominal_tagihan - $b->nominal_dibayar));
        $jumlahHari = $unpaidBills->count();

        if ($totalTunggakan <= 0) {
            return back()->with('info', "Pedagang {$pedagang->nama_pedagang} tidak memiliki tunggakan aktif saat ini.");
        }

        $formattedTunggakan = number_format($totalTunggakan, 0, ',', '.');
        $kios = $pedagang->no_kios ?? '-';
        $tanggalSekarang = Carbon::today()->isoFormat('D MMMM YYYY');

        $pesan = "Assalamu'alaikum Wr. Wb.\n"
            . "Yth. Bapak/Ibu {$pedagang->nama_pedagang} (Kios {$kios}),\n\n"
            . "Kami dari Pengelola Retribusi Pasar BUMPes (AmanahLedger) menginformasikan bahwa per tanggal {$tanggalSekarang} "
            . "terdapat kewajiban retribusi lapak yang belum terselesaikan sebanyak {$jumlahHari} hari tagihan "
            . "dengan total sebesar Rp {$formattedTunggakan}.\n\n"
            . "Mohon kesediaannya untuk melakukan penyelesaian pembayaran kepada petugas penagih atau pengelola pasar. "
            . "Terima kasih atas kerja samanya.\nWassalamu'alaikum Wr. Wb.";

        if ($channel === 'whatsapp') {
            $rawPhone = preg_replace('/[^0-9]/', '', (string) $pedagang->no_telepon);
            if (empty($rawPhone)) {
                LogPengiriman::create([
                    'id' => (string) Str::uuid(),
                    'waktu_kirim' => now(),
                    'penerima' => $pedagang->nama_pedagang . ' (No. HP kosong)',
                    'tipe_channel' => 'whatsapp',
                    'status' => 'gagal',
                    'response_api' => 'Nomor telepon pedagang belum diisi.',
                    'catatan' => $pesan,
                ]);
                return back()->with('error', "Nomor WhatsApp untuk {$pedagang->nama_pedagang} belum terdaftar.");
            }

            if (str_starts_with($rawPhone, '0')) {
                $waNumber = '62' . substr($rawPhone, 1);
            } elseif (str_starts_with($rawPhone, '62')) {
                $waNumber = $rawPhone;
            } else {
                $waNumber = '62' . $rawPhone;
            }

            $waUrl = 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($pesan);

            LogPengiriman::create([
                'id' => (string) Str::uuid(),
                'waktu_kirim' => now(),
                'penerima' => "{$pedagang->nama_pedagang} ({$pedagang->no_telepon})",
                'tipe_channel' => 'whatsapp',
                'status' => 'terkirim',
                'response_api' => 'Tautan WhatsApp dibuat & dicatat oleh ' . (Auth::user()->nama ?? 'Petugas'),
                'catatan' => "Pengingat tunggakan {$jumlahHari} hari (Rp {$formattedTunggakan})",
            ]);

            AuditLog::create([
                'id' => (string) Str::uuid(),
                'user_id' => Auth::id(),
                'aksi' => 'KIRIM_PENGINGAT_WA',
                'deskripsi' => "Menyiapkan & mencatat pengingat WhatsApp kepada {$pedagang->nama_pedagang} (Kios: {$kios}, Tunggakan: Rp {$formattedTunggakan}).",
                'created_at' => now(),
            ]);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'wa_url' => $waUrl,
                    'message' => "Pengingat WhatsApp untuk {$pedagang->nama_pedagang} telah dicatat.",
                ]);
            }

            return back()
                ->with('success', "Pengingat WhatsApp untuk {$pedagang->nama_pedagang} (Kios {$kios}) berhasil disiapkan dan dicatat di log pengiriman!")
                ->with('wa_url', $waUrl)
                ->with('wa_pedagang', $pedagang->nama_pedagang);
        }

        // Channel: email
        $email = $pedagang->user->email ?? null;
        if (empty($email)) {
            LogPengiriman::create([
                'id' => (string) Str::uuid(),
                'waktu_kirim' => now(),
                'penerima' => $pedagang->nama_pedagang . ' (Tanpa Email)',
                'tipe_channel' => 'email',
                'status' => 'gagal',
                'response_api' => 'Akun email pedagang belum tertaut.',
                'catatan' => "Gagal kirim pengingat tunggakan Rp {$formattedTunggakan}",
            ]);

            return back()->with('error', "Pedagang {$pedagang->nama_pedagang} belum memiliki email akun yang tertaut. Gunakan pengingat WhatsApp atau tautkan email di Manajemen Pengguna.");
        }

        try {
            $appName = config('app.name', 'AmanahLedger');
            Mail::send('emails.pengingat-pembayaran', [
                'pedagang' => $pedagang,
                'totalTunggakan' => $totalTunggakan,
                'jumlahHari' => $jumlahHari,
                'tanggalSekarang' => $tanggalSekarang,
            ], function ($message) use ($email, $pedagang, $appName) {
                $message->to($email, $pedagang->nama_pedagang)
                        ->subject("Pengingat Kewajiban Retribusi Lapak ({$pedagang->no_kios}) - {$appName}");
            });

            LogPengiriman::create([
                'id' => (string) Str::uuid(),
                'waktu_kirim' => now(),
                'penerima' => "{$pedagang->nama_pedagang} ({$email})",
                'tipe_channel' => 'email',
                'status' => 'terkirim',
                'response_api' => 'Email SMTP berhasil dikirim.',
                'catatan' => "Pengingat tunggakan {$jumlahHari} hari (Rp {$formattedTunggakan})",
            ]);

            AuditLog::create([
                'id' => (string) Str::uuid(),
                'user_id' => Auth::id(),
                'aksi' => 'KIRIM_PENGINGAT_EMAIL',
                'deskripsi' => "Mengirim email pengingat pembayaran kepada {$pedagang->nama_pedagang} ({$email}, Tunggakan: Rp {$formattedTunggakan}).",
                'created_at' => now(),
            ]);

            return back()->with('success', "Email pengingat pembayaran berhasil dikirim ke {$email} dan dicatat ke log pengiriman.");
        } catch (\Exception $e) {
            LogPengiriman::create([
                'id' => (string) Str::uuid(),
                'waktu_kirim' => now(),
                'penerima' => "{$pedagang->nama_pedagang} ({$email})",
                'tipe_channel' => 'email',
                'status' => 'gagal',
                'response_api' => substr($e->getMessage(), 0, 500),
                'catatan' => "Gagal kirim pengingat tunggakan Rp {$formattedTunggakan}",
            ]);

            return back()->with('error', 'Gagal mengirim email pengingat: ' . $e->getMessage());
        }
    }
}
