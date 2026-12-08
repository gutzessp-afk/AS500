<?php

namespace App\Http\Controllers;

use App\Models\MatrizCorte;
use App\Planos\NombreArchivo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * GET /matriz-corte/{matriz}/pdf[?descargar=1]  (spec §A.8)
 * Emitida → sale de la foto (contenido), nunca recalculada. Borrador → calculada al momento, con marca de agua.
 */
class MatrizPdfController
{
    public function __invoke(Request $request, MatrizCorte $matriz)
    {
        $r = $matriz->resumen();
        $logo = public_path('img/logo-sula-pdf.jpg');   // JPEG: dompdf mete un PNG con transparencia solo con GD

        $pdf = Pdf::loadView('pdf.matriz-corte', [
            'm' => $matriz,
            'r' => $r,
            'logo' => is_file($logo) ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($logo)) : null,
            'borrador' => $matriz->esBorrador() || ! $matriz->congelada(),
            'emitida' => $matriz->emitida_en ? $matriz->emitida_en->locale('es')->isoFormat('D MMM YYYY').' por '.$matriz->emitida_por : 'sin emitir',
            'generado' => now()->locale('es')->isoFormat('D MMM YYYY, HH:mm'),
        ])->setPaper('letter', 'landscape');
        $pdf->render();

        $dom = $pdf->getDomPDF();
        $lienzo = $dom->getCanvas();
        $fuente = $dom->getFontMetrics()->getFont('DejaVu Sans');
        $mm = 72 / 25.4;
        $lienzo->page_text($lienzo->get_width() - 60 * $mm, $lienzo->get_height() - 9 * $mm,
            'Confidencial · uso interno · Hoja {PAGE_NUM} de {PAGE_COUNT}', $fuente, 6.8, [0.42, 0.42, 0.4]);

        $nombre = NombreArchivo::limpiarPdf(str_replace(['/', '\\', '%'], '-', 'Matriz-corte_'.($matriz->folio ?? 'BORRADOR-'.$matriz->id)));

        return $request->boolean('descargar') ? $pdf->download($nombre) : $pdf->stream($nombre);
    }
}
