<?php

namespace Tests\Unit;

use App\Planos\LectorSinIa;
use App\Planos\Normalizador;
use PHPUnit\Framework\TestCase;

/** Lector sin IA: tablas de partes y cuadro de datos a partir de palabras con posición. */
class LectorSinIaTest extends TestCase
{
    /** Arma palabras de un renglón: [[texto, x], …] a la altura y. */
    private function renglon(float $y, array $palabras): array
    {
        return array_map(fn ($p) => ['t' => $p[0], 'x0' => $p[1], 'y0' => $y, 'x1' => $p[1] + mb_strlen($p[0]) * 5, 'y1' => $y + 8], $palabras);
    }

    private function hojaEnsamble(): array
    {
        return array_merge(
            // Tabla de partes (SolidWorks): N.º | DESCRIPCION | MATERIAL | CANTIDAD
            $this->renglon(100, [['N.º', 40], ['DESCRIPCION', 120], ['MATERIAL', 300], ['CANTIDAD', 420]]),
            $this->renglon(115, [['1', 42], ['C008', 70], ['VAGUETA', 95], ['02', 135], ['LAMINA', 290], ['INOX', 325], ['CAL', 350], ['18', 370], ['2', 440]]),
            $this->renglon(130, [['2', 42], ['PANEL', 70], ['835', 100], ['X', 120], ['830mm', 130], ['MDF', 290], ['9MM', 310], ['1', 440]]),
            // Cuadro de datos
            $this->renglon(600, [['DESCRIPCIÓN:', 100], ['PIEZAS', 250], ['POR', 285], ['MODELO:', 305], ['MATERIAL:', 400]]),
            $this->renglon(607, [['MARCO', 100], ['RECEPTOR', 135], ['01', 252], ['PIEZAS', 268], ['VARIOS', 400]]),
            $this->renglon(640, [['CLIENTE:', 250], ['MODELO:', 100]]),
            $this->renglon(650, [['2-1-0037-0010', 100], ['KFC', 252]]),
        );
    }

    public function test_lee_tabla_de_partes_y_cuadro_de_un_ensamble(): void
    {
        $general = array_merge(
            $this->renglon(600, [['DESCRIPCIÓN:', 100], ['PIEZAS', 250], ['POR', 285], ['MODELO:', 305]]),
            $this->renglon(607, [['BOTE', 100], ['BASURERO', 125], ['01', 252], ['PIEZAS', 268]]),
        );
        $doc = LectorSinIa::leer([1 => $general, 9 => $this->hojaEnsamble()]);

        $this->assertSame('BOTE BASURERO', $doc['plano']['descripcion']);

        $this->assertSame('2-1-0037-0010', $doc['plano']['modelo']);
        $this->assertSame('KFC', $doc['plano']['cliente']);
        $this->assertCount(1, $doc['subensambles']);
        $sub = $doc['subensambles'][0];
        $this->assertSame('MARCO RECEPTOR', $sub['nombre']);
        $this->assertCount(2, $sub['piezas']);
        $this->assertSame('C008 VAGUETA 02', $sub['piezas'][0]['descripcion']);
        $this->assertSame('LAMINA INOX CAL 18', $sub['piezas'][0]['material']);
        $this->assertSame('2', $sub['piezas'][0]['cantidad']);
        // Medidas escritas en la descripción
        $this->assertSame(['835', '830'], [$sub['piezas'][1]['largo_mm'], $sub['piezas'][1]['ancho_mm']]);
    }

    public function test_tabla_anclada_abajo_y_herraje(): void
    {
        $hoja = array_merge(
            // Renglones ARRIBA del encabezado (la tabla crece hacia arriba)
            $this->renglon(100, [['2', 40], ['TORNILLO', 80], ['NIVELADOR', 125], ['4', 330]]),
            $this->renglon(115, [['1', 40], ['CONTRAPESO', 80], ['DE', 135], ['700', 150], ['X', 170], ['200', 180], ['mm', 200], ['5', 330]]),
            $this->renglon(130, [['No.', 38], ['Descripción', 120], ['Default/CANT', 310]]),
        );
        $filas = LectorSinIa::leer([2 => $hoja])['subensambles'][0]['piezas'];

        $this->assertSame(['CONTRAPESO DE 700 X 200 mm', 'TORNILLO NIVELADOR'], array_column($filas, 'descripcion'));
        $this->assertSame(['5', '4'], array_column($filas, 'cantidad'));
        $this->assertSame('700', $filas[0]['largo_mm']);
    }

    public function test_sin_tablas_no_inventa_nada(): void
    {
        $doc = LectorSinIa::leer([1 => $this->renglon(100, [['PEDIDO', 40], ['3479', 90], ['15,216.72', 300]])]);

        $this->assertSame([], $doc['subensambles']);
    }

    // ------------------------------------------------------------------
    // Textos como los da pdftotext -layout (tests/Fixtures/planos, mueble inventado "MESA PRUEBA")
    // ------------------------------------------------------------------

    private function mesaPrueba(array $hojas = [1, 2, 3, 4]): array
    {
        $paginas = [];
        foreach ($hojas as $n) {
            $paginas[$n] = file_get_contents(__DIR__."/../Fixtures/planos/mesa-prueba-hoja{$n}.txt");
        }

        return LectorSinIa::leerTextos($paginas);
    }

