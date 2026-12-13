@extends('layouts.app')

@section('title', 'Pengingat Pembayaran & Log Pengiriman')

@section('content')
<div class="page-header">
    <div>
        <h2 class="page-title">Pengingat Pembayaran & Log Notifikasi</h2>
        <p class="page-subtitle">Pantau pedagang yang menunggak dan kirimkan pengingat pembayaran resmi via WhatsApp atau Email secara tercatat.</p>
    </div>
</div>

@if(session('wa_url'))
    <div style="background: #ecfdf5; border: 1.5px solid #10b981; color: #065f46; padding: 14px 18px; border-radius: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <strong style="display: block; font-size: 0.95rem;">Pesan WhatsApp untuk {{ session('wa_pedagang') }} Siap Dikirim!</strong>
            <span style="font-size: 0.82rem;">Klik tombol di samping untuk membuka aplikasi WhatsApp dengan isi pesan tagihan otomatis.</span>
        </div>
        <a href="{{ session('wa_url') }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="background: #16a34a; border-color: #16a34a; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
            Buka WhatsApp Sekarang &rarr;
        </a>
    </div>
@endif

<!-- KPI Ringkas -->
<div class="stats-grid" style="margin-bottom: 16px;">
    <div class="stat-card" style="border-left: 3px solid var(--error);">
        <div class="stat-label" style="color: var(--error);">Pedagang Memiliki Tunggakan</div>
        <div class="stat-value numeric-display" style="color: var(--error);">{{ number_format($stats['jumlah_penunggak']) }}</div>
        <div class="stat-sub">Perlu Pengingat Pembayaran</div>
    </div>
    <div class="stat-card" style="border-left: 3px solid #d97706;">
        <div class="stat-label" style="color: #b45309;">Total Nilai Piutang</div>
        <div class="stat-value numeric-display" style="color: #d97706;">Rp {{ number_format($stats['total_piutang'], 0, ',', '.') }}</div>
        <div class="stat-sub">Akumulasi Sisa Belum Lunas</div>
    </div>
    <div class="stat-card" style="border-left: 3px solid var(--secondary);">
        <div class="stat-label" style="color: var(--secondary);">Notifikasi Terkirim</div>
        <div class="stat-value numeric-display" style="color: var(--secondary);">{{ number_format($stats['total_terkirim']) }}</div>
        <div class="stat-sub">Tercatat di Log Pengiriman</div>
    </div>
    <div class="stat-card" style="border-left: 3px solid var(--outline);">
        <div class="stat-label">Pengiriman Gagal</div>
        <div class="stat-value numeric-display">{{ number_format($stats['total_gagal']) }}</div>
        <div class="stat-sub">Kontak Kosong / Kendala SMTP</div>
    </div>
</div>

