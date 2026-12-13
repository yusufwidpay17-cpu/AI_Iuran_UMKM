<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pedagang extends Model
{
    use HasFactory;

    protected $table = 'pedagang';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'nama_pedagang',
        'no_ktp',
        'no_telepon',
        'alamat_lengkap',
        'rt',
        'rw',
        'desa_kelurahan',
        'kecamatan',
        'kabupaten_kota',
        'provinsi',
        'kode_pos',
        'nama_usaha',
        'kategori_usaha',
        'kategori_usaha_detail',
        'no_kios',
        'blok_kios',
        'tanggal_daftar',
        'status_pedagang',
        'status_legal',
        'foto_profil',
        'foto_ktp',
        'foto_izin_usaha',
        'catatan',
        'tarif_id',
        'saldo_deposit',
    ];

    private function resolveImageUrl(?string $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        if (str_starts_with($value, 'data:image') || str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return asset($value);
    }

    public function getFotoProfilUrlAttribute()
    {
        return $this->resolveImageUrl($this->foto_profil);
    }

    public function getFotoKtpUrlAttribute()
    {
        return $this->resolveImageUrl($this->foto_ktp);
    }

    public function getFotoIzinUsahaUrlAttribute()
    {
        return $this->resolveImageUrl($this->foto_izin_usaha);
    }

    public function tarif()
    {
        return $this->belongsTo(Tarif::class, 'tarif_id', 'id');
    }

    public function tagihan()
    {
        return $this->hasMany(Tagihan::class, 'pedagang_id', 'id');
    }

    public function fiturPolaBayar()
    {
        return $this->hasMany(FiturPolaBayar::class, 'pedagang_id', 'id');
    }

    public function segmentasi()
    {
        return $this->hasOne(SegmentasiPedagang::class, 'pedagang_id', 'id');
    }

    public function user()
    {
        return $this->hasOne(User::class, 'pedagang_id', 'id');
    }
}

