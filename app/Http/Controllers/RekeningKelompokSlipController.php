<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\RekeningKelompok;
use App\Services\PorsiRekeningKelompokService;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekeningKelompokSlipController extends Controller
{
    public function slipPenarikan(RekeningKelompok $rekening, PorsiRekeningKelompokService $service): StreamedResponse
    {
        $pencairan = $service->pencairan($rekening);

        abort_if($pencairan === null, 404, 'Rekening kelompok ini belum dicairkan.');

        $pdf = Pdf::loadView('pdf.slip-penarikan-rekening-kelompok', [
            'rekening' => $rekening,
            'pencairan' => $pencairan,
            'semuaPorsi' => $service->hitung($rekening, (float) $pencairan->jumlah),
            'teller' => Admin::find($pencairan->kode_teller),
        ]);

        return response()->streamDownload(
            fn () => print $pdf->output(),
            'slip-penarikan-'.$rekening->no_rekening.'.pdf'
        );
    }
}
