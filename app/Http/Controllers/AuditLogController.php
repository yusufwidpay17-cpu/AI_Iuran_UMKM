<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AuditLog;
use App\Models\User;

class AuditLogController extends Controller
{
    private const CALENDAR_ACTIONS = [
        'CREATE_OPERATIONAL_CALENDAR',
        'UPDATE_OPERATIONAL_CALENDAR',
        'CANCEL_OPERATIONAL_CALENDAR',
        'KOREKSI_TAGIHAN_KALENDER',
    ];

    private const TRANSACTION_ACTIONS = [
        'CREATE_MANUAL_BILL',
        'UPDATE_MANUAL_BILL',
        'UPDATE_TRANSACTION',
        'MARK_ABSENT',
    ];

    public function index(Request $request)
    {
        $query = AuditLog::with('user');

        if ($request->filled('kategori')) {
            $kat = $request->input('kategori');
            if ($kat === 'kalender') {
                $query->whereIn('aksi', self::CALENDAR_ACTIONS);
            } elseif ($kat === 'transaksi') {
                $query->whereIn('aksi', self::TRANSACTION_ACTIONS);
            } elseif ($kat === 'auth') {
                $query->whereIn('aksi', ['LOGIN', 'LOGOUT', 'RESET_PASSWORD', 'RESET_PASSWORD_MASSAL', 'AKTIVASI_AKUN']);
            } else {
                $query->where('aksi', $kat);
            }
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('deskripsi', 'like', "%{$search}%")
                  ->orWhere('aksi', 'like', "%{$search}%");
            });
        }

        $logs = $query->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => AuditLog::count(),
            'kalender' => AuditLog::whereIn('aksi', self::CALENDAR_ACTIONS)->count(),
            'transaksi' => AuditLog::whereIn('aksi', self::TRANSACTION_ACTIONS)->count(),
        ];

        $users = User::orderBy('nama', 'asc')->get(['id', 'nama', 'role']);
        $aksiList = AuditLog::select('aksi')->distinct()->orderBy('aksi', 'asc')->pluck('aksi');

        return view('audit_log.index', compact('logs', 'stats', 'users', 'aksiList'));
    }
}
