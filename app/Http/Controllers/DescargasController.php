<?php

namespace App\Http\Controllers;

use App\Matriz\Salidas\DatosDespiece;
use App\Matriz\Salidas\DatosOrden;
use App\Matriz\Salidas\DespieceExcel;
use App\Matriz\Salidas\DespiecePdf;
use App\Matriz\Salidas\OrdenProduccionExcel;
use App\Matriz\Salidas\OrdenProduccionPdf;
use App\Models\Matriz;
use App\Models\Pedido;
use Illuminate\Http\Request;

/**
 * v0.7.1 §5: las 4 descargas, cada una en Excel o PDF.
 *   Excel → se descarga (attachment). PDF → se abre en una pestaña para imprimir (inline).
 * De una matriz se puede pedir ?muebles=n (1 a 9999; si no es válido, 1).
 * De un pedido liberado todo sale de su foto, así la orden no cambia aunque luego cambie la matriz.
 */
class DescargasController extends Controller
{
    public function despieceMatriz(Request $request, Matriz $matriz, string $formato)
    {
        return $this->despiece(DatosDespiece::deMatriz($matriz, DatosDespiece::muebles($request->query('muebles'))), $formato);
    }

    public function ordenMatriz(Request $request, Matriz $matriz, string $formato)
    {
        return $this->orden(DatosOrden::deMatriz($matriz, DatosDespiece::muebles($request->query('muebles'))), $formato);
    }

    public function despiecePedido(Pedido $pedido, string $formato)
    {
        return $this->despiece(DatosDespiece::dePedido($pedido), $formato);
    }

    public function ordenPedido(Pedido $pedido, string $formato)
    {
        return $this->orden(DatosOrden::dePedido($pedido), $formato);
    }

    private function despiece(array $d, string $formato)
    {
        return $formato === 'pdf'
            ? $this->pdf(DespiecePdf::generar($d), $d['archivo'])
            : $this->excel(fn (string $ruta) => DespieceExcel::guardar($d, $ruta), $d['archivo']);
    }

    private function orden(array $d, string $formato)
    {
        return $formato === 'pdf'
            ? $this->pdf(OrdenProduccionPdf::generar($d), $d['archivo'])
            : $this->excel(fn (string $ruta) => OrdenProduccionExcel::guardar($d, $ruta), $d['archivo']);
    }

    private function excel(\Closure $escribir, string $nombre)
    {
        $ruta = tempnam(sys_get_temp_dir(), 'salida');
        $escribir($ruta);

        return response()->download($ruta, DatosDespiece::nombreArchivo($nombre, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function pdf(string $bytes, string $nombre)
    {
        $archivo = DatosDespiece::nombreArchivo($nombre, 'pdf');

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$archivo.'"',
        ]);
    }
}
