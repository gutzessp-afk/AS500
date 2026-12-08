<?php

namespace App\Matriz\Salidas;

/** PDF de la Orden de producción (planta): DatosOrden → vista pdf/orden-produccion → dompdf. */
final class OrdenProduccionPdf
{
    public static function generar(array $d): string
    {
        return HojaPdf::generar('pdf.orden-produccion', ['d' => $d, 'columnas' => DatosOrden::columnasImpresas($d)]);
    }
}
