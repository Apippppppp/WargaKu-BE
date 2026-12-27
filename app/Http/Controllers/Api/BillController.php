<?php

namespace App\Http\Controllers\Api;

use App\Models\JenisIuran;
use App\Models\Rumah;
use App\Models\Tagihan;
use App\Models\TagihanBatch;
use App\Support\Audit;
use App\Support\Fmt;
use App\Support\Presenters;
use App\Support\Scope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillController extends ApiController
{
    public function index(Request $request)
    {
        $u = $request->user();

        $q = Tagihan::query()
            ->with('rumah.kepalaKeluarga')
            ->withSum(['pembayaran as pending_amount' => fn ($p) => $p->where('status', 'MENUNGGU')], 'nominal')
            ->orderByDesc('jatuh_tempo')
            ->orderByDesc('id');

        if ($this->isResident($request)) {
            // Warga hanya boleh melihat tagihan rumahnya sendiri.
            $q->where('rumah_id', $u->rumah_id);
        } else {
            $ids = $this->scopeIds($request);
            $q->whereHas('rumah', fn ($r) => $r->whereIn('lingkungan_id', $ids));
        }

        return response()->json(
            $q->limit(1000)->get()->map(fn ($t) => Presenters::bill($t))->values()
        );
    }

    /** Detail satu tagihan + riwayat pembayaran, status transaksi, dan akses invoice. */
    public function show(Request $request, int $id)
    {
        $u = $request->user();
        $t = Tagihan::with([
            'rumah.kepalaKeluarga',
            'rumah.lingkungan',
            'jenisIuran',
            'pembayaran' => fn ($q) => $q->orderByDesc('dibayar_pada'),
        ])->findOrFail($id);

        $resident = $this->isResident($request);
        if ($resident) {
            abort_unless((int) $t->rumah_id === (int) $u->rumah_id, 403, 'Tagihan ini bukan milik keluarga Anda.');
        } else {
            abort_unless(in_array((int) $t->rumah?->lingkungan_id, $this->scopeIds($request), true), 403, 'Tagihan ini di luar wilayah kewenangan Anda.');
        }

        $payments = $t->pembayaran->map(fn ($p) => Presenters::transaction($p))->values();
        $invoicePayment = $t->pembayaran
            ->first(fn ($p) => in_array($p->status, ['DIKONFIRMASI', 'DITOLAK'], true));

        $remaining = max(0, (float) $t->total - (float) $t->dibayar);
        $pending = $t->pembayaran->where('status', 'MENUNGGU')->sum('nominal');
        $canPay = $resident
            && $u->peran === 'KEPALA_KELUARGA'
            && ! in_array($t->status, ['LUNAS', 'DIBATALKAN'], true)
            && $remaining - (float) $pending > 0.001;

        return response()->json([
            'bill'    => Presenters::bill($t),
            'payments'=> $payments,
            'totals'  => [
                'total'    => (float) $t->total,
                'paid'     => (float) $t->dibayar,
                'pending'  => (float) $pending,
                'remaining'=> $remaining,
            ],
            'canPay'  => $canPay,
            // Nominal pembayaran selalu berasal dari sisa tagihan di backend.
            'payAmount' => max(0, $remaining - (float) $pending),
            'paymentMethods' => [
                ['code' => 'TRANSFER', 'label' => 'Transfer Bank', 'available' => false, 'reason' => 'Rekening tujuan belum dikonfigurasi oleh pengelola.'],
                ['code' => 'QRIS', 'label' => 'QRIS', 'available' => false, 'reason' => 'Payment gateway QRIS belum dikonfigurasi.'],
            ],
            'invoice' => $invoicePayment ? [
                'available' => $resident,
                'paymentId' => (int) $invoicePayment->id,
                'status'    => Fmt::PAYMENT_STATUS[$invoicePayment->status] ?? $invoicePayment->status,
            ] : ['available' => false],
            'batch' => $t->batch_id ? TagihanBatch::with('diterbitkanOleh')->find($t->batch_id) : null,
            'publisher' => $t->batch_id
                ? TagihanBatch::with('diterbitkanOleh')->find($t->batch_id)?->diterbitkanOleh?->nama_lengkap
                : ($t->diterbitkan_oleh ? \App\Models\Pengguna::find($t->diterbitkan_oleh)?->nama_lengkap : null),
        ]);
    }

    /** Tombol "Terbitkan tagihan" milik Ketua RT / RW (berbasis jenis iuran). */
    public function issue(Request $request)
    {
        $u = $request->user();

        $data = $request->validate([
            'jenisIuranId'  => 'nullable|integer',
            'feeType'       => 'nullable|string|max:100|required_without:jenisIuranId',
            'period'        => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'lingkungan_id' => 'nullable|integer',
        ]);

        $lingkId = Scope::one($u, $data['lingkungan_id'] ?? null);

        $jenis = JenisIuran::where('lingkungan_id', $lingkId)->where('aktif', 1)
            ->when(
                $data['jenisIuranId'] ?? null,
                fn ($q, $id) => $q->where('id', $id),
                function ($q) use ($data) {
                    $needle = trim($data['feeType'] ?? '');
                    $q->where(fn ($w) => $w
                        ->where('nama', 'like', '%' . addcslashes($needle, '%_\\') . '%')
                        ->orWhere('kategori', strtoupper(str_replace(' ', '_', $needle))));
                }
            )->first();

        abort_unless($jenis, 422, 'Jenis iuran tidak ditemukan untuk lingkungan ini.');

        $hari = min(28, max(1, (int) $jenis->hari_jatuh_tempo));
        $due = Carbon::createFromFormat('Y-m-d', $data['period'] . '-01')->day($hari)->toDateString();
        $judul = $jenis->nama . ', ' . Fmt::periodLong($data['period']);

        $houses = Rumah::where('lingkungan_id', $lingkId)->where('status', 'AKTIF')->count();

        $issued = 0;
        DB::transaction(function () use ($u, $data, $jenis, $judul, $due, $lingkId, $houses, &$issued) {
            $batch = TagihanBatch::create([
                'lingkungan_id'    => $lingkId,
                'judul'            => $judul,
                'kategori'         => $jenis->kategori,
                'deskripsi'        => null,
                'tujuan'           => null,
                'nominal'          => $jenis->nominal,
                'periode'          => $data['period'],
                'jatuh_tempo'      => $due,
                'diterbitkan_oleh' => $u->id,
                'diterbitkan_pada' => now(),
            ]);

            // INSERT IGNORE + UNIQUE KEY uq_tagihan_rutin: rumah yang sudah punya tagihan serupa dilewati.
            $issued = DB::affectingStatement(
                "INSERT IGNORE INTO tagihan
                    (rumah_id, jenis_iuran_id, batch_id, judul, kategori, periode, total, status, jatuh_tempo, diterbitkan_oleh, diterbitkan_pada)
                 SELECT r.id, ?, ?, ?, ?, ?, ?, 'BELUM_DIBAYAR', ?, ?, ?
                   FROM rumah r
                  WHERE r.lingkungan_id = ? AND r.status = 'AKTIF'",
                [$jenis->id, $batch->id, $judul, $jenis->kategori, $data['period'], $jenis->nominal, $due, $u->id, now(), $lingkId]
            );

            if ($issued === 0) {
                $batch->delete();
            }
        });

        Audit::log($u, 'TERBITKAN_TAGIHAN', 'Periode ' . Fmt::period($data['period']), "Total {$issued} rumah ({$jenis->nama})", $lingkId);

        return response()->json([
            'issued'  => $issued,
            'houses'  => $houses,
            'skipped' => max(0, $houses - $issued),
            'message' => "Tagihan diterbitkan ke {$issued} rumah.",
        ], 201);
    }
}
