<?php

namespace Tests\Unit;

use App\Matriz\TiemposProceso;
use PHPUnit\Framework\TestCase;

/** Tiempos de proceso: el caso del pizarrón (03-dic) con todos sus números. */
class TiemposProcesoTest extends TestCase
{
    private const CATALOGO = [
        'TUBO' => ['nombre' => 'Tubo', 'segundos' => null],
        'LAMINA' => ['nombre' => 'Lámina', 'segundos' => '40.2'],
        'TROQUEL' => ['nombre' => 'Troquel', 'segundos' => '15.7'],
        'DOBLEZ' => ['nombre' => 'Doblez', 'segundos' => '68.2'],
    ];

    /** 10 muebles; subensambles ×2, ×2, ×4, ×6; cada uno con 2 piezas ×2. C = Lámina, T = Troquel, D = Doblez. */
    private function filasPizarron(): array
    {
        $subs = [2, 2, 4, 6];
        $procesos = [['LAMINA', 'TROQUEL'], ['LAMINA', 'TROQUEL', 'DOBLEZ'], ['LAMINA', 'DOBLEZ'], ['LAMINA', 'TROQUEL'],
            ['LAMINA', 'DOBLEZ'], ['LAMINA', 'TROQUEL', 'DOBLEZ'], ['LAMINA', 'TROQUEL'], ['LAMINA', 'TROQUEL', 'DOBLEZ']];
        $filas = [];
        $k = 0;
        foreach ($subs as $s) {
            $totalSub = 10 * $s;
            for ($p = 0; $p < 2; $p++) {
                $total = (string) ($totalSub * 2);
                $fila = TiemposProceso::fila($total, array_fill_keys($procesos[$k++], null), self::CATALOGO);
                $filas[] = ['piezas' => $total, 'por_proceso' => $fila['por_proceso'], 'total_segundos' => $fila['total_segundos']];
            }
        }

        return $filas;
    }

    public function test_caso_del_pizarron(): void
    {
        $filas = $this->filasPizarron();

        $this->assertSame(['2236.00', '4964.00', '4336.00', '2236.00', '8672.00', '9928.00', '6708.00', '14892.00'], array_column($filas, 'total_segundos'));
        $this->assertSame(560, array_sum(array_map('intval', array_column($filas, 'piezas'))));

        $t = TiemposProceso::totales($filas, self::CATALOGO);
        $this->assertSame('22512.00', $t['por_proceso']['LAMINA']['segundos']);
        $this->assertSame('6.25', $t['por_proceso']['LAMINA']['horas']);
        $this->assertSame('6908.00', $t['por_proceso']['TROQUEL']['segundos']);
        $this->assertSame('1.92', $t['por_proceso']['TROQUEL']['horas']);
        $this->assertSame('24552.00', $t['por_proceso']['DOBLEZ']['segundos']);
        $this->assertSame('6.82', $t['por_proceso']['DOBLEZ']['horas']);
        $this->assertSame('53972.00', $t['total_segundos']);
        $this->assertSame('14.99', $t['total_horas']);
        $this->assertSame('560', $t['por_proceso']['LAMINA']['piezas']);
        // Tubo no se usó y no tiene tiempo medido: 0 piezas y sin horas
        $this->assertSame('0', $t['por_proceso']['TUBO']['piezas']);
        $this->assertNull($t['por_proceso']['TUBO']['horas']);
    }

    public function test_tiempo_propio_de_la_pieza_manda_sobre_el_catalogo(): void
    {
        $f = TiemposProceso::fila('10', ['LAMINA' => '30', 'DOBLEZ' => null], self::CATALOGO);

        $this->assertSame('300.00', $f['por_proceso']['LAMINA']);
        $this->assertSame('682.00', $f['por_proceso']['DOBLEZ']);
        $this->assertSame('982.00', $f['total_segundos']);
    }

    public function test_proceso_sin_tiempo_cuenta_piezas_pero_no_horas(): void
    {
        $f = TiemposProceso::fila('75', ['TUBO' => null], self::CATALOGO);
        $t = TiemposProceso::totales([['piezas' => '75', 'por_proceso' => $f['por_proceso']]], self::CATALOGO);

        $this->assertSame('75', $t['por_proceso']['TUBO']['piezas']);
        $this->assertNull($t['por_proceso']['TUBO']['segundos']);
        $this->assertSame('0.00', $t['total_horas']);
    }

    public function test_una_foto_congelada_no_cambia_si_cambia_el_catalogo(): void
    {
        // La matriz emitida guarda sus segundos; cambiar el catálogo después no los toca
        $foto = TiemposProceso::fila('40', ['LAMINA' => null], self::CATALOGO);
        $nuevo = self::CATALOGO;
        $nuevo['LAMINA']['segundos'] = '50';
        $despues = TiemposProceso::fila('40', ['LAMINA' => null], $nuevo);

        $this->assertSame('1608.00', $foto['por_proceso']['LAMINA']);
        $this->assertSame('2000.00', $despues['por_proceso']['LAMINA']);
    }

    public function test_propone_procesos_segun_material_y_notas(): void
    {
        $lamina = ['categoria' => 'METAL', 'tipo' => 'AREA_KG'];

        $this->assertSame(['TUBO'], TiemposProceso::proponer(['descripcion' => 'POSTE', 'material_texto' => 'T-CUAD 3/4" C.14'], null));
        $this->assertSame(['LAMINA', 'TROQUEL', 'DOBLEZ'], TiemposProceso::proponer(['descripcion' => 'CUERPO ENTREPAÑO', 'notas' => '4X Ø6 THRU ALL', 'material_texto' => 'LAMINA CRS C.22', 'largo_mm' => 1214, 'ancho_mm' => 501], $lamina));
        $this->assertSame(['LASER', 'DOBLEZ'], TiemposProceso::proponer(['descripcion' => 'MENSULA', 'material_texto' => 'LAMINA CRS C.14', 'largo_mm' => 109, 'ancho_mm' => 92], $lamina));
        $this->assertSame(['LASER'], TiemposProceso::proponer(['descripcion' => 'PLACA', 'material_texto' => 'LAMINA CRS C.20', 'largo_mm' => 82, 'ancho_mm' => 30], $lamina));
        $this->assertSame(['ALAMBRON', 'DOBLEZ'], TiemposProceso::proponer(['descripcion' => 'GANCHO', 'notas' => 'DOBLEZ A 90°', 'material_texto' => 'ALAMBRON 1/4"'], null));
        $this->assertSame([], TiemposProceso::proponer(['descripcion' => 'TORNILLO', 'material_texto' => 'PIJA 1"'], ['categoria' => 'HERRAJES', 'tipo' => 'PIEZA']));
    }
}
