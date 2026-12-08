<?php

use App\Http\Controllers\DescargasController;
use App\Http\Controllers\DespiecePdfController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\PdfPlanoController;
use App\Livewire\Inicio;
use App\Livewire\Journal;
use App\Livewire\Matrices\Detalle as MatrizDetalle;
use App\Livewire\Matrices\Lista as Matrices;
use App\Livewire\Pedidos\Detalle as PedidoDetalle;
use App\Livewire\Pedidos\Lista as Pedidos;
use App\Livewire\Pedidos\Subir as SubirPedido;
use App\Livewire\Procesos;
use App\Livewire\Produccion\Explorador;
use App\Livewire\Produccion\Plano;
use App\Models\Matriz;
use App\Models\Pedido;
use App\Support\Tablero;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * v0.7: 4 módulos → Inicio · Planos · Matrices de corte · Pedidos.
 * Cada pantalla es un componente Livewire de página completa.
 */
Route::livewire('/', Inicio::class)->name('inicio');

// Planos: buscar un plano y sacar su despiece. (Los nombres "produccion*" se quedan para no romper enlaces internos.)
Route::livewire('/planos', Explorador::class)->name('produccion');
Route::livewire('/planos/{plano}', Plano::class)->name('produccion.plano');
Route::get('/produccion/planos/{plano}/pdf', PdfPlanoController::class)->name('produccion.pdf');
Route::get('/produccion/planos/{plano}/despiece.pdf', DespiecePdfController::class)->name('produccion.despiece');
Route::redirect('/produccion', '/planos');
Route::get('/produccion/planos/{plano}', fn (string $plano) => redirect()->route('produccion.plano', $plano));

// Matrices de corte (la matriz de ingeniería de cada modelo): subir → revisar → aprobar
Route::livewire('/matrices', Matrices::class)->name('matrices');
Route::livewire('/matrices/{matriz}', MatrizDetalle::class)->name('matrices.detalle');
// v0.7.1: Despiece (ingeniería) y Orden de producción (planta), cada uno en Excel o PDF. ?muebles=n
Route::get('/matrices/{matriz}/despiece.{formato}', [DescargasController::class, 'despieceMatriz'])->whereIn('formato', ['xlsx', 'pdf'])->name('matrices.despiece');
Route::get('/matrices/{matriz}/orden.{formato}', [DescargasController::class, 'ordenMatriz'])->whereIn('formato', ['xlsx', 'pdf'])->name('matrices.orden');

// v0.7: la pantalla "Matriz corte" de la v0.6 se reemplazó por Matrices de corte (sus clases y tablas se quedan)
Route::redirect('/matriz-corte', '/matrices')->name('matriz');
Route::get('/matriz-corte/{matriz}/{resto?}', fn () => redirect()->route('matrices'))->where('resto', '.*')->name('matriz.editor');

// Pedidos: subir el PDF → revisar partidas → liberar a producción (orden OP-{pedido}-{n})
Route::livewire('/pedidos', Pedidos::class)->name('pedidos');
Route::livewire('/pedidos/subir', SubirPedido::class)->name('pedidos.subir');
Route::livewire('/pedidos/{pedido}', PedidoDetalle::class)->name('pedidos.detalle');
Route::get('/pedidos/{pedido}/despiece.{formato}', [DescargasController::class, 'despiecePedido'])->whereIn('formato', ['xlsx', 'pdf'])->name('pedidos.despiece');
Route::get('/pedidos/{pedido}/orden.{formato}', [DescargasController::class, 'ordenPedido'])->whereIn('formato', ['xlsx', 'pdf'])->name('pedidos.orden');

// Ajustes (menú del usuario)
Route::livewire('/procesos', Procesos::class)->name('procesos');
Route::livewire('/journal', Journal::class)->name('journal');

// Buscar (barra superior): pedido exacto → su detalle; matriz exacta → su detalle; si no, la lista de planos
Route::get('/buscar', function (Request $request) {
    $q = trim((string) $request->query('q'));
    if ($q === '') {
        return redirect()->route('inicio');
    }
    if (Tablero::hay('pedidos') && ($p = Pedido::where('numero', $q)->orWhere('orden', $q)->orderByDesc('id')->first())) {
        return redirect()->route('pedidos.detalle', $p);
    }
    if (Tablero::hay('matrices_ingenieria') && ($m = Matriz::where('clave', $q)->where('estado', '<>', 'REEMPLAZADA')->orderByDesc('version')->first())) {
        return redirect()->route('matrices.detalle', $m);
    }

    return redirect()->route('produccion', ['q' => $q]);
})->name('buscar');

// v0.7: módulo oculto — Inventarios, Cotizaciones y Materiales (y "Precios y márgenes", que solo usan las cotizaciones).
// Sus componentes, vistas y tablas se quedan; la URL vieja regresa a Inicio con un aviso.
foreach (['inventarios', 'cotizaciones', 'materiales', 'parametros'] as $oculto) {
    Route::get("/{$oculto}/{resto?}", fn () => redirect()->route('inicio')->with('aviso', 'Este módulo ya no está disponible.'))
        ->where('resto', '.*')->name($oculto);
}

// "Conectar Google": para crear carpetas y subir PDFs en el Drive de una persona
Route::get('/google/conectar', [GoogleController::class, 'conectar'])->name('google.conectar');
Route::get('/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
Route::post('/google/desconectar', [GoogleController::class, 'desconectar'])->name('google.desconectar');
