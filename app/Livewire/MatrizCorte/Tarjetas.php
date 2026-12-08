<?php

namespace App\Livewire\MatrizCorte;

use App\Support\Tablero;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/** Matriz corte: atrasadas, horas del mes, avance y almacén (#[Lazy]). */
#[Lazy]
class Tarjetas extends Component
{
    public function placeholder()
    {
        return view('components.espera-tarjetas');
    }

    public function render()
    {
        return view('livewire.matriz-corte.tarjetas', [
            'atrasadas' => collect(Tablero::listaAtrasadas()),
            'horas' => Tablero::horasPorMes(),
            'avance' => Tablero::avance(),
            'almacen' => Tablero::almacen(),
        ]);
    }
}
