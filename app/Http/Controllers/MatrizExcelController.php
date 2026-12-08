<?php

namespace App\Http\Controllers;

use App\Matriz\ExcelMatriz;
use App\Models\MatrizCorte;

/** Descarga el Excel de la matriz (de la foto si está emitida). */
class MatrizExcelController extends Controller
{
    public function __invoke(MatrizCorte $matriz)
    {
        $ruta = tempnam(sys_get_temp_dir(), 'matriz').'.xlsx';
        ExcelMatriz::guardar($matriz, $ruta);

        return response()->download($ruta, ExcelMatriz::nombreArchivo($matriz), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
