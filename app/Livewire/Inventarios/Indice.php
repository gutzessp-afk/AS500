<?php

namespace App\Livewire\Inventarios;

use App\Inventario\ErrorInventario;
use App\Inventario\FlujoInventario;
use App\Models\InventarioMovimiento;
use App\Models\InventarioRetazo;
use App\Models\Material;
use Brick\Math\BigDecimal;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Inventarios de lámina y tubo (spec §B.5): existencias, movimientos y retazos. */
#[Title('Inventarios')]
class Indice extends Component
{
    #[Url]
    public string $pestana = 'lamina';    // lamina · tubo · retazos · hoy

    #[Url(as: 'q')]
    public string $buscar = '';

    #[Url]
    public string $estado = '';           // bajo

    /** Ventana abierta: entrada · salida · ajuste · retazo · desechar */
    public ?string $ventana = null;

    public ?int $materialId = null;

    public ?int $retazoId = null;

    public string $cantidad = '';

    public string $enPresentaciones = '1';   // 1 = la cantidad está en barras/hojas

    public string $motivo = '';

    public string $referencia = '';

    public string $nota = '';

    public string $largo = '';

    public string $ancho = '';

    public string $ubicacion = '';

    public ?string $mensaje = null;

    public ?string $error = null;

    public function verPestana(string $p): void
    {
        $this->pestana = in_array($p, ['lamina', 'tubo', 'retazos', 'hoy'], true) ? $p : 'lamina';
    }

    public function abrir(string $ventana, ?int $materialId = null, ?int $retazoId = null): void
    {
        $this->reset('cantidad', 'referencia', 'nota', 'largo', 'ancho', 'ubicacion', 'error');
        $this->ventana = $ventana;
        $this->materialId = $materialId;
        $this->retazoId = $retazoId;
        $this->enPresentaciones = $ventana === 'ajuste' ? '0' : '1';
        $this->motivo = match ($ventana) {
            'entrada' => 'COMPRA', 'salida' => 'MERMA', default => ''
        };
    }

    public function cerrar(): void
    {
        $this->ventana = null;
        $this->error = null;
    }

    /** Cantidad en la unidad del material (convierte barras/hojas con el contenido del catálogo). */
    private function enUnidad(): string
    {
        $mat = Material::find($this->materialId);
        $c = str_replace(',', '', trim($this->cantidad));
        if (! is_numeric($c)) {
            throw new ErrorInventario('Escribe la cantidad.');
        }
        if ($this->enPresentaciones === '1' && $mat && (float) $mat->contenido > 0) {
            return (string) BigDecimal::of($c)->multipliedBy((string) $mat->contenido);
        }

        return $c;
    }

    public function guardar(): void
    {
        $this->error = null;
        try {
            match ($this->ventana) {
                'entrada' => FlujoInventario::entrada((int) $this->materialId, $this->enUnidad(), $this->motivo, $this->referencia, $this->nota),
                'salida' => FlujoInventario::salida((int) $this->materialId, $this->enUnidad(), $this->motivo, null, $this->referencia, $this->nota),
                'ajuste' => FlujoInventario::ajuste((int) $this->materialId, $this->enUnidad(), $this->nota),
                'retazo' => FlujoInventario::retazoNuevo((int) $this->materialId, $this->largo, $this->ancho ?: null, $this->ubicacion, $this->nota),
                'desechar' => FlujoInventario::desechar((int) $this->retazoId, $this->nota),
            };
            $this->mensaje = match ($this->ventana) {
                'entrada' => 'Entrada guardada.', 'salida' => 'Salida guardada.', 'ajuste' => 'Ajuste guardado.',
                'retazo' => 'Retazo registrado.', 'desechar' => 'Retazo desechado.',
            };
            $this->ventana = null;
        } catch (ErrorInventario $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $todas = FlujoInventario::existencias();
        $clase = $this->pestana === 'tubo' ? 'TUBO' : 'LAMINA';
        $filas = in_array($this->pestana, ['lamina', 'tubo'], true) ? FlujoInventario::existencias($clase, $this->buscar, $this->estado ?: null) : collect();
        $mat = $this->materialId ? $todas->firstWhere('material_id', $this->materialId) : null;

        // Vista previa de la conversión y del ajuste
        $previa = null;
        if ($mat && is_numeric(str_replace(',', '', $this->cantidad))) {
            try {
                $u = $this->enUnidad();
                $previa = ['unidad' => $u, 'diferencia' => (string) BigDecimal::of($u)->minus($mat['existencia'])];
            } catch (ErrorInventario) {
            }
        }

        return view('livewire.inventarios.indice', [
            'filas' => $filas,
            'kpi' => [
                'hojas' => (int) $todas->where('es_lamina', true)->sum('presentaciones'),
                'barras' => (int) $todas->where('es_lamina', false)->sum('presentaciones'),
                'bajo' => $todas->where('estado', '!=', 'OK')->count(),
                'retazos' => InventarioRetazo::where('estado', 'DISPONIBLE')->count(),
            ],
            'retazos' => $this->pestana === 'retazos' ? InventarioRetazo::with(['material:id,clave,descripcion', 'matrizOrigen:id,folio'])
                ->whereIn('estado', ['DISPONIBLE', 'APARTADO'])->orderBy('material_id')->orderBy('largo_mm')->get() : collect(),
            'hoy' => $this->pestana === 'hoy' ? InventarioMovimiento::with('material:id,clave,descripcion,unidad')->where('creado_en', '>=', today())->latest('creado_en')->get() : collect(),
            'materiales' => $todas,
            'mat' => $mat,
            'previa' => $previa,
        ]);
    }
}
