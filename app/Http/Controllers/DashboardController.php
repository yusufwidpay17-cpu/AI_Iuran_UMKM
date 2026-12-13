<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Pedagang;
use App\Models\Tagihan;
use App\Models\Lapak;
use App\Models\KalenderOperasional;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today()->format('Y-m-d');
        $user = auth()->user();

        // JIKA PENGGUNA ADALAH PEDAGANG: Tampilkan Dashboard Khusus Pedagang
        if ($user && $user->role === 'pedagang') {
            $pedagang = $user->pedagang ?? ($user->pedagang_id ? Pedagang::with('tarif')->find($user->pedagang_id) : null);

            $tagihanHariIni = null;
            $totalTagihanBulanIni = 0;
            $totalTagihanSemua = 0;
            $totalDibayarBulanIni = 0;
            $totalDibayarSemua = 0;
            $totalTunggakanPedagang = 0;
            $jumlahHariMenunggak = 0;
            $tagihanBelumLunas = collect([]);
            $tagihanTerbaru = collect([]);
            $pembayaranTerakhir = null;
            $riwayatPembayaran = collect([]);

            if ($pedagang) {
                // 1. Tagihan Hari Ini
                $tagihanHariIni = Tagihan::where('pedagang_id', $pedagang->id)
                    ->where('tanggal_tagihan', $today)
                    ->first();

                // 2. Periode Berjalan (Bulan Ini)
                $startThisMonth = Carbon::now()->startOfMonth()->format('Y-m-d');
                $endThisMonth = Carbon::now()->endOfMonth()->format('Y-m-d');

                $totalTagihanBulanIni = Tagihan::where('pedagang_id', $pedagang->id)
                    ->whereBetween('tanggal_tagihan', [$startThisMonth, $endThisMonth])
                    ->sum('nominal_tagihan');

                $totalDibayarBulanIni = Tagihan::where('pedagang_id', $pedagang->id)
                    ->whereBetween('tanggal_tagihan', [$startThisMonth, $endThisMonth])
                    ->sum('nominal_dibayar');

                $totalTagihanSemua = Tagihan::where('pedagang_id', $pedagang->id)
                    ->sum('nominal_tagihan');

                $totalDibayarSemua = Tagihan::where('pedagang_id', $pedagang->id)
                    ->sum('nominal_dibayar');

                // 3. Sisa Tagihan / Tunggakan
                $unpaidBills = Tagihan::where('pedagang_id', $pedagang->id)
                    ->whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])
                    ->orderBy('tanggal_tagihan', 'desc')
                    ->get();

                $totalTunggakanPedagang = $unpaidBills->sum(function($item) {
                    return max(0, $item->nominal_tagihan - $item->nominal_dibayar);
                });
                $jumlahHariMenunggak = $unpaidBills->count();
                $tagihanBelumLunas = $unpaidBills;

                // 4. Daftar Tagihan Terbaru (6 Terakhir)
                $tagihanTerbaru = Tagihan::where('pedagang_id', $pedagang->id)
                    ->where('status_bayar', '!=', 'dibatalkan')
                    ->orderBy('tanggal_tagihan', 'desc')
                    ->limit(6)
                    ->get();

                // 5. Pembayaran Terakhir
                $pembayaranTerakhir = Tagihan::where('pedagang_id', $pedagang->id)
                    ->where('nominal_dibayar', '>', 0)
                    ->orderBy('waktu_bayar', 'desc')
                    ->orderBy('tanggal_tagihan', 'desc')
                    ->first();

                // 6. Riwayat Pembayaran (10 Terakhir)
                $riwayatPembayaran = Tagihan::where('pedagang_id', $pedagang->id)
                    ->where('nominal_dibayar', '>', 0)
                    ->orderBy('waktu_bayar', 'desc')
                    ->orderBy('tanggal_tagihan', 'desc')
                    ->limit(10)
                    ->get();
            }

            return view('dashboard.pedagang', compact(
                'pedagang',
                'tagihanHariIni',
                'totalTagihanBulanIni',
                'totalTagihanSemua',
                'totalDibayarBulanIni',
                'totalDibayarSemua',
                'totalTunggakanPedagang',
                'jumlahHariMenunggak',
                'tagihanBelumLunas',
                'tagihanTerbaru',
                'pembayaranTerakhir',
                'riwayatPembayaran'
            ));
        }

        // 1. Merchant & Lapak Operational Stats
        $totalPedagang = Pedagang::count();
        $pedagangAktif = Pedagang::where('status_pedagang', 'aktif')->count();
        $pedagangNonaktif = Pedagang::where('status_pedagang', 'nonaktif')->count();
        $totalLapak = Lapak::count();
        if ($totalLapak == 0) {
            $totalLapak = Pedagang::whereNotNull('no_kios')->count();
        }

        // 2. Today's Bill Status
        $todayBills = Tagihan::with('pedagang')
            ->where('tanggal_tagihan', $today)
            ->where('status_bayar', '!=', 'dibatalkan')
            ->get();
        
        $sudahBayarHariIniCount = $todayBills->where('status_bayar', 'lunas')->count();
        $belumBayarHariIniCount = $todayBills->whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])->count();
        
        $targetIuranHariIni = $todayBills->sum('nominal_tagihan');
        $totalIuranTerkumpulHariIni = $todayBills->sum('nominal_dibayar');
        $sisaBelumBayarHariIni = max(0, $targetIuranHariIni - $totalIuranTerkumpulHariIni);

        $persenPelunasanHariIni = $targetIuranHariIni > 0 
            ? round(($totalIuranTerkumpulHariIni / $targetIuranHariIni) * 100, 1) 
            : 0;

        // 3. Arrears, Monthly Income & Period Comparison
        $totalTunggakan = (float) Tagihan::whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])
            ->selectRaw('COALESCE(SUM(nominal_tagihan - nominal_dibayar), 0) as total')
            ->value('total');

        $startThisMonth = Carbon::now()->startOfMonth()->format('Y-m-d');
        $endThisMonth = Carbon::now()->endOfMonth()->format('Y-m-d');
        $incomeThisMonth = (float) Tagihan::whereBetween('tanggal_tagihan', [$startThisMonth, $endThisMonth])->sum('nominal_dibayar');

        $startLastMonth = Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d');
        $endLastMonth = Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d');
        $incomeLastMonth = (float) Tagihan::whereBetween('tanggal_tagihan', [$startLastMonth, $endLastMonth])->sum('nominal_dibayar');
        $totalPenerimaanSemua = (float) Tagihan::sum('nominal_dibayar');
        $incomeComparisonPct = $incomeLastMonth > 0
            ? round((($incomeThisMonth - $incomeLastMonth) / $incomeLastMonth) * 100, 1)
            : null;

        // 3b. Pembebasan Retribusi (Tagihan dibatalkan & Hari Bebas Iuran Kalender Operasional)
        $cancelledBills = Tagihan::with('tarif')->where('status_bayar', 'dibatalkan')->get();
        $pembebasanTagihanCount = $cancelledBills->count();
        $pembebasanDariTagihan = (float) $cancelledBills->sum(function ($t) {
            return (float) ($t->tarif->nominal_harian ?? 0);
        });
        $cancelledDates = $cancelledBills->map(function ($t) {
            return Carbon::parse($t->tanggal_tagihan)->format('Y-m-d');
        })->unique()->all();

        $bebasIuranRules = KalenderOperasional::where('status', 'aktif')
            ->where('kebijakan_iuran', 'bebas_iuran')
            ->whereDate('tanggal_mulai', '<=', $today)
            ->get();

        $activeMerchantsWithTarif = Pedagang::with('tarif')->where('status_pedagang', 'aktif')->get();
        $pembebasanDariKalender = 0.0;
        $countedFreeDates = [];
        foreach ($bebasIuranRules as $rule) {
            $cur = Carbon::parse($rule->tanggal_mulai);
            $end = Carbon::parse($rule->tanggal_selesai)->min(Carbon::today());
            while ($cur->lte($end)) {
                $dStr = $cur->format('Y-m-d');
                if (!isset($countedFreeDates[$dStr])) {
                    $countedFreeDates[$dStr] = true;
                    if (!in_array($dStr, $cancelledDates, true)) {
                        foreach ($activeMerchantsWithTarif as $m) {
                            if (empty($m->tanggal_daftar) || Carbon::parse($m->tanggal_daftar)->format('Y-m-d') < $dStr) {
                                $pembebasanDariKalender += (float) ($m->tarif->nominal_harian ?? 0);
                            }
                        }
                    }
                }
                $cur->addDay();
            }
        }
        $hariBebasIuranCount = count($countedFreeDates);
        $totalPembebasanRetribusi = $pembebasanDariTagihan + $pembebasanDariKalender;

        // 4. Section B: Pedagang Belum Bayar Hari Ini (with days arrears and total arrears optimized via batch query)
        $unpaidMerchantsToday = Tagihan::with('pedagang')
            ->where('tanggal_tagihan', $today)
            ->whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])
            ->get();

        $unpaidPedagangIds = $unpaidMerchantsToday->pluck('pedagang_id')->unique()->filter()->values();

        if ($unpaidPedagangIds->isNotEmpty()) {
            $arrearsMap = Tagihan::whereIn('pedagang_id', $unpaidPedagangIds)
                ->whereIn('status_bayar', ['belum_bayar', 'bayar_sebagian'])
                ->selectRaw('pedagang_id, count(*) as hari_count, COALESCE(SUM(nominal_tagihan - nominal_dibayar), 0) as total_tunggakan')
                ->groupBy('pedagang_id')
                ->get()
                ->keyBy('pedagang_id');

            $unpaidMerchantsToday->each(function($tgh) use ($arrearsMap) {
                $item = $arrearsMap->get($tgh->pedagang_id);
                $tgh->total_tunggakan_pedagang = $item ? max(0, $item->total_tunggakan) : max(0, $tgh->nominal_tagihan - $tgh->nominal_dibayar);
                $tgh->jumlah_hari_menunggak = $item ? $item->hari_count : 1;
            });
        }

        // 5. Section C: Top 5 Merchants with Largest Arrears
        $topArrears = Pedagang::select(
                'pedagang.id',
                'pedagang.nama_pedagang',
                'pedagang.no_kios',
                'pedagang.blok_kios',
                DB::raw('SUM(tagihan.nominal_tagihan - tagihan.nominal_dibayar) as total_tunggakan')
            )
            ->join('tagihan', 'pedagang.id', '=', 'tagihan.pedagang_id')
            ->whereIn('tagihan.status_bayar', ['belum_bayar', 'bayar_sebagian'])
            ->groupBy('pedagang.id', 'pedagang.nama_pedagang', 'pedagang.no_kios', 'pedagang.blok_kios')
            ->orderByDesc('total_tunggakan')
            ->limit(5)
            ->get();

        // 6. Section D: Recent Transactions
        $recentTransactions = Tagihan::with(['pedagang', 'petugas'])
            ->where('nominal_dibayar', '>', 0)
            ->orderBy('waktu_bayar', 'desc')
            ->limit(6)
            ->get();

        // 7. Section E: Charts (7 days & Monthly)
        $sevenDaysAgo = Carbon::today()->subDays(6)->format('Y-m-d');
        $raw7DaysData = Tagihan::selectRaw('tanggal_tagihan, SUM(nominal_dibayar) as total_dibayar')
            ->whereBetween('tanggal_tagihan', [$sevenDaysAgo, $today])
            ->groupBy('tanggal_tagihan')
            ->orderBy('tanggal_tagihan', 'asc')
            ->get();

        $chart7Labels = [];
        $chart7Values = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $dateStr = $date->format('Y-m-d');
            $label = $date->isoFormat('D MMM');
            $match = $raw7DaysData->first(function($item) use ($dateStr) {
                return Carbon::parse($item->tanggal_tagihan)->format('Y-m-d') === $dateStr;
            });
            
            $chart7Labels[] = $label;
            $chart7Values[] = $match ? (float)$match->total_dibayar : 0.00;
        }

        // Monthly income chart (last 6 months)
        $chartMonthLabels = [];
        $chartMonthValues = [];
        for ($m = 5; $m >= 0; $m--) {
            $month = Carbon::now()->subMonths($m);
            $startM = $month->copy()->startOfMonth()->format('Y-m-d');
            $endM = $month->copy()->endOfMonth()->format('Y-m-d');
            $val = Tagihan::whereBetween('tanggal_tagihan', [$startM, $endM])->sum('nominal_dibayar');

            $chartMonthLabels[] = $month->isoFormat('MMM YYYY');
            $chartMonthValues[] = (float)$val;
        }

        return view('dashboard.index', compact(
            'totalPedagang',
            'pedagangAktif',
            'pedagangNonaktif',
            'totalLapak',
            'sudahBayarHariIniCount',
            'belumBayarHariIniCount',
            'targetIuranHariIni',
            'totalIuranTerkumpulHariIni',
            'sisaBelumBayarHariIni',
            'persenPelunasanHariIni',
            'totalTunggakan',
            'incomeThisMonth',
            'incomeLastMonth',
            'incomeComparisonPct',
            'totalPenerimaanSemua',
            'totalPembebasanRetribusi',
            'pembebasanTagihanCount',
            'hariBebasIuranCount',
            'unpaidMerchantsToday',
            'topArrears',
            'recentTransactions',
            'chart7Labels',
            'chart7Values',
            'chartMonthLabels',
            'chartMonthValues'
        ));
    }
}
