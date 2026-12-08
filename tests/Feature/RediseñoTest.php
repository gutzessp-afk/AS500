<?php

namespace Tests\Feature;

use App\Ia\ErrorIa;
use App\Ia\Groq;
use App\Matriz\CalculoMatriz;
use App\Matriz\LectorMatrizIngenieria;
use App\Matriz\Salidas\DatosDespiece;
use App\Matriz\Salidas\DatosOrden;
use App\Matriz\Salidas\DespieceExcel;
use App\Matriz\Salidas\OrdenProduccionExcel;
use App\Models\Matriz;
use App\Pedidos\LectorPedido;
use App\Support\Estado;
use App\Support\Fechas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/**
 * v0.7 · Rediseño simple (spec §7). Todo con datos INVENTADOS (los planos y pedidos reales son confidenciales)
 * y sin base de datos ni internet (Groq con Http::fake).
 */
class RediseñoTest extends TestCase
{
    protected function tearDown(): void
    {
        Groq::$dormir = null;
        parent::tearDown();
    }

    // ---------------- Fechas y estados ----------------

    public function test_03_12_2026_es_3_de_diciembre(): void
    {
        $this->assertSame('2026-12-03', Fechas::leer('03/12/2026')->toDateString());
        $this->assertSame('2026-12-03', Fechas::leer('2026-12-03')->toDateString());
        $this->assertSame('2026-12-03', Fechas::leer('3-12-26')->toDateString());
        $this->assertNull(Fechas::leer('31/02/2026'));
        $this->assertNull(Fechas::leer(''));
        $this->assertNull(Fechas::leer(null));
    }

    public function test_sin_fecha_nunca_calcula_contra_1970(): void
    {
        $this->assertSame('Sin fecha', Fechas::entrega(null));
        $this->assertSame('Sin fecha', Fechas::faltan(null));
        $this->assertNull(Fechas::dias(null));

        $hoy = CarbonImmutable::create(2026, 12, 7);
        $this->assertSame('faltan 4 días', Fechas::faltan(CarbonImmutable::create(2026, 12, 11), false, $hoy));
        $this->assertSame('atrasado 4 días', Fechas::faltan(CarbonImmutable::create(2026, 12, 3), false, $hoy));
        $this->assertSame('es hoy', Fechas::faltan($hoy, false, $hoy));
    }

    public function test_estados_en_espanol_simple(): void
    {
        $this->assertSame('Por revisar', Estado::etiqueta('BORRADOR'));
        $this->assertSame('Por revisar', Estado::etiqueta('EN_REVISION'));
        $this->assertSame('Aprobada', Estado::etiqueta('APROBADA'));
        $this->assertSame('Nuevo', Estado::etiqueta('NUEVO'));
        $this->assertSame('En producción', Estado::etiqueta('LIBERADO'));
        $this->assertSame('Terminado', Estado::etiqueta('TERMINADO'));
        $this->assertSame('Atrasado', Estado::etiqueta('ATRASADO'));
        $this->assertSame('rojo', Estado::color('ATRASADO'));
        $this->assertSame('ambar', Estado::color('BORRADOR'));
    }

    // ---------------- Cálculo de la matriz (v0.7 §5) ----------------

