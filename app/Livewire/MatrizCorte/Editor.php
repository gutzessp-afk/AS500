<?php

namespace App\Livewire\MatrizCorte;

use App\Inventario\ErrorInventario;
use App\Matriz\ArmadorMatriz;
use App\Matriz\ErrorMatriz;
use App\Matriz\FlujoMatriz;
use App\Models\MatrizCorte;
use App\Support\Tablero;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Editor de una matriz (docs/diseno-as500/matriz-detalle.png).
 * BORRADOR: cantidades por modelo, casillas de procesos (clic en la celda del área), ficha, parámetros y tiempos; todo se recalcula en vivo.
 * EMITIDA / SURTIDA: se lee de la foto; se captura el avance (Hechas). Parte B: surtir contra inventario y cerrar con retazos.
 */
#[Title('Matriz de corte')]
class Editor extends Component
{
    public MatrizCorte $matriz;

    /** modelo_id → cantidad (texto mientras se escribe). */
    public array $cantidades = [];

    /** modelo_id → abierto en la tabla. */
    public array $abiertos = [];

    #[Url(as: 'ceros')]
    public bool $mostrarCeros = false;

    #[Url(as: 'vista')]
    public string $vista = 'modelo';

    public array $ficha = [];

    public array $parametros = [];

    public array $tiempos = [];

    /** codigo → piezas hechas (texto). */
    public array $hechas = [];

    /** material_id → barras u hojas que salen al surtir. */
    public array $surtir = [];

    /** Retazos que se guardan al cerrar: índice → true/false. */
    public array $retazosCerrar = [];

    public string $motivo = '';

    public ?string $ventana = null;   // cancelar · surtir · cerrar · emitir

    public ?string $mensaje = null;

    public ?string $error = null;

    public function mount(MatrizCorte $matriz): void
    {
        $this->matriz = $matriz;
        $this->cargar(false);   // recién leída por la ruta: no hace falta volver a leerla
        $primero = $matriz->modelos->firstWhere('cantidad', '>', 0) ?? $matriz->modelos->first();
        if ($primero) {
            $this->abiertos[$primero->id] = true;
        }
    }

    private function cargar(bool $releer = true): void
    {
        $m = $releer ? $this->matriz->refresh() : $this->matriz;
        $m->load('modelos.plano:id,clave,nombre');
        unset($this->resumen);
        $this->cantidades = $m->modelos->mapWithKeys(fn ($mo) => [$mo->id => (string) $mo->cantidad])->all();
        $this->ficha = [
            'nombre' => $m->nombre, 'pedido' => (string) $m->pedido, 'cliente' => (string) $m->cliente,
            'entrega' => $m->entrega?->toDateString() ?? '', 'programada_para' => $m->programada_para?->toDateString() ?? '', 'notas' => (string) $m->notas,
        ];
        $p = $m->parametros();
        $this->parametros = ['barra_mm' => (string) $p['barra_mm'], 'disco_mm' => (string) $p['disco_mm'], 'despunte_mm' => (string) $p['despunte_mm'],
            'retazo_minimo_mm' => (string) $p['retazo_minimo_mm'], 'merma' => (string) round(((float) $p['merma']) * 100, 2)];
        $this->tiempos = collect(ArmadorMatriz::catalogo($m))->map(fn ($p) => (string) ($p['segundos'] ?? ''))->all();
        $this->hechas = $m->avance()->pluck('hechas', 'codigo')->map(fn ($h) => rtrim(rtrim((string) $h, '0'), '.') ?: '0')->all();
    }

    private function intentar(callable $accion, ?string $ok = null): void
    {
        $this->error = $this->mensaje = null;
        try {
            $accion();
            $this->mensaje = $ok;
            $this->ventana = null;
        } catch (ErrorMatriz|ErrorInventario $e) {
            $this->error = $e->getMessage();
        }
        $this->cargar();
    }

    // ---------------- Borrador ----------------

    public function cantidad(int $modeloId): void
    {
        $this->intentar(fn () => FlujoMatriz::cantidades($this->matriz, [$modeloId => $this->cantidades[$modeloId] ?? '0']));
        if ((int) ($this->cantidades[$modeloId] ?? 0) > 0) {
            $this->abiertos[$modeloId] ??= false;
        }
    }

    public function ponerCeros(): void
    {
        $this->intentar(fn () => FlujoMatriz::cantidades($this->matriz, array_fill_keys(array_keys($this->cantidades), 0)), 'Todas las cantidades quedaron en 0.');
    }

    public function marcar(int $piezaId, string $clave, bool $si): void
    {
        $this->intentar(fn () => FlujoMatriz::marcar($piezaId, $clave, $si, $this->matriz));
    }

    public function guardarFicha(): void
    {
        $this->intentar(fn () => FlujoMatriz::guardar($this->matriz, $this->ficha), 'Datos guardados.');
    }

    public function guardarParametros(): void
    {
        $this->intentar(fn () => FlujoMatriz::guardar($this->matriz, ['parametros' => $this->parametros]), 'Parámetros guardados. El plan de corte se recalculó.');
    }

