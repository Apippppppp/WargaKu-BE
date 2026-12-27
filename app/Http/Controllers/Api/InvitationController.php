<?php

namespace App\Http\Controllers\Api;

use App\Models\AnggotaKeluarga;
use App\Models\UndanganAnggota;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvitationController extends ApiController
{
    /** Daftar undangan yang diterima oleh pengguna saat ini (berdasarkan email). */
    public function index(Request $request)
    {
        $u = $request->user();

        $rows = UndanganAnggota::with(['rumah.kepalaKeluarga', 'pengundang'])
            ->where('email', $u->email)
            ->where('status', 'MENUNGGU')
            ->orderByDesc('diundang_pada')
            ->get();

        return response()->json($rows->map(fn ($inv) => [
            'id'          => (int) $inv->id,
            'houseNo'     => $inv->rumah?->nomor_rumah,
            'inviterName' => $inv->pengundang?->nama_lengkap ?? $inv->rumah?->kepalaKeluarga?->nama_lengkap,
            'date'        => $inv->diundang_pada,
        ])->values());
    }

    public function accept(Request $request, int $id)
    {
        $u = $request->user();
        abort_unless($u->peran === 'ANGGOTA_KELUARGA', 403, 'Hanya akun anggota keluarga yang dapat menerima undangan.');

        DB::transaction(function () use ($u, $id) {
            $inv = UndanganAnggota::whereKey($id)
                ->where('email', $u->email)
                ->where('status', 'MENUNGGU')
                ->lockForUpdate()
                ->first();

            if (! $inv) {
                throw ValidationException::withMessages(['invitation' => 'Undangan tidak ditemukan atau sudah kedaluwarsa.']);
            }

            if ($u->rumah_id && $u->rumah_id !== $inv->rumah_id) {
                throw ValidationException::withMessages(['invitation' => 'Anda sudah tergabung dalam keluarga lain.']);
            }

            // Perbarui user
            $u->update([
                'rumah_id'      => $inv->rumah_id,
                'lingkungan_id' => $inv->rumah?->lingkungan_id,
            ]);

            // Perbarui atau buat anggota keluarga aktif
            if ($inv->anggota_keluarga_id) {
                AnggotaKeluarga::whereKey($inv->anggota_keluarga_id)->update([
                    'pengguna_id' => $u->id,
                    'status'      => 'AKTIF',
                ]);
            } else {
                AnggotaKeluarga::updateOrCreate(
                    ['rumah_id' => $inv->rumah_id, 'nama_lengkap' => $u->nama_lengkap],
                    ['pengguna_id' => $u->id, 'hubungan' => 'LAINNYA', 'status' => 'AKTIF']
                );
            }

            $inv->update([
                'status'        => 'DITERIMA',
                'pengguna_id'   => $u->id,
                'direspons_pada' => now(),
            ]);

            // Kedaluwarsakan undangan lain untuk email ini di rumah lain
            UndanganAnggota::where('email', $u->email)
                ->where('status', 'MENUNGGU')
                ->update(['status' => 'KADALUARSA', 'direspons_pada' => now()]);

            Audit::log($u, 'TERIMA_UNDANGAN', 'Rumah ' . $inv->rumah?->nomor_rumah, 'Bergabung ke keluarga', $inv->rumah?->lingkungan_id);
        });

        return response()->json(['message' => 'Undangan diterima. Selamat datang di keluarga baru Anda.']);
    }

    public function reject(Request $request, int $id)
    {
        $u = $request->user();
        abort_unless($u->peran === 'ANGGOTA_KELUARGA', 403, 'Hanya akun anggota keluarga yang dapat menolak undangan.');

        DB::transaction(function () use ($u, $id) {
            $inv = UndanganAnggota::whereKey($id)
                ->where('email', $u->email)
                ->where('status', 'MENUNGGU')
                ->lockForUpdate()
                ->first();

            if (! $inv) {
                throw ValidationException::withMessages(['invitation' => 'Undangan tidak ditemukan.']);
            }

            $inv->update([
                'status'         => 'DITOLAK',
                'pengguna_id'    => $u->id,
                'direspons_pada' => now(),
            ]);

            if ($inv->anggota_keluarga_id) {
                AnggotaKeluarga::whereKey($inv->anggota_keluarga_id)->update(['status' => 'NONAKTIF']);
            }

            Audit::log($u, 'TOLAK_UNDANGAN', 'Rumah ' . $inv->rumah?->nomor_rumah, 'Menolak undangan', $inv->rumah?->lingkungan_id);
        });

        return response()->json(['message' => 'Undangan ditolak.']);
    }
}
