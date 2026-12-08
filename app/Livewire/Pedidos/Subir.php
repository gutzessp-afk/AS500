<?php

namespace App\Livewire\Pedidos;

use App\Models\Matriz;
use App\Models\Pedido;
use App\Pedidos\ErrorPedido;
use App\Pedidos\FlujoPedidos;
use App\Pedidos\LectorPedido;
use App\Support\Fechas;
use App\Support\Tablero;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Subir pedido: asistente de 3 pasos en la misma página (v0.7 §3.5).
 *   1. Sube el PDF → muestra lo que leyó (se puede corregir).
 *   2. Revisa las partidas → cada una con su matriz aprobada; si falta, renglón ámbar con "Subir matriz".
 *   3. Liberar a producción → crea la orden OP-{pedido}-{n}. No se puede si falta alguna matriz aprobada.
 */
#[Title('Subir pedido')]
class Subir extends Component
{
    use WithFileUploads;

    #[Validate('required|file|mimes:pdf|max:20480', message: ['required' => 'Elige el PDF del pedido.', 'mimes' => 'Tiene que ser un PDF.', 'max' => 'El PDF pesa más de 20 MB.'])]
    public $archivo;

    public int $paso = 1;

    public array $datos = [];      // numero, cliente, referencia, entrega (dd/mm/aaaa), fecha, elaborado_por, metodo, avisos, archivo

    public array $partidas = [];   // [{clave, descripcion, unidad, cantidad}]

    public ?int $pedidoId = null;

    public ?string $error = null;

    /** Al elegir el archivo se lee de inmediato. */
    public function updatedArchivo(): void
    {
        $this->error = null;
        $this->validateOnly('archivo');
        try {
            $leido = LectorPedido::leerPdf($this->archivo->getRealPath());
        } catch (Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->datos = [
            'numero' => $leido['numero'],
            'cliente' => $leido['cliente'],
            'referencia' => $leido['referencia'],
            'elaborado_por' => $leido['elaborado_por'],
            'entrega' => $leido['entrega'] ? Fechas::leer($leido['entrega'])->format('d/m/Y') : '',
            'fecha' => $leido['fecha'],
            'cliente_final' => $leido['cliente_final'],
            'metodo' => $leido['metodo'],
            'avisos' => $leido['avisos'],
            'archivo' => $this->archivo->getClientOriginalName(),
        ];
        $this->partidas = $leido['partidas'];
        if (! $this->partidas) {
            $this->error = 'No se encontraron partidas en el PDF. Revisa que sea un pedido SULA o agrégalas a mano.';
        }
    }

    public function agregarPartida(): void
    {
        $this->partidas[] = ['clave' => '', 'descripcion' => '', 'unidad' => 'Pieza', 'cantidad' => 1];
    }

    public function quitarPartida(int $i): void
    {
        unset($this->partidas[$i]);
        $this->partidas = array_values($this->partidas);
    }

    /** Paso 1 → 2: guarda el pedido como Nuevo y liga cada partida con su matriz aprobada. */
    public function guardar(): void
    {
        $this->error = null;
        if (! Tablero::hay('pedidos')) {
            $this->error = 'Falta crear las tablas de pedidos en esta base (migración 2026_12_07_100012). Pídele a Gutz correr php artisan migrate.';

            return;
        }
        try {
            $pedido = FlujoPedidos::guardar($this->datos + ['partidas' => $this->partidas]);
        } catch (ErrorPedido $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->pedidoId = $pedido->id;
        $this->paso = 2;
    }

    /** Paso 2: vuelve a buscar matrices aprobadas (por si alguien acaba de aprobar una). */
    public function revisarDeNuevo(): void
    {
        if ($p = $this->pedido()) {
            FlujoPedidos::ligar($p);
        }
    }

    /** Paso 3: liberar a producción. */
    public function liberar()
    {
        $this->error = null;
        try {
            $p = FlujoPedidos::liberar($this->pedido());
        } catch (ErrorPedido $e) {
            $this->error = $e->getMessage();

            return null;
        }
        session()->flash('aviso', "Pedido liberado: orden {$p->orden}. Ya puedes descargar la orden de producción.");

        return $this->redirectRoute('pedidos.detalle', $p, navigate: true);
    }

    private function pedido(): ?Pedido
    {
        return $this->pedidoId ? Pedido::with('partidas.matriz')->find($this->pedidoId) : null;
    }

    public function render()
    {
        $pedido = $this->paso === 2 ? $this->pedido() : null;

        return view('livewire.pedidos.subir', [
            'pedido' => $pedido,
            'faltan' => $pedido ? FlujoPedidos::faltantes($pedido) : [],
            'porRevisar' => $pedido ? Matriz::whereIn('clave', $pedido->partidas->pluck('clave'))->whereIn('estado', ['BORRADOR', 'EN_REVISION'])->pluck('id', 'clave') : collect(),
        ]);
    }
}
