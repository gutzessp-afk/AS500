<?php

namespace App\Livewire;

use App\Models\Pedido;
use App\Support\Tablero;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Inicio (v0.7 §3.5): saludo, 3 números que importan (pedidos en producción, horas pendientes, matrices por revisar)
 * y la tabla de pedidos sin terminar, los atrasados arriba, 10 por página. Botón principal: Subir pedido.
 * Los números salen de Tablero::inicio() (una consulta, en caché 60 s).
 */
#[Title('Inicio')]
class Inicio extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $buscar = '';

    #[Url]
    public string $estado = '';   // '', NUEVO, LIBERADO, ATRASADO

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
        $hayPedidos = Tablero::hay('pedidos');

        return view('livewire.inicio', [
            'numeros' => Tablero::inicio(),
            'pedidos' => $hayPedidos ? self::consulta($this->buscar, $this->estado, false)->paginate(10) : null,
            'hayPedidos' => $hayPedidos && Pedido::query()->exists(),
        ]);
    }

    /** Pedidos ordenados por entrega: atrasados arriba, sin fecha al final. Lo usan Inicio y Pedidos. */
    public static function consulta(string $buscar, string $estado, bool $conTerminados)
    {
        $hoy = today()->toDateString();

        return Pedido::query()
            ->withCount('partidas')
            ->when(! $conTerminados && $estado === '', fn ($q) => $q->whereIn('estado', ['NUEVO', 'LIBERADO']))
            ->when($estado === 'ATRASADO', fn ($q) => $q->whereIn('estado', ['NUEVO', 'LIBERADO'])->whereNotNull('entrega')->where('entrega', '<', $hoy))
            ->when(in_array($estado, ['NUEVO', 'LIBERADO', 'TERMINADO'], true), fn ($q) => $q->where('estado', $estado))
            ->when(trim($buscar) !== '', function ($q) use ($buscar) {
                $t = '%'.mb_strtolower(trim($buscar)).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(numero) LIKE ?', [$t])->orWhereRaw('lower(coalesce(cliente, \'\')) LIKE ?', [$t])
                    ->orWhereRaw('lower(coalesce(referencia, \'\')) LIKE ?', [$t])->orWhereRaw('lower(coalesce(orden, \'\')) LIKE ?', [$t]));
            })
            ->orderByRaw("CASE WHEN estado = 'TERMINADO' THEN 1 ELSE 0 END")
            ->orderByRaw('entrega IS NULL')
            ->orderBy('entrega')
            ->orderByDesc('id');
    }
}
