<?php

namespace App\Livewire;

use App\Models\Proceso;
use App\Support\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Catálogo de procesos (áreas) con su tiempo estándar. v0.7: en pantalla siempre MINUTOS por pieza (en la base se guardan segundos). */
#[Title('Procesos y tiempos')]
class Procesos extends Component
{
    /** id → [nombre, segundos, color, orden, activo] */
    public array $filas = [];

    public string $nuevaClave = '';

    public string $nuevoNombre = '';

    public ?string $mensaje = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->cargar();
    }

    private function cargar(): void
    {
        $this->filas = Proceso::orderBy('orden')->orderBy('id')->get()->mapWithKeys(fn ($p) => [$p->id => [
            'clave' => $p->clave, 'nombre' => $p->nombre,
            'minutos' => $p->segundos_por_pieza !== null ? rtrim(rtrim(number_format((float) $p->segundos_por_pieza / 60, 4, '.', ''), '0'), '.') : '',
            'color' => $p->color, 'orden' => (string) $p->orden, 'activo' => (bool) $p->activo,
        ]])->all();
    }

    public function guardar(): void
    {
        $this->mensaje = $this->error = null;
        foreach ($this->filas as $f) {
            $s = trim((string) $f['minutos']);
            if ($s !== '' && (! is_numeric($s) || (float) $s <= 0)) {
                $this->error = "El tiempo de {$f['nombre']} debe ser un número mayor que 0 (o vacío si aún no se mide).";

                return;
            }
            if (! preg_match('/^#[0-9a-fA-F]{6}$/', $f['color'])) {
                $this->error = "El color de {$f['nombre']} no es válido.";

                return;
            }
            if (trim($f['nombre']) === '') {
                $this->error = 'Ningún proceso puede quedar sin nombre.';

                return;
            }
        }
        DB::transaction(function () {
            Journal::firmar(config('sula.usuario'));
            foreach ($this->filas as $id => $f) {
                $p = Proceso::find($id);
                $p?->fill([
                    'nombre' => trim($f['nombre']),
                    'segundos_por_pieza' => trim((string) $f['minutos']) === '' ? null : round((float) $f['minutos'] * 60, 2),
                    'color' => strtolower($f['color']),
                    'orden' => (int) $f['orden'],
                    'activo' => (bool) $f['activo'],
                ]);
                if ($p?->isDirty()) {
                    $p->actualizado_en = now();
                    $p->save();
                }
            }
        });
        $this->mensaje = 'Procesos guardados. Las matrices por revisar ya usan los tiempos nuevos; las órdenes ya liberadas no cambian.';
        $this->cargar();
    }

    public function agregar(): void
    {
        $this->mensaje = $this->error = null;
        $clave = mb_strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', Str::ascii($this->nuevaClave)));
        if ($clave === '' || trim($this->nuevoNombre) === '') {
            $this->error = 'Escribe la clave (ej. PINTURA) y el nombre del proceso.';

            return;
        }
        if (Proceso::where('clave', $clave)->exists()) {
            $this->error = "Ya existe el proceso {$clave}.";

            return;
        }
        DB::transaction(function () use ($clave) {
            Journal::firmar(config('sula.usuario'));
            Proceso::create(['clave' => $clave, 'nombre' => trim($this->nuevoNombre), 'orden' => (int) Proceso::max('orden') + 1]);
        });
        $this->reset('nuevaClave', 'nuevoNombre');
        $this->mensaje = "Proceso {$clave} agregado.";
        $this->cargar();
    }

    public function render()
    {
        return view('livewire.procesos');
    }
}
