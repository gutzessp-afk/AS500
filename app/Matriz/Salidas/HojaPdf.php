<?php

namespace App\Matriz\Salidas;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Lo común de los dos PDF de v0.7.1 §4: dompdf, carta horizontal, fuente DejaVu Sans, logo en base64
 * y "Página x de y" arriba a la derecha de cada hoja (dentro del encabezado de pdf/_encabezado).
 */
final class HojaPdf
{
    /** Genera el PDF y regresa sus bytes. */
    public static function generar(string $vista, array $vars): string
    {
        $pdf = Pdf::loadView($vista, $vars + ['logo' => self::logo()])->setPaper('letter', 'landscape');
        $pdf->render();
        $dom = $pdf->getDomPDF();
        $lienzo = $dom->getCanvas();
        $fuente = $dom->getFontMetrics()->getFont('DejaVu Sans');
        $mm = 72 / 25.4;
        $texto = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $ancho = $dom->getFontMetrics()->getTextWidth('Página 00 de 00', $fuente, 8);
        // A la derecha del encabezado, en la segunda línea (la primera es la fecha de impresión)
        $lienzo->page_text($lienzo->get_width() - 10 * $mm - $ancho, 10 * $mm + 13, $texto, $fuente, 8, [0.42, 0.42, 0.4]);

        return $pdf->output();
    }

    /**
     * Logo SULA en base64 (nunca imágenes remotas). El PNG con transparencia necesita la extensión gd de PHP;
     * sin ella se usa la copia JPG del mismo logo (public/img/logo-sula-pdf.jpg).
     */
    public static function logo(): ?string
    {
        $png = public_path('img/logo-sula.png');
        $jpg = public_path('img/logo-sula-pdf.jpg');
        if (extension_loaded('gd') && is_file($png)) {
            return 'data:image/png;base64,'.base64_encode(file_get_contents($png));
        }

        return is_file($jpg) ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($jpg)) : null;
    }
}