    public function guardarTiempos(): void
    {
        $this->intentar(fn () => FlujoMatriz::tiempos($this->matriz, $this->tiempos), 'Tiempos de esta matriz guardados.');
    }

    public function emitir(): void
    {
        $this->intentar(fn () => FlujoMatriz::emitir($this->matriz), 'Matriz emitida. La foto quedó congelada.');
    }

    // ---------------- Emitida / surtida ----------------

    public function avance(string $codigo): void
    {
        $this->intentar(fn () => FlujoMatriz::avance($this->matriz, $codigo, (string) ($this->hechas[$codigo] ?? '0')));
    }

    public function cancelar(): void
    {
        $this->intentar(fn () => FlujoMatriz::cancelar($this->matriz, $this->motivo), 'Matriz cancelada.');
    }

    public function abrirVentana(string $cual): void
    {
        $this->error = null;
        $this->ventana = $cual;
        if ($cual === 'surtir') {
            $this->surtir = collect(FlujoMatriz::porSurtir($this->matriz))->map(fn ($f) => (string) $f['presentaciones'])->all();
        }
        if ($cual === 'cerrar') {
            $this->retazosCerrar = array_fill_keys(array_keys(FlujoMatriz::retazosDelPlan($this->matriz)), true);
        }
    }

    public function surtirMatriz(): void
    {
        $this->intentar(fn () => FlujoMatriz::surtir($this->matriz, $this->surtir), 'Matriz surtida: el material salió del almacén.');
    }

    public function cerrarMatriz(): void
    {
        $lista = FlujoMatriz::retazosDelPlan($this->matriz);
        $elegidos = array_values(array_intersect_key($lista, array_filter($this->retazosCerrar)));
        $this->intentar(fn () => FlujoMatriz::cerrar($this->matriz, $elegidos), 'Matriz cerrada. '.count($elegidos).' retazo(s) entraron al inventario.');
    }

    // ---------------- Vista ----------------

    // ---------------- Despieces de los planos ----------------

    /** "Leer despiece": lo manda al proceso de fondo (sin IA primero; Groq solo si hace falta). */
    public function leerPlano(int $planoId): void
    {
        $this->intentar(fn () => FlujoMatriz::leerPlano($this->matriz, $planoId), 'Mandado a leer. La matriz se completa sola cuando termine.');
    }

    /** "Aprobar todos los revisados". */
    public function aprobarRevisados(): void
    {
        $r = null;
        $this->intentar(function () use (&$r) {
            $r = FlujoMatriz::aprobarRevisados($this->matriz);
        });
        if ($r) {
            $pend = collect($r['pendientes'])->map(fn ($motivo, $clave) => "{$clave} ({$motivo})")->take(5)->implode('; ');
            $this->mensaje = count($r['aprobados']) ? 'Aprobados: '.implode(', ', $r['aprobados']).'.' : 'No había despieces listos para aprobar.';
            if ($r['pendientes']) {
                $this->error = 'Faltan '.count($r['pendientes']).': '.$pend.(count($r['pendientes']) > 5 ? '…' : '');
            }
        }
    }

    public function plegar(int $modeloId): void
    {
        $this->abiertos[$modeloId] = ! ($this->abiertos[$modeloId] ?? false);
    }

    /**
     * La matriz armada. Emitida/surtida/cerrada: la foto guardada ("contenido"), nunca se recalcula.
     * Borrador: ArmadorMatriz una vez y en caché hasta que algo cambie (MatrizCorte::resumen()).
     */
    #[Computed]
    public function resumen(): array
    {
        return $this->matriz->resumen();
    }

    public function render()
    {
        $m = $this->matriz;
        $m->loadMissing('modelos.plano:id,clave,nombre');
        $r = $this->resumen;
        $avance = collect(FlujoMatriz::piezasDeLaFoto($r));
        $producir = (float) $avance->sum(fn ($p) => (float) $p['total']);
        $hechasTotal = (float) collect($this->hechas)->sum(fn ($h) => (float) $h);
        $inventario = Tablero::hay('inventario_movimientos') && in_array($m->estado, ['BORRADOR', 'EMITIDA'], true) ? FlujoMatriz::porSurtir($m) : [];

        return view('livewire.matriz-corte.editor', [
            'r' => $r,
            'catalogo' => $r['procesos'],
            'borrador' => $m->esBorrador(),
            'conAvance' => in_array($m->estado, ['EMITIDA', 'SURTIDA', 'CERRADA'], true),
            'producir' => $producir,
            'pctAvance' => $producir > 0 ? min(100, round($hechasTotal * 100 / $producir)) : 0,
            'hechasTotal' => $hechasTotal,
            'inventario' => $inventario,
            'retazosPlan' => $m->estado === 'SURTIDA' ? FlujoMatriz::retazosDelPlan($m) : [],
            'estados' => MatrizCorte::ESTADOS,
            'modelosInfo' => $m->modelos->keyBy('id'),
        ])->title(($m->folio ?? 'Borrador').' · '.$m->nombre);
    }
}