    /** Matriz inventada con las mismas cantidades por área que la de referencia: 111 piezas y 2.47 h por mueble. */
    private function matrizInventada(): array
    {
        $p = fn (string $d, int $cant, array $procesos, string $material = 'LAMINA CAL. 18', ?string $largo = '100') => [
            'n' => 0, 'descripcion' => $d, 'material' => $material, 'cantidad' => $cant, 'largo' => $largo, 'ancho' => '20',
            'notas' => '', 'pagina' => 1, 'area' => '', 'total' => null, 'procesos' => $procesos,
        ];

        return ['total_producir' => 1, 'subensambles' => [
            ['nombre' => 'MARCO', 'pagina' => 2, 'por_mueble' => 1, 'piezas' => [
                $p('POSTE', 9, ['TUBO'], 'TUBO 1"'),                         // 9 tubo
                $p('PLACA', 4, ['LASER']),                                   // 4 láser
                $p('CEJA CON BARRENOS', 12, ['LAMINA', 'TROQUEL', 'DOBLEZ']), // 12 lámina + troquel + doblez
                $p('CEJA LISA', 7, ['LAMINA', 'DOBLEZ']),                    // 7 lámina + doblez
            ]],
            ['nombre' => 'COPETE', 'pagina' => 3, 'por_mueble' => 2, 'piezas' => [
                $p('TRAVESAÑO', 6, ['TUBO', 'SOLDAR'], 'TUBO 3/4"'),         // 12 tubo (Soldar no suma)
            ]],
            ['nombre' => 'HERRAJE', 'pagina' => null, 'por_mueble' => 1, 'piezas' => [
                $p('TORNILLO', 64, [], '', null),                            // herraje: material vacío, sin áreas
                $p('LETRERO PVC', 3, [], 'PVC', null),
            ]],
        ]];
    }

    public function test_calculo_da_111_piezas_y_2_47_horas(): void
    {
        $c = CalculoMatriz::calcular($this->matrizInventada(), config('sula.areas'));

        $this->assertSame(111, $c['piezas']);
        $this->assertSame(2.47, $c['horas']);
        $this->assertSame(0.31, $c['turnos']);
        $this->assertSame(21, $c['por_area']['TUBO']['piezas']);
        $this->assertSame(1.5, $c['por_area']['TUBO']['horas']);
        $this->assertSame(4, $c['por_area']['LASER']['piezas']);
        $this->assertSame(0.05, $c['por_area']['LASER']['horas']);
        $this->assertSame(19, $c['por_area']['LAMINA']['piezas']);
        $this->assertSame(0.27, $c['por_area']['LAMINA']['horas']);
        $this->assertSame(12, $c['por_area']['TROQUEL']['piezas']);
        $this->assertSame(0.2, $c['por_area']['TROQUEL']['horas']);
        $this->assertSame(19, $c['por_area']['DOBLEZ']['piezas']);
        $this->assertSame(0.45, $c['por_area']['DOBLEZ']['horas']);
        // Soldar se cuenta, pero no suma horas
        $this->assertSame(12, $c['por_area']['SOLDAR']['piezas']);
        $this->assertFalse($c['por_area']['SOLDAR']['suma']);
        // Siempre minutos y horas: 3 muebles = 3 veces
        $this->assertSame(333, CalculoMatriz::calcular($this->matrizInventada(), config('sula.areas'), 3)['piezas']);
        $this->assertSame('2.47 h', CalculoMatriz::horas(2.47));
        $this->assertSame('4.29 min', CalculoMatriz::minutos(4.29));
    }

    public function test_areas_salen_de_la_columna_area(): void
    {
        $this->assertSame(['TUBO'], LectorMatrizIngenieria::areasDe('Corte de tubo', 'CORTES A 45°'));
        $this->assertSame(['LASER'], LectorMatrizIngenieria::areasDe('Corte de Laser'));
        $this->assertSame(['LAMINA', 'TROQUEL', 'DOBLEZ'], LectorMatrizIngenieria::areasDe('Doblez', 'DESARROLLO, 2 BARRENOS Ø7'));
        $this->assertSame(['LAMINA', 'DOBLEZ'], LectorMatrizIngenieria::areasDe('Doblez', 'DESARROLLO'));
        $this->assertSame(['TUBO', 'SOLDAR'], LectorMatrizIngenieria::areasDe('Corte de tubo', 'SOLDAR CON TIG'));
        $this->assertSame([], LectorMatrizIngenieria::areasDe('Herraje'));
        $this->assertSame([], LectorMatrizIngenieria::areasDe('Empaque'));
    }

    // ---------------- Lector de la matriz de ingeniería (PDF, por posición de palabras) ----------------

