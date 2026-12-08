<?php

namespace App\Livewire\Produccion;

use App\Jobs\SincronizarPlanosJob;
use App\Models\Carpeta;
use App\Models\ConexionGoogle;
use App\Models\Configuracion;
use App\Models\Plano;
use App\Planos\AlmacenPdf;
use App\Planos\DespieceAutomatico;
use App\Planos\Fuentes\Fuente;
use App\Planos\NombreArchivo;
use App\Planos\Sincronizador;
use App\Support\Tablero;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Módulo Producción: explorador de planos tipo Drive.
 *   - Navegar carpetas (con ruta de migas) y buscar en todas.
 *   - Crear carpetas y subir PDFs: se guardan en Drive DE VERDAD (con la cuenta de
 *     Google conectada) y además se guarda una copia del PDF dentro del AS500.
 *   - Ver el estado del despiece de cada plano.
 * A propósito no hay borrar, renombrar ni mover.
 */
#[Title('Planos')]
class Explorador extends Component
{
    use WithFileUploads; // permite <input type="file" wire:model="archivos">

    // Carpeta abierta (?carpeta=12). null = raíz
    #[Url]
    public ?int $carpeta = null;

    #[Url(as: 'q')]
    public string $buscar = '';

    #[Url]
    public string $filtro = '';   // '', SIN, BORRADOR, APROBADO

    #[Url]
    public string $vista = 'lista';   // lista o cuadricula

    // Crear carpeta
    public bool $creandoCarpeta = false;

    public string $nombreCarpeta = '';

    // Subir PDFs: Livewire los guarda temporalmente hasta que se da "Subir a Drive"
    public array $archivos = [];

    public array $resultados = [];   // [['nombre', 'ok' => bool, 'mensaje']]

    /** Cuántos planos se pintan: de 50 en 50 ("Mostrar 50 más"), nunca los 1,096 de golpe. */
    public int $mostrar = 50;

    public ?string $mensaje = null;

    public ?string $error = null;

    /** Mensajes que manda el "Conectar Google" al regresar a esta pantalla. */
    public function mount(): void
    {
        $this->mensaje = session('mensaje');
        $this->error = session('error');
    }

    // ---------------- Datos ----------------

    /** La cuenta de Google conectada (para escribir en Drive), o null. */
    #[Computed]
    public function conexion(): ?ConexionGoogle
    {
        // Se recuerda también cuando es null (si no, #[Computed] vuelve a consultar en cada uso)
        return ($this->conexionLeida ??= [ConexionGoogle::actual()])[0];
    }

    private ?array $conexionLeida = null;

    /** ¿Se puede crear carpetas y subir desde aquí? */
    #[Computed]
    public function puedeEscribir(): bool
    {
        return strtolower((string) config('sula.planos.fuente')) !== 'drive'
            || config('sula.planos.drive_escribir_con') === 'cuenta_servicio'
            || $this->conexion !== null;
    }

    #[Computed]
    public function actual(): ?Carpeta
    {
        return $this->carpeta ? Carpeta::where('activo', true)->find($this->carpeta) : null;
    }

    #[Computed]
    public function subcarpetas()
    {
        if ($this->buscando()) {
            // Al buscar también se muestran las carpetas que coinciden
            return Carpeta::where('activo', true)->where('ruta', 'ilike', '%'.trim($this->buscar).'%')
                ->withCount('planos')->orderBy('ruta')->limit(30)->get();
        }

        return Carpeta::where('activo', true)
            ->where('padre_id', $this->actual?->id)
            ->withCount(['planos', 'hijas'])
            ->orderBy('nombre')
            ->get();
    }

    #[Computed]
    public function planos()
    {
        return Plano::query()
            ->where('activo', true)
            ->with(['aprobado', 'ultimo'])
            // v0.7: la carpeta es un filtro (sin carpeta = todas); el buscador busca dentro de ella
            ->when($this->actual, fn ($q) => $q->where('carpeta_id', $this->actual->id))
            ->when($this->buscando(), function ($q) {
                // Cada palabra por separado: "vitrina 0072" encuentra "2-1-0072-0003 VITRINA…"
                foreach (preg_split('/\s+/', trim($this->buscar)) as $palabra) {
                    $t = '%'.$palabra.'%';
                    $q->where(fn ($w) => $w->where('clave', 'ilike', $t)->orWhere('nombre', 'ilike', $t)->orWhere('carpeta', 'ilike', $t));
                }
            })
            ->when($this->filtro === 'SIN', fn ($q) => $q->whereDoesntHave('despieces'))
            ->when($this->filtro === 'APROBADO', fn ($q) => $q->whereHas('aprobado'))
            ->when($this->filtro === 'BORRADOR', fn ($q) => $q->whereDoesntHave('aprobado')->whereHas('despieces'))
            ->orderBy('clave')
            ->orderByDesc('revision')
            ->limit($this->mostrar + 1)   // uno de más para saber si hay más
            ->get();
    }

