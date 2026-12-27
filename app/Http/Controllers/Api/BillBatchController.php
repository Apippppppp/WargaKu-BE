<?php

namespace App\Http\Controllers\Api;

use App\Models\Tagihan;
use App\Models\TagihanBatch;
use App\Models\Rumah;
use App\Models\Pembayaran;
use App\Support\Audit;
use App\Support\Fmt;
use App\Support\Presenters;
use App\Support\Scope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillBatchController extends ApiController
{
    /** Daftar batch tagihan massal dalam scope. */
    public function index(Request $request)
    {
        $ids = $this->scopeIds($request);

        $batches = TagihanBatch::with(['diterbitkanOleh'])
            ->whereIn('lingkungan_id', $ids)
            ->orderByDesc('diterbitkan_pada')
            ->limit(100)
            ->get();

        return response()->json($batches->map(function ($b) {
            $tagihans = Tagihan::where('batch_id', $b->id)->get();
            $totalBilled = $tagihans->sum('total');
            $totalPaid = $tagihans->sum('dibayar');
            $housesCount = $tagihans->count();
            $paidCount = $tagihans->where('status', 'LUNAS')->count();

            return [
                'id'              => (int) $b->id,
                'title'           => $b->judul,
                'category'        => Fmt::CATEGORY[$b->kategori] ?? $b->kategori,
                'period'          => Fmt::period($b->periode),
                'periodRaw'       => $b->periode,
                'amountPerHouse'  => (float) $b->nominal,
                'dueDate'         => Fmt::date($b->jatuh_tempo),
                'dueDateRaw'      => substr((string) $b->jatuh_tempo, 0, 10),
                'issuedAt'        => Fmt::dateTime($b->diterbitkan_pada),
                'housesCount'     => $housesCount,
                'paidCount'       => $paidCount,
                'unpaidCount'     => max(0, $housesCount - $paidCount),
                'totalBilled'     => (float) $totalBilled,
                'totalPaid'       => (float) $totalPaid,
                'totalOutstanding'=> (float) max(0, $totalBilled - $totalPaid),
                'publisher'       => $b->diterbitkanOleh?->nama_lengkap,
            ];
        })->values());
    }

    /** Detail batch beserta daftar rumah penerima dan status pembayaran masing-masing. */
    public function show(Request $request, int $id)
    {
        $ids = $this->scopeIds($request);
        $batch = TagihanBatch::with(['diterbitkanOleh'])->findOrFail($id);

        abort_unless(in_array((int) $batch->lingkungan_id, $ids, true), 403, 'Batch tagihan ini di luar wilayah kewenangan Anda.');

        $tagihans = Tagihan::with(['rumah.kepalaKeluarga', 'pembayaran' => fn ($q) => $q->orderByDesc('dibayar_pada')])
            ->where('batch_id', $batch->id)
            ->orderBy('id')
            ->get();

        $recipients = $tagihans->map(function ($t) {
            $latestPay = $t->pembayaran->first();

            return [
                'tagihanId'     => (int) $t->id,
                'houseNo'       => $t->rumah?->nomor_rumah,
                'residentName'  => $t->rumah?->kepalaKeluarga?->nama_lengkap,
                'total'         => (float) $t->total,
                'paid'          => (float) $t->dibayar,
                'remaining'     => (float) max(0, $t->total - $t->dibayar),
                'status'        => Fmt::billStatus($t->status, $t->jatuh_tempo),
                'lastPayment'   => $latestPay ? Presenters::transaction($latestPay) : null,
            ];
        })->values();

        $totalBilled = $tagihans->sum('total');
        $totalPaid = $tagihans->sum('dibayar');
        $housesCount = $tagihans->count();
        $paidCount = $tagihans->where('status', 'LUNAS')->count();

        return response()->json([
            'id'              => (int) $batch->id,
            'title'           => $batch->judul,
            'category'        => Fmt::CATEGORY[$batch->kategori] ?? $batch->kategori,
            'description'     => $batch->deskripsi,
            'purpose'         => $batch->tujuan,
            'period'          => Fmt::period($batch->periode),
            'periodRaw'       => $batch->periode,
            'amountPerHouse'  => (float) $batch->nominal,
            'dueDate'         => Fmt::date($batch->jatuh_tempo),
            'dueDateRaw'      => substr((string) $batch->jatuh_tempo, 0, 10),
            'issuedAt'        => Fmt::dateTime($batch->diterbitkan_pada),
            'housesCount'     => $housesCount,
            'paidCount'       => $paidCount,
            'unpaidCount'     => max(0, $housesCount - $paidCount),
            'totalBilled'     => (float) $totalBilled,
            'totalPaid'       => (float) $totalPaid,
            'totalOutstanding'=> (float) max(0, $totalBilled - $totalPaid),
            'publisher'       => $batch->diterbitkanOleh?->nama_lengkap,
            'recipients'      => $recipients,
        ]);
    }

    /** Pembuatan tagihan massal oleh Bendahara / Pengurus untuk satu, beberapa, atau seluruh rumah. */
    public function store(Request $request)
    {
        $u = $request->user();

        $data = $request->validate([
            'title'         => 'required|string|max:150',
            'category'      => 'required|in:KEAMANAN,KEBERSIHAN,KAS_RT,PEMBANGUNAN,SOSIAL,LAINNYA',
            'description'   => 'nullable|string',
            'purpose'       => 'nullable|string|max:150',
            'amount'        => 'required|numeric|gt:0|max:99999999',
            'period'        => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'issuedDate'    => 'nullable|date',
            'dueDate'       => 'required|date|after_or_equal:issuedDate',
            'target'        => 'required|in:all,selected',
            'houseIds'      => 'nullable|array|required_if:target,selected',
            'houseIds.*'    => 'integer',
            'lingkungan_id' => 'nullable|integer',
        ]);

        $lingkId = Scope::one($u, $data['lingkungan_id'] ?? null);
        $amount = round((float) $data['amount'], 2);

        // Ambil rumah dalam scope
        $housesQuery = Rumah::where('lingkungan_id', $lingkId)->where('status', 'AKTIF');
        if (($data['target'] ?? 'all') === 'selected') {
            $housesQuery->whereIn('id', $data['houseIds'] ?? []);
        }
        $houses = $housesQuery->get();

        if ($houses->isEmpty()) {
            throw ValidationException::withMessages(['houseIds' => 'Tidak ada rumah aktif yang dipilih dalam wilayah kewenangan Anda.']);
        }

        $issued = 0;
        $batchId = null;

        DB::transaction(function () use ($u, $data, $lingkId, $amount, $houses, &$issued, &$batchId) {
            $batch = TagihanBatch::create([
                'lingkungan_id'   => $lingkId,
                'judul'           => $data['title'],
                'kategori'        => $data['category'],
                'deskripsi'       => $data['description'] ?? null,
                'tujuan'          => $data['purpose'] ?? null,
                'nominal'         => $amount,
                'periode'         => $data['period'],
                'jatuh_tempo'     => $data['dueDate'],
                'diterbitkan_oleh'=> $u->id,
                'diterbitkan_pada'=> isset($data['issuedDate']) ? Carbon::parse($data['issuedDate'])->setTimeFrom(now()) : now(),
            ]);

            $batchId = $batch->id;

            foreach ($houses as $house) {
                // Cegah duplikasi per rumah & periode & judul yang sama
                $exists = Tagihan::where('rumah_id', $house->id)
                    ->where('periode', $data['period'])
                    ->where('judul', $data['title'])
                    ->where('status', '<>', 'DIBATALKAN')
                    ->exists();

                if ($exists) {
                    continue;
                }

                Tagihan::create([
                    'rumah_id'         => $house->id,
                    'jenis_iuran_id'   => null,
                    'batch_id'         => $batch->id,
                    'judul'            => $data['title'],
                    'kategori'         => $data['category'],
                    'deskripsi'        => $data['description'] ?? null,
                    'tujuan'           => $data['purpose'] ?? null,
                    'periode'          => $data['period'],
                    'total'            => $amount,
                    'dibayar'          => 0,
                    'status'           => 'BELUM_DIBAYAR',
                    'jatuh_tempo'      => $data['dueDate'],
                    'diterbitkan_oleh' => $u->id,
                    'diterbitkan_pada' => $batch->diterbitkan_pada,
                ]);

                $issued++;
            }

            if ($issued === 0) {
                throw ValidationException::withMessages(['title' => 'Semua rumah yang dipilih sudah memiliki tagihan serupa untuk periode ini.']);
            }

            Audit::log($u, 'TERBITKAN_TAGIHAN_MASSAL', $data['title'], "Diterbitkan ke {$issued} rumah", $lingkId);
        });

        return response()->json([
            'batchId' => $batchId,
            'issued'  => $issued,
            'houses'  => $houses->count(),
            'message' => "Tagihan massal berhasil diterbitkan ke {$issued} rumah.",
        ], 201);
    }
}