    /** Arma palabras con coordenadas como las de pdftotext -bbox: cada celda centrada en su columna. */
    private function palabrasInventadas(): array
    {
        $palabras = [];
        $poner = function (string $texto, float $x, float $y) use (&$palabras) {
            foreach (explode(' ', $texto) as $t) {
                $ancho = mb_strlen($t) * 4.2;
                $palabras[] = ['t' => $t, 'x0' => $x, 'y0' => $y, 'x1' => $x + $ancho, 'y1' => $y + 6.5];
                $x += $ancho + 1.8;
            }
        };
        // Encabezado de la hoja
        $poner('MATRIZ DE CORTE MODELO: 9-9-0001-0001', 20, 20);
        $poner('MOB MUEBLE DE PRUEBA REVISIÓN: REV-02', 20, 32);
        $poner('CLIENTE: ACME ACABADO: NEGRO FECHA: 1/1/2026', 20, 46);
        $poner('DIMENSIONES: 100 × 200 × 300 mm PEDIDO: — TOTAL A PRODUCIR 1', 20, 58);
        // Encabezados de la tabla, centrados en celdas: # [20,40] DESC [40,160] MATERIAL [160,260] CANT [260,290]
        // LARGO [290,330] ANCHO [330,370] NOTAS [370,480] PÁG [480,505] ÁREA [505,565] CANT.TOTAL [565,605]
        foreach ([['#', 30], ['DESCRIPCIÓN', 100], ['MATERIAL', 210], ['CANT.', 275], ['LARGO', 310], ['ANCHO', 350], ['NOTAS', 425], ['PÁG.', 492.5], ['ÁREA', 535], ['TOTAL', 585]] as [$t, $c]) {
            $ancho = mb_strlen($t) * 4.2;
            $palabras[] = ['t' => $t, 'x0' => $c - $ancho / 2, 'y0' => 80, 'x1' => $c + $ancho / 2, 'y1' => 86.5];
        }
        $palabras[] = ['t' => 'CANT.', 'x0' => 574, 'y0' => 73, 'x1' => 595, 'y1' => 79.5];
        // Subensamble ×1
        $poner('CUERPO', 44, 100);
        $poner('Pág. 4', 164, 100);
        $poner('×1', 270, 100);
        // Pieza 1: notas en dos renglones (arriba y abajo del centro)
        $poner('1', 28, 120);
        $poner('POSTE A', 44, 120);
        $poner('TUBO DE 1" CAL. 18', 164, 120);
        $poner('2', 272, 120);
        $poner('1,250.5', 296, 120);
        $poner('25.4', 340, 120);
        $poner('CORTES A 45°, 2', 374, 116);
        $poner('BARRENOS', 374, 124);
        $poner('5', 490, 120);
        $poner('Corte de tubo', 508, 120);
        $poner('2', 583, 120);
        // Subensamble ×2
        $poner('PUERTA', 44, 140);
        $poner('Pág. 6', 164, 140);
        $poner('×2', 270, 140);
        // Pieza 2: lámina con barrenos (Doblez → Lámina + Troquel + Doblez)
        $poner('2', 28, 160);
        $poner('CEJA', 44, 160);
        $poner('LAMINA CAL. 20', 164, 160);
        $poner('3', 272, 160);
        $poner('400', 300, 160);
        $poner('30', 345, 160);
        $poner('DESARROLLO, 2 BARRENOS', 374, 160);
        $poner('7', 490, 160);
        $poner('Doblez', 520, 160);
        $poner('6', 583, 160);
        // Pieza 3: herraje sin material ni medidas (descripción en dos renglones)
        $poner('TORNILLO CABEZA', 44, 176);
        $poner('3', 28, 180);
        $poner('ALLEN', 44, 184);
        $poner('8', 272, 180);
        $poner('Herraje', 518, 180);
        $poner('16', 581, 180);
        // Pie de página
        $poner('SULA MOB · Matriz de Corte · 9-9-0001-0001 — MUEBLE DE PRUEBA Página 1 de 1', 20, 300);

        return $palabras;
    }

