<?php

namespace App\Livewire\Inicio;

use App\Support\Tablero;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/** Inicio: carga de trabajo por proceso y actividad reciente (#[Lazy]). */
#[Lazy]
class Lateral extends Component
{
    public function placeholder()
    {
        return <<<'HTML'
            <div class="mt-6 grid gap-4 xl:grid-cols-3" aria-busy="true">
                <div class="h-[330px] rounded-tarjeta border border-borde bg-white/60 xl:col-span-2"></div>
                <div class="h-[330px] rounded-tarjeta border border-borde bg-white/60"></div>
            </div>
            HTML;
    }

    public function render()
    {
        return view('livewire.inicio.lateral', [
            'carga' => Tablero::carga(),
            'actividad' => Tablero::actividad(5),
        ]);
    }
}
