<?php

namespace App\Matriz\Salidas;

/** PDF del Despiece completo (ingeniería): DatosDespiece → vista pdf/despiece → dompdf. */
final class DespiecePdf
{
    public static function generar(array $d): string
    {
        return HojaPdf::generar('pdf.despiece', ['d' => $d, 'columnas' => DatosOrden::columnasImpresas($d)]);
    }
}
