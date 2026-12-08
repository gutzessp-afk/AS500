<?php

namespace App\Livewire\Inicio;

use App\Support\Tablero;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/** Inicio: las 4 tarjetas grandes. #[Lazy]: la página se pinta primero y esto llega en una segunda petición. */
#[Lazy]
class Tarjetas extends Component
{
    public function placeholder()
    {
        return view('components.espera-tarjetas');
    }

    public function render()
    {
        return view('livewire.inicio.tarjetas', [
            'planos' => Tablero::planos(),
            'horas' => Tablero::horasPorMes(),
            'avance' => Tablero::avance(),
            'almacen' => Tablero::almacen(),
            'hayMatrices' => Tablero::hay('matrices_corte'),
        ]);
    }
}