    public function test_lector_de_matriz_lee_la_tabla_sin_ia(): void
    {
        $r = LectorMatrizIngenieria::leerPalabras([$this->palabrasInventadas()]);

        $this->assertSame('9-9-0001-0001', $r['clave']);
        $this->assertSame('MUEBLE DE PRUEBA', $r['modelo']);
        $this->assertSame('ACME', $r['cliente']);
        $this->assertSame('REV-02', $r['revision']);
        $this->assertCount(2, $r['subensambles']);
        $this->assertSame(['CUERPO', 4, 1], [$r['subensambles'][0]['nombre'], $r['subensambles'][0]['pagina'], $r['subensambles'][0]['por_mueble']]);
        $this->assertSame(2, $r['subensambles'][1]['por_mueble']);

        $poste = $r['subensambles'][0]['piezas'][0];
        $this->assertSame('POSTE A', $poste['descripcion']);
        $this->assertSame('TUBO DE 1" CAL. 18', $poste['material']);
        $this->assertEquals(2, $poste['cantidad']);
        $this->assertSame('1,250.5', $poste['largo']);
        $this->assertSame('CORTES A 45°, 2 BARRENOS', $poste['notas']);
        $this->assertSame(['TUBO'], $poste['procesos']);

        [$ceja, $tornillo] = $r['subensambles'][1]['piezas'];
        $this->assertSame(['LAMINA', 'TROQUEL', 'DOBLEZ'], $ceja['procesos']);
        $this->assertSame('TORNILLO CABEZA ALLEN', $tornillo['descripcion']);
        $this->assertSame('', $tornillo['material']);   // no se inventa material
        $this->assertSame([], $tornillo['procesos']);

        $c = CalculoMatriz::calcular($r, config('sula.areas'));
        $this->assertSame(2 + 6 + 16, $c['piezas']);
        $this->assertSame(2, $c['por_area']['TUBO']['piezas']);
        $this->assertSame(6, $c['por_area']['DOBLEZ']['piezas']);
    }

    public function test_lector_de_matriz_lee_excel_con_x_por_proceso(): void
    {
        $filas = [
            1 => [1 => 'MATRIZ DE CORTE - PROCESOS', 8 => 'Fuente: 9-9-0002-0001'],
            2 => [1 => 'CLAVE', 2 => 'DESCRIPCIÓN', 3 => 'DESCRIPCIÓN', 4 => 'MATERIAL', 5 => 'CANT.', 6 => 'LARGO mm', 7 => 'ANCHO mm', 8 => 'NOTAS', 9 => 'PÁG.', 10 => 'CANT. TOTAL',
                11 => 'X', 12 => 'CORTE DE LÁMINA', 13 => 'X', 14 => 'DOBLEZ', 15 => 'X', 16 => 'CORTE DE TUBO'],
            3 => [1 => '9-9-0002-0001', 2 => 'MESA DE PRUEBA', 5 => '1'],
            4 => [1 => '0001-00', 2 => 'BASE', 5 => '2'],
            5 => [1 => '0001-00-01', 3 => 'PATA', 4 => 'TUBO 1"', 5 => '4', 6 => '700', 16 => 'X'],
            6 => [1 => '0001-00-02', 3 => 'CUBIERTA', 4 => 'LAMINA CAL. 18', 5 => '1', 6 => '900', 7 => '600', 11 => 'X', 13 => 'X'],
        ];
        $r = LectorMatrizIngenieria::leerFilas($filas);

        $this->assertSame('9-9-0002-0001', $r['clave']);
        $this->assertSame('MESA DE PRUEBA', $r['modelo']);
        $this->assertSame('BASE', $r['subensambles'][0]['nombre']);
        $this->assertSame(2, $r['subensambles'][0]['por_mueble']);
        $this->assertSame(['TUBO'], $r['subensambles'][0]['piezas'][0]['procesos']);
        $this->assertSame(['LAMINA', 'DOBLEZ'], $r['subensambles'][0]['piezas'][1]['procesos']);
        $this->assertSame(10, CalculoMatriz::calcular($r, config('sula.areas'))['piezas']);
    }

