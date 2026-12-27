<?php

namespace App\Http\Middleware;

use App\Models\AnggotaKeluarga;
use Closure;
use Illuminate\Http\Request;

/**
 * Memastikan anggota keluarga sudah menerima undangan dan tergabung aktif dalam rumah.
 * Jika belum bergabung, akses ke data keluarga, tagihan, pembayaran, dan invoice ditolak (403).
 */
class EnsureFamilyMember
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();

        if (! $u) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Kepala keluarga / pengurus / admin selalu lolos
        if ($u->peran !== 'ANGGOTA_KELUARGA') {
            return $next($request);
        }

        if (! $u->rumah_id) {
            return response()->json([
                'message' => 'Anda belum tergabung dalam keluarga. Silakan terima undangan dari Kepala Keluarga.',
                'code'    => 'FAMILY_NOT_JOINED',
            ], 403);
        }

        $active = AnggotaKeluarga::where('rumah_id', $u->rumah_id)
            ->where('pengguna_id', $u->id)
            ->where('status', 'AKTIF')
            ->exists();

        if (! $active) {
            return response()->json([
                'message' => 'Keanggotaan keluarga Anda belum aktif atau undangan belum diterima.',
                'code'    => 'FAMILY_NOT_JOINED',
            ], 403);
        }

        return $next($request);
    }
}
