<?php

namespace Tests\Unit;

use App\Matriz\ErrorMatriz;
use App\Matriz\Optimizador;
use PHPUnit\Framework\TestCase;

/** Plan de corte de tubo con largos inventados (no son datos de un plano real). */
class OptimizadorTest extends TestCase
{
    private const P = ['barra_mm' => 6100, 'disco_mm' => 3, 'despunte_mm' => 10, 'retazo_minimo_mm' => 300];

    private function piezas(array $largos): array
    {
        $lista = [];
        foreach ($largos as $codigo => [$largo, $cuantas]) {
            for ($i = 0; $i < $cuantas; $i++) {
                $lista[] = ['codigo' => $codigo, 'largo_mm' => (string) $largo];
            }
        }

        return $lista;
    }

    public function test_primer_ajuste_decreciente_con_disco_despunte_y_retazo(): void
    {
        // 8 × 1283 + 2 × 500 + 2 × 403 (como las primeras barras del plano de prueba)
        $r = Optimizador::acomodar($this->piezas(['A' => [1283, 8], 'B' => [500, 2], 'C' => [403, 2]]), self::P);

        $this->assertSame(2, $r['barras_nuevas']);
        // Útil por barra: 6100 − 10 = 6090. Barra: 4 × 1286 + 503 + 406 = 6053 → sobran 37 (desperdicio)
        foreach ($r['barras'] as $b) {
            $this->assertCount(6, $b['cortes']);
            $this->assertSame('37.00', $b['sobrante_mm']);
            $this->assertSame('DESPERDICIO', $b['sobrante_tipo']);
        }
        $this->assertSame('12070.00', $r['neto_mm']);
        $this->assertSame('74.00', $r['desperdicio_mm']);
    }

    public function test_sobrante_grande_es_retazo_y_cero_es_nada(): void
    {
        // 2 piezas de 2027 caben exactas: 2 × 2030 = 4060; con una tercera: 6090 → sobra 0
        $exacta = Optimizador::acomodar($this->piezas(['X' => [2027, 3]]), self::P);
        $this->assertSame('0.00', $exacta['barras'][0]['sobrante_mm']);
        $this->assertSame('NADA', $exacta['barras'][0]['sobrante_tipo']);

        $corta = Optimizador::acomodar($this->piezas(['Y' => [1000, 2]]), self::P);
        $this->assertSame('4084.00', $corta['barras'][0]['sobrante_mm']);
        $this->assertSame('RETAZO', $corta['barras'][0]['sobrante_tipo']);
        $this->assertSame('4084.00', $corta['sobrante_util_mm']);
    }

    public function test_pieza_mas_larga_que_la_barra(): void
    {
        $this->expectException(ErrorMatriz::class);
        $this->expectExceptionMessage('La pieza Z mide 6200 mm y la barra solo 6100 mm.');

        Optimizador::acomodar($this->piezas(['Z' => [6200, 1]]), self::P);
    }

    public function test_usa_retazos_antes_que_barras_del_mas_corto_al_mas_largo(): void
    {
        $retazos = [
            ['id' => 7, 'codigo' => 'R-00007', 'largo_mm' => '2500'],
            ['id' => 3, 'codigo' => 'R-00003', 'largo_mm' => '900'],
        ];
        $r = Optimizador::acomodar($this->piezas(['A' => [800, 1], 'B' => [1200, 2], 'C' => [3000, 1]]), self::P, $retazos);

        // 3000 no cabe en retazos → barra nueva. 1200 → retazo de 2500 (el de 900 no alcanza). 800 → retazo de 900 (sin despunte)
        $this->assertSame(1, $r['barras_nuevas']);
        $this->assertEqualsCanonicalizing([3, 7], $r['retazos_usados']);
        $porId = collect($r['barras'])->keyBy('retazo_id');
        $this->assertSame(['A'], array_column($porId[3]['cortes'], 'codigo'));
        $this->assertSame('97.00', $porId[3]['sobrante_mm']);
        $this->assertSame(['B', 'B'], array_column($porId[7]['cortes'], 'codigo'));
        $this->assertSame('94.00', $porId[7]['sobrante_mm']);
    }
}