    // ---------------- Lector de pedidos (texto inventado con el acomodo de pdftotext -layout) ----------------

    public function test_lector_de_pedido_sin_ia(): void
    {
        $texto = <<<'TXT'
                                                EMPRESA DE PRUEBA SA


Elaborado por:                                                                     9876
Fulano Perez

        CLIENTE INVENTADO SA DE CV
                                                                      2026-11-20 10:00:00
                                                       Fecha de Entrega:   03/12/2026

                                                               Referencia / Sucursal:
                                                               TIENDA CENTRO

   2.00   9-9-0001-0001    Pieza   MUEBLE DE PRUEBA CON DESCRIPCION         100.00    200.00
                                   LARGA EN DOS RENGLONES
  10.00   9-9-0001-0002    Juego   REPISA DE PRUEBA                           0.00      0.00

                                                                       Subtotal     200.00
TXT;
        $p = LectorPedido::leerTexto($texto);

        $this->assertSame('9876', $p['numero']);
        $this->assertSame('Fulano Perez', $p['elaborado_por']);
        $this->assertSame('CLIENTE INVENTADO SA DE CV', $p['cliente']);
        $this->assertSame('2026-12-03', $p['entrega']);   // 03/12/2026 = 3 de diciembre
        $this->assertSame('2026-11-20', $p['fecha']);
        $this->assertSame('TIENDA CENTRO', $p['referencia']);
        $this->assertCount(2, $p['partidas']);
        $this->assertSame(['cantidad' => 2, 'clave' => '9-9-0001-0001', 'unidad' => 'Pieza', 'descripcion' => 'MUEBLE DE PRUEBA CON DESCRIPCION LARGA EN DOS RENGLONES'], $p['partidas'][0]);
        $this->assertSame(10, $p['partidas'][1]['cantidad']);
    }

    public function test_pedido_sin_fecha_de_entrega_queda_sin_fecha(): void
    {
        $p = LectorPedido::leerTexto("Pedido: 12\nFecha de Entrega:\n\n   1.00   9-9-0001-0003   Pieza   SILLA DE PRUEBA   0.00   0.00\n");

        $this->assertSame('0012', $p['numero']);
        $this->assertNull($p['entrega']);
        $this->assertStringContainsString('Sin fecha', implode(' ', $p['avisos']));
    }

    // ---------------- Salidas: despiece y orden de producción ----------------

