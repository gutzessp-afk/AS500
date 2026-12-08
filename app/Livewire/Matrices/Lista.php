<?php

namespace App\Livewire\Matrices;

use App\Matriz\CalculoMatriz;
use App\Matriz\ErrorMatriz;
use App\Matriz\FlujoMatrices;
use App\Models\Matriz;
use App\Models\Plano;
use App\Support\Tablero;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Matrices de corte (v0.7 §3.5): la matriz que hizo ingeniería, una por modelo.
 * Guía ① Sube → ② Revisa → ③ Aprueba. Botón principal "Subir matriz": PDF o Excel, de la compu o de Drive, varios a la vez.
 */
#[Title('Matrices de corte')]
class Lista extends Component
{
    use WithFileUploads;

    #[Url(as: 'q')]
    public string $buscar = '';

    #[Url]
    public string $estado = '';   // '' todas · revisar · aprobadas

    #[Url]
    public bool $subir = false;

    public string $origen = 'compu';   // compu | drive

    public array $archivos = [];

    public string $buscarDrive = '';

    public array $elegidos = [];      // ids de planos de Drive

    public array $resultados = [];    // [['nombre', 'ok', 'mensaje', 'id']]

    public function updatedArchivos(): void
    {
        $this->validate(['archivos.*' => 'file|max:30720|mimes:pdf,xlsx'], [
            'archivos.*.mimes' => 'Solo PDF o Excel (.xlsx).', 'archivos.*.max' => 'Un archivo pesa más de 30 MB.',
        ]);
    }

    /** Lee cada archivo y crea su matriz "Por revisar". */
    public function subirArchivos(): void
    {
        $this->resultados = [];
        foreach ($this->archivos as $a) {
            $this->resultados[] = $this->intentar($a->getClientOriginalName(), fn () => FlujoMatrices::subir($a->getRealPath(), $a->getClientOriginalName()));
        }
        $this->archivos = [];
    }

    public function agregarDeDrive(): void
    {
        $this->resultados = [];
        foreach (Plano::whereIn('id', $this->elegidos)->get() as $plano) {
            $this->resultados[] = $this->intentar($plano->nombre, fn () => FlujoMatrices::subirDeDrive($plano));
        }
        $this->elegidos = [];
    }

    private function intentar(string $nombre, \Closure $subir): array
    {
        try {
            $m = $subir();
            $c = $m->calculo();

            return ['nombre' => $nombre, 'ok' => true, 'id' => $m->id, 'mensaje' => "{$m->clave} · {$c['piezas']} piezas · ".CalculoMatriz::horas($c['horas']).' por mueble'];
        } catch (ErrorMatriz $e) {
            return ['nombre' => $nombre, 'ok' => false, 'id' => null, 'mensaje' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => $nombre, 'ok' => false, 'id' => null, 'mensaje' => 'No se pudo leer: '.$e->getMessage()];
        }
    }

    public function render()
    {
        $hay = Tablero::hay('matrices_ingenieria');
        $matrices = collect();
        if ($hay) {
            $matrices = Matriz::query()
                ->where('estado', '<>', 'REEMPLAZADA')
                ->when($this->estado === 'revisar', fn ($q) => $q->whereIn('estado', ['BORRADOR', 'EN_REVISION']))
                ->when($this->estado === 'aprobadas', fn ($q) => $q->where('estado', 'APROBADA'))
                ->when(trim($this->buscar) !== '', function ($q) {
                    $t = '%'.mb_strtolower(trim($this->buscar)).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(clave) LIKE ?', [$t])->orWhereRaw('lower(modelo) LIKE ?', [$t])->orWhereRaw('lower(coalesce(cliente, \'\')) LIKE ?', [$t]));
                })
                ->orderByRaw("CASE WHEN estado = 'APROBADA' THEN 1 ELSE 0 END")
                ->orderByDesc('actualizado_en')
                ->limit(100)
                ->get();
        }
        $drive = collect();
        if ($this->subir && $this->origen === 'drive' && mb_strlen(trim($this->buscarDrive)) >= 3) {
            $t = '%'.mb_strtolower(trim($this->buscarDrive)).'%';
            $drive = Plano::where('activo', true)->where(fn ($w) => $w->whereRaw('lower(nombre) LIKE ?', [$t])->orWhereRaw('lower(clave) LIKE ?', [$t]))
                ->orderBy('carpeta')->orderBy('clave')->limit(40)->get(['id', 'nombre', 'clave', 'carpeta', 'revision']);
        }

        return view('livewire.matrices.lista', ['matrices' => $matrices, 'hay' => $hay, 'drive' => $drive]);
    }
}
