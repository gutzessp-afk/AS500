<?php

namespace App\Livewire\Pedidos;

use App\Livewire\Inicio;
use App\Models\Pedido;
use App\Support\Tablero;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Pedidos (v0.7 §3.5): tabla Cliente · Pedido · Entrega · Partidas · Horas · Estado. Botón principal: Subir pedido. */
#[Title('Pedidos')]
class Lista extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $buscar = '';

    #[Url]
    public string $estado = '';   // '' = sin terminar · NUEVO · LIBERADO · ATRASADO · TERMINADO · TODOS

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $hay = Tablero::hay('pedidos');
        $estado = $this->estado === 'TODOS' ? '' : $this->estado;

        return view('livewire.pedidos.lista', [
            'pedidos' => $hay ? Inicio::consulta($this->buscar, $estado, $this->estado === 'TODOS')->paginate(20) : null,
            'hayPedidos' => $hay && Pedido::query()->exists(),
        ]);
    }
}