    private function sub(array $doc, string $nombre): array
    {
        $s = collect($doc['subensambles'])->firstWhere('nombre', $nombre);
        $this->assertNotNull($s, "Falta el subensamble {$nombre}: ".implode(', ', array_column($doc['subensambles'], 'nombre')));

        return $s;
    }

    public function test_tabla_con_largo_ancho_espesor_y_notas(): void
    {
        $doc = $this->mesaPrueba();
        $this->assertSame('MESA PRUEBA', $doc['plano']['descripcion']);
        $this->assertSame('9-9-9999-0001', $doc['plano']['modelo']);

        $pata = $this->sub($doc, 'PATA PRUEBA');   // lo que va después del último "_", sin REV.02
        $this->assertSame('4', $pata['cantidad']);
        $p = collect($pata['piezas'])->keyBy('descripcion');

        $this->assertSame(['720', null], [$p['T-PATA PRUEBA']['largo_mm'], $p['T-PATA PRUEBA']['ancho_mm']]);
        $this->assertSame('T-CUAD 1" C.14', $p['T-PATA PRUEBA']['material']);
        $this->assertSame('CORTE A 45°', $p['T-PATA PRUEBA']['notas']);

        $placa = $p['PLACA BASE PRUEBA'];
        $this->assertSame(['100', '80', '1'], [$placa['largo_mm'], $placa['ancho_mm'], $placa['cantidad']]);
        $this->assertSame('LAMINA CRS CAL. 14', $placa['material']);   // el espesor se pega al material
        $this->assertSame('4X Ø6 THRU ALL', $placa['notas']);
    }

    public function test_descripcion_en_dos_renglones(): void
    {
        $pata = $this->sub($this->mesaPrueba(), 'PATA PRUEBA');
        $refuerzo = collect($pata['piezas'])->firstWhere('descripcion', 'REFUERZO PATA PRUEBA CON CEJA');

        $this->assertNotNull($refuerzo);
        $this->assertSame(['650', '60', '2'], [$refuerzo['largo_mm'], $refuerzo['ancho_mm'], $refuerzo['cantidad']]);
        $this->assertSame('DOBLEZ A 90°', $refuerzo['notas']);
    }

    public function test_dos_tablas_en_el_mismo_renglon(): void
    {
        $doc = $this->mesaPrueba();
        $herraje = $this->sub($doc, 'HERRAJE DE ARMADO');

        $this->assertSame(['TORNILLO PRUEBA 1/4 X 1', 'TAQUETE PRUEBA 1/4'], array_column($herraje['piezas'], 'descripcion'));
        $this->assertSame(['8', '8'], array_column($herraje['piezas'], 'cantidad'));
        // Los renglones de subensambles de la hoja general se quitan: ya están desglosados en sus hojas
        $this->assertNull(collect($doc['subensambles'])->firstWhere('nombre', Normalizador::SIN_SUBENSAMBLE));
    }

    public function test_hoja_de_detalle_vt_no_suma(): void
    {
        $con = $this->mesaPrueba([1, 2, 3, 4]);
        $sin = $this->mesaPrueba([1, 2, 3]);

        $this->assertSame(array_column($sin['subensambles'], 'nombre'), array_column($con['subensambles'], 'nombre'));
        $contar = fn ($doc) => collect($doc['subensambles'])->sum(fn ($s) => count($s['piezas']));
        $this->assertSame($contar($sin), $contar($con));
        $placa = collect($this->sub($con, 'PATA PRUEBA')['piezas'])->firstWhere('descripcion', 'PLACA BASE PRUEBA');
        $this->assertSame('1', $placa['cantidad']);   // no el 6 de la vista de taller
    }

    public function test_pieza_repetida_en_dos_subensambles(): void
    {
        $doc = $this->mesaPrueba();
        $cubierta = $this->sub($doc, 'CUBIERTA PRUEBA');
        $this->assertSame('1', $cubierta['cantidad']);
        $this->assertSame(['CUBIERTA PRUEBA', 'REFUERZO PATA PRUEBA'], array_column($cubierta['piezas'], 'descripcion'));
        $this->assertSame(['1200', '600'], [$cubierta['piezas'][0]['largo_mm'], $cubierta['piezas'][0]['ancho_mm']]);

        // Validación: con el Normalizador la pieza repetida queda en los dos, cada una con su cantidad
        $res = Normalizador::normalizar($doc);
        $repetidas = collect($res['subensambles'])->flatMap(fn ($s) => collect($s['piezas'])->map(fn ($p) => $s['nombre'].': '.$p['descripcion']))
            ->filter(fn ($t) => str_contains($t, 'REFUERZO PATA PRUEBA'))->values();
        $this->assertCount(2, $repetidas);
    }

    public function test_texto_sin_tablas(): void
    {
        $doc = LectorSinIa::leerTextos([1 => file_get_contents(__DIR__.'/../Fixtures/planos/sin-tablas.txt')]);

        $this->assertSame([], $doc['subensambles']);
    }
}
