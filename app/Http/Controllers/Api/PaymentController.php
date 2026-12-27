<?php

namespace App\Http\Controllers\Api;

use App\Models\Pembayaran;
use App\Models\Rumah;
use App\Models\Tagihan;
use App\Support\Audit;
use App\Support\Fmt;
use App\Support\Presenters;
use App\Support\Scope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentController extends ApiController
{
    /** Antrean verifikasi milik Bendahara (status MENUNGGU). */
    public function pending(Request $request)
    {
        $ids = $this->scopeIds($request);

        $rows = Pembayaran::with(['tagihan.rumah', 'pembayar'])
            ->where('status', 'MENUNGGU')
            ->whereHas('tagihan.rumah', fn ($q) => $q->whereIn('lingkungan_id', $ids))
            ->orderBy('dibayar_pada')
            ->get();

        return response()->json($rows->map(fn ($p) => Presenters::pendingPayment($p))->values());
    }

    /** Riwayat transaksi (yang sudah dikonfirmasi / ditolak). */
    public function history(Request $request)
    {
        $u = $request->user();

        $q = Pembayaran::with(['tagihan.rumah', 'pembayar'])
            ->whereIn('status', ['DIKONFIRMASI', 'DITOLAK'])
            ->orderByDesc('dibayar_pada')->orderByDesc('id');

        if ($this->isResident($request)) {
            $q->whereHas('tagihan', fn ($t) => $t->where('rumah_id', $u->rumah_id));
        } else {
            $ids = $this->scopeIds($request);
            $q->whereHas('tagihan.rumah', fn ($r) => $r->whereIn('lingkungan_id', $ids));
        }

        return response()->json($q->limit(500)->get()->map(fn ($p) => Presenters::transaction($p))->values());
    }

    /** Kepala keluarga menekan "Bayar": dicatat MENUNGGU sampai dikonfirmasi Bendahara. */
    public function store(Request $request)
    {
        $u = $request->user();

        $data = $request->validate([
            'billId' => 'required|integer',
            'amount' => 'required|numeric|gt:0|max:99999999',
            'method' => 'required|string|max:60',
            'proof'  => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ]);
        [$metode, $ref] = $this->normalizeMethod($data['method']);
        $amount = round((float) $data['amount'], 2);

        $path = $request->file('proof')?->store('bukti-pembayaran', 'local');

        try {
            $payment = DB::transaction(function () use ($u, $data, $metode, $ref, $amount, $path) {
                $t = Tagihan::whereKey($data['billId'])->where('rumah_id', $u->rumah_id)->lockForUpdate()->first();
                if (! $t) {
                    throw ValidationException::withMessages(['billId' => 'Tagihan tidak ditemukan.']);
                }
                if (in_array($t->status, ['LUNAS', 'DIBATALKAN'], true)) {
                    throw ValidationException::withMessages(['billId' => 'Tagihan ini sudah lunas atau dibatalkan.']);
                }

                $pending = (float) $t->pembayaran()->where('status', 'MENUNGGU')->sum('nominal');
                $sisa = (float) $t->total - (float) $t->dibayar - $pending;
                if ($amount > $sisa + 0.001) {
                    throw ValidationException::withMessages([
                        'amount' => $sisa <= 0
                            ? 'Masih ada pembayaran yang menunggu verifikasi untuk seluruh sisa tagihan ini.'
                            : 'Nominal melebihi sisa tagihan yang bisa dibayar (' . Fmt::rupiah($sisa) . ').',
                    ]);
                }

                $p = Pembayaran::create([
                    'tagihan_id'       => $t->id,
                    'pembayar_id'      => $u->id,
                    'nominal'          => $amount,
                    'metode'           => $metode,
                    'referensi_metode' => $ref,
                    'bukti_path'       => $path,
                    'status'           => 'MENUNGGU',
                    'dibayar_pada'     => now(),
                ]);

                Audit::log($u, 'AJUKAN_PEMBAYARAN', 'Tagihan ' . $u->rumah?->nomor_rumah, Fmt::rupiah($amount) . ' via ' . Fmt::method($metode, $ref), $u->lingkungan_id);

                return $p;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return response()->json(['id' => $payment->id, 'message' => 'Pembayaran dikirim untuk verifikasi.'], 201);
    }

    /** Detail satu transaksi pembayaran beserta tagihan terkait. */
    public function show(Request $request, int $id)
    {
        $p = Pembayaran::with(['tagihan.rumah.kepalaKeluarga', 'pembayar'])->findOrFail($id);
        $u = $request->user();

        if ($this->isResident($request)) {
            abort_unless((int) $p->tagihan?->rumah_id === (int) $u->rumah_id, 403, 'Transaksi ini bukan milik keluarga Anda.');
        } else {
            abort_unless(in_array((int) $p->tagihan?->rumah?->lingkungan_id, $this->scopeIds($request), true), 403, 'Transaksi ini di luar wilayah kewenangan Anda.');
        }

        $data = Presenters::transactionDetail($p);
        $data['invoiceAvailable'] = $this->isResident($request)
            && in_array($p->status, ['DIKONFIRMASI', 'DITOLAK'], true);

        return response()->json($data);
    }

    /** Unduh/inline bukti pembayaran dengan cek scope per peran. */
    public function proof(Request $request, int $id)
    {
        $p = Pembayaran::with('tagihan.rumah')->findOrFail($id);

        abort_unless($this->canViewProof($request->user(), $p), 403, 'Bukti pembayaran ini di luar kewenangan Anda.');
        abort_unless($p->bukti_path && Storage::disk('local')->exists($p->bukti_path), 404, 'Bukti pembayaran tidak tersedia.');

        return response()->file(Storage::disk('local')->path($p->bukti_path), [
            'Content-Disposition' => 'inline; filename="' . basename($p->bukti_path) . '"',
        ]);
    }

    private function canViewProof($u, Pembayaran $p): bool
    {
        if ($u->peran === 'SUPER_ADMIN') {
            return true;
        }

        $rumah = $p->tagihan?->rumah;
        if (! $rumah) {
            return false;
        }

        if (in_array($u->peran, ['KEPALA_KELUARGA', 'ANGGOTA_KELUARGA'], true)) {
            return (int) $rumah->id === (int) $u->rumah_id;
        }

        return in_array((int) $rumah->lingkungan_id, Scope::ids($u), true);
    }

    /** Bendahara: konfirmasi. Trigger MySQL otomatis menambah tagihan.dibayar & mengubah status tagihan. */
    public function confirm(Request $request, int $id)
    {
        $u = $request->user();
        $ids = $this->scopeIds($request);

        DB::transaction(function () use ($u, $id, $ids) {
            $p = $this->lockPayment($id, $ids);
            $t = Tagihan::whereKey($p->tagihan_id)->lockForUpdate()->first();

            if ($t->status === 'DIBATALKAN') {
                throw ValidationException::withMessages(['payment' => 'Tagihan sudah dibatalkan.']);
            }
            if ((float) $t->dibayar + (float) $p->nominal > (float) $t->total + 0.001) {
                throw ValidationException::withMessages([
                    'payment' => 'Nominal melebihi sisa tagihan. Tolak pembayaran ini dan minta warga mengajukan ulang.',
                ]);
            }

            $p->update([
                'status'            => 'DIKONFIRMASI',
                'dikonfirmasi_oleh' => $u->id,
                'dikonfirmasi_pada' => now(),
            ]);

            $rumah = Rumah::find($t->rumah_id);
            Audit::log($u, 'KONFIRMASI_PEMBAYARAN', 'Tagihan ' . $rumah?->nomor_rumah, 'Nominal ' . Fmt::rupiah($p->nominal) . ' via ' . Fmt::method($p->metode, $p->referensi_metode), $rumah?->lingkungan_id);
        });

        return response()->json(['message' => 'Pembayaran dikonfirmasi.']);
    }

    public function reject(Request $request, int $id)
    {
        $u = $request->user();
        $ids = $this->scopeIds($request);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        DB::transaction(function () use ($u, $id, $ids, $data) {
            $p = $this->lockPayment($id, $ids);
            $t = Tagihan::find($p->tagihan_id);

            $p->update([
                'status'            => 'DITOLAK',
                'catatan'           => $data['reason'],
                'dikonfirmasi_oleh' => $u->id,
                'dikonfirmasi_pada' => now(),
            ]);

            $rumah = Rumah::find($t->rumah_id);
            Audit::log($u, 'TOLAK_PEMBAYARAN', 'Tagihan ' . $rumah?->nomor_rumah, 'Alasan: ' . $data['reason'], $rumah?->lingkungan_id);
        });

        return response()->json(['message' => 'Pembayaran ditolak.']);
    }

    /** Tombol "Catat tunai" milik Bendahara: langsung berstatus DIKONFIRMASI. */
    public function cash(Request $request)
    {
        $u = $request->user();
        $ids = $this->scopeIds($request);

        $data = $request->validate([
            'billId' => 'required|integer',
            'amount' => 'required|numeric|gt:0|max:99999999',
            'method' => 'nullable|string|max:60',
        ]);
        $amount = round((float) $data['amount'], 2);
        [$metode, $ref] = $this->normalizeMethod($data['method'] ?? 'tunai');
        if ($metode === 'ONLINE') {
            $metode = 'TUNAI';
            $ref = null;
        }

        DB::transaction(function () use ($u, $ids, $data, $amount, $metode, $ref) {
            $t = Tagihan::whereKey($data['billId'])->lockForUpdate()->first();
            $rumah = $t ? Rumah::find($t->rumah_id) : null;
            if (! $t || ! $rumah || ! in_array((int) $rumah->lingkungan_id, $ids, true)) {
                throw ValidationException::withMessages(['billId' => 'Tagihan tidak ditemukan di wilayah Anda.']);
            }
            if (in_array($t->status, ['LUNAS', 'DIBATALKAN'], true)) {
                throw ValidationException::withMessages(['billId' => 'Tagihan ini sudah lunas atau dibatalkan.']);
            }
            if ((float) $t->dibayar + $amount > (float) $t->total + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal melebihi sisa tagihan (' . Fmt::rupiah((float) $t->total - (float) $t->dibayar) . ').',
                ]);
            }

            Pembayaran::create([
                'tagihan_id'        => $t->id,
                'pembayar_id'       => $rumah->kepala_keluarga_id ?: $u->id,
                'nominal'           => $amount,
                'metode'            => $metode,
                'referensi_metode'  => $ref,
                'status'            => 'DIKONFIRMASI',
                'catatan'           => 'Dicatat langsung oleh bendahara',
                'dibayar_pada'      => now(),
                'dikonfirmasi_oleh' => $u->id,
                'dikonfirmasi_pada' => now(),
            ]);

            Audit::log($u, 'CATAT_PEMBAYARAN_TUNAI', 'Tagihan ' . $rumah->nomor_rumah, Fmt::rupiah($amount) . ' via ' . Fmt::method($metode, $ref), $rumah->lingkungan_id);
        });

        return response()->json(['message' => 'Pembayaran tercatat.'], 201);
    }

    /** Kunci baris pembayaran, pastikan ada di wilayah akun ini dan masih MENUNGGU. */
    private function lockPayment(int $id, array $ids): Pembayaran
    {
        $p = Pembayaran::whereKey($id)->lockForUpdate()->first();
        abort_unless($p, 404, 'Pembayaran tidak ditemukan.');

        $lingk = Rumah::whereKey(Tagihan::whereKey($p->tagihan_id)->value('rumah_id'))->value('lingkungan_id');
        abort_unless(in_array((int) $lingk, $ids, true), 403, 'Pembayaran ini di luar wilayah Anda.');
        abort_unless($p->status === 'MENUNGGU', 409, 'Pembayaran ini sudah diproses.');

        return $p;
    }

    /** Terima kode (ONLINE/TUNAI/TRANSFER) maupun label dari UI ("Online (Simulasi QRIS)"). */
    private function normalizeMethod(string $m): array
    {
        $l = Str::lower($m);

        if (str_contains($l, 'online') || str_contains($l, 'qris')) {
            return ['ONLINE', 'QRIS (Simulasi)'];
        }
        if (str_contains($l, 'tunai')) {
            return ['TUNAI', null];
        }

        return ['TRANSFER', null];
    }
}