<!-- Daftar Pedagang Menunggak -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
        <div>
            <h3 class="card-title" style="margin-bottom: 2px;">Daftar Monitoring Tunggakan Pedagang</h3>
            <div style="font-size: 0.78rem; color: var(--outline);">Pilih kanal pengingat WhatsApp atau Email untuk menagih secara persuasif.</div>
        </div>
        <form action="{{ route('pengingat.index') }}" method="GET" style="display: flex; gap: 8px; align-items: center;">
            <input type="text" name="search" class="form-control" placeholder="Cari nama / no kios..." value="{{ request('search') }}" style="min-height: 38px; font-size: 0.85rem; width: 210px;">
            <button type="submit" class="btn btn-primary btn-sm" style="min-height: 38px;">Cari</button>
            @if(request('search'))
                <a href="{{ route('pengingat.index') }}" class="btn btn-secondary btn-sm" style="min-height: 38px; display: inline-flex; align-items: center;">Reset</a>
            @endif
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kios</th>
                    <th>Nama Pedagang</th>
                    <th>Kontak (WA / Email)</th>
                    <th>Hari Tunggakan</th>
                    <th>Total Tunggakan</th>
                    <th style="text-align: right;">Kirim Pengingat</th>
                </tr>
            </thead>
            <tbody>
                @forelse($penunggaks as $p)
                    <tr>
                        <td><span class="badge" style="background: #f1f5f9; color: #334155; font-weight: 700;">{{ $p->no_kios }}</span></td>
                        <td>
                            <div style="font-weight: 700; color: var(--on-surface);">{{ $p->nama_pedagang }}</div>
                            <div style="font-size: 0.75rem; color: var(--outline);">{{ $p->nama_usaha ?? '-' }} ({{ $p->blok_kios }})</div>
                        </td>
                        <td style="font-size: 0.8125rem;">
                            <div>WA: <strong>{{ $p->no_telepon ?? '-' }}</strong></div>
                            <div style="color: var(--outline); font-size: 0.75rem;">Email: {{ $p->user->email ?? 'Belum ada akun email' }}</div>
                        </td>
                        <td class="numeric-display" style="font-weight: 600;">{{ $p->jumlah_hari_tunggakan }} Hari</td>
                        <td class="numeric-display" style="font-weight: 700; color: var(--error);">
                            Rp {{ number_format($p->total_tunggakan_aktif, 0, ',', '.') }}
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <div style="display: inline-flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                                <form action="{{ route('pengingat.kirim', $p->id) }}" method="POST" style="display: inline;">
                                    @csrf
                                    <input type="hidden" name="channel" value="whatsapp">
                                    <button type="submit" class="btn btn-primary btn-sm" style="background: #16a34a; border-color: #16a34a; font-weight: 600;" {{ empty($p->no_telepon) ? 'disabled title=Nomor_WA_kosong' : '' }}>
                                        Kirim WA
                                    </button>
                                </form>
                                <form action="{{ route('pengingat.kirim', $p->id) }}" method="POST" style="display: inline;">
                                    @csrf
                                    <input type="hidden" name="channel" value="email">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="font-weight: 600;" {{ empty($p->user?->email) ? 'disabled title=Email_tidak_tersedia' : '' }}>
                                        Kirim Email
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; padding: var(--space-xl); color: var(--secondary); font-weight: 600;">
                            Alhamdulillah, tidak ada pedagang yang menunggak saat ini!
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Riwayat Pengiriman Notifikasi (log_pengiriman) -->
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 16px 20px; border-bottom: 1px solid var(--outline-variant);">
        <h3 class="card-title" style="margin-bottom: 2px;">Riwayat Pengiriman Notifikasi</h3>
        <div style="font-size: 0.78rem; color: var(--outline);">Catatan pengiriman pengingat pembayaran yang tersimpan pada sistem.</div>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu Kirim</th>
                    <th>Penerima</th>
                    <th>Channel</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td style="white-space: nowrap; font-size: 0.8125rem; color: var(--on-surface-variant);">
                            {{ $log->waktu_kirim ? $log->waktu_kirim->format('d/m/Y H:i') . ' WIB' : '-' }}
                        </td>
                        <td style="font-weight: 600;">{{ $log->penerima }}</td>
                        <td>
                            <span class="badge" style="background: {{ $log->tipe_channel === 'whatsapp' ? '#dcfce7' : '#dbeafe' }}; color: {{ $log->tipe_channel === 'whatsapp' ? '#15803d' : '#1d4ed8' }}; text-transform: uppercase; font-size: 0.72rem; font-weight: 700;">
                                {{ $log->tipe_channel }}
                            </span>
                        </td>
                        <td>
                            @if($log->status === 'terkirim')
                                <span class="badge badge-bayar-lunas">Terkirim</span>
                            @else
                                <span class="badge badge-status-nonaktif">Gagal</span>
                            @endif
                        </td>
                        <td style="font-size: 0.8125rem; color: var(--on-surface-variant);">
                            <div>{{ $log->catatan }}</div>
                            @if($log->response_api)
                                <div style="font-size: 0.72rem; color: var(--outline); margin-top: 2px;">{{ $log->response_api }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; padding: var(--space-lg); color: var(--outline);">
                            Belum ada riwayat pengiriman notifikasi pengingat.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($logs->hasPages())
    <div style="margin-top: var(--space-md);">
        {{ $logs->links('pagination::bootstrap-4') }}
    </div>
@endif
@endsection
