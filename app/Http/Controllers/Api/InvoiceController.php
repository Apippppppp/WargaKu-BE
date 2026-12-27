<?php

namespace App\Http\Controllers\Api;

use App\Models\Pembayaran;
use App\Support\Fmt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InvoiceController extends ApiController
{
    /** Pratinjau HTML invoice transaksi pembayaran (hanya Kepala & Anggota Keluarga aktif). */
    public function preview(Request $request, int $id)
    {
        $p = Pembayaran::with(['tagihan.rumah.lingkungan', 'tagihan.rumah.kepalaKeluarga', 'pembayar'])->findOrFail($id);
        $u = $request->user();

        abort_unless((int) $p->tagihan?->rumah_id === (int) $u->rumah_id, 403, 'Invoice ini bukan milik keluarga Anda.');
        abort_unless(in_array($p->status, ['DIKONFIRMASI', 'DITOLAK'], true), 422, 'Invoice hanya tersedia untuk transaksi yang sudah dikonfirmasi atau ditolak.');

        return view('invoice', ['p' => $p, 'residentName' => $u->nama_lengkap]);
    }

    /** Unduh PDF invoice transaksi pembayaran. */
    public function downloadPdf(Request $request, int $id)
    {
        $p = Pembayaran::with(['tagihan.rumah.lingkungan', 'tagihan.rumah.kepalaKeluarga', 'pembayar'])->findOrFail($id);
        $u = $request->user();

        abort_unless((int) $p->tagihan?->rumah_id === (int) $u->rumah_id, 403, 'Invoice ini bukan milik keluarga Anda.');
        abort_unless(in_array($p->status, ['DIKONFIRMASI', 'DITOLAK'], true), 422, 'Invoice hanya tersedia untuk transaksi yang sudah dikonfirmasi atau ditolak.');

        $pdf = Pdf::loadView('invoice', ['p' => $p, 'residentName' => $u->nama_lengkap]);
        $filename = 'Invoice-WargaKu-' . $p->id . '.pdf';

        return $pdf->download($filename);
    }
}
