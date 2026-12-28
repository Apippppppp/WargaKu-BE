<?php

use App\Http\Controllers\Api\BillBatchController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillController;
use App\Http\Controllers\Api\EnvironmentController;
use App\Http\Controllers\Api\FeeTypeController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\HouseholdController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PlatformConfigController;
use App\Http\Controllers\Api\ScopeController;
use App\Http\Controllers\Api\UsersController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Middleware\EnsureFamilyMember;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API JSON WargaKu (dipanggil frontend Vue lewat fetch/AJAX)
|--------------------------------------------------------------------------
| Rute ditaruh di web.php (bukan api.php) supaya memakai session + CSRF
| cookie bawaan Laravel: SPA dan API satu domain, tanpa token manual.
*/

$pengurus  = EnsureRole::class . ':KETUA_RT,KETUA_RW';
$keuangan  = EnsureRole::class . ':BENDAHARA';
$laporan   = EnsureRole::class . ':BENDAHARA,KETUA_RT,KETUA_RW';
$warga     = EnsureRole::class . ':KEPALA_KELUARGA,ANGGOTA_KELUARGA';
$kepala    = EnsureRole::class . ':KEPALA_KELUARGA';
$rw        = EnsureRole::class . ':KETUA_RW';
$super     = EnsureRole::class . ':SUPER_ADMIN';
$family    = EnsureFamilyMember::class;
$billing   = EnsureRole::class . ':BENDAHARA,KETUA_RT,KETUA_RW';
$laporanAll= EnsureRole::class . ':BENDAHARA,KETUA_RT,KETUA_RW,SUPER_ADMIN';

Route::prefix('api')->group(function () use ($pengurus, $keuangan, $laporan, $warga, $kepala, $rw, $super, $family, $billing, $laporanAll) {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth')->group(function () use ($pengurus, $keuangan, $laporan, $warga, $kepala, $rw, $super, $family, $billing, $laporanAll) {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::get('scopes', [ScopeController::class, 'index']);

        // Undangan keluarga (akun anggota keluarga yang belum bergabung)
        Route::get('family/invitations', [InvitationController::class, 'index']);
        Route::post('family/invitations/{id}/accept', [InvitationController::class, 'accept']);
        Route::post('family/invitations/{id}/reject', [InvitationController::class, 'reject']);

        // Tagihan & pembayaran (wajib sudah tergabung dalam keluarga)
        Route::get('bills', [BillController::class, 'index'])->middleware($family);
        Route::get('bills/{id}', [BillController::class, 'show'])->whereNumber('id')->middleware($family);
        Route::post('bills/issue', [BillController::class, 'issue'])->middleware([$family, $pengurus]);
        Route::post('bills/bulk', [BillBatchController::class, 'store'])->middleware([$family, $billing]);
        Route::get('bill-batches', [BillBatchController::class, 'index'])->middleware([$family, $laporanAll]);
        Route::get('bill-batches/{id}', [BillBatchController::class, 'show'])->whereNumber('id')->middleware([$family, $laporanAll]);

        Route::get('transactions', [PaymentController::class, 'history'])->middleware($family);
        Route::get('payments/pending', [PaymentController::class, 'pending'])->middleware([$family, $keuangan]);
        Route::get('payments/{id}', [PaymentController::class, 'show'])->whereNumber('id')->middleware($family);
        Route::get('payments/{id}/proof', [PaymentController::class, 'proof'])->whereNumber('id')->middleware($family);
        Route::get('payments/{id}/invoice', [InvoiceController::class, 'preview'])->whereNumber('id')->middleware([$family, $warga]);
        Route::get('payments/{id}/invoice/pdf', [InvoiceController::class, 'downloadPdf'])->whereNumber('id')->middleware([$family, $warga]);
        Route::post('payments', [PaymentController::class, 'store'])->middleware([$family, $kepala]);
        Route::post('payments/cash', [PaymentController::class, 'cash'])->middleware([$family, $keuangan]);
        Route::post('payments/{id}/confirm', [PaymentController::class, 'confirm'])->middleware([$family, $keuangan]);
        Route::post('payments/{id}/reject', [PaymentController::class, 'reject'])->middleware([$family, $keuangan]);

        // Laporan & master data
        Route::get('finance-summary', [FinanceController::class, 'summary'])->middleware($laporan);
        Route::get('rt-recap', [FinanceController::class, 'rtRecap'])->middleware($rw);
        Route::get('households', [HouseholdController::class, 'index'])->middleware($laporan);
        Route::get('fee-types', [FeeTypeController::class, 'index'])->middleware($laporan);
        Route::put('fee-types/{id}', [FeeTypeController::class, 'update'])->middleware($laporan);

        // Warga
        Route::get('members', [MemberController::class, 'index'])->middleware($warga);
        Route::post('members/invite', [MemberController::class, 'invite'])->middleware($kepala);
        Route::delete('members/{id}', [MemberController::class, 'destroy'])->whereNumber('id')->middleware($kepala);

        // Pengumuman & kegiatan
        Route::get('announcements', [AnnouncementController::class, 'index']);
        Route::post('announcements', [AnnouncementController::class, 'store'])->middleware($pengurus);
        Route::patch('announcements/{id}/publish', [AnnouncementController::class, 'publish'])->middleware($pengurus);
        Route::get('activities', [ActivityController::class, 'index'])->middleware($pengurus);
        Route::post('activities', [ActivityController::class, 'store'])->middleware($pengurus);

        // Log aktivitas
        Route::get('audit-logs', [AuditLogController::class, 'index'])
            ->middleware(EnsureRole::class . ':KETUA_RT,KETUA_RW,SUPER_ADMIN');

        // Platform (Super Admin)
        Route::get('environments', [EnvironmentController::class, 'index'])->middleware($super);
        Route::post('environments/{id}/verify', [EnvironmentController::class, 'verify'])->middleware($super);
        Route::get('platform-config', [PlatformConfigController::class, 'show'])->middleware($super);
        Route::put('platform-config', [PlatformConfigController::class, 'update'])->middleware($super);

        Route::get('users', [UsersController::class, 'index'])->middleware($super);
        Route::post('users', [UsersController::class, 'store'])->middleware($super);
        Route::put('users/{id}', [UsersController::class, 'update'])->middleware($super);
        Route::patch('users/{id}/status', [UsersController::class, 'status'])->middleware($super);
    });

    // Endpoint /api/... yang tidak ada: balas JSON, bukan halaman SPA.
    Route::any('{any}', fn () => response()->json(['message' => 'Endpoint tidak ditemukan.'], 404))->where('any', '.*');
});

/*
| Hasil build frontend (npm run build:laravel) diletakkan di public/spa.
| Semua alamat non-API (/login, /warga, /pengurus, ...) diarahkan ke index.html milik Vue Router.
*/
Route::fallback(function () {
    $index = public_path('spa/index.html');

    abort_unless(is_file($index), 404, 'Frontend belum di-build. Jalankan: npm run build:laravel');

    return response()->file($index, ['Cache-Control' => 'no-cache']);
});
