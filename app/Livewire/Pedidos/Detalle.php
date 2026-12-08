<?php

namespace App\Livewire\Pedidos;

use App\Models\Pedido;
use App\Pedidos\ErrorPedido;
use App\Pedidos\FlujoPedidos;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Detalle del pedido (v0.7 §3.5): encabezado, números (muebles, piezas, horas, turnos), pestañas Partidas y Por área,
 * y los botones de la orden. Liberado = todo sale de la foto (no cambia aunque cambie una matriz).
 */
class Detalle extends Component
{
    public Pedido $pedido;

    #[Url]
    public string $pestana = 'partidas';   // partidas | areas

    public ?int $abierta = null;            // partida con sus piezas a la vista

    public string $entrega = '';

    public bool $cambiandoFecha = false;

    public ?string $error = null;

    public ?string $mensaje = null;

    public function mount(Pedido $pedido): void
    {
        $this->pedido = $pedido;
        FlujoPedidos::ligar($pedido);
        $this->entrega = $pedido->entrega?->format('d/m/Y') ?? '';
    }

    public function abrir(int $i): void
    {
        $this->abierta = $this->abierta === $i ? null : $i;
    }

    public function guardarFecha(): void
    {
        $this->error = null;
        try {
            FlujoPedidos::cambiarEntrega($this->pedido, $this->entrega);
            $this->cambiandoFecha = false;
            $this->pedido->refresh();
        } catch (ErrorPedido $e) {
            $this->error = $e->getMessage();
        }
    }

    public function liberar(): void
    {
        $this->error = null;
        try {
            $this->pedido = FlujoPedidos::liberar($this->pedido);
            $this->mensaje = "Pedido liberado: orden {$this->pedido->orden}.";
        } catch (ErrorPedido $e) {
            $this->error = $e->getMessage();
        }
    }

    public function terminar(): void
    {
        $this->error = null;
        try {
            FlujoPedidos::terminar($this->pedido);
            $this->pedido->refresh();
            $this->mensaje = 'Pedido marcado como terminado.';
        } catch (ErrorPedido $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $this->pedido->load('partidas.matriz');

        return view('livewire.pedidos.detalle', [
            'doc' => FlujoPedidos::documento($this->pedido),
            'faltan' => $this->pedido->estado === 'NUEVO' ? FlujoPedidos::faltantes($this->pedido) : [],
        ])->title('Pedido '.$this->pedido->numero);
    }
}
