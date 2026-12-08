<?php

namespace Tests\Feature;

use App\Inventario\ErrorInventario;
use App\Inventario\FlujoInventario;
use App\Matriz\ErrorMatriz;
use App\Matriz\FlujoMatriz;
use App\Models\InventarioMovimiento;
use App\Models\InventarioRetazo;
use App\Models\Material;
use App\Models\MatrizCorte;
use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Inventarios contra PostgreSQL (triggers, vistas y candados no existen en SQLite).
 * Solo corre si PRUEBAS_PGSQL trae (parte de) el host de .env: así nadie la corre por error contra otra base.
 *   PRUEBAS_PGSQL=ep-xxxx php artisan test --filter=InventarioTest
 * Todo va dentro de una transacción que se deshace al final (DatabaseTransactions): no deja datos.
 */
class InventarioTest extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['pgsql'];

    private Material $tubo;

    protected function setUp(): void
    {
        // v0.7 §2: Inventarios es un módulo oculto. La prueba se queda para cuando Gutz decida qué hacer con él.
        $this->markTestSkipped('v0.7: módulo oculto');
        $confirmado = (string) getenv('PRUEBAS_PGSQL');
        $env = is_file(dirname(__DIR__, 2).'/.env') ? Dotenv::parse(file_get_contents(dirname(__DIR__, 2).'/.env')) : [];
        if ($confirmado === '' || ! str_contains($env['DB_HOST'] ?? '', $confirmado)) {
            $this->markTestSkipped('Prueba contra PostgreSQL: corre con PRUEBAS_PGSQL=<parte del host de .env>.');
        }
        // Antes de que arranque Laravel (DatabaseTransactions abre la conexión en parent::setUp)
        $this->usar(['DB_CONNECTION' => 'pgsql'] + array_intersect_key($env, array_flip(['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SSLMODE'])));
        parent::setUp();

        $tubo = Material::where('activo', true)->where('categoria', 'METAL')->where('tipo_calculo', 'LINEAL')->where('contenido', '>', 0)->first();
        if (! $tubo) {
            $this->markTestSkipped('No hay tubo (METAL · LINEAL con contenido) en el catálogo.');
        }
        $this->tubo = $tubo;
    }

    /** Variables de entorno originales, para dejarlas como estaban. */
    private array $antes = [];

    private function usar(array $vars): void
    {
        foreach ($vars as $k => $v) {
            $this->antes[$k] = getenv($k);
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach ($this->antes as $k => $v) {
            if ($v === false) {
                putenv($k);
                unset($_ENV[$k], $_SERVER[$k]);
            } else {
                putenv("{$k}={$v}");
                $_ENV[$k] = $_SERVER[$k] = $v;
            }
        }
        $this->antes = [];
    }

    private function existencia(): string
    {
        return rtrim(rtrim(FlujoInventario::existencia($this->tubo->id), '0'), '.') ?: '0';
    }

    public function test_entrada_y_salida_cuadran_el_saldo(): void
    {
        $antes = (float) FlujoInventario::existencia($this->tubo->id);
        FlujoInventario::entrada($this->tubo->id, '30', 'COMPRA', 'OC-PRUEBA');
        FlujoInventario::salida($this->tubo->id, '12.5', 'MERMA');

        $this->assertEqualsWithDelta($antes + 17.5, (float) FlujoInventario::existencia($this->tubo->id), 0.0001);
        $fila = FlujoInventario::existencias()->firstWhere('material_id', $this->tubo->id);
        $this->assertEqualsWithDelta($antes + 17.5, (float) $fila['existencia'], 0.0001);
    }

    public function test_salida_mayor_que_la_existencia_falla_y_no_guarda(): void
    {
        $hay = (float) FlujoInventario::existencia($this->tubo->id);
        $movs = InventarioMovimiento::count();

        try {
            FlujoInventario::salida($this->tubo->id, (string) ($hay + 1), 'MERMA');
            $this->fail('Debió fallar');
        } catch (ErrorInventario $e) {
            $this->assertStringStartsWith('Solo hay', $e->getMessage());
        }
        $this->assertSame($movs, InventarioMovimiento::count());
    }

    public function test_ajuste_guarda_la_diferencia_y_exige_nota(): void
    {
        FlujoInventario::entrada($this->tubo->id, '10', 'COMPRA');
        $hay = (float) FlujoInventario::existencia($this->tubo->id);

        try {
            FlujoInventario::ajuste($this->tubo->id, '4', '');
            $this->fail('Debió pedir nota');
        } catch (ErrorInventario) {
        }
        $mv = FlujoInventario::ajuste($this->tubo->id, '4', 'Conteo de prueba');
        $this->assertEqualsWithDelta(4 - $hay, (float) $mv->cantidad, 0.0001);
        $this->assertSame('4', $this->existencia());
        $this->assertNull(FlujoInventario::ajuste($this->tubo->id, '4', 'Ya cuadra'));
    }

    public function test_movimientos_no_se_editan_ni_se_borran(): void
    {
        $mv = FlujoInventario::entrada($this->tubo->id, '5', 'COMPRA');
        foreach (["UPDATE inventario_movimientos SET cantidad = 99 WHERE id = {$mv->id}", "DELETE FROM inventario_movimientos WHERE id = {$mv->id}"] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));   // punto de guardado: el error no tumba la prueba
                $this->fail("Debió fallar: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('no se editan ni se borran', $e->getMessage());
            }
        }
    }

    public function test_solo_lamina_y_tubo(): void
    {
        $otro = Material::where('activo', true)->where('categoria', '!=', 'METAL')->first();
        if (! $otro) {
            $this->markTestSkipped('Sin materiales que no sean metal.');
        }
        $this->expectExceptionMessage('Inventarios solo controla lámina y tubo');
        FlujoInventario::entrada($otro->id, '1', 'COMPRA');
    }

    /** Matriz emitida de prueba (la foto se arma a mano: 2 barras de este tubo y un retazo útil en el plan). */
    private function matrizEmitida(): MatrizCorte
    {
        $largo = (string) ((float) $this->tubo->contenido * 1000);

        return MatrizCorte::create([
            'nombre' => 'PRUEBA INVENTARIO', 'proyecto' => '9-9-9999', 'folio' => 'MC-9-9-9999-99', 'estado' => 'EMITIDA',
            'parametros' => config('sula.matriz'), 'emitida_en' => now(), 'emitida_por' => 'prueba',
            'contenido' => [
                'arbol' => [],
                'resumen' => ['TUBO' => [['material_id' => $this->tubo->id, 'material' => $this->tubo->descripcion, 'barras' => 2]], 'LAMINA' => []],
                'plan' => [['material_id' => $this->tubo->id, 'material' => $this->tubo->descripcion, 'barras' => [
                    ['origen' => 'BARRA', 'retazo_codigo' => null, 'largo_mm' => $largo, 'cortes' => [], 'sobrante_mm' => '1250.00', 'sobrante_tipo' => 'RETAZO'],
                    ['origen' => 'BARRA', 'retazo_codigo' => null, 'largo_mm' => $largo, 'cortes' => [], 'sobrante_mm' => '40.00', 'sobrante_tipo' => 'DESPERDICIO'],
                ]]],
            ],
        ]);
    }

    public function test_surtir_crea_salidas_con_folio_usa_retazos_y_cambia_estado(): void
    {
        $m = $this->matrizEmitida();
        FlujoInventario::entrada($this->tubo->id, (string) ((float) $this->tubo->contenido * 5), 'COMPRA');
        $retazo = FlujoInventario::retazoNuevo($this->tubo->id, '900');
        $retazo->update(['estado' => 'APARTADO', 'matriz_uso_id' => $m->id]);
        $antes = (float) FlujoInventario::existencia($this->tubo->id);

        FlujoMatriz::surtir($m, [$this->tubo->id => 2]);

        $salida = InventarioMovimiento::where('matriz_id', $m->id)->sole();
        $this->assertSame(['SALIDA', 'SURTIDO_MATRIZ', 'MC-9-9-9999-99'], [$salida->tipo, $salida->motivo, $salida->referencia]);
        $this->assertEqualsWithDelta($antes - 2 * (float) $this->tubo->contenido, (float) FlujoInventario::existencia($this->tubo->id), 0.0001);
        $this->assertSame('USADO', $retazo->fresh()->estado);
        $this->assertSame('SURTIDA', $m->fresh()->estado);
    }

    public function test_surtir_sin_existencia_no_mueve_nada(): void
    {
        $m = $this->matrizEmitida();
        $hay = (float) FlujoInventario::existencia($this->tubo->id);
        if ($hay > 0) {
            FlujoInventario::ajuste($this->tubo->id, '0', 'Prueba: almacén vacío');
        }
        $movs = InventarioMovimiento::count();

        $this->expectException(ErrorMatriz::class);
        try {
            FlujoMatriz::surtir($m, [$this->tubo->id => 2]);
        } finally {
            $this->assertSame($movs, InventarioMovimiento::count());
            $this->assertSame('EMITIDA', $m->fresh()->estado);
        }
    }

    public function test_cancelar_libera_retazos_apartados(): void
    {
        $m = $this->matrizEmitida();
        $retazo = FlujoInventario::retazoNuevo($this->tubo->id, '700');
        $retazo->update(['estado' => 'APARTADO', 'matriz_uso_id' => $m->id]);

        FlujoMatriz::cancelar($m, 'Prueba');

        $this->assertSame(['DISPONIBLE', null], [$retazo->fresh()->estado, $retazo->fresh()->matriz_uso_id]);
        $this->assertSame('CANCELADA', $m->fresh()->estado);
    }

    public function test_cerrar_crea_retazos_con_su_matriz_de_origen(): void
    {
        $m = $this->matrizEmitida();
        $m->update(['estado' => 'SURTIDA', 'surtida_en' => now()]);

        $propuestos = FlujoMatriz::retazosDelPlan($m);
        $this->assertCount(1, $propuestos);   // el de 40 mm es desperdicio
        FlujoMatriz::cerrar($m, $propuestos);

        $r = InventarioRetazo::where('matriz_origen_id', $m->id)->sole();
        $this->assertSame(['1250.00', 'DISPONIBLE'], [(string) $r->largo_mm, $r->estado]);
        $this->assertSame('CERRADA', $m->fresh()->estado);
    }
}