    public function test_despiece_y_orden_no_inventan_material(): void
    {
        $m = new Matriz(['clave' => '9-9-0001-0001', 'modelo' => 'MUEBLE DE PRUEBA', 'cliente' => 'ACME', 'version' => 1, 'estado' => 'APROBADA',
            'datos' => $this->matrizInventada()]);
        $d = DatosDespiece::deMatriz($m);
        $this->assertSame(111, $d['piezas']);
        $this->assertSame(2.47, $d['horas']);

        $ruta = tempnam(sys_get_temp_dir(), 'prueba').'.xlsx';
        try {
            DespieceExcel::guardar($d, $ruta);
            $hoja = $this->xml($ruta, 'xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('DESP COMPLETO', $this->xml($ruta, 'xl/workbook.xml'));
            $this->assertStringNotContainsString('COMPRA', $hoja);
            $this->assertStringContainsString('No pasa por áreas', $hoja);
            $this->assertStringContainsString('TIEMPO DE FABRICACIÓN', $hoja);
            $this->assertStringContainsString('SUMIF(', $hoja);

            OrdenProduccionExcel::guardar(DatosOrden::desde($d), $ruta);
            $libro = $this->xml($ruta, 'xl/workbook.xml');
            $this->assertStringContainsString('FORMATO DE OP PLANTA', $libro);
            $this->assertStringContainsString('TIEMPO DE FABRICACIÓN', $libro);
            $planta = $this->xml($ruta, 'xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('ORDEN DE PRODUCCIÓN', $planta);
            $this->assertStringContainsString('☐', $planta);
            $this->assertStringNotContainsString('COMPRA', $planta);
        } finally {
            @unlink($ruta);
        }
    }

    private function xml(string $ruta, string $parte): string
    {
        $z = new ZipArchive;
        $z->open($ruta);
        $x = (string) $z->getFromName($parte);
        $z->close();

        return $x;
    }

    // ---------------- Groq (Http::fake, nunca la API real) ----------------

    private function prepararGroq(): void
    {
        config(['sula.groq.api_key' => 'clave-de-prueba', 'sula.groq.razonamiento' => null]);
        Groq::$dormir = fn () => null;   // sin esperas de verdad
    }

    private function respuesta(string $contenido): array
    {
        return ['choices' => [['message' => ['content' => $contenido]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]];
    }

    public function test_groq_respuesta_valida_se_regresa(): void
    {
        $this->prepararGroq();
        Http::fake(['api.groq.com/*' => Http::response($this->respuesta('{"clave": "9-9-0001-0001", "partidas": []}'))]);

        $d = Groq::estructurado('modelo', 'sistema', 'texto', ['clave' => 'string', 'partidas' => 'array']);

        $this->assertSame('9-9-0001-0001', $d['clave']);
        Http::assertSentCount(1);
    }

    public function test_groq_json_invalido_reintenta_una_vez_y_falla(): void
    {
        $this->prepararGroq();
        Http::fake(['api.groq.com/*' => Http::sequence()
            ->push($this->respuesta('esto no es json'))
            ->push($this->respuesta('{"sin_lo_que_se_pidio": 1}'))]);

        try {
            Groq::estructurado('modelo', 'sistema', 'texto', ['partidas' => 'array']);
            $this->fail('Debió fallar');
        } catch (ErrorIa $e) {
            $this->assertStringContainsString('falta partidas', $e->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_groq_429_espera_y_reintenta(): void
    {
        $this->prepararGroq();
        $esperas = [];
        Groq::$dormir = function (int $s) use (&$esperas) {
            $esperas[] = $s;
        };
        Http::fake(['api.groq.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limit reached (TPM)']], 429, ['retry-after' => '7'])
            ->push($this->respuesta('{"partidas": [1]}'))]);

        $d = Groq::estructurado('modelo', 'sistema', 'texto', ['partidas' => 'array']);

        $this->assertSame([1], $d['partidas']);
        $this->assertSame([7], $esperas);   // respetó retry-after
        Http::assertSentCount(2);
    }

    public function test_groq_429_tres_veces_se_rinde(): void
    {
        $this->prepararGroq();
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['message' => 'Rate limit (TPM)']], 429)]);

        $this->expectException(ErrorIa::class);
        try {
            Groq::estructurado('modelo', 'sistema', 'texto', ['partidas' => 'array']);
        } finally {
            Http::assertSentCount(3);
        }
    }

    // ---------------- Módulos ocultos y rutas ----------------

    public function test_modulos_ocultos_regresan_a_inicio_con_aviso(): void
    {
        foreach (['/inventarios', '/cotizaciones', '/cotizaciones/5', '/materiales'] as $url) {
            $this->get($url)->assertRedirect('/')->assertSessionHas('aviso', 'Este módulo ya no está disponible.');
        }
        $this->get('/matriz-corte')->assertRedirect('/matrices');
        $this->get('/matriz-corte/3')->assertRedirect('/matrices');
        $this->assertFalse(config('sula.modulos.inventarios'));
        $this->assertFalse(config('sula.modulos.cotizaciones'));
        $this->assertFalse(config('sula.modulos.materiales'));
    }

    public function test_no_queda_ninguna_llamada_a_anthropic(): void
    {
        $base = dirname(__DIR__, 2);
        foreach (['app', 'config'] as $carpeta) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$base}/{$carpeta}", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $archivo) {
                if ($archivo->isFile() && str_ends_with($archivo->getFilename(), '.php')) {
                    $this->assertStringNotContainsStringIgnoringCase('anthropic', file_get_contents($archivo->getPathname()), $archivo->getPathname());
                }
            }
        }
    }
}
