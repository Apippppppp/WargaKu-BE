<?php

namespace App\Http\Controllers\Api;

use App\Models\AnggotaKeluarga;
use App\Models\Pengguna;
use App\Models\UndanganAnggota;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberController extends ApiController
{
    private const RELATION = [
        'KEPALA_KELUARGA' => 'Kepala Keluarga',
        'ISTRI'           => 'Istri',
        'SUAMI'           => 'Suami',
        'ANAK'            => 'Anak',
        'LAINNYA'         => 'Anggota keluarga',
    ];

    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->rumah_id, 403, 'Anda belum tergabung dalam keluarga.');

        $rows = AnggotaKeluarga::where('rumah_id', $u->rumah_id)
            ->whereIn('status', ['AKTIF', 'MENUNGGU_DITERIMA'])
            ->orderByRaw("hubungan = 'KEPALA_KELUARGA' DESC")->orderBy('id')->get();

        return response()->json($rows->map(fn ($a) => [
            'id'       => (int) $a->id,
            'name'     => $a->nama_lengkap,
            'relation' => self::RELATION[$a->hubungan] ?? $a->hubungan,
            'status'   => $a->status === 'AKTIF' ? 'ACTIVE' : 'INVITED',
        ])->values());
    }

    /**
     * Undang anggota baru berdasarkan email. Akun tujuan harus sudah terdaftar
     * sebagai ANGGOTA_KELUARGA; bila belum ada baris anggota, dibuat sebagai
     * MENUNGGU_DITERIMA lalu dihubungkan saat undangan diterima.
     */
    public function invite(Request $request)
    {
        $u = $request->user();
        abort_unless($u->rumah_id, 403, 'Anda belum tergabung dalam keluarga.');

        $data = $request->validate([
            'name'  => 'required|string|max:100',
            'email' => 'required|email|max:150',
        ]);
        $data['email'] = mb_strtolower($data['email']);

        DB::transaction(function () use ($u, $data) {
            $invitee = Pengguna::where('email', $data['email'])->first();

            if ($invitee && $invitee->peran !== 'ANGGOTA_KELUARGA') {
                throw ValidationException::withMessages(['email' => 'Akun dengan email ini bukan anggota keluarga.']);
            }

            $duplicate = UndanganAnggota::where('email', $data['email'])
                ->where('status', 'MENUNGGU')->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['email' => 'Email ini masih memiliki undangan yang menunggu jawaban.']);
            }

            if ($invitee && $invitee->rumah_id) {
                throw ValidationException::withMessages(['email' => $invitee->rumah_id === $u->rumah_id
                    ? 'Akun ini sudah tergabung di rumah Anda.'
                    : 'Akun ini sudah tergabung dalam keluarga lain.']);
            }

            $existingMember = AnggotaKeluarga::where('pengguna_id', $invitee?->id)
                ->where('status', 'AKTIF')->exists();
            if ($existingMember) {
                throw ValidationException::withMessages(['email' => 'Akun ini sudah menjadi anggota keluarga aktif.']);
            }

            $anggota = AnggotaKeluarga::create([
                'rumah_id'     => $u->rumah_id,
                'pengguna_id'  => null,
                'nama_lengkap' => $data['name'],
                'hubungan'     => 'LAINNYA',
                'status'       => 'MENUNGGU_DITERIMA',
            ]);

            UndanganAnggota::create([
                'rumah_id'            => $u->rumah_id,
                'pengguna_id'         => $invitee?->id,
                'anggota_keluarga_id' => $anggota->id,
                'nama'                => $data['name'],
                'email'               => $data['email'],
                'token'               => Str::random(48),
                'status'              => 'MENUNGGU',
                'diundang_oleh'       => $u->id,
                'diundang_pada'       => now(),
            ]);

            Audit::log($u, 'UNDANG_ANGGOTA', 'Rumah ' . $u->rumah?->nomor_rumah, 'Mengundang ' . $data['email'], $u->lingkungan_id);
        });

        return response()->json(['message' => 'Undangan dicatat untuk ' . $data['email']], 201);
    }
}
