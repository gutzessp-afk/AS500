<?php

namespace App\Livewire\MatrizCorte;

use App\Jobs\SincronizarPlanosJob;
use App\Matriz\ErrorMatriz;
use App\Matriz\FlujoMatriz;
use App\Models\MatrizCorte;
use App\Models\Plano;
use App\Support\Tablero;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Matriz corte · índice (diseño docs/diseno-as500/matriz-corte.png):
 * 4 tarjetas grandes, filtros, panel negro con la lista y el detalle rojo de la elegida, y "Nueva matriz".
 */
#[Title('Matriz corte')]
class Indice extends Component
{
    #[Url]
    public string $pestana = 'todas';

    #[Url]
    public ?int $elegida = null;

    #[Url]
    public string $cliente = '';

    #[Url]
    public string $estado = '';

    #[Url]
    public string $mes = '';

    #[Url(as: 'q')]
    public string $buscar = '';

    /** Ventana "Nueva matriz" (?nueva=1 la abre). */
    #[Url(as: 'nueva')]
    public bool $nueva = false;

    public string $nombre = '';

    public string $proyecto = '';

    public string $pedido = '';

    public string $entrega = '';

    /** Cómo se eligen los modelos: 'drive' (catálogo de carpetas y planos) o 'proyecto' (prefijo 2-1-0071). */
    public string $modo = 'drive';

    /** Catálogo de Drive: carpeta abierta, búsqueda, cuántos planos se pintan y los elegidos. */
    public ?int $carpetaDrive = null;

    public string $buscarDrive = '';

    public int $mostrarDrive = 50;

    /** @var array<int|string, string> plano_id => muebles */
    public array $elegidos = [];

    public ?string $error = null;

    public ?string $mensaje = null;

    public const PESTANAS = ['todas' => 'Activas', 'borrador' => 'Borradores', 'surtir' => 'Por surtir', 'produccion' => 'En producción', 'atrasadas' => 'Atrasadas', 'cerradas' => 'Cerradas'];

    public function mount(): void
    {
        // Desde la pantalla del plano: "Crear matriz de corte" trae el proyecto
        if ($p = request()->query('proyecto')) {
            $this->proyecto = (string) $p;
            $this->modo = 'proyecto';
            $this->nueva = true;
        }
    }

    public function elegir(int $id): void
    {
        $this->elegida = $id;
    }

    public function verPestana(string $pestana): void
    {
        $this->pestana = array_key_exists($pestana, self::PESTANAS) ? $pestana : 'todas';
        $this->elegida = null;
    }

    public function limpiarFiltros(): void
    {
        $this->reset('cliente', 'estado', 'mes', 'buscar');
    }

    public function abrirNueva(): void
    {
        $this->reset('nombre', 'proyecto', 'pedido', 'entrega', 'error', 'mensaje', 'modo', 'carpetaDrive', 'buscarDrive', 'mostrarDrive', 'elegidos');
        $this->nueva = true;
    }

    // ---------------- Catálogo de Drive ----------------

    public function abrirCarpeta(?int $id): void
    {
        $this->carpetaDrive = $id;
        $this->buscarDrive = '';
        $this->mostrarDrive = 50;
    }

    public function updatedBuscarDrive(): void
    {
        $this->mostrarDrive = 50;
    }

    public function masPlanos(): void
    {
        $this->mostrarDrive = min($this->mostrarDrive + 50, 1000);
    }

    /** Casilla del plano: lo agrega con 1 mueble o lo quita. */
    public function alternar(int $planoId): void
    {
        if (array_key_exists($planoId, $this->elegidos)) {
            unset($this->elegidos[$planoId]);
        } else {
            $this->elegidos[$planoId] = '1';
        }
    }

    /** "Seleccionar todos" de la carpeta abierta (o de la búsqueda); si ya están todos, los quita. */
    public function seleccionarTodos(): void
    {
        $ids = array_column(FlujoMatriz::catalogoDrive($this->carpetaDrive, $this->buscarDrive, $this->mostrarDrive)['planos'], 'id');
        $faltan = array_diff($ids, array_map('intval', array_keys($this->elegidos)));
        if ($faltan) {
            foreach ($faltan as $id) {
                $this->elegidos[$id] = '1';
            }
        } else {
            foreach ($ids as $id) {
                unset($this->elegidos[$id]);
            }
        }
    }

    /**
     * "Generar con IA": crea el borrador ya, y en el proceso de fondo lee los planos sin despiece
     * (sin IA primero, Groq solo si falta) y propone los procesos. La matriz se va completando sola.
     */
    public function generarConIa()
    {
        return $this->crear(true);
    }

    public function quitarTodos(): void
    {
        $this->elegidos = [];
    }

    /** "Actualizar desde Drive": corre sula:planos en el proceso de fondo. */
    public function actualizarDrive(): void
    {
        $this->error = null;
        $this->mensaje = SincronizarPlanosJob::pedir()
            ? 'Actualizando desde Drive en el proceso de fondo. El catálogo se pone al día solo.'
            : 'Ya se está actualizando desde Drive.';
    }

    public function cerrarNueva(): void
    {
        $this->nueva = false;
        $this->error = null;
    }

    public function elegirProyecto(string $proyecto): void
    {
        $this->proyecto = $proyecto;
    }

    public function crear(bool $conIa = false)
    {
        $this->error = null;
        try {
            $datos = ['nombre' => $this->nombre, 'pedido' => $this->pedido, 'entrega' => $this->entrega];
            $m = $this->modo === 'drive'
                ? FlujoMatriz::crearConPlanos($datos, $this->elegidos, $conIa)
                : FlujoMatriz::crear($this->proyecto, $datos);
        } catch (ErrorMatriz $e) {
            $this->error = $e->getMessage();

            return null;
        }

        return $this->redirectRoute('matriz.editor', $m, navigate: true);
    }

    public function render()
    {
        $matrices = Tablero::matrices($this->pestana, $this->cliente ?: null, $this->estado ?: null, $this->mes ?: null, $this->buscar ?: null);
        $lista = $matrices['lista'];
        $detalle = collect($lista)->firstWhere('id', $this->elegida) ?? ($lista[0] ?? null);
        $porProyecto = $this->nueva && $this->modo === 'proyecto';
        $porDrive = $this->nueva && $this->modo === 'drive';
        $infoProyecto = $porProyecto && preg_match('/^\d-\d-\d{4}$/', trim($this->proyecto)) ? FlujoMatriz::proyecto(trim($this->proyecto)) : null;

        return view('livewire.matriz-corte.indice', [
            'matrices' => $matrices,
            'detalle' => $detalle,
            'clientes' => Tablero::clientes(),
            'activos' => count(array_filter([$this->cliente, $this->estado, $this->mes, $this->buscar])),
            'estados' => MatrizCorte::ESTADOS,
            'proyectos' => $porProyecto ? FlujoMatriz::proyectos($this->proyecto) : [],
            'infoProyecto' => $infoProyecto,
            'catalogo' => $porDrive ? FlujoMatriz::catalogoDrive($this->carpetaDrive, $this->buscarDrive, $this->mostrarDrive) : null,
            // Los elegidos (de cualquier carpeta) con su clave, para la lista de abajo
            'elegidosInfo' => $porDrive && $this->elegidos
                ? Plano::whereIn('id', array_keys($this->elegidos))->orderBy('clave')->get(['id', 'clave', 'nombre', 'revision'])
                : collect(),
            'sync' => $porDrive ? SincronizarPlanosJob::estado() : [],
        ]);
    }
}
