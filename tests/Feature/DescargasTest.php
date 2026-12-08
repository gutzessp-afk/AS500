<?php

namespace Tests\Feature;

use App\Matriz\CalculoMatriz;
use App\Matriz\LectorMatrizIngenieria;
use App\Matriz\Salidas\DatosDespiece;
use App\Matriz\Salidas\DatosOrden;
use App\Matriz\Salidas\DespieceExcel;
use App\Matriz\Salidas\OrdenProduccionExcel;
use App\Models\Matriz;
use App\Models\Pedido;
use App\Pedidos\FlujoPedidos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

/**
 * v0.7.1 §7: Despiece y Orden de producción en Excel y PDF, con datos INVENTADOS.
 * Las tablas reales se crean con migraciones de PostgreSQL; aquí, solo para la prueba, se arma una copia mínima
 * en SQLite en memoria (desaparece al terminar).
 */
class DescargasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('matrices_ingenieria', function (Blueprint $t) {
            $t->id();
            $t->string('clave');
            $t->string('modelo')->default('');
            foreach (['cliente', 'revision', 'acabado', 'dimensiones', 'archivo', 'subida_por', 'aprobada_por'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('version')->default(1);
            $t->string('estado')->default('BORRADOR');
            $t->json('datos')->nullable();
            $t->json('avisos')->nullable();
            $t->string('metodo')->default('LECTOR');
            $t->unsignedBigInteger('plano_id')->nullable();
            $t->timestamp('aprobada_en')->nullable();
            $t->timestamp('creado_en')->nullable();
            $t->timestamp('actualizado_en')->nullable();
        });
        Schema::create('pedidos', function (Blueprint $t) {
            $t->id();
            $t->string('numero');
            foreach (['cliente', 'cliente_final', 'referencia', 'elaborado_por', 'observaciones', 'orden', 'archivo', 'metodo', 'liberado_por', 'terminado_por'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('fecha')->nullable();
            $t->date('entrega')->nullable();
            $t->string('estado')->default('NUEVO');
            $t->json('foto')->nullable();
            $t->json('avisos')->nullable();
            $t->decimal('horas', 10, 2)->nullable();
            $t->timestamp('liberado_en')->nullable();
            $t->timestamp('terminado_en')->nullable();
            $t->timestamp('creado_en')->nullable();
            $t->timestamp('actualizado_en')->nullable();
        });
        Schema::create('pedido_partidas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pedido_id');
            $t->string('clave');
            $t->string('descripcion')->default('');
            $t->string('unidad')->nullable();
            $t->integer('cantidad');
            $t->unsignedBigInteger('matriz_id')->nullable();
            $t->integer('orden')->default(0);
        });
    }

    /** Matriz inventada: una pieza con Soldar, una sin áreas y un herraje sin material. */
    private function datos(): array
    {
        $p = fn (string $d, $cant, array $procesos, string $material = 'LAMINA CAL. 18', string $notas = '') => ['n' => 0, 'descripcion' => $d,
            'material' => $material, 'cantidad' => $cant, 'largo' => '1,200.5', 'ancho' => '3"x5/16"', 'notas' => $notas, 'pagina' => 6,
            'area' => '', 'total' => null, 'procesos' => $procesos];

        return ['total_producir' => 1, 'subensambles' => [
            ['nombre' => 'ESTRUCTURA BASE', 'pagina' => 5, 'por_mueble' => 1, 'piezas' => [
                $p('PATA LATERAL', 4, ['LAMINA', 'TROQUEL', 'DOBLEZ'], 'SOLERA DE 3" X 5/16"', 'DESARROLLO PARA DOBLEZ, BARRENO Ø7.1 A 82°'),
                $p('LARGUERO', 2, ['TUBO', 'SOLDAR'], 'T-CUAD 2" C.18'),
                $p('TAPA', 4, ['LASER']),
            ]],
            ['nombre' => 'HERRAJE DE ARMADO', 'pagina' => null, 'por_mueble' => 2, 'piezas' => [
                $p('PIJA 8 X 1"', 12, [], ''),
            ]],
        ]];
    }

    private function matriz(string $estado = 'BORRADOR'): Matriz
    {
        return Matriz::create(['clave' => '9-9-0037-0092', 'modelo' => 'MESA DE PRUEBA', 'cliente' => 'ACME', 'version' => 1,
            'estado' => $estado, 'datos' => $this->datos(), 'avisos' => ['#3 TAPA: revisar medida']]);
    }

    private function xml(string $bytes, string $parte): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($ruta, $bytes);
        $z = new ZipArchive;
        $z->open($ruta);
        $x = (string) $z->getFromName($parte);
        $z->close();
        @unlink($ruta);

        return $x;
    }

    /** Valor (ya calculado) de la celda de una hoja de LibroXlsx. */
    private function celda(string $hoja, string $ref): ?string
    {
        return preg_match('/<c r="'.$ref.'"[^>]*>(?:<f>.*?<\/f>)?<v>([^<]*)<\/v>/', $hoja, $m) ? $m[1] : null;
    }

    // ---------------- Las 4 descargas ----------------

    public function test_las_cuatro_descargas_de_la_matriz(): void
    {
        $m = $this->matriz();

        $r = $this->get("/matrices/{$m->id}/despiece.xlsx");
        $r->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('attachment', $r->headers->get('content-disposition'));
        $this->assertStringContainsString('DESPIECE 9-9-0037-0092 v1.xlsx', $r->headers->get('content-disposition'));

        $r = $this->get("/matrices/{$m->id}/despiece.pdf");
        $r->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertSame('inline; filename="DESPIECE 9-9-0037-0092 v1.pdf"', $r->headers->get('content-disposition'));

        $r = $this->get("/matrices/{$m->id}/orden.xlsx");
        $r->assertOk();
        $this->assertStringContainsString('ORDEN DE PRODUCCION 9-9-0037-0092 v1.xlsx', $r->headers->get('content-disposition'));

        $r = $this->get("/matrices/{$m->id}/orden.pdf");
        $r->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame('inline; filename="ORDEN DE PRODUCCION 9-9-0037-0092 v1.pdf"', $r->headers->get('content-disposition'));

        $this->get("/matrices/{$m->id}/orden.docx")->assertNotFound();   // solo xlsx o pdf
    }

    public function test_pedido_liberado_usa_la_foto_y_el_numero_de_orden(): void
    {
        $m = $this->matriz('APROBADA');
        $pedido = FlujoPedidos::guardar(['numero' => '4500123', 'cliente' => 'ACME', 'partidas' => [['clave' => $m->clave, 'descripcion' => 'MESA', 'cantidad' => 2]]]);
        $pedido = FlujoPedidos::liberar($pedido);
        $this->assertSame('OP-4500123-01', $pedido->orden);

        // Después de liberar cambia la matriz: la orden NO cambia (sale de la foto)
        $m->update(['datos' => ['total_producir' => 1, 'subensambles' => []]]);

        foreach (['despiece' => 'DESPIECE', 'orden' => 'ORDEN DE PRODUCCION'] as $doc => $nombre) {
            $x = $this->get("/pedidos/{$pedido->id}/{$doc}.xlsx")->assertOk();
            $this->assertStringContainsString("{$nombre} OP-4500123-01.xlsx", $x->headers->get('content-disposition'));
            $p = $this->get("/pedidos/{$pedido->id}/{$doc}.pdf")->assertOk();
            $this->assertSame("inline; filename=\"{$nombre} OP-4500123-01.pdf\"", $p->headers->get('content-disposition'));
        }
        $d = DatosDespiece::dePedido(Pedido::find($pedido->id));
        $this->assertSame(2 * (4 + 2 + 4 + 24), $d['piezas']);
        $this->assertSame('OP-4500123-01', $d['orden']);
    }

    // ---------------- Mismos números en Excel y PDF ----------------

    public function test_excel_y_pdf_dan_los_mismos_numeros(): void
    {
        $d = DatosDespiece::deMatriz($this->matriz(), 3);
        $o = DatosOrden::desde($d);
        // Las cuentas del lector y las de la salida coinciden
        $c = CalculoMatriz::calcular($this->datos(), CalculoMatriz::areas(), 3);
        $this->assertSame($c['piezas'], $d['piezas']);
        $this->assertSame($c['horas'], $d['horas']);
        $this->assertSame($c['turnos'], $d['turnos']);
        $this->assertSame($d['por_area'], $o['por_area']);

        // Excel: resultados de las fórmulas del bloque TIEMPO DE FABRICACIÓN
        $ruta = tempnam(sys_get_temp_dir(), 'x');
        DespieceExcel::guardar($d, $ruta);
        $hoja = $this->xml(file_get_contents($ruta), 'xl/worksheets/sheet1.xml');
        OrdenProduccionExcel::guardar($o, $ruta);
        $tiempos = $this->xml(file_get_contents($ruta), 'xl/worksheets/sheet2.xml');
        @unlink($ruta);
        preg_match_all('/<c r="C(\d+)"[^>]*><f>SUMIF[^<]*<\/f><v>([^<]*)<\/v>/', $hoja, $sumif, PREG_SET_ORDER);
        $this->assertCount(count($d['columnas']), $sumif);
        foreach ($d['columnas'] as $i => $clave) {
            $fila = $sumif[$i][1];
            $this->assertEquals($d['por_area'][$clave]['piezas'], $sumif[$i][2], "piezas de {$clave}");
            $this->assertEquals($d['por_area'][$clave]['horas'], $this->celda($hoja, 'F'.$fila), "horas de {$clave}");
            $this->assertEquals($o['por_area'][$clave]['piezas'], $this->celda($tiempos, 'C'.($i + 5)), "orden: piezas de {$clave}");
        }
        $this->assertStringContainsString('<v>'.$d['horas'].'</v>', $hoja);
        $this->assertStringContainsString('<v>'.$d['turnos'].'</v>', $hoja);

        // PDF: el HTML que se manda a dompdf trae los mismos números
        $despiece = view('pdf.despiece', ['d' => $d, 'columnas' => DatosOrden::columnasImpresas($d), 'logo' => null])->render();
        $orden = view('pdf.orden-produccion', ['d' => $o, 'columnas' => DatosOrden::columnasImpresas($o), 'logo' => null])->render();
        foreach ([$despiece, $orden] as $html) {
            $this->assertStringContainsString(CalculoMatriz::horas($d['horas']).' · '.$d['turnos'].' turnos', $html);
            foreach (DatosOrden::columnasImpresas($d) as $clave) {
                $this->assertStringContainsString('<td>'.$d['por_area'][$clave]['piezas'].'</td>', $html);
            }
        }
    }

    public function test_muebles_multiplica_cantidades_y_horas(): void
    {
        $m = $this->matriz();
        $uno = DatosDespiece::deMatriz($m, 1);
        $tres = DatosDespiece::deMatriz($m, 3);
        $this->assertSame($uno['piezas'] * 3, $tres['piezas']);
        $this->assertSame(12, $tres['modelos'][0]['grupos'][0]['filas'][0]['total']);
        $this->assertSame(round($uno['minutos'] * 3, 2), $tres['minutos']);
        $this->assertGreaterThan($uno['horas'], $tres['horas']);

        // El parámetro de la URL: 1 a 9999; cualquier otra cosa → 1
        $this->assertSame(3, DatosDespiece::muebles('3'));
        foreach (['0', '-2', 'abc', '10000', '2.5', null, ''] as $malo) {
            $this->assertSame(1, DatosDespiece::muebles($malo), var_export($malo, true));
        }
        $hoja = $this->xml($this->get("/matrices/{$m->id}/despiece.xlsx?muebles=3")->streamedContent(), 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('3 muebles', $hoja);
        $this->assertStringContainsString('<v>'.$tres['horas'].'</v>', $hoja);
        $this->get("/matrices/{$m->id}/orden.pdf?muebles=3")->assertOk();
    }

    // ---------------- Cómo se ven los PDF ----------------

    public function test_franja_por_revisar_solo_si_no_esta_aprobada(): void
    {
        $vista = fn (Matriz $m, string $v) => view($v, ['d' => $d = ($v === 'pdf.despiece' ? DatosDespiece::deMatriz($m) : DatosOrden::deMatriz($m)),
            'columnas' => DatosOrden::columnasImpresas($d), 'logo' => null])->render();

        $borrador = $this->matriz('BORRADOR');
        $aprobada = $this->matriz('APROBADA');
        foreach (['pdf.despiece', 'pdf.orden-produccion'] as $v) {
            $this->assertStringContainsString('POR REVISAR · no liberar a planta', $vista($borrador, $v));
            $this->assertStringNotContainsString('POR REVISAR · no liberar a planta', $vista($aprobada, $v));
        }
    }

    public function test_pdf_de_la_orden_tiene_cuadros_notas_y_firmas(): void
    {
        $o = DatosOrden::deMatriz($this->matriz('APROBADA'));
        $html = view('pdf.orden-produccion', ['d' => $o, 'columnas' => DatosOrden::columnasImpresas($o), 'logo' => null])->render();

        $this->assertStringContainsString('thead { display: table-header-group; }', $html);
        $this->assertStringContainsString('tr { page-break-inside: avoid; }', $html);
        $this->assertStringContainsString('border: 1.2px solid #17171a', $html);
        $this->assertSame(3 + 2 + 1, substr_count($html, '<div class="cuadro"></div>'));   // Lámina+Troquel+Doblez, Tubo+Soldar, Láser
        $this->assertStringNotContainsString('☐', $html);
        $this->assertStringContainsString('Notas (por encargado de área)', $html);
        $this->assertStringNotContainsString('BARRENO Ø7.1', $html);   // las notas de corte van en el despiece, no en planta
        foreach (['Elaboró · Ingeniería', 'Autorizó · Planeación', 'Recibió · Encargado de área', 'Fecha de terminado', 'Palomea el cuadro'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
        $this->assertStringContainsString('<span class="linea"></span>', $html);   // sin fecha: línea para escribirla a mano
    }

    public function test_pdf_del_despiece_trae_resumen_avisos_y_cantidad_por_area(): void
    {
        $d = DatosDespiece::deMatriz($this->matriz());
        $html = view('pdf.despiece', ['d' => $d, 'columnas' => DatosOrden::columnasImpresas($d), 'logo' => null])->render();

        $this->assertStringContainsString('RESUMEN POR ÁREA', $html);
        $this->assertStringContainsString('Avisos:', $html);
        $this->assertStringContainsString('#3 TAPA: revisar medida', $html);
        $this->assertStringContainsString('Soldar', $html);
        $this->assertStringContainsString('DESARROLLO PARA DOBLEZ, BARRENO Ø7.1 A 82°', $html);
        $this->assertStringContainsString('No pasa por áreas', $html);
        $this->assertStringNotContainsString('COMPRA', $html);
        // PATA LATERAL (4 piezas) pasa por Lámina, Troquel y Doblez: 4 en cada columna y sus minutos
        $pata = $d['modelos'][0]['grupos'][0]['filas'][0];
        $this->assertSame(['TUBO' => null, 'LASER' => null, 'LAMINA' => 4, 'TROQUEL' => 4, 'DOBLEZ' => 4, 'ALAMBRON' => null, 'SOLDAR' => null], $pata['areas']);
        $this->assertSame(round(4 * (0.84 + 1.00 + 1.43), 2), $pata['minutos']);
    }

    public function test_nombre_de_archivo_sin_acentos_ni_caracteres_raros(): void
    {
        $this->assertSame('ORDEN DE PRODUCCION 2-1-0037-0092 v1.pdf', DatosDespiece::nombreArchivo('ORDEN DE PRODUCCIÓN 2-1-0037-0092 v1', 'pdf'));
        $this->assertSame('DESPIECE A-B-C.xlsx', DatosDespiece::nombreArchivo('DESPIECE A/B:C', 'xlsx'));
    }

    // ---------------- §6: "Pág. 5" no es un material ----------------

    public function test_pagina_en_la_columna_material_es_encabezado_de_subensamble(): void
    {
        $filas = [
            1 => [1 => 'S U L A', 3 => 'MATRIZ DE CORTE', 8 => 'MODELO: 9-9-0037-0092'],
            2 => [1 => 'M O B', 3 => 'T05L.240 MESA DE PRUEBA'],
            4 => [1 => 'CLIENTE: ACME'],
            7 => [1 => '#', 2 => 'DESCRIPCIÓN', 3 => 'MATERIAL', 4 => 'CANT.', 5 => 'LARGO mm', 6 => 'ANCHO mm', 7 => 'NOTAS DE CORTE / BARRENOS', 8 => 'PÁG.', 9 => 'ÁREA', 10 => 'CANT. TOTAL'],
            8 => [2 => 'MCO-05B ESTRUCTURA BASE', 3 => 'Pág. 5', 4 => '1'],
            9 => [1 => '1', 2 => 'PATA LATERAL', 3 => 'SOLERA DE 3" X 5/16"', 4 => '4', 5 => '1217', 6 => '3"x5/16"', 7 => 'DESARROLLO PARA DOBLEZ, BARRENO Ø7.1', 8 => '6', 9 => 'Doblez', 10 => '4'],
            10 => [1 => '2', 2 => 'CUBIERTA', 3 => 'MDF DE 25mm', 4 => '1', 5 => '2398', 6 => '798', 8 => '12', 9 => 'Melamina', 10 => '1'],
            11 => [2 => 'HERRAJE DE ARMADO', 4 => '2'],
            12 => [1 => '3', 2 => 'PIJA HI-FAST 8 X 1"', 4 => '12', 9 => 'Herraje', 10 => '24'],
        ];
        $r = LectorMatrizIngenieria::leerFilas($filas);

        $this->assertSame('9-9-0037-0092', $r['clave']);
        $this->assertSame('T05L.240 MESA DE PRUEBA', $r['modelo']);
        $this->assertCount(2, $r['subensambles']);
        $this->assertSame('MCO-05B ESTRUCTURA BASE', $r['subensambles'][0]['nombre']);
        $this->assertSame(5, $r['subensambles'][0]['pagina']);
        $this->assertSame(2, $r['subensambles'][1]['por_mueble']);
        $todas = array_merge(...array_map(fn ($s) => $s['piezas'], $r['subensambles']));
        $this->assertCount(3, $todas);
        foreach ($todas as $p) {
            $this->assertDoesNotMatchRegularExpression('/^p[aá]g/i', $p['material']);
        }
        $this->assertSame(['LAMINA', 'TROQUEL', 'DOBLEZ'], $todas[0]['procesos']);
        $this->assertSame([], $todas[1]['procesos']);   // Melamina no es Lámina
        $this->assertSame(['', 5], LectorMatrizIngenieria::separarPagina('Pág. 5'));
        $this->assertSame(['', 12], LectorMatrizIngenieria::separarPagina('pag 12'));
        $this->assertSame(['PLACA PAG. 5 MM', null], LectorMatrizIngenieria::separarPagina('PLACA PAG. 5 MM'));
    }
}
