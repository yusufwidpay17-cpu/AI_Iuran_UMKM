@extends('layouts.app')

@section('title', 'Audit Log & Riwayat Aktivitas Admin')

@section('content')
<div class="page-header">
    <div>
        <h2 class="page-title">Audit Log & Riwayat Aktivitas Admin</h2>
        <p class="page-subtitle">Penelusuran jejak perubahan kalender operasional, penyesuaian tagihan, transaksi, dan aktivitas akun secara transparan.</p>
    </div>
    <div style="display: flex; gap: var(--space-sm); flex-wrap: wrap;">
        <a href="{{ route('kalender.index') }}" class="btn btn-secondary">
            Kembali ke Kalender Operasional
        </a>
    </div>
</div>

<!-- Ringkasan Audit -->
<div class="stats-grid" style="margin-bottom: 16px;">
    <div class="stat-card" style="border-left: 3px solid var(--primary);">
        <div class="stat-label" style="color: var(--primary);">Total Catatan Audit</div>
        <div class="stat-value numeric-display">{{ number_format($stats['total']) }}</div>
        <div class="stat-sub">Seluruh Jejak Aktivitas Tercatat</div>
    </div>
    <div class="stat-card" style="border-left: 3px solid var(--secondary);">
        <div class="stat-label" style="color: var(--secondary);">Perubahan Kalender & Koreksi</div>
        <div class="stat-value numeric-display" style="color: var(--secondary);">{{ number_format($stats['kalender']) }}</div>
        <div class="stat-sub">Agenda Libur, Bebas Iuran & Koreksi</div>
    </div>
    <div class="stat-card" style="border-left: 3px solid #d97706;">
        <div class="stat-label" style="color: #b45309;">Aktivitas Transaksi Retribusi</div>
        <div class="stat-value numeric-display" style="color: #d97706;">{{ number_format($stats['transaksi']) }}</div>
        <div class="stat-sub">Pembayaran, Cicilan & Status Lapak</div>
    </div>
</div>

<!-- Filter Bar -->
<form action="{{ route('audit-log.index') }}" method="GET" class="filter-bar">
    <div class="filter-item" style="flex: 1.5;">
        <label for="search" class="form-label">Cari Keterangan / Aksi</label>
        <input type="text" name="search" id="search" class="form-control" placeholder="Kata kunci (alasan, nama pedagang, dll)..." value="{{ request('search') }}">
    </div>

    <div class="filter-item">
        <label for="kategori" class="form-label">Kategori Aktivitas</label>
        <select name="kategori" id="kategori" class="form-control">
            <option value="">Semua Aktivitas</option>
            <option value="kalender" {{ request('kategori') === 'kalender' ? 'selected' : '' }}>Kalender Operasional & Koreksi</option>
            <option value="transaksi" {{ request('kategori') === 'transaksi' ? 'selected' : '' }}>Transaksi & Tagihan</option>
            <option value="auth" {{ request('kategori') === 'auth' ? 'selected' : '' }}>Login, Logout & Keamanan</option>
            @foreach($aksiList as $aksi)
                <option value="{{ $aksi }}" {{ request('kategori') === $aksi ? 'selected' : '' }}>{{ $aksi }}</option>
            @endforeach
        </select>
    </div>

    <div class="filter-item">
        <label for="user_id" class="form-label">Admin / Petugas</label>
        <select name="user_id" id="user_id" class="form-control">
            <option value="">Semua Pengguna</option>
            @foreach($users as $u)
                <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>{{ $u->nama }} ({{ ucfirst($u->role) }})</option>
            @endforeach
        </select>
    </div>

    <div class="filter-item">
        <label for="start_date" class="form-label">Dari Tanggal</label>
        <input type="date" name="start_date" id="start_date" class="form-control" value="{{ request('start_date') }}">
    </div>

    <div class="filter-item">
        <label for="end_date" class="form-label">Sampai Tanggal</label>
        <input type="date" name="end_date" id="end_date" class="form-control" value="{{ request('end_date') }}">
    </div>

    <div style="flex-shrink: 0; display: flex; gap: 6px;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="{{ route('audit-log.index') }}" class="btn btn-secondary" style="display: inline-flex; align-items: center;">Reset</a>
    </div>
</form>

<!-- Audit Table -->
<div class="card" style="padding: 0; overflow: hidden;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="white-space: nowrap;">Waktu</th>
                    <th>Pelaku (Admin/Petugas)</th>
                    <th>Jenis Aksi</th>
                    <th>Detail Perubahan & Deskripsi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    @php
                        $badgeStyle = 'background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;';
                        if (str_contains($log->aksi, 'CALENDAR') || str_contains($log->aksi, 'KALENDER')) {
                            $badgeStyle = 'background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;';
                        } elseif (str_contains($log->aksi, 'TRANSACTION') || str_contains($log->aksi, 'BILL') || str_contains($log->aksi, 'ABSENT')) {
                            $badgeStyle = 'background: #fffbeb; color: #b45309; border: 1px solid #fde68a;';
                        } elseif (str_contains($log->aksi, 'FAILED') || str_contains($log->aksi, 'CANCEL') || str_contains($log->aksi, 'CABUT')) {
                            $badgeStyle = 'background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;';
                        }
                    @endphp
                    <tr>
                        <td style="white-space: nowrap; font-size: 0.8125rem; color: var(--on-surface-variant);">
                            <div style="font-weight: 700; color: var(--on-surface);">
                                {{ $log->created_at ? $log->created_at->format('d/m/Y') : '-' }}
                            </div>
                            <div style="font-size: 0.75rem;">
                                {{ $log->created_at ? $log->created_at->format('H:i:s') . ' WIB' : '' }}
                            </div>
                        </td>
                        <td style="white-space: nowrap;">
                            <div style="font-weight: 600; color: var(--on-surface);">{{ $log->user->nama ?? 'Sistem / Terhapus' }}</div>
                            @if($log->user)
                                <div style="font-size: 0.75rem; color: var(--outline); text-transform: capitalize;">{{ $log->user->role }}</div>
                            @endif
                        </td>
                        <td style="white-space: nowrap;">
                            <span style="font-size: 0.72rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; display: inline-block; {{ $badgeStyle }}">
                                {{ $log->aksi }}
                            </span>
                        </td>
                        <td style="font-size: 0.84rem; color: var(--on-surface-variant); line-height: 1.5; min-width: 280px;">
                            {{ $log->deskripsi }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="text-align: center; padding: var(--space-xl); color: var(--outline);">
                            Belum ada catatan aktivitas yang sesuai filter.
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