    /** Carpetas para el filtro "Carpeta ▾" (con su ruta completa). */
    #[Computed]
    public function carpetas()
    {
        return Tablero::recordar('explorador:carpetas', fn () => Carpeta::where('activo', true)->orderBy('ruta')->get(['id', 'ruta'])
            ->map(fn ($c) => ['id' => $c->id, 'ruta' => $c->ruta])->all(), 600);
    }

    /** Estado del despiece de un plano en palabras de v0.7 (para <x-estado>). */
    public static function estadoDespiece(Plano $p): string
    {
        if ($p->aprobado) {
            return 'APROBADO';
        }

        return match ($p->ultimo?->estado) {
            null, 'REEMPLAZADO' => 'SIN_DESPIECE',
            'LEYENDO' => 'LEYENDO',
            'ERROR' => 'ERROR',
            default => 'SIN_APROBAR',
        };
    }

    /** ¿Hay más planos de los que se están pintando? */
    public function hayMas(): bool
    {
        return $this->planos->count() > $this->mostrar;
    }

    public function mostrarMas(): void
    {
        $this->mostrar = min($this->mostrar + 50, 1000);
        unset($this->planos);
    }

    /** Al buscar, filtrar o cambiar de carpeta se vuelve a empezar con 50. */
    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'filtro', 'carpeta'], true)) {
            $this->mostrar = 50;
        }
    }

    /** Contadores de arriba: una sola consulta, guardada 60 s (Tablero::olvidar() la borra al cambiar algo). */
    #[Computed]
    public function resumen(): array
    {
        $r = Tablero::recordar('explorador:resumen', fn () => (array) DB::selectOne(<<<'SQL'
            SELECT count(*) AS planos,
                   coalesce(sum(CASE WHEN EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado = 'APROBADO') THEN 1 ELSE 0 END), 0) AS aprobados,
                   coalesce(sum(CASE WHEN EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id) THEN 1 ELSE 0 END), 0) AS con_despiece,
                   (SELECT count(*) FROM carpetas c WHERE c.activo) AS carpetas
            FROM planos p
            WHERE p.activo
            SQL));
        [$total, $aprobados, $con] = [(int) $r['planos'], (int) $r['aprobados'], (int) $r['con_despiece']];

        return [
            'planos' => $total,
            'aprobados' => $aprobados,
            'revision' => $con - $aprobados,
            'sin' => $total - $con,
            'carpetas' => (int) $r['carpetas'],
            'tokens_mes' => Tablero::barra()['lector']['tokens'],
            'ultima_sync' => Configuracion::valor('planos_ultima_sync'),
        ];
    }

    /** Despiece automático: prendido, pendientes, plano en curso y último aviso. */
    #[Computed]
    public function auto(): array
    {
        return DespieceAutomatico::estado($this->resumen['sin']);
    }

    /** Estado de "Actualizar desde Drive" (en la fila, corriendo, listo o error). */
    #[Computed]
    public function sync(): array
    {
        return SincronizarPlanosJob::estado();
    }

    public function prenderAuto(): void
    {
        $this->limpiarAvisos();
        DespieceAutomatico::activar();
        $this->mensaje = 'Despiece automático prendido: el proceso de fondo va a leer los planos uno por uno, sin IA.';
        unset($this->auto);
    }

    /** Permitir (o no) que la IA lea los planos que no traen tablas legibles. */
    public function cambiarIaAuto(bool $si): void
    {
        $this->limpiarAvisos();
        if ($si && ! config('sula.groq.api_key')) {
            $this->error = 'Falta GROQ_API_KEY en el .env para poder usar la IA.';

            return;
        }
        DespieceAutomatico::permitirIa($si);
        unset($this->auto);
    }

    public function pausarAuto(): void
    {
        $this->limpiarAvisos();
        DespieceAutomatico::pausar();
        $this->mensaje = 'Despiece automático en pausa. El plano que se está leyendo termina normalmente.';
        unset($this->auto);
    }

    private function buscando(): bool
    {
        return trim($this->buscar) !== '';
    }

    // ---------------- Navegar ----------------

    public function abrir(?int $id): void
    {
        $this->carpeta = $id;
        $this->buscar = '';
        $this->mostrar = 50;
        $this->limpiarAvisos();
        unset($this->actual, $this->subcarpetas, $this->planos);
    }

    // ---------------- Sincronizar con Drive ----------------

    /** Lo manda al proceso de fondo (como sula:planos): la pantalla no se traba esperando a Drive. */
    public function sincronizar(): void
    {
        $this->limpiarAvisos();
        $this->mensaje = SincronizarPlanosJob::pedir()
            ? 'Actualizando desde Drive en el proceso de fondo. Esta pantalla se pone al día sola.'
            : 'Ya se está actualizando desde Drive.';
        unset($this->sync);
    }

    // ---------------- Crear carpeta ----------------

    public function crearCarpeta(): void
    {
        $this->limpiarAvisos();
        $nombre = NombreArchivo::limpiarCarpeta($this->nombreCarpeta);
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $this->addError('nombreCarpeta', 'Escribe un nombre de 1 a 100 caracteres.');

            return;
        }

        try {
            $fuente = $this->fuenteParaEscribir();
            $padre = $this->actual;
            $nueva = $fuente->crearCarpeta($nombre, $padre?->archivo_id, $padre?->ruta ?? '');
            Sincronizador::registrarCarpeta($fuente->origen(), $nueva, $padre);
            $this->mensaje = "Carpeta «{$nombre}» creada en ".($fuente->origen() === 'DRIVE' ? 'Drive' : 'la carpeta local').'.';
            $this->creandoCarpeta = false;
            $this->nombreCarpeta = '';
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
        unset($this->subcarpetas);
    }

    // ---------------- Subir PDFs ----------------

    /** Se ejecuta solo cuando terminan de cargarse los archivos elegidos: valida que sean PDF. */
    public function updatedArchivos(): void
    {
        $this->limpiarAvisos();
        $this->validate(
            ['archivos' => ['array', 'max:20'], 'archivos.*' => ['file', 'mimes:pdf', 'max:61440']],
            ['archivos.max' => 'Máximo 20 PDFs a la vez.', 'archivos.*.mimes' => 'Solo se aceptan PDFs.', 'archivos.*.max' => 'Cada PDF puede pesar hasta 60 MB.'],
        );
    }

    public function quitarArchivo(int $i): void
    {
        unset($this->archivos[$i]);
        $this->archivos = array_values($this->archivos);
    }

    public function subir(): void
    {
        ini_set('memory_limit', '512M');   // un PDF de 60 MB se copia varias veces en memoria
        $this->updatedArchivos();
        $this->resultados = [];

        try {
            $fuente = $this->fuenteParaEscribir();
        } catch (Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }

        $carpeta = $this->actual;
        foreach ($this->archivos as $archivo) {
            $nombre = NombreArchivo::limpiarPdf($archivo->getClientOriginalName());
            try {
                $bytes = $archivo->get();
                if (! str_starts_with($bytes, '%PDF')) {
                    throw new \RuntimeException('El archivo no es un PDF válido.');
                }
                $subido = $fuente->subir($nombre, $bytes, $carpeta?->archivo_id, $carpeta?->ruta ?? '');
                $plano = Sincronizador::registrarPlano($fuente->origen(), $subido, $carpeta);
                AlmacenPdf::guardarCopia($plano, $bytes);   // copia también dentro del AS500
                $this->resultados[] = ['nombre' => $nombre, 'ok' => true, 'mensaje' => "Subido · clave {$plano->clave}"];
            } catch (Throwable $e) {
                $this->resultados[] = ['nombre' => $nombre, 'ok' => false, 'mensaje' => $e->getMessage()];
            }
            $archivo->delete(); // borra la copia temporal de Livewire
        }

        $this->archivos = [];
        unset($this->planos, $this->resumen);
    }

    /** Solo se escribe en la fuente configurada, y la carpeta abierta debe ser de esa fuente. */
    private function fuenteParaEscribir()
    {
        if (! $this->puedeEscribir) {
            throw new \RuntimeException('Para crear carpetas y subir PDFs primero dale "Conectar Google" con una cuenta que sea Editor de PLANOS.');
        }
        $fuente = Fuente::actual();
        if ($this->actual && $this->actual->origen !== $fuente->origen()) {
            throw new \RuntimeException('Esta carpeta es de otra fuente ('.$this->actual->origen.'). Cambia PLANOS_FUENTE o sincroniza.');
        }

        return $fuente;
    }

    private function limpiarAvisos(): void
    {
        $this->mensaje = $this->error = null;
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.produccion.explorador', [
            'camino' => $this->actual?->camino() ?? [],
            'fuente' => strtoupper((string) config('sula.planos.fuente')),
        ]);
    }
}
