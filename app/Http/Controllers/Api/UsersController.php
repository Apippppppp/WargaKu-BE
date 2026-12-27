<?php

namespace App\Http\Controllers\Api;

use App\Models\Lingkungan;
use App\Models\Pengguna;
use App\Support\Audit;
use App\Support\Presenters;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan akun pengurus (Ketua RT / Ketua RW) oleh Super Admin.
 * Tabel pengguna tidak punya kolom username; username = bagian lokal email.
 */
class UsersController extends ApiController
{
    private const ADMIN_ROLES = ['KETUA_RT', 'KETUA_RW'];

    public function index(Request $request)
    {
        $rows = Pengguna::with(['lingkungan', 'rumah.lingkungan'])
            ->whereIn('peran', self::ADMIN_ROLES)
            ->orderBy('peran')->orderBy('nama_lengkap')
            ->get();

        return response()->json($rows->map(fn ($u) => Presenters::user($u))->values());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $user = Pengguna::create([
            'lingkungan_id' => $data['lingkungan_id'],
            'nama_lengkap' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'nomor_telepon' => $data['phone'] ?? null,
            'kata_sandi' => Hash::make($data['password']),
            'peran' => $data['peran'],
            'status' => 'AKTIF',
        ]);

        Audit::log($request->user(), 'TAMBAH_PENGGUNA', $user->nama_lengkap, $user->peran.' / '.$user->email, $user->lingkungan_id);

        return response()->json(Presenters::user($user->fresh()), 201);
    }

    public function update(Request $request, int $id)
    {
        $user = $this->findAdmin($id);
        $data = $this->validated($request, $user);

        $payload = [
            'lingkungan_id' => $data['lingkungan_id'],
            'nama_lengkap' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'nomor_telepon' => $data['phone'] ?? null,
            'peran' => $data['peran'],
        ];
        if (! empty($data['password'])) {
            $payload['kata_sandi'] = Hash::make($data['password']);
        }

        $user->update($payload);

        Audit::log($request->user(), 'UBAH_PENGGUNA', $user->nama_lengkap, null, $user->lingkungan_id);

        return response()->json(Presenters::user($user->fresh()));
    }

    public function status(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:ACTIVE,SUSPENDED']);

        $user = $this->findAdmin($id);
        abort_if((int) $user->id === (int) $request->user()->id, 422, 'Tidak dapat mengubah status akun sendiri.');

        $status = $data['status'] === 'ACTIVE' ? 'AKTIF' : 'NONAKTIF';
        $user->update(['status' => $status]);

        Audit::log($request->user(), 'UBAH_STATUS_PENGGUNA', $user->nama_lengkap, 'Status: '.$status, $user->lingkungan_id);

        return response()->json(Presenters::user($user->fresh()));
    }

    private function validated(Request $request, ?Pengguna $user = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:150', Rule::unique('pengguna', 'email')->ignore($user?->id)],
            'phone' => 'nullable|string|max:20',
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6', 'max:255'],
            'role' => 'required|string',
            'lingkungan_id' => 'required|integer',
        ]);

        $peran = Roles::db($data['role']) ?? $data['role'];
        if (! in_array($peran, self::ADMIN_ROLES, true)) {
            throw ValidationException::withMessages(['role' => 'Role harus Admin RT atau Admin RW.']);
        }

        $lingkungan = Lingkungan::find($data['lingkungan_id']);
        $jenis = $peran === 'KETUA_RW' ? 'RW' : 'RT';
        if (! $lingkungan || $lingkungan->jenis !== $jenis || $lingkungan->status !== 'VERIFIED') {
            throw ValidationException::withMessages([
                'lingkungan_id' => "Wilayah harus lingkungan {$jenis} berstatus VERIFIED.",
            ]);
        }

        $data['peran'] = $peran;

        return $data;
    }

    private function findAdmin(int $id): Pengguna
    {
        $user = Pengguna::findOrFail($id);
        abort_unless(in_array($user->peran, self::ADMIN_ROLES, true), 404, 'Akun pengurus tidak ditemukan.');

        return $user;
    }
}
