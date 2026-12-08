<?php

namespace App\Livewire\Inventarios;

use App\Inventario\ErrorInventario;
use App\Inventario\FlujoInventario;
use App\Models\InventarioExistencia;
use App\Models\InventarioMovimiento;
use App\Models\Material;
use Brick\Math\BigDecimal;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Kardex de un material: movimientos con saldo acumulado, mínimo y ubicación. */
#[Title('Kardex')]
class Kardex extends Component
{
    public Material $material;

    #[Url]
    public string $desde = '';

    #[Url]
    public string $hasta = '';

    public string $minimo = '';

    public string $ubicacion = '';

    public ?string $mensaje = null;

    public ?string $error = null;

    public function mount(Material $material): void
    {
        abort_unless(FlujoInventario::controla($material), 404, 'Inventarios solo controla lámina y tubo.');
        $this->material = $material;
        $e = InventarioExistencia::find($material->id);
        $this->minimo = rtrim(rtrim((string) ($e->minimo ?? '0'), '0'), '.') ?: '0';
        $this->ubicacion = (string) ($e->ubicacion ?? '');
    }

    public function guardarMinimo(): void
    {
        $this->error = $this->mensaje = null;
        try {
            FlujoInventario::minimo($this->material->id, $this->minimo, $this->ubicacion);
            $this->mensaje = 'Mínimo y ubicación guardados.';
        } catch (ErrorInventario $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $todos = InventarioMovimiento::with('matriz:id,folio')->where('material_id', $this->material->id)->orderBy('creado_en')->orderBy('id')->get();
        $saldo = BigDecimal::zero();
        $filas = [];
        foreach ($todos as $mv) {
            $saldo = $saldo->plus((string) $mv->cantidad);
            $filas[] = ['mv' => $mv, 'saldo' => (string) $saldo];
        }
        $filas = collect($filas)
            ->when($this->desde, fn ($c) => $c->filter(fn ($f) => $f['mv']->creado_en->toDateString() >= $this->desde))
            ->when($this->hasta, fn ($c) => $c->filter(fn ($f) => $f['mv']->creado_en->toDateString() <= $this->hasta))
            ->reverse()->values();
        $e = InventarioExistencia::find($this->material->id);

        return view('livewire.inventarios.kardex', [
            'fila' => $e ? FlujoInventario::fila($e) : null,
            'filas' => $filas,
        ])->title('Kardex · '.$this->material->clave);
    }
}
