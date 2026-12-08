<?php

namespace App\Livewire\Matrices;

use App\Matriz\CalculoMatriz;
use App\Matriz\ErrorMatriz;
use App\Matriz\FlujoMatrices;
use App\Models\Matriz;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Detalle de una matriz (v0.7 §3.5): clave + modelo con su estado, números (piezas, horas por mueble, turnos),
 * avisos por revisar, pestañas Piezas (casillas de áreas editables mientras está "Por revisar") y Por área.
 * Botones: descargar despiece y orden de producción; rojo: Aprobar (o Crear nueva versión si ya está aprobada).
 */
class Detalle extends Component
{
    public Matriz $matriz;

    #[Url]
    public string $pestana = 'piezas';   // piezas | areas

    #[Url(as: 'area')]
    public string $soloArea = '';

    public bool $corrigiendo = false;

    public array $encabezado = [];

    public ?string $error = null;

    public ?string $mensaje = null;

    public function mount(Matriz $matriz): void
    {
        $this->matriz = $matriz;
        $this->encabezado = $matriz->only(['clave', 'modelo', 'cliente']);
        $this->corrigiendo = $matriz->editable() && ! preg_match('/\d-\d/', $matriz->clave);
    }

    public function cambiarArea(int $sub, int $pieza, string $area, bool $si): void
    {
        $this->intentar(fn () => FlujoMatrices::cambiarArea($this->matriz, $sub, $pieza, $area, $si));
    }

    public function guardarEncabezado(): void
    {
        if ($this->intentar(fn () => FlujoMatrices::cambiarEncabezado($this->matriz, $this->encabezado))) {
            $this->corrigiendo = false;
            $this->mensaje = 'Datos guardados.';
        }
    }

    public function aprobar(): void
    {
        if ($this->intentar(fn () => FlujoMatrices::aprobar($this->matriz))) {
            $this->matriz->refresh();
            $this->mensaje = 'Matriz aprobada. Los pedidos con esta clave ya se pueden liberar.';
        }
    }

    public function nuevaVersion()
    {
        $nueva = null;
        if ($this->intentar(function () use (&$nueva) {
            $nueva = FlujoMatrices::nuevaVersion($this->matriz);
        })) {
            return $this->redirectRoute('matrices.detalle', $nueva, navigate: true);
        }

        return null;
    }

    public function verArea(string $area): void
    {
        $this->soloArea = $area;
        $this->pestana = 'piezas';
    }

    private function intentar(\Closure $hacer): bool
    {
        $this->error = null;
        $this->mensaje = null;
        try {
            $hacer();

            return true;
        } catch (ErrorMatriz $e) {
            $this->error = $e->getMessage();
            $this->matriz->refresh();

            return false;
        }
    }

    public function render()
    {
        $versiones = Matriz::where('clave', $this->matriz->clave)->orderByDesc('version')->get(['id', 'version', 'estado']);

        return view('livewire.matrices.detalle', [
            'c' => $this->matriz->calculo(),
            'areas' => CalculoMatriz::areas(),
            'avisos' => FlujoMatrices::avisos($this->matriz),
            'versiones' => $versiones,
        ])->title($this->matriz->clave.' · Matriz');
    }
}
