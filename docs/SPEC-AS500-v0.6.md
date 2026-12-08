# SPEC AS500 · v0.6 — Dashboard nuevo + Matriz corte por proyecto (procesos y tiempos, Excel como el de Chedraui) + Inventarios (lámina y tubo)

> Para Claude Code. Guárdalo en `~/dev/sula-core-laravel/docs/` y léelo **completo** antes de tocar nada.
> Revisión 3 · 04-dic-2026 (diseño nuevo) · Revisión 2 · 03-dic-2026 · Autor: Gutz (gutzessp-afk) · Versión anterior: v0.5.1 (cola de despiece + `iniciar.sh`).
> Cambios de la revisión 2: la base pasa a **Neon** (§4); diseño nuevo del sistema con el logo de SULA (Parte 0), la matriz lleva el **árbol de cantidades** y los **tiempos de proceso** (Corte lámina, Troquel, Doblez) del pizarrón, Inventarios queda **solo para lámina y tubo**, y la matriz es **por proyecto con varios modelos** y sale también en **Excel** con el formato de Chedraui (§A.0, §A.8b).

---

## 0. Cómo trabajar este spec (obligatorio)

1. **Lee primero tu copia local** (tiene `iniciar.sh` y cambios que GitHub no tiene). La referencia visual son las fotos de `docs/diseno-as500/`: **`matriz-corte.png`** y **`matriz-detalle.png`** (estilo nuevo de la revisión 3; `dashboard.png` queda obsoleta). **Ábrelas antes de empezar.** Son HTML de referencia: el código final va en Blade + Tailwind con los tokens de `resources/css/app.css`.
2. **Tres partes, en orden**: Parte 0 (diseño base y dashboard), Parte A (Matriz corte) y Parte B (Inventarios). Cada una se aprueba funcionando antes de seguir. No mezcles.
3. **Antes de escribir código** de cada parte: enseña la lista de archivos que vas a crear o modificar y qué hace cada uno. Espera el "va".
4. Entrega el código **completo, archivo por archivo**, con una explicación corta de qué hace cada parte (Gutz está aprendiendo).
5. Reglas del proyecto (no negociables):
   - No corres `sudo` ni `git push`. El push lo hace Gutz.
   - `.env` y `datos-privados/` nunca van a git.
   - No tocas `~/dev/sula-core` (el de Go) ni el contenedor `sula-core-db`.
   - Nunca escribas en un archivo, test, log o comentario la `GROQ_API_KEY`, el secreto OAuth ni el JSON de la cuenta de servicio.
   - **Los planos son confidenciales**: ningún PDF real ni texto copiado de un plano real entra al repo. Los tests usan textos inventados (ver §A.9).
   - En Drive solo se sube y se crean carpetas. Nunca borrar, renombrar ni mover.
6. Mismo estilo del código actual: migraciones con `DB::unprepared(<<<'SQL' … SQL)`, tablas en español, `SELECT auditar('tabla')` en todo lo que se edite, `BigDecimal` para cantidades y dinero, componentes Livewire de página completa con `Route::livewire`, PDF con **dompdf** (solo tablas, sin flex ni grid).

---

## 1. Qué se construye y por qué

| Parte | Nombre en el menú | Para qué sirve |
|---|---|---|
| 0 | **Inicio** (dashboard) | Diseño nuevo de todo el sistema con el logo de SULA (estilo claro, tarjetas con indicadores, gráficas, programa de producción). El Inicio resume planos, matrices, horas de proceso e inventario. |
| A | **Matriz corte** | De los despieces aprobados de **todos los modelos de un proyecto** + cuántos muebles de cada modelo sale el documento del piso: **Código, Descripción, Material, Dimensiones y Cantidades** en árbol (modelo → subensamble → pieza), los **procesos** de cada pieza (Tubo, Láser, Lámina, Troquel, Doblez, Alambrón) con su cantidad, el **tiempo de proceso** en segundos y horas, el plan de corte de tubo y el resumen de materiales hasta abajo. |
| B | **Inventarios** | Existencias de **lámina y tubo**, entradas y salidas, retazos reusables y kardex. Le dice a la matriz si el material alcanza y recibe los retazos que salen del corte. |

**El pizarrón (03-dic) que define la Matriz corte**

```
2-1-0090-0058     1  (10)        ← mueble: 1 por unidad, pedido de 10
  └ subensamble   2  (20)        ← 2 por mueble × 10 = 20
      └ pieza     2  (40)        ← 2 por subensamble × 20 = 40
      └ pieza     2  (40)
  └ subensamble   2  (20) → piezas 2 (40), 2 (40)
  └ subensamble   4  (40) → piezas 2 (80), 2 (80)
  └ subensamble   6  (60) → piezas 2 (120), 2 (120)

Tiempos estándar por pieza:  Corte lámina 40.2 s · Troquel 15.7 s · Doblez 68.2 s
T.P. (tiempo de proceso) = total de piezas × tiempo estándar
Totales: Corte lámina 22,512 s = 6.25 h · Troquel 6,908 s = 1.92 h · Doblez 24,552 s = 6.82 h · TOTAL 53,972 s = 14.99 h
```

(En el pizarrón el troquel dice 6,408 / 1.91 h; sumando las piezas da 6,908 s = 1.92 h, y así sí cuadra el total de 14.99 h.)

**Cambio grande de esta versión: el despiece se lee primero SIN IA.**
Probado con el plano real 2-1-0072-0007 (SolidWorks 2022, 15 hojas): `pdftotext -layout` saca todas las tablas de piezas con largo, ancho, espesor y cantidad. Groq queda solo para lo que no viene en tablas (por ejemplo, medidas del PVC de publicidad). Resultado: segundos en lugar de minutos y casi cero errores 429.

---

## 2. Decisiones y supuestos

1. **Inventarios controla solo lámina y tubo** (decisión de Gutz en el pizarrón), más sus **retazos**. En el catálogo eso es: `categoria = 'METAL'` con `tipo_calculo = 'LINEAL'` (tubo, perfil, redondo, solera, ángulo → se cuenta en barras) o `tipo_calculo IN ('AREA', 'AREA_KG')` (lámina → se cuenta en hojas). Herrajes, PVC, madera y producto terminado quedan fuera por ahora.
2. **Entradas**: captura manual en el sistema (compra, devolución) y ajuste por conteo físico. Importar de ClickBalance u órdenes de compra queda para después.
3. **Relación matriz ↔ inventario**: al **emitir** la matriz solo **avisa** si alcanza o qué falta comprar (no descuenta). Se descuenta cuando Almacén pulsa **Surtir**. Los retazos útiles entran al inventario cuando se **cierra** la matriz.
4. **Tiempos estándar**: son **segundos por pieza por proceso**, sin importar el tamaño de la pieza (así lo midieron en el pizarrón). Se guardan en un catálogo editable y se congelan en cada matriz al emitirla. Son las 6 áreas del Excel: Tubo, Láser, Lámina, Troquel, Doblez y Alambrón. Con tiempo medido arrancan Lámina 40.2 s (el "Corte lámina" del pizarrón), Troquel 15.7 s y Doblez 68.2 s; Tubo, Láser y Alambrón quedan sin tiempo hasta que los midan (cuentan piezas, no horas). Se pueden agregar más (Soldadura, Pintura) sin cambiar código.
5. **Gráficas sin librerías**: todas las del dashboard se dibujan con `div`s y CSS (barras con `height` en %, dona con `conic-gradient`). Nada de Chart.js: funciona sin internet y sin `npm install` extra.

---

## 3. Archivos que se tocan (resumen)

**Parte 0 · Diseño base y dashboard**

| Archivo | Nuevo / Cambia | Qué hace |
|---|---|---|
| `docs/diseno-as500/*` | Nuevo | Maquetas de referencia (HTML, CSS, logo y fotos). No las usa el sistema; son la guía visual. |
| `public/img/logo-sula.png` | Nuevo | Logo SULA (símbolo rojo + "SULA" negro) para fondo claro. |
| `resources/css/app.css` | Cambia | Tokens nuevos (§0.2) y piezas reutilizables nuevas (`.tarjeta`, `.kpi`, `.chip-*`, `.boton-negro`). Las clases actuales se conservan para no romper pantallas. |
| `resources/views/layouts/app.blade.php` | Cambia | Sin menú lateral: barra superior con logo, píldora negra de módulos, botones redondos, campana, ajustes (menú con Procesos, Precios, Historial, Lectura sin IA) y avatar; todo dentro de una "hoja" con esquinas de 30 px (§0.3). |
| `resources/views/components/{titulo,kpi-grande,barras-mes,linea-avance,ilus-gondola,filtros,panel-lista,detalle-rojo}.blade.php` | Nuevos | Piezas del estilo nuevo (§0.3). |
| `resources/views/components/icono.blade.php` | Cambia | Íconos nuevos: `corte`, `inventario`, `reloj`, `calendario`, `campana`, `alerta`, `mas`, `caja`. |
| `resources/views/components/kpi.blade.php` | Nuevo | Tarjeta de indicador: título, ícono, número grande, unidad, mini barras y línea de apoyo. |
| `resources/views/components/mini-barras.blade.php` | Nuevo | Las rayitas de los indicadores (últimos 16 días). |
| `resources/views/components/barras-apiladas.blade.php` | Nuevo | Gráfica de barras apiladas por día (carga de trabajo por proceso) con tooltip. |
| `resources/views/components/dona.blade.php` | Nuevo | Dona con `conic-gradient` + leyenda con cantidades y %. |
| `resources/views/components/programa.blade.php` | Nuevo | Programa de producción tipo Gantt (filas = matrices, columnas = semanas, línea "Hoy"). |
| `app/Support/Tablero.php` | Nuevo | Todas las consultas del dashboard en un solo lugar (devuelve arreglos listos para las vistas). |
| `app/Livewire/Inicio.php` + `resources/views/livewire/inicio.blade.php` | Cambia | El Inicio nuevo (§0.3). |
| `config/sula.php` | Cambia | `version` → `0.6.0`. |
| `config/database.php`, `config/queue.php`, `.env.example`, `.gitignore` | Cambia | Base en Neon con SSL y cola local en SQLite (§4). |

**Parte A · Matriz corte**

| Archivo | Nuevo / Cambia | Qué hace |
|---|---|---|
| `database/migrations/2026_12_02_100007_crear_matriz_corte.php` | Nuevo | Tablas `procesos`, `despiece_pieza_procesos`, `matrices_corte` y `matriz_avance`; agrega el origen `TABLAS` a `despieces`. |
| `app/Matriz/TiemposProceso.php` | Nuevo | Calcula T.P. por pieza y por proceso (segundos y horas) y propone qué procesos lleva cada pieza. |
| `app/Models/Proceso.php`, `app/Models/DespiecePiezaProceso.php` | Nuevos | Modelos del catálogo de procesos y de los procesos de cada pieza. |
| `app/Livewire/Procesos.php` + `resources/views/livewire/procesos.blade.php` | Nuevos | Catálogo → **Procesos**: nombre, segundos por pieza, color, orden, activo. |
| `app/Planos/LectorTablasSolidworks.php` | Nuevo | Lee las tablas del PDF de SolidWorks sin IA y regresa subensambles y piezas. |
| `app/Planos/LectorPlano.php` | Cambia | Primero intenta `LectorTablasSolidworks`; solo si no hay tablas usa Groq como hoy. |
| `app/Matriz/Optimizador.php` | Nuevo | Acomoda las piezas de tubo en barras (y en retazos del inventario, Parte B). |
| `app/Matriz/ArmadorMatriz.php` | Nuevo | Junta despiece aprobado + pedido → filas por material, plan de corte y resumen. |
| `app/Matriz/FlujoMatriz.php` | Nuevo | Crear, guardar, emitir, registrar avance, cancelar y cerrar (con transacciones). |
| `app/Models/MatrizCorte.php`, `app/Models/MatrizAvance.php` | Nuevos | Modelos Eloquent de las tablas nuevas. |
| `app/Livewire/MatrizCorte/Indice.php` + `resources/views/livewire/matriz-corte/indice.blade.php` | Nuevos | Lista de matrices con filtros y estados. |
| `app/Livewire/MatrizCorte/Editor.php` + `resources/views/livewire/matriz-corte/editor.blade.php` | Nuevos | Pantalla para armar, revisar, emitir y dar avance a una matriz. |
| `app/Http/Controllers/MatrizPdfController.php` | Nuevo | Entrega el PDF (ver o descargar). |
| `resources/views/pdf/matriz-corte.blade.php` | Nuevo | El PDF con logo y colores SULA (aprobado en la muestra). |
| `public/img/logo-sula.png` | Nuevo | Logo SULA (símbolo rojo + "SULA" negro) para fondo blanco. Viene junto con este spec. |
| `app/Livewire/Produccion/Plano.php` + su vista | Cambia | Botón **Crear matriz de corte** cuando el despiece está aprobado. |
| `config/sula.php` | Cambia | Bloque `matriz` (barra, disco, despunte, retazo mínimo) y versión `0.6.0`. |
| `routes/web.php` | Cambia | Rutas de Matriz corte. |
| Layout (barra lateral) + `resources/views/components/icono.blade.php` | Cambia | Ícono y entrada **Matriz corte** en el menú. |
| `app/Livewire/Inicio.php` + su vista | Cambia | Tarjeta **Matrices de corte** en el inicio. |
| `tests/Unit/LectorTablasSolidworksTest.php`, `tests/Unit/OptimizadorTest.php` | Nuevos | Pruebas con textos inventados. |

**Parte B · Inventarios**

| Archivo | Nuevo / Cambia | Qué hace |
|---|---|---|
| `database/migrations/2026_12_02_100008_crear_inventarios.php` | Nuevo | Movimientos (inmutables), mínimos y ubicación, retazos y la vista de existencias. |
| `app/Inventario/FlujoInventario.php` | Nuevo | Entradas, salidas, ajustes, retazos y existencias, sin dejar quedar en negativo. |
| `app/Models/InventarioMovimiento.php`, `InventarioMaterial.php`, `InventarioRetazo.php`, `InventarioExistencia.php` | Nuevos | Modelos (el último lee la vista). |
| `app/Livewire/Inventarios/Indice.php` + vista | Nuevos | Existencias, retazos y botones de entrada, salida y ajuste. |
| `app/Livewire/Inventarios/Kardex.php` + vista | Nuevos | Historial de movimientos de un material. |
| `app/Matriz/FlujoMatriz.php`, `app/Matriz/Optimizador.php`, `app/Matriz/ArmadorMatriz.php` | Cambian | Surtir y cerrar contra inventario; usar retazos primero; columna "En almacén / Falta". |
| `routes/web.php`, layout, `icono.blade.php`, `Inicio` | Cambian | Ruta, menú, ícono y tarjeta **Inventario**. |
| `tests/Feature/InventarioTest.php` | Nuevo | Entradas, salidas, no-negativos y surtido de una matriz. |

---

## 4. Base de datos: dónde vive

**Decisión (03-dic): la base pasa a Neon (neon.tech), sin Docker.** Así todo el equipo trabaja sobre la misma base (inventario, matrices y despieces compartidos).

**Ya creado en Neon (03-dic-2026)**
- Proyecto **as500** (id `rapid-cloud-71504704`), región AWS us-east-1, PostgreSQL 18. El código actual es compatible: `DB::unprepared`, triggers y `auditar()` funcionan igual.
- Rama principal **`production`** = datos reales que usa todo el equipo.
- Base **`sula_core`** en `production`, dueño `neondb_owner`. La base `neondb` que trae Neon por defecto no se usa.
- **Tablas creadas y verificadas** con el SQL de las 6 migraciones del commit `fca5c0b` (journal, catálogo, cotizaciones, planos, carpetas, conexión Google): 19 tablas + 2 vistas + tabla `migrations`, con esas 6 marcadas como corridas (batch 1). Datos de arranque cargados (10 calibres, configuración, parámetros de costeo). 16 tablas con auditoría; el journal (`eventos`) rechaza UPDATE/DELETE.
- **Pendientes en `php artisan migrate`**: las 3 de Laravel (`users`, `cache`, `jobs`) y cualquier migración local que no esté en ese commit (ej. `2026_11_10_100007_despiece_origen_lector`). Antes de correr `migrate`, esas migraciones locales deben estar en su versión **PostgreSQL** (no la de SQLite).
- Permisos: todo lo que cree `neondb_owner` queda disponible para los roles del equipo (miembros de `neon_superuser`) por `ALTER DEFAULT PRIVILEGES`. Por eso **las migraciones se corren conectado como `neondb_owner`** (Gutz); los compañeros usan su propio rol para trabajar.

**Falta (lo hace Gutz en la consola de Neon, para que ninguna contraseña pase por chats ni archivos)**
- Gutz usa el rol **`neondb_owner`** (ya existe; su contraseña está en *Connect*). Un rol por compañero en `production` (Roles → New role); Neon los crea como miembros de `neon_superuser`, que ya tiene acceso a las tablas.
- La rama de pruebas **`dev-gutz`** se crea **después** de cargar los datos (si se crea antes, sale vacía).

**Reglas para Claude Code**
- No uses ni propongas comandos `docker`. Si sigue el `docker-compose.yml` viejo en el repo, no lo uses; solo avísale a Gutz por si lo quiere borrar.
- **No** se toca el contenedor `sula-core-db` ni `~/dev/sula-core` (proyecto viejo en Go).
- Las tablas nuevas se crean **solo con migraciones de Laravel** y `php artisan migrate`. Nada de SQL a mano.
- **Nunca** corras `migrate` contra `production` sin que Gutz lo pida en ese momento. Primero en su rama `dev-gutz`.
- Nunca escribas el host, usuario o contraseña reales de Neon en archivos del repo, tests o mensajes. Solo nombres de variables.

**Cambios de configuración (Parte 0, primer paso)**
- `config/database.php`, conexión `pgsql`: `'sslmode' => env('DB_SSLMODE', 'prefer')` (Neon exige `require`).
- `.env.example` (sin valores reales):
  ```dotenv
  DB_CONNECTION=pgsql
  DB_HOST=            # host "directo" de Neon de tu rama (Connect → desactiva "Connection pooling") (ep-….neon.tech), sin -pooler
  DB_PORT=5432
  DB_DATABASE=sula_core
  DB_USERNAME=        # tu propio rol de Neon
  DB_PASSWORD=
  DB_SSLMODE=require

  # Lo que NO va a Neon (se queda en cada máquina, para que Neon pueda "dormirse" y no gaste horas):
  DB_QUEUE_CONNECTION=cola      # conexión SQLite local solo para la cola
  SESSION_DRIVER=file
  CACHE_STORE=file
  ```
- `config/database.php`: nueva conexión `cola` (driver `sqlite`, archivo `database/cola.sqlite`, que va en `.gitignore`), y en `config/queue.php` la cola `database` usa `env('DB_QUEUE_CONNECTION')`. Migraciones de `jobs`, `job_batches` y `failed_jobs` para esa conexión: `php artisan migrate --database=cola --path=database/migrations/0001_01_01_000002_create_jobs_table.php`. `iniciar.sh` sigue igual.
- Se usa el host **directo** (no el "pooled") porque las migraciones y `SET LOCAL app.usuario` dentro de transacciones lo necesitan.

**Pasar los datos actuales a Neon (lo hace Gutz, una vez)**
1. Respaldo local: `pg_dump -h 127.0.0.1 -p <puerto actual> -U sula --no-owner --no-privileges sula_core > datos-privados/sula_core-antes-de-neon.sql`
2. La base y las tablas ya existen en Neon (ver arriba). Solo hay que pasar los datos.
3. Cargar: `psql "<cadena de conexión directa de production, base sula_core>" -f datos-privados/sula_core-antes-de-neon.sql`
4. Cambiar el `.env` a Neon, `php artisan db:show` y `php artisan migrate:status` (todas las migraciones deben salir "Ran").
5. Abrir el sistema y revisar planos, despieces y cotizaciones. El respaldo local se guarda unas semanas en `datos-privados/`.
6. Crear la rama `dev-gutz` desde `production`.

**Antes de cada migración nueva**: probar en `dev-gutz` (`migrate` y `migrate:rollback`), y solo después correr en `production`. Neon guarda historial de 6 horas para regresar la base a un momento anterior si algo sale mal.
- Todas las tablas nuevas que se editan llevan `SELECT auditar('tabla')`, así cada cambio queda en el Historial de cambios con quién lo hizo (`SULA_USUARIO`).

---

# PARTE 0 · DISEÑO BASE Y DASHBOARD

> **Revisión 3 (04-dic):** Gutz eligió un estilo nuevo, tipo "panel financiero" (referencia: Finnova): **menú arriba en una píldora negra**, título grande, tarjetas grandes con gráficas y un **panel negro con lista + detalle en degradado rojo**. Reemplaza al menú lateral de la revisión anterior. Fotos de referencia: `docs/diseno-as500/matriz-corte.png` (pantalla principal) y `docs/diseno-as500/matriz-detalle.png` (la matriz tipo Excel). El Inicio usa las mismas piezas (§0.4).

## 0.1 Idea

- Fondo gris cálido; todo el sistema vive en una **"hoja" clara** con esquinas de 30 px.
- Arriba: logo SULA + "AS500 · Producción", un cuadrito con un número (matrices activas), la **píldora negra con los módulos** (el activo en rojo SULA con brillo), botones redondos blancos (buscar, calendario, Excel, historial), campana con punto rojo, ajustes y avatar.
- Debajo: botón redondo "atrás", **título grande** (40 px) con una línea de explicación, y a la derecha un botón redondo de filtros y el **botón principal rojo en píldora** ("Nueva matriz").
- **4 tarjetas grandes** (24 px de radio, 236 px de alto) cada una con su número y un dibujo abajo: ilustración SVG, barras con degradado rojo, línea con puntos rojos, o mini tarjetas de material.
- **Barra de filtros** en píldoras (filtros activos, cliente, estado, fechas, buscador).
- **Panel negro** (30 px de radio): pestañas flotando arriba al centro (Todas · Borrador · Por surtir), lista a la izquierda (el elegido en degradado rojo) y **detalle a la derecha en degradado rojo** con tarjetas de vidrio, totales y botón blanco "Descargar Excel".
- Rojo `#d7141a` = acción principal, lo elegido y alertas. Negro `#17171a` = navegación y paneles. Nada de turquesa.

## 0.2 Tokens (`resources/css/app.css`, dentro de `@theme`)

```css
--color-sula: #d7141a;   --color-sula-2: #ef3b41;   --color-sula-oscuro: #9f0f14;
--color-sula-suave: #fdecec;   --color-sula-borde: #f8c9cb;
--color-tinta: #17171a;  --color-tinta-2: #232327;  --color-tinta-3: #2e2e33;   /* píldora, panel negro, renglones */
--color-texto: #27272a;  --color-tenue: #71717a;    --color-tenue-2: #a1a1aa;
--color-fondo: #ecebe8;  /* detrás de la hoja */
--color-hoja: #f6f5f3;   --color-panel: #ffffff;
--color-borde: #e7e6e2;  --color-borde-2: #efeeeb;
--color-ok: #15803d;     --color-alerta: #b45309;
```

- Degradado rojo del detalle: `linear-gradient(140deg, #ef3b41 0%, #d7141a 45%, #8e0c11 100%)` + un brillo circular blanco al 18 % arriba a la derecha.
- Tarjetas de vidrio sobre rojo: fondo blanco al 13 %, borde blanco al 20 %, `backdrop-blur`.
- Sombra de tarjetas: `0 1px 2px rgb(23 23 26 / .05), 0 8px 24px -12px rgb(23 23 26 / .10)`. Botón rojo: `0 10px 24px -10px rgb(215 20 26 / .8)`.
- Radios: hoja 30 · panel negro 30 · tarjetas 24 · detalle 24 · renglones de lista 18 · píldoras y botones `full`.
- Colores por proceso (`procesos.color`): Tubo `#52525b`, Láser `#f97316`, Lámina `#17171a`, Troquel `#d7141a`, Doblez `#a1a1aa`, Alambrón `#0e7490`.
- Letra: IBM Plex Sans (400/500/600/700) e IBM Plex Mono para folios y claves (ya instaladas por npm).
- Las clases actuales (`.boton`, `.campo`, `.tarjeta`…) se conservan para no romper pantallas; se agregan las nuevas.

## 0.3 Layout (`layouts/app.blade.php`)

- **Sin menú lateral.** Barra superior como en §0.1. Módulos en la píldora: Inicio · Planos · Matriz corte · Inventarios · Cotizaciones · Materiales. Lo demás (Procesos, Precios y márgenes, Historial de cambios, Lectura sin IA y tokens del mes) va en el botón de **ajustes** como menú desplegable (Alpine).
- El cuadrito junto al logo muestra las matrices activas (EMITIDA + SURTIDA). La campana lleva punto rojo si hay matrices atrasadas.
- Buscador: el botón redondo de la lupa abre el buscador de planos que ya existe (atajo ⌘K / Ctrl+K).
- Cada página pone su **título grande**, su línea de explicación y sus botones con un componente `x-titulo` (props: `titulo`, `texto`, `atras`) y un slot para los botones.
- Menos de 1100 px: la píldora se vuelve un botón "Menú" que abre la lista; las rejillas pasan a 2 columnas y en celular a 1.

**Componentes nuevos** (en `resources/views/components/`):

| Componente | Qué es |
|---|---|
| `titulo` | Botón atrás + título grande + texto + slot de botones |
| `kpi-grande` | Tarjeta de 236 px: título, ícono en cuadrito, número + unidad, línea de cambio (↑ rojo / ↑ verde) y un slot abajo para el dibujo |
| `barras-mes` | Barras verticales con degradado rojo (la última fuerte) y la etiqueta del mes |
| `linea-avance` | Línea SVG con área rojiza y puntos blancos con borde rojo |
| `ilus-gondola` | Ilustración SVG de una góndola con cajas (sin fotos) |
| `filtros` | Fila de filtros en píldoras |
| `panel-lista` | Panel negro con pestañas flotantes, lista a la izquierda y slot de detalle a la derecha |
| `detalle-rojo` | Tarjeta en degradado rojo con slots: encabezado (3 columnas), tarjetas de vidrio, pie con totales y botones |

## 0.4 Inicio (`livewire/inicio.blade.php` + `app/Support/Tablero.php`)

Mismas piezas que la pantalla de Matriz corte (todo con datos reales; si un módulo aún no existe, estado vacío amable, nunca error):

1. `x-titulo`: "Buenos días/tardes, {usuario}" · "Así va producción hoy" · botones: filtro y **Nueva matriz** (rojo).
2. **4 `kpi-grande`**:
   - **Planos con despiece**: aprobados / activos (19 / 1,096) · "↑ N esta semana" · dibujo: `ilus-gondola`.
   - **Horas de proceso este mes**: suma del T.P. de matrices emitidas/surtidas por mes · `barras-mes` de los últimos 6 meses.
   - **Avance de piezas**: hechas / a producir del mes (%) · `linea-avance` por día.
   - **Lámina y tubo en almacén**: hojas totales + chip "N bajo mínimo" · tres mini tarjetas de material (la que está bajo mínimo en rojo) · botón negro "Pedir material" (lleva a Inventarios filtrado en bajo mínimo).
3. `filtros` (cliente, estado, mes).
4. `panel-lista` **"Producción en curso"**: pestañas Todas · Por surtir · En producción; lista de matrices (iniciales del cliente, folio, cliente · "entrega en N días", chip de estado, horas) y a la derecha `detalle-rojo` de la elegida: folio + estado, proyecto, responsable; tarjetas de vidrio con las 3 áreas de más horas y "Ver las 6 áreas"; pie con muebles, piezas, horas y botones PDF, programar y **Descargar Excel**.
5. Debajo, una fila con **Carga de trabajo por proceso** (barras apiladas por día, como estaba) y **Actividad reciente** (últimos 5 eventos del journal en texto entendible).

Se refresca solo cada 60 s (`wire:poll.60s`).

## 0.5 Listo cuando…

- [ ] Todas las pantallas actuales siguen funcionando con el layout nuevo (Planos, Cotizaciones, Materiales, Parámetros, Historial).
- [ ] La barra superior, el título, las tarjetas y el panel negro se ven como `matriz-corte.png`.
- [ ] El Inicio usa esas mismas piezas con datos reales o estados vacíos.
- [ ] Se ve bien en 1440 px, 1024 px y celular.

---

# PARTE A · MATRIZ CORTE

## A.0 Lo que el sistema tiene que arrojar (el Excel de Chedraui)

El entregable que manda es el Excel que hoy se hace a mano: **"MATRIZ DE CORTE - PROCESOS CHEDRAUI GLOBAL.xlsx"** (no está en el repo: es confidencial; Gutz lo tiene). Una sola hoja con **todos los modelos de un proyecto** y, por cada pieza, en qué procesos pasa y cuántas piezas lleva cada proceso. El sistema debe sacar lo mismo, pero calculado solo y sin los errores del Excel.

**Cómo está hecho el Excel (lo que hay que copiar)**

| Columna | Qué trae |
|---|---|
| CLAVE | Clave del modelo (plano), ej. `2-1-0071-0001` |
| DESCRIPCIÓN | Nombre del modelo, y debajo sus **subensambles** con su cantidad por mueble (ej. Poste central 75" ×2, Top cap 48" ×1, Piso 48"×16" ×2) |
| (cantidad del modelo) | **Cuántos muebles de ese modelo se van a producir** en este pedido (ej. 20; los que van en 0 no se fabrican) |
| DESCRIPCIÓN (pieza) · MATERIAL · CANT. · LARGO mm · ANCHO mm · NOTAS DE CORTE / BARRENOS · PÁG. | La pieza como viene en el plano; CANT. = por subensamble |
| CANT. TOTAL | CANT. × cantidad del subensamble × cantidad del modelo |
| TUBO · LÁSER · LÁMINA · TROQUEL · DOBLEZ · ALAMBRÓN | Por cada proceso: una casilla **X** si la pieza pasa por ahí, y al lado la **CANT. TOTAL** (si no lleva X, 0) |
| Al final: TIEMPO DE FABRICACIÓN | Por área: total de piezas (en el pedido de prueba: Tubo 75 · Láser 692 · Lámina 569 · Troquel 280 · Doblez 691) |

**Lo que el sistema hace mejor que el Excel** (y que debe cuidar):
1. **Pieza ↔ subensamble sin fórmulas a mano.** En el Excel cada pieza apunta a la celda del subensamble con `$D$4`, `$D$5`…; si alguien inserta un renglón, se rompe. Aquí sale del árbol del despiece.
2. **Materiales con nombres limpios.** El Excel trae el mismo material escrito de varias formas (`LAMINA CRS C.22`, `LAM CR C-22`, `LAMINA CRS C. 22`, `LAMINNA CRS C.11`). Aquí se resuelven con `material_alias` al catálogo.
3. **Alambrón también suma.** El Excel tiene la columna ALAMBRÓN pero no la suma en el resumen.
4. **Tiempos, no solo piezas.** El resumen agrega segundos y horas por área con los tiempos estándar (§A.4b).
5. **Avisos.** Pieza sin ningún proceso marcado, o modelo sin cantidad: se marca en ámbar ("sin procesos") en lugar de quedar en blanco sin que nadie se dé cuenta (en el Excel hay ~200 piezas sin ninguna X).
6. **Clave doble** como `2-1-0071-0007/08`: se trata como dos planos (0007 y 0008) que se muestran juntos con la misma cantidad.

**Por eso la matriz es por PROYECTO / PEDIDO, no por plano:** una matriz junta varios modelos (planos), cada uno con su cantidad. Ej.: *Chedraui Global* = 31 modelos del proyecto `2-1-0071`, de los cuales este pedido produce 0001 ×20, 0005 ×1, 0007/08 ×2, 0009 ×6, 0012 ×3, 0014 ×3, 0015 ×15, 0022 ×1, 0023 ×10, 0026 ×12, 0032 ×3; los demás en 0.

## A.1 Flujo completo

```
Planos del proyecto (Drive) → Despiece de cada uno (LECTOR sin IA; Groq solo si falta) → se revisa → APROBADO
      → "Nueva matriz" → se escribe el proyecto (2-1-0071) → salen todos sus planos con despiece aprobado
      → se captura la cantidad de cada modelo (0 = no va) → BORRADOR (nombre, pedido, cliente, entrega, parámetros)
      → se revisan/marcan los procesos de cada pieza (X)
      → Emitir → EMITIDA (folio MC-…, foto congelada, PDF)
      → [Parte B] Surtir → SURTIDA (salidas de almacén)
      → avance de piezas hechas → Cerrar → CERRADA (retazos al inventario)
  Cancelar: desde BORRADOR o EMITIDA (nunca desde SURTIDA ni CERRADA)
```

- Cada modelo de la matriz **siempre** sale de un despiece **APROBADO**. Un plano sin despiece aprobado aparece en gris con el aviso "Falta aprobar el despiece" y no se le puede poner cantidad. Si después se aprueba otra versión del despiece, las matrices emitidas no cambian (para eso es la foto congelada).
- Puede haber varias matrices del mismo proyecto (un pedido distinto cada una).

## A.2 Base de datos — `2026_12_02_100007_crear_matriz_corte.php`

```sql
-- 1) El despiece ahora también puede venir de las tablas del PDF (sin IA)
ALTER TABLE despieces DROP CONSTRAINT IF EXISTS despieces_origen_check;
ALTER TABLE despieces ADD CONSTRAINT despieces_origen_check
    CHECK (origen IN ('IA', 'MANUAL', 'COPIA', 'TABLAS'));

-- 2) PROCESOS: tiempo estándar en segundos por pieza (lo midió el piso con cronómetro)
CREATE TABLE procesos (
    id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    clave               TEXT NOT NULL UNIQUE CHECK (clave = upper(clave)),
    nombre              TEXT NOT NULL,
    segundos_por_pieza  NUMERIC(10,2) CHECK (segundos_por_pieza > 0),   -- NULL = aún sin medir: cuenta piezas, no horas
    color               TEXT NOT NULL DEFAULT '#a1a1aa',
    orden               INT  NOT NULL DEFAULT 0,
    activo              BOOLEAN NOT NULL DEFAULT true,
    actualizado_en      TIMESTAMPTZ NOT NULL DEFAULT now()
);
SELECT auditar('procesos');
-- Las 6 áreas del Excel, en su orden. Tiempos medidos en el pizarrón: Lámina, Troquel, Doblez.
INSERT INTO procesos (clave, nombre, segundos_por_pieza, color, orden) VALUES
    ('TUBO',      'Tubo',      NULL, '#52525b', 1),
    ('LASER',     'Láser',     NULL, '#f97316', 2),
    ('LAMINA',    'Lámina',    40.2, '#18181b', 3),
    ('TROQUEL',   'Troquel',   15.7, '#d7141a', 4),
    ('DOBLEZ',    'Doblez',    68.2, '#a1a1aa', 5),
    ('ALAMBRON',  'Alambrón',  NULL, '#0e7490', 6);

-- Qué procesos lleva cada pieza del despiece (con tiempo propio opcional)
CREATE TABLE despiece_pieza_procesos (
    pieza_id            BIGINT NOT NULL REFERENCES despiece_piezas (id) ON DELETE CASCADE,
    proceso_id          BIGINT NOT NULL REFERENCES procesos (id),
    segundos_por_pieza  NUMERIC(10,2) CHECK (segundos_por_pieza > 0),  -- NULL = usa el del catálogo
    PRIMARY KEY (pieza_id, proceso_id)
);
SELECT auditar('despiece_pieza_procesos', 'pieza_id');

-- 3) MATRICES DE CORTE: una por pedido de un plano
-- Estados: BORRADOR → EMITIDA → SURTIDA → CERRADA   ·   CANCELADA
CREATE TABLE matrices_corte (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    folio            TEXT UNIQUE,                      -- se asigna al emitir: MC-0072-0007-01
    nombre           TEXT   NOT NULL,                  -- "CHEDRAUI GLOBAL"
    proyecto         TEXT   NOT NULL,                  -- prefijo de las claves: 2-1-0071
    pedido           TEXT,                             -- PED-3492, OT…
    cliente          TEXT,
    entrega          DATE,
    programada_para  DATE,                             -- día en que el piso la trabaja (para la carga de trabajo del Inicio)
    parametros       JSONB  NOT NULL DEFAULT '{}',     -- barra_mm, disco_mm, despunte_mm, retazo_minimo_mm, merma
    estado           TEXT   NOT NULL DEFAULT 'BORRADOR'
                       CHECK (estado IN ('BORRADOR', 'EMITIDA', 'SURTIDA', 'CERRADA', 'CANCELADA')),
    contenido        JSONB,                            -- foto congelada al emitir: ficha, filas, plan, resumen
    notas            TEXT,
    emitida_en       TIMESTAMPTZ,
    emitida_por      TEXT,
    surtida_en       TIMESTAMPTZ,
    surtida_por      TEXT,
    cerrada_en       TIMESTAMPTZ,
    cerrada_por      TEXT,
    cancelada_motivo TEXT,
    creado_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
    actualizado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),

    -- Una matriz emitida (o más adelante) siempre tiene folio y foto
    CONSTRAINT emitida_con_foto CHECK (
        estado IN ('BORRADOR', 'CANCELADA') OR (folio IS NOT NULL AND contenido IS NOT NULL)
    )
);
CREATE INDEX idx_matrices_estado ON matrices_corte (estado);
CREATE INDEX idx_matrices_proyecto ON matrices_corte (proyecto);
SELECT auditar('matrices_corte');

-- MODELOS de la matriz: cada plano con su despiece aprobado y cuántos muebles se producen
CREATE TABLE matriz_modelos (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    matriz_id    BIGINT NOT NULL REFERENCES matrices_corte (id) ON DELETE CASCADE,
    plano_id     BIGINT NOT NULL REFERENCES planos (id),
    despiece_id  BIGINT NOT NULL REFERENCES despieces (id),
    cantidad     INT    NOT NULL DEFAULT 0 CHECK (cantidad >= 0),   -- 0 = este pedido no lo lleva
    grupo        TEXT,                                            -- para claves dobles: "0007/08"
    orden        INT    NOT NULL DEFAULT 0,
    UNIQUE (matriz_id, plano_id)
);
SELECT auditar('matriz_modelos');

CREATE INDEX idx_matrices_programa ON matrices_corte (programada_para) WHERE estado IN ('EMITIDA', 'SURTIDA');

-- 4) AVANCE: cuántas piezas lleva hechas el piso, por código de pieza
CREATE TABLE matriz_avance (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    matriz_id        BIGINT NOT NULL REFERENCES matrices_corte (id) ON DELETE CASCADE,
    codigo           TEXT   NOT NULL,                  -- 0007-02-01 (sale de la foto)
    hechas           NUMERIC(12,4) NOT NULL DEFAULT 0 CHECK (hechas >= 0),
    actualizado_por  TEXT,
    actualizado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (matriz_id, codigo)
);
SELECT auditar('matriz_avance');
```

`down()`: `DROP TABLE matriz_avance; DROP TABLE matriz_modelos; DROP TABLE matrices_corte; DROP TABLE despiece_pieza_procesos; DROP TABLE procesos;` y regresar el CHECK de `despieces` a `('IA','MANUAL','COPIA')` **solo si** no hay filas con `origen = 'TABLAS'` (si las hay, lanzar excepción con mensaje claro).

## A.3 Leer el plano sin IA — `app/Planos/LectorTablasSolidworks.php`

Usa el `ExtractorPdf` que ya existe (`paginas()` y `texto($pagina)`, que corre `pdftotext -layout`).

**Firma**

```php
final class LectorTablasSolidworks
{
    /** @return array{subensambles: array, avisos: array, paginas_leidas: int[], paginas_sin_tabla: int[]}|null
     *  null = el PDF no trae tablas de SolidWorks (entonces se usa Groq como hoy). */
    public static function leer(ExtractorPdf $pdf): ?array;
}
```

Regresa la **misma estructura** que hoy guarda `LectorPlano::guardarEstructura()` (subensambles → piezas con `descripcion`, `material_texto`, `cantidad`, `largo_mm`, `ancho_mm`, `pagina`, `notas`, `avisos`), para que `Normalizador::resolver()` y el resto sigan igual.

**Reglas (salen de la prueba con el plano real; están ordenadas)**

1. **Tres tipos de hoja**, por su contenido:
   - **Tabla de piezas**: encabezado con `ITEM`, `DESCRIPCION`, `MATERIAL`, `LARGO`, `ANCHO`, `ESP.`, `CANT.` (y `NOTAS`). Es la que manda en las cantidades.
   - **Tabla de ensamble**: `ITEM`, `DESCRIPCION`, `CANTIDAD`, `MATERIAL`, **sin** `LARGO`. Da los subensambles (renglones con material `VARIOS`) y las piezas compradas (herrajes, PVC, rodajas).
   - **Hoja de detalle**: en el bloque de título, `PIEZAS POR MODELO:` trae `V.T.` (ver tabla). Repite piezas de una sola pieza. **No suma cantidades**: solo aporta notas, barrenos y medidas que falten.
2. **Columnas por posición**: toma la posición de cada palabra del encabezado en la línea de `-layout` y corta cada renglón por esas posiciones (no por espacios). Como respaldo usa esta expresión, que leyó bien todas las tablas del plano de prueba:
   `^\s*(\d{1,3})\s{2,}(.+?)\s{2,}(.+?)\s{2,}(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+(\d+)\s*(.*)$`
3. **Dos tablas en el mismo renglón** (pasa en hojas de detalle): si el encabezado tiene dos veces `ITEM`, se parte la línea en la posición del segundo `ITEM`.
4. **Descripción partida en dos renglones** (ej. `TORNILLO CAB. BOTON ALLEN` / `CDAØ1/4"X3/4" PAV.`): un renglón sin número de ITEM se une al renglón con número más cercano de la misma columna.
5. **Nombre del subensamble**: el texto después del último `_` en el título de la hoja (`EXHIBIDOR PROMOCIONALES CHICO_ESTRUCTURA VERTICAL` → `Estructura vertical`). Si una hoja de tabla de piezas no tiene título, hereda el de la hoja anterior. Las piezas que solo aparecen en la tabla de ensamble general van al subensamble **Ensamble general**.
6. **Pieza en ensamble y en detalle** (ej. Bagueta D: cantidad 2 en el ensamble, medidas en su hoja de detalle): cantidad del ensamble, medidas del detalle.
7. **Pieza repetida en dos subensambles** (ej. Bagueta B: 2 en Estructura vertical y 2 en Estructura superior): se queda en **los dos**, cada una con su cantidad. Validación: la hoja de detalle dice 4 → suma de subensambles = 4. Si no cuadra, aviso `nivel: error` "Cantidad no cuadra con la hoja de detalle".
8. **Leyenda de materiales** (hoja 1: `PER1 = PERFIL CUADRADO CRS. DE 1" CAL. 18`, `HER1 = …`, `MT1 = …`): se guarda en `despieces.datos.leyenda` como ya se hace; el material de cada pieza se resuelve con `material_alias` igual que hoy.
9. **Datos del plano** desde el bloque de título: cliente, descripción, modelo (clave), revisión, dibujó, fecha, acabado → `despieces.datos`.
10. **Notas de proceso** (texto suelto cerca de la pieza en la hoja): `UNION A 45°`, `SOLDAR CON TIG Y PULIR`, `PUNTEAR … A CARA DE`, `nX Ø… THRU ALL` (barrenos pasados), `DOBLEZ`/`90°`, `DESAGUE`. Se guardan en `notas` de la pieza de esa hoja, sin duplicar.
11. **Qué cuenta como faltante** (aviso `error`, va a "Por confirmar"): pieza sin largo o sin ancho cuando su material es lámina, tubo o tablero; pieza sin material reconocido; cantidad que no cuadra (regla 7).
12. Si **ninguna** hoja trae tabla de piezas → `null`.

**Cambio en `app/Planos/LectorPlano.php::leer()`**

```
1. $tablas = LectorTablasSolidworks::leer($extractor)
2. Si $tablas !== null:
     guardar con origen 'TABLAS', progreso "Leído de las tablas del plano (sin IA)"
     estado BORRADOR; registrar en ia_llamadas NADA (no hubo IA)
     Si hay piezas con faltantes de medida: botón "Completar con IA" en la pantalla del plano,
     que manda a Groq SOLO las hojas de esas piezas (no todo el PDF).
3. Si $tablas === null: flujo actual con Groq, sin cambios.
```

El job `LeerPlano` y `iniciar.sh` se quedan igual. Con tablas, el job termina en segundos.

## A.4 Plan de corte — `app/Matriz/Optimizador.php`

Problema de corte en una dimensión. Primer ajuste decreciente (de mayor a menor), que es lo que hace el taller a mano y da buen resultado.

```php
final class Optimizador
{
    /**
     * @param array<array{codigo:string, largo_mm:string}> $piezas   una entrada por pieza física (5 muebles × 2 = 10 entradas)
     * @param array{barra_mm:int, disco_mm:int, despunte_mm:int, retazo_minimo_mm:int} $p
     * @param array<array{id:int, codigo:string, largo_mm:string}> $retazos   (Parte B; en la Parte A va vacío)
     * @return array{barras: array<array{origen:'BARRA'|'RETAZO', retazo_id:?int, largo_mm:string,
     *               cortes: array<array{codigo:string, largo_mm:string}>, sobrante_mm:string,
     *               sobrante_tipo:'RETAZO'|'DESPERDICIO'|'NADA'}>,
     *               barras_nuevas:int, sobrante_util_mm:string, desperdicio_mm:string}
     */
    public static function acomodar(array $piezas, array $p, array $retazos = []): array;
}
```

Reglas:
- Ordena piezas de mayor a menor. Cada pieza ocupa `largo + disco`.
- Cada barra nueva pierde `despunte_mm` al inicio (escuadrar la punta).
- Coloca cada pieza en la **primera** barra (o retazo) donde quepa; si no cabe, abre barra nueva.
- Con retazos (Parte B): se prueban **antes** que las barras nuevas, del más corto al más largo (mejor ajuste), y no llevan despunte.
- Sobrante ≥ `retazo_minimo_mm` → `RETAZO` (va a inventario al cerrar). Menor → `DESPERDICIO`. Cero → `NADA`.
- Pieza más larga que la barra → excepción clara: "La pieza X mide N mm y la barra solo M mm".
- Todo con `BigDecimal` (escala 2). Nada de `float`.

**Prueba de aceptación con el plano real (correr local, no se sube):** perfil cuadrado 1" cal. 18, 5 muebles, barra 6,100, disco 3, despunte 10 → **60 cortes en 6 barras**: dos barras con 4×1,283 + 500 + 403 (sobra 37), una con 9 cortes (sobra 94), una con 14 (sobra 212), una con 15 (sobra 0) y la última con 10 cortes y **retazo útil de 3,530 mm**. Neto 32.45 m.

Lámina: no se acomoda pieza por pieza (eso lo hace el software del láser). Se calcula por área: `m² netos × (1 + merma)`, kg con el peso por m² de la tabla `calibres`, y hojas de 4×8 (2.972 m²) redondeadas hacia arriba. En el PDF dice "estimado por área".

## A.4b Tiempos de proceso — `app/Matriz/TiemposProceso.php`

```php
final class TiemposProceso
{
    /** Procesos que se le proponen a una pieza nueva (la persona los puede cambiar con casillas). */
    public static function proponer(array $pieza, ?array $material): array;   // ['LAMINA', 'TROQUEL', …]

    /** T.P. de una fila: total de piezas × segundos de cada proceso. Todo BigDecimal, escala 2.
     *  @return array{por_proceso: array<string,string>, total_segundos: string} */
    public static function fila(string $totalPiezas, array $procesosDeLaPieza, array $catalogo): array;

    /** Suma de todas las filas → segundos y horas por proceso y total. horas = segundos / 3600, redondeo HALF_UP a 2 decimales. */
    public static function totales(array $filas): array;
}
```

Reglas para **proponer** procesos (solo se proponen; luego manda lo que la persona marque, y se guarda por pieza del despiece para que el siguiente pedido del mismo plano ya salga marcado):
- **Tubo / perfil** (material que empieza con `T-` o dice TUBO/PERFIL/PTR) → `TUBO`. Excepción que se ve en el Excel: tubo rectangular grande (ej. 2 3/4" × 1") va por `LASER`; por eso la persona lo puede cambiar.
- **Alambrón** → `ALAMBRON` (+ `DOBLEZ` si las notas lo dicen).
- **Lámina** calibre grueso (11 a 16) o pieza chica (menos de 150 × 150 mm) → `LASER`.
- **Lámina** calibre delgado (18 a 24) → `LAMINA`; + `TROQUEL` si tiene barrenos (`THRU`, `BARRENO`, `Ø… pasado`, `TROQUEL`, `RANURA`, `MUESCA`).
- `DOBLEZ` si las notas o el nombre dicen `DOBLEZ`, `90°`, `PESTAÑA`, `CEJA`, `BAGUETA`, `CENEFA`, `MÉNSULA`, `REFUERZO`, `CUERPO`, `TAPA LAT`.
- Si una pieza queda sin ningún proceso → aviso ámbar "Sin procesos".
- Si el tiempo de un proceso está vacío en el catálogo, ese proceso cuenta piezas pero no horas, y el resumen dice "sin tiempo medido".
- Si el proceso tiene `segundos_por_pieza` propio en `despiece_pieza_procesos`, ese manda sobre el del catálogo.

Dónde se marcan: en la pantalla del plano (editor del despiece) y en la matriz BORRADOR, cada pieza lleva una casilla por proceso activo (Tubo · Láser · Lámina · Troquel · Doblez · Alambrón), igual que las X del Excel. En una matriz BORRADOR también se pueden marcar; al emitir, los procesos y sus segundos se copian a la foto (`contenido`) y ya no cambian aunque cambie el catálogo.

**Prueba de aceptación (el pizarrón, sin datos confidenciales; procesos C = Lámina, T = Troquel, D = Doblez):** 10 muebles; subensambles ×2, ×2, ×4, ×6; cada uno con 2 piezas ×2; procesos por pieza C+T, C+T+D, C+D, C+T, C+D, C+T+D, C+T, C+T+D → Corte lámina **22,512 s / 6.25 h**, Troquel **6,908 s / 1.92 h**, Doblez **24,552 s / 6.82 h**, total **53,972 s / 14.99 h**; totales por pieza 2,236 · 4,964 · 4,336 · 2,236 · 8,672 · 9,928 · 6,708 · 14,892; 560 piezas.

## A.5 Armar la matriz — `app/Matriz/ArmadorMatriz.php`

```php
/** @return array{ficha:array, grupos:array, plan:array, resumen:array, indicadores:array, por_confirmar:array} */
public static function armar(MatrizCorte $m): array;
```

1. **Árbol de cantidades** (como el pizarrón), con dos números en cada nivel: **Cant. por unidad** y **Total**.
   - Modelo (plano): total = `matriz_modelos.cantidad`. Los modelos en 0 se muestran plegados y en gris (opción "Ocultar modelos en 0", activa por defecto) y no suman.
   - Subensamble: por unidad = cantidad en el despiece · total = por unidad × total del modelo.
   - Pieza: por unidad = cantidad por subensamble · total = por unidad × total de su subensamble.
   - Una pieza que está en dos subensambles aparece en los dos, cada una con su total.
   - Columnas de cada fila, **en el orden del Excel**: **Clave/Código, Descripción, Material, Cant. (por unidad), Largo mm, Ancho mm, Notas de corte / barrenos, Pág., Cant. total**, y por cada proceso (Tubo, Láser, Lámina, Troquel, Doblez, Alambrón) **casilla X + cantidad**; además **T.P. en segundos** por proceso y **Total segundos** (se pueden ocultar con un botón "Ver tiempos"). Subensambles y mueble no llevan tiempo (muestran "—"). Pie **TIEMPO DE FABRICACIÓN** (como el Excel, completo): una fila por área con **piezas**, **segundos** y **horas**, y el total general.
2. **Código de pieza**: `{últimos 4 de la clave}-{subensamble 2 dígitos}-{pieza 2 dígitos}` → `0007-02-01`. Subensamble `00` = Ensamble general. Es estable: sale del orden del despiece aprobado.
3. Además del árbol, arma la vista **agrupada por material** (para el área de corte), en este orden: Tubo y perfil → Lámina (por calibre, de delgado a grueso no; en el orden de la leyenda) → Tableros/madera → Plásticos e impresión → (los herrajes no van en la tabla de corte, solo en el resumen). Cada grupo lleva su código de leyenda (`PER1`, `LM1`…), nombre, área de corte y total de piezas.
4. **Ruta** de cada pieza con `RutaProduccion::ruta()` (ya existe). Ej.: tubo → `Corte tubo → Soldadura → Pintura`; lámina con doblez → `Láser → Doblez → Soldadura → Pintura`.
5. **Especificaciones de corte**: notas de la pieza en una línea corta (unión a 45°, barrenos, doblez, TIG…).
6. **Plan**: llama al Optimizador por cada material lineal (tubo, perfil, ángulo, solera).
7. **Resumen de materiales** clasificado y **hasta abajo** (en el PDF va en la última hoja): 1 Tubo y perfil (neto m, barras a pedir, sobrante) · 2 Lámina (m² neto, m² con merma, kg, hojas) · 3 Tableros · 4 Plásticos e impresión · 5 Herrajes y tornillería (por mueble y total) · 6 Acabado (dice "se calcula en Costos").
8. **Por confirmar**: lista de piezas con avisos `error` (ej. "Publicidad A: falta medida"). **No se puede emitir** mientras haya piezas por confirmar sin medida en materiales que se cortan (sí se puede con herrajes).
9. Indicadores: piezas a producir, horas por proceso (con su tiempo estándar y % del total), **tiempo total de proceso** en horas y turnos de 8 h, barras de tubo, m² y kg de lámina con merma, número de "por confirmar".
10. Regresa `arbol`, `grupos` (por material), `tiempos` (por proceso y total, en s y h) junto con lo demás; todo eso se guarda en `contenido` al emitir.

## A.6 Flujo — `app/Matriz/FlujoMatriz.php`

Todos en `DB::transaction` y con `SET LOCAL app.usuario = ?` (para el journal), igual que `FlujoDespiece`.

| Método | Qué hace | Se puede desde |
|---|---|---|
| `crear(string $proyecto, array $datos): MatrizCorte` | Busca todos los planos activos cuya clave empieza con el proyecto (`2-1-0071-%`), crea un `matriz_modelos` por cada uno con despiece APROBADO (cantidad 0) y lista aparte los que no tienen despiece aprobado. Cliente por defecto: el más común en `despieces.datos`. Parámetros: `config('sula.matriz')`. | Proyecto con al menos un despiece aprobado |
| `cantidades(MatrizCorte $m, array $porPlano)` | Guarda la cantidad de cada modelo (entero ≥ 0). | BORRADOR |
| `guardar(MatrizCorte $m, array $datos)` | Cambia pedido, cliente, cantidad, entrega, parámetros, notas. | BORRADOR |
| `emitir(MatrizCorte $m)` | Revisa "por confirmar"; exige al menos un modelo con cantidad > 0; bloquea con `pg_advisory_xact_lock(hashtext(proyecto))` y asigna folio `MC-{proyecto}-{consecutivo 2 dígitos}` (ej. `MC-2-1-0071-01`, consecutivo por proyecto); guarda `contenido = ArmadorMatriz::armar()`; crea las filas de `matriz_avance` en 0. | BORRADOR |
| `avance(MatrizCorte $m, string $codigo, string $hechas)` | Guarda piezas hechas. No puede pasar de "a producir" ni bajar de 0. | EMITIDA, SURTIDA |
| `cancelar(MatrizCorte $m, string $motivo)` | Motivo obligatorio. (Parte B: libera retazos apartados). | BORRADOR, EMITIDA |
| `cerrar(MatrizCorte $m, array $retazosConfirmados)` | (Parte B: crea los retazos confirmados en inventario). | SURTIDA (en la Parte A: EMITIDA) |

Errores con mensajes en español para la pantalla (clase `ErrorMatriz extends RuntimeException`).

## A.7 Pantallas (Livewire) — diseño de la Parte 0 (ver `docs/diseno-as500/matriz-corte.png` y `matriz-detalle.png`)

**Las dos fotos mandan sobre lo que diga abajo si algo no coincide:**
- `/matriz-corte` = `matriz-corte.png`: título, 4 `kpi-grande` (Atrasadas · Horas de proceso este mes · Avance de piezas · Lámina y tubo en almacén), `filtros` y `panel-lista` con las matrices y el `detalle-rojo` de la elegida.
- `/matriz-corte/{matriz}` = `matriz-detalle.png`: título con el nombre del proyecto, folio, modelos, muebles, entrega y estado; botones PDF, Contra inventario y **Descargar Excel**; fila de **6 tarjetas de área** (piezas, horas o "sin tiempo medido", barrita) + tarjeta negra **Tiempo de fabricación**; la tabla por modelo (clave en chip rojo, nombre, chip negro con muebles, chips de subensambles ×N, renglón gris por subensamble con "×N por mueble · N en el pedido", piezas con una celda por área: cantidad en una pastilla del color del área si lleva X, guion gris si no); modelos ya revisados plegados con ▸; modelos en 0 ocultos con botón "Mostrar modelos en 0"; pie negro **TIEMPO DE FABRICACIÓN** con piezas y horas por área y el total en una pastilla roja.

**Menú lateral**: **Matriz corte** (ícono `corte`, tijeras) en Producción, con globito rojo de "por surtir". En Catálogo: **Procesos**.

**`/procesos` · Catálogo de procesos**: tabla editable (nombre, segundos por pieza, color, orden, activo). Aviso: "Cambiar un tiempo no cambia las matrices ya emitidas".

**`/matriz-corte` · Indice**
- Arriba, 4 indicadores (`x-kpi`): **Borradores**, **Por surtir**, **En producción**, **Horas programadas esta semana**.
- Buscador por folio, clave o pedido + filtro por estado (chips).
- Tabla: Folio · Plano (clave + descripción) · Pedido · Cliente · Muebles · **Horas de proceso** · Programada · Entrega (rojo si ya pasó y no está cerrada) · Avance (barra con % de piezas hechas) · Estado (chip).
- Botón **Nueva matriz** → pide **nombre** (ej. CHEDRAUI GLOBAL) y **proyecto** (ej. 2-1-0071, con buscador que muestra cuántos planos y cuántos con despiece aprobado tiene) → crea el borrador con todos sus modelos.

**`/matriz-corte/{matriz}` · Editor**
- Encabezado: folio (o "Borrador"), clave, descripción, chip de estado y botones según estado: **Guardar**, **Emitir**, **Ver PDF**, **Descargar PDF**, **Cancelar**; (Parte B) **Surtir**, **Cerrar**.
- **Ficha** en una tarjeta partida: cliente, pedido/OT, entrega, acabado, bloque negro "A producir N muebles", avance de piezas con barra roja. En BORRADOR los campos son editables (más "Programada para").
- **Indicadores**: Muebles y piezas a producir · una tarjeta por área con piezas y horas (Tubo, Láser, Lámina, Troquel, Doblez, Alambrón; las que no tienen tiempo dicen "sin tiempo medido") · **Tiempo total de proceso** (tarjeta negra: horas, segundos y turnos de 8 h).
- Tarjeta **Parámetros** (plegada por defecto): barra, disco, despunte, retazo mínimo, merma.
- Aviso **Por confirmar** (si hay): lista con enlace a "Corregir piezas" del plano.
- **Tabla de la matriz** con selector "Agrupar: por subensamble (árbol) / por material". Por subensamble es la vista por defecto: filas de mueble y subensamble en negritas con botón para plegar, piezas con una "rama" de sangría, chip gris con la cantidad por unidad, total en negritas, columnas T.P. por proceso (encabezado con su s/pza en rojo) y total en segundos; pie gris con totales en segundos y pie negro con totales en horas. En EMITIDA/SURTIDA aparece la columna **Hechas** (número editable, guarda al salir del campo).
- Abajo, tres tarjetas: **Tiempos estándar** (los de esta matriz; editables solo en BORRADOR), **Resumen de materiales** (lámina y tubo primero, luego lo demás) y **Contra inventario** (Parte B: hay / pide, chip verde "Alcanza" o rojo "Faltan N").
- Tarjeta **Plan de corte** de tubo: barras dibujadas con `div`s (ancho en %) como en el PDF; retazo útil rayado, desperdicio en blanco.
- Todo se recalcula en vivo mientras es BORRADOR; emitida se lee de `contenido` (foto).

**Pantalla del plano** (`Produccion/Plano`): lista corta "Matrices donde aparece este plano" (folio, pedido, cantidad, estado) y las casillas de procesos por pieza.

**Editor de la matriz, arriba de la tabla:** tarjeta **Modelos y cantidades**: lista de los modelos del proyecto (clave, descripción, estado del despiece) con un campo de cantidad cada uno, botón "Poner todo en 0" y total de muebles. Es lo que en el Excel es la columna de cantidad junto a cada modelo.

**Inicio**: al terminar la Parte A se conectan los indicadores "Matrices activas" y "Horas de proceso hoy", la carga de trabajo por proceso, la dona y el programa de producción (§0.4).

## A.8 PDF — `resources/views/pdf/matriz-corte.blade.php`

Se hace igual que la **muestra aprobada** `Matriz-corte-SULA-2-1-0072-0007.pdf`:
- Carta **horizontal**. dompdf: todo con tablas, CSS en el mismo archivo, letra DejaVu Sans (la mono: DejaVu Sans Mono).
- Colores SULA: rojo `#d7141a` (acentos, etiquetas de grupo, retazos), negro `#1d1d1b` (línea del encabezado, cabecera del resumen, "A producir"), grises cálidos `#f0f0ed`, `#e2e2de`, `#6b6b66`.
- **Hoja 1 · Matriz y tiempos**: mismo encabezado y ficha que abajo, con la tabla en **árbol** (Código, Descripción, Material, Dimensiones, Cant. por unidad, Total, T.P. por proceso, Total s) y el pie con totales en segundos y en horas. Es la hoja que pidió el pizarrón.
- **Hoja 2 · Matriz de corte por material** (para el área de corte): logo (`public_path('img/logo-sula.png')`, alto 30 px) · "DOCUMENTO DE PRODUCCIÓN" en rojo + título · cuadro con Folio, Plano + revisión, Hoja X de Y · ficha (cliente, descripción, acabado, medidas, pedido, entrega y el bloque negro "A producir N muebles") · tabla por material con: Código, Pieza, Subensamble, Por mueble, **A producir** (negritas), Largo, Ancho, Esp., Especificaciones de corte, Ruta, **Hechas** (cuadrito) y **Fecha** (línea). Si no cabe, sigue en otra hoja repitiendo encabezado de la tabla.
- **Última hoja · Plan de corte y resumen de materiales**: 5 indicadores arriba (piezas, barras, m² de lámina con merma, kg, por confirmar en rojo) · a la izquierda el plan de corte por barra con leyenda · a la derecha el resumen de materiales clasificado (cabecera negra, separadores de clase en rojo) · firmas: Elaboró · Ingeniería / Revisó · Producción / Surtió · Almacén / Recibió · Corte.
- Pie en todas las hojas: "SULA · AS500 · Matriz corte · Emitida {fecha} por {usuario}" y "Confidencial · uso interno · Hoja X de Y". Si es BORRADOR, marca de agua "BORRADOR" en gris claro.
- Si la matriz está emitida, el PDF sale de `contenido` (la foto), nunca recalculado.
- Nombre del archivo: `Matriz-corte_{folio}.pdf`.

## A.8b Excel — "Descargar Excel" (el formato que ya usan)

- Botón **Descargar Excel** en el editor (BORRADOR y emitida). Sale `MATRIZ DE CORTE - PROCESOS {NOMBRE}.xlsx` con el **mismo acomodo** que el Excel de Chedraui: una hoja "MATRIZ DE CORTE", encabezados en el renglón 2 (CLAVE, DESCRIPCIÓN, DESCRIPCIÓN, MATERIAL, CANT., LARGO mm, ANCHO mm, NOTAS DE CORTE / BARRENOS, PÁG., CANT. TOTAL, y por proceso una columna angosta para la X + la columna de cantidad), panel congelado debajo del encabezado, un bloque por modelo (renglón del modelo con su clave, descripción y cantidad; debajo sus subensambles con cantidad y sus piezas), y al final **TIEMPO DE FABRICACIÓN** con Área · Piezas · Segundos · Horas (los totales como fórmulas `SUM`, para que si alguien edita el Excel se recalcule).
- Además, una segunda hoja **RESUMEN**: piezas y horas por área, y el resumen de materiales (lámina en hojas y tubo en barras).
- Se genera con **PhpSpreadsheet** (`composer require phpoffice/phpspreadsheet`). Es una dependencia nueva: pídele a Gutz el ok antes de instalarla.
- Archivos: `app/Matriz/ExcelMatriz.php` (arma el libro) y una acción en `MatrizPdfController` (o `MatrizExcelController`) → ruta `matriz.excel`.
- Prueba de aceptación (local, con el Excel real que tiene Gutz, sin subirlo al repo): con los despieces de los planos `2-1-0071-*` y las mismas cantidades y X, los totales deben dar **Tubo 75 · Láser 692 · Lámina 569 · Troquel 280 · Doblez 691**.

## A.8c Arranque con el Excel actual (una sola vez)

Para no volver a marcar a mano las X que ya existen: comando `php artisan as500:procesos-desde-excel {archivo}` que lee un Excel con el formato de §A.0 (en `datos-privados/`) y, por cada pieza, busca en el despiece aprobado del plano la pieza con la misma descripción (sin importar mayúsculas, espacios dobles ni acentos) y le guarda los procesos marcados con X en `despiece_pieza_procesos`. Opción `--probar` que solo reporta: piezas encontradas, piezas no encontradas (clave + descripción) y planos sin despiece aprobado. No crea despieces ni cambia medidas; solo marca procesos.

## A.9 Pruebas

- `tests/Unit/LectorTablasSolidworksTest.php`: textos **inventados** en `tests/Fixtures/planos/*.txt` que imiten la salida de `pdftotext -layout` (encabezados con el mismo espaciado, un mueble ficticio "MESA PRUEBA 9-9-9999-0001"). Casos: tabla de piezas simple · tabla de ensamble con descripción en dos renglones · hoja de detalle `V.T.` que no suma · dos tablas en el mismo renglón · pieza repetida en dos subensambles con validación · plano sin tablas → `null`. Para esto, `LectorTablasSolidworks` también acepta un arreglo de textos por página (`leerTextos(array $paginas)`), así la prueba no necesita PDF.
- `tests/Unit/OptimizadorTest.php`: el caso del §A.4 con números (no es dato confidencial: solo largos) · pieza más larga que la barra · retazos usados antes que barras (Parte B).
- `tests/Unit/TiemposProcesoTest.php`: el caso del pizarrón (§A.4b) con todos sus números · tiempo propio de una pieza manda sobre el catálogo · cambiar el catálogo no cambia una matriz emitida.
- Prueba manual local con el PDF real 2-1-0072-0007 desde Drive: 23 renglones de piezas (con Bagueta B dos veces), 160 piezas a cortar para 5 muebles, 6 barras de perfil cuadrado, 1 barra de redondo, 2 medidas por confirmar (Publicidad A y B).

## A.10 Config — `config/sula.php`

```php
'version' => '0.6.0',

// Matriz corte: valores por defecto (cada matriz los puede cambiar)
'matriz' => [
    'barra_mm' => (int) env('MATRIZ_BARRA_MM', 6100),          // tramo comercial de tubo
    'disco_mm' => (int) env('MATRIZ_DISCO_MM', 3),             // lo que se come el disco en cada corte
    'despunte_mm' => (int) env('MATRIZ_DESPUNTE_MM', 10),      // para escuadrar la punta de cada barra
    'retazo_minimo_mm' => (int) env('MATRIZ_RETAZO_MINIMO_MM', 300), // desde aquí el sobrante se guarda
    'merma' => env('PLANOS_MERMA_PDF') ?: '0.10',
],
```

Si un material lineal del catálogo tiene `contenido` en metros (ej. tramo de 6.10), **se usa ese largo** en vez de `barra_mm`.

## A.11 Rutas

```php
Route::livewire('/matriz-corte', MatrizIndice::class)->name('matriz');
Route::livewire('/matriz-corte/{matriz}', MatrizEditor::class)->name('matriz.editor');
Route::get('/matriz-corte/{matriz}/pdf', MatrizPdfController::class)->name('matriz.pdf'); // ?descargar=1
Route::get('/matriz-corte/{matriz}/excel', MatrizExcelController::class)->name('matriz.excel');
```

## A.12 Listo cuando…

- [ ] `php artisan migrate` corre limpio y `migrate:rollback` también.
- [ ] El plano 2-1-0072-0007 se lee **sin llamar a Groq** (0 filas nuevas en `ia_llamadas`) y el despiece queda con origen TABLAS.
- [ ] Con 5 muebles da los números de §A.9.
- [ ] El caso del pizarrón da 6.25 h · 1.92 h · 6.82 h · **14.99 h** y la pantalla se ve como `matriz-corte.png`.
- [ ] Una matriz del proyecto 2-1-0071 con las cantidades de Chedraui, descargada en Excel, se ve como su Excel y da Tubo 75 · Láser 692 · Lámina 569 · Troquel 280 · Doblez 691 (más Alambrón y las horas).
- [ ] Emitir asigna folio, congela la foto y el PDF se ve como la muestra.
- [ ] No deja emitir con medidas por confirmar en materiales que se cortan.
- [ ] Avance no deja pasar de "a producir".
- [ ] `php artisan test` en verde.

---

# PARTE B · MÓDULO DE INVENTARIOS

> Empieza solo cuando Gutz apruebe la Parte A funcionando.

## B.1 Ideas clave

- **Nada se edita ni se borra**: cada entrada, salida o ajuste es un **movimiento** nuevo. Si alguien se equivoca, se corrige con otro movimiento (como en contabilidad). La existencia es la suma de movimientos.
- **Solo lámina y tubo** (§2.1). Un material entra al inventario si `categoria = 'METAL'` y `tipo_calculo IN ('LINEAL', 'AREA', 'AREA_KG')`. Cualquier otro material es rechazado por `FlujoInventario` con el mensaje "Inventarios solo controla lámina y tubo".
- Cantidades en la **unidad del material** del catálogo (`m` para tubo, `m2` o `kg` para lámina). En pantalla se muestran también en **presentaciones**: **barras** para tubo y **hojas** para lámina, usando `materiales.contenido`. Ej.: 36.6 m de PER1 = 6 barras; 29.73 m² de cal. 18 = 10 hojas 4×8. El tamaño de hoja sale del catálogo de cada lámina (no se da por hecho 4×8).
- **Retazos** van aparte, uno por uno, con su largo (y ancho si es lámina). No se suman a la existencia en metros: son piezas reusables que el Optimizador usa primero.
- Nunca queda existencia en negativo por una salida. Solo un **ajuste por conteo físico** (con nota obligatoria) puede dejarla en el número real.

## B.2 Base de datos — `2026_12_02_100008_crear_inventarios.php`

```sql
-- 1) Configuración por material: mínimo y dónde está en el almacén
CREATE TABLE inventario_materiales (
    material_id     BIGINT PRIMARY KEY REFERENCES materiales (id),
    minimo          NUMERIC(14,4) NOT NULL DEFAULT 0 CHECK (minimo >= 0),   -- en la unidad del material
    ubicacion       TEXT,                                                   -- "Rack A-3"
    actualizado_en  TIMESTAMPTZ NOT NULL DEFAULT now()
);
SELECT auditar('inventario_materiales', 'material_id');

-- 2) MOVIMIENTOS: entradas (+), salidas (-) y ajustes (+/-). Inmutables.
CREATE TABLE inventario_movimientos (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    material_id     BIGINT NOT NULL REFERENCES materiales (id),
    tipo            TEXT   NOT NULL CHECK (tipo IN ('ENTRADA', 'SALIDA', 'AJUSTE')),
    motivo          TEXT   NOT NULL CHECK (motivo IN
                      ('COMPRA', 'DEVOLUCION', 'SURTIDO_MATRIZ', 'CONTEO_FISICO', 'MERMA', 'OTRO')),
    cantidad        NUMERIC(14,4) NOT NULL CHECK (cantidad <> 0),           -- en la unidad del material
    referencia      TEXT,                                                   -- OC, factura, folio de matriz
    matriz_id       BIGINT REFERENCES matrices_corte (id),
    nota            TEXT,
    registrado_por  TEXT   NOT NULL,
    creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),

    CONSTRAINT signo_segun_tipo CHECK (
        (tipo = 'ENTRADA' AND cantidad > 0) OR
        (tipo = 'SALIDA'  AND cantidad < 0) OR
        (tipo = 'AJUSTE')
    ),
    CONSTRAINT ajuste_con_nota CHECK (tipo <> 'AJUSTE' OR nullif(btrim(nota), '') IS NOT NULL),
    CONSTRAINT surtido_con_matriz CHECK (motivo <> 'SURTIDO_MATRIZ' OR matriz_id IS NOT NULL)
);
CREATE INDEX idx_movimientos_material ON inventario_movimientos (material_id, creado_en);
CREATE INDEX idx_movimientos_matriz   ON inventario_movimientos (matriz_id) WHERE matriz_id IS NOT NULL;

CREATE FUNCTION inventario_movimientos_inmutable() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Los movimientos de inventario no se editan ni se borran (%). Corrige con un movimiento nuevo.', TG_OP;
END;
$$;
CREATE TRIGGER movimientos_no_editar BEFORE UPDATE OR DELETE ON inventario_movimientos
    FOR EACH ROW EXECUTE FUNCTION inventario_movimientos_inmutable();
CREATE TRIGGER movimientos_no_vaciar BEFORE TRUNCATE ON inventario_movimientos
    FOR EACH STATEMENT EXECUTE FUNCTION inventario_movimientos_inmutable();
SELECT auditar('inventario_movimientos');

-- 3) RETAZOS: sobrantes reusables, uno por uno
CREATE TABLE inventario_retazos (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    material_id       BIGINT NOT NULL REFERENCES materiales (id),
    largo_mm          NUMERIC(10,2) NOT NULL CHECK (largo_mm > 0),
    ancho_mm          NUMERIC(10,2) CHECK (ancho_mm > 0),                   -- NULL en tubo; con valor en lámina
    estado            TEXT NOT NULL DEFAULT 'DISPONIBLE'
                        CHECK (estado IN ('DISPONIBLE', 'APARTADO', 'USADO', 'DESECHADO')),
    matriz_origen_id  BIGINT REFERENCES matrices_corte (id),               -- de qué matriz salió
    matriz_uso_id     BIGINT REFERENCES matrices_corte (id),               -- en qué matriz se usa
    ubicacion         TEXT,
    nota              TEXT,
    registrado_por    TEXT NOT NULL,
    creado_en         TIMESTAMPTZ NOT NULL DEFAULT now(),
    actualizado_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT uso_con_matriz CHECK (estado NOT IN ('APARTADO', 'USADO') OR matriz_uso_id IS NOT NULL)
);
CREATE INDEX idx_retazos_disponibles ON inventario_retazos (material_id, largo_mm) WHERE estado = 'DISPONIBLE';
SELECT auditar('inventario_retazos');

-- 4) EXISTENCIAS: vista (no tabla) = suma de movimientos
CREATE VIEW inventario_existencias AS
SELECT m.id                         AS material_id,
       m.clave, m.descripcion, m.categoria, m.unidad, m.presentacion, m.contenido,
       COALESCE(SUM(mv.cantidad), 0) AS existencia,
       COALESCE(im.minimo, 0)        AS minimo,
       im.ubicacion,
       MAX(mv.creado_en)             AS ultimo_movimiento,
       (SELECT count(*) FROM inventario_retazos r
         WHERE r.material_id = m.id AND r.estado = 'DISPONIBLE') AS retazos_disponibles
FROM materiales m
LEFT JOIN inventario_movimientos mv ON mv.material_id = m.id
LEFT JOIN inventario_materiales  im ON im.material_id = m.id
WHERE m.activo
  AND m.categoria = 'METAL'
  AND m.tipo_calculo IN ('LINEAL', 'AREA', 'AREA_KG')      -- solo lámina y tubo
GROUP BY m.id, im.minimo, im.ubicacion;
```

El código del retazo se muestra como `R-` + id con 5 dígitos (`R-00012`), calculado en el modelo; no se guarda.

`down()`: borra vista, tablas, triggers y la función, en orden inverso.

## B.3 Lógica — `app/Inventario/FlujoInventario.php`

Todos en transacción, con `SET LOCAL app.usuario` y **candado por material** `SELECT pg_advisory_xact_lock(material_id)` para que dos salidas al mismo tiempo no dejen negativo.

| Método | Reglas |
|---|---|
| `entrada(int $materialId, string $cantidad, string $motivo, ?string $referencia, ?string $nota)` | Cantidad > 0. Motivo COMPRA, DEVOLUCION u OTRO. La pantalla captura en presentaciones y convierte: `cantidad × contenido`. |
| `salida(int $materialId, string $cantidad, string $motivo, ?int $matrizId, …)` | Cantidad > 0 (se guarda en negativo). Si deja la existencia < 0 → error "Solo hay N {unidad} de {material}". |
| `ajuste(int $materialId, string $conteoFisico, string $nota)` | Calcula `conteo − existencia` y guarda esa diferencia como AJUSTE motivo CONTEO_FISICO. Si la diferencia es 0, no guarda nada. Nota obligatoria. |
| `minimo(int $materialId, string $minimo, ?string $ubicacion)` | Upsert en `inventario_materiales`. |
| `retazoNuevo(…)`, `desechar(int $retazoId, string $nota)` | Alta manual de retazo y baja (DESECHADO). |
| `existencias(?string $categoria, ?string $buscar)` | Lee la vista. Estado: **Agotado** (≤ 0), **Bajo mínimo** (< mínimo), **OK**. |

## B.4 Unión con la Matriz corte (cambios en la Parte A)

- **Optimizador**: recibe los retazos `DISPONIBLE` del material y los usa primero (§A.4). En el plan dice "Retazo R-00012" en lugar de "Barra N".
- **ArmadorMatriz → resumen**: dos columnas nuevas para lámina y tubo: **En almacén** (existencia en hojas o barras) y **Falta comprar** (lo que pide la matriz menos lo que hay, nunca negativo; en rojo si > 0). Herrajes y demás siguen en el resumen pero sin comparar contra inventario.
- **Emitir**: los retazos que usa el plan pasan a `APARTADO` con `matriz_uso_id`. Si al emitir un retazo ya no está disponible (otro lo apartó), se vuelve a calcular el plan.
- **Surtir** (`FlujoMatriz::surtir`, botón solo en EMITIDA): pantalla de confirmación con lo que sale del almacén: barras completas de tubo y hojas completas de lámina (cantidades de la foto). Almacén puede corregir cada número antes de confirmar. Crea una SALIDA motivo SURTIDO_MATRIZ por material con `referencia = folio`; retazos APARTADO → USADO; estado → SURTIDA. Si algo no alcanza, no surte nada y dice qué falta.
- **Cancelar**: retazos APARTADO de esa matriz → DISPONIBLE. Si ya estaba SURTIDA no se puede cancelar (se devuelve material con una ENTRADA motivo DEVOLUCION).
- **Cerrar** (solo SURTIDA): lista los retazos útiles del plan (≥ retazo mínimo) con casilla y largo editable (el corte real puede variar). Los confirmados se crean `DISPONIBLE` con `matriz_origen_id`. Estado → CERRADA.

## B.5 Pantallas — mismo diseño del Inicio

**Menú**: **Inventarios** (ícono nuevo `inventario`: una caja/anaquel en línea) debajo de Matriz corte.

**`/inventarios` · Indice**
- 4 indicadores (`x-kpi`): **Lámina** (hojas en total), **Tubo** (barras en total), **Bajo mínimo** (rojo), **Retazos disponibles**.
- Pestañas: **Lámina** · **Tubo** · **Retazos** · **Movimientos de hoy**.
- Lámina / Tubo: buscador por clave o descripción (calibre, medida). Tabla: Clave · Material · Existencia (unidad + presentaciones, ej. "36.60 m · 6 barras") · Mínimo · Ubicación · Retazos · Estado (chip) · Último movimiento · acciones (Entrada, Salida, Ajuste, Kardex).
- Ventanas (modal) para **Entrada**, **Salida** y **Ajuste por conteo**: material, cantidad (en presentaciones, con la conversión visible en vivo), motivo, referencia, nota. El ajuste muestra "Sistema: X · Conteo: Y · Diferencia: Z" antes de guardar.
- Retazos: tabla por material con código, largo, ancho, ubicación, de qué matriz salió, estado; botones **Nuevo retazo** y **Desechar**.

**`/inventarios/{material}` · Kardex**
- Encabezado con el material, existencia grande, mínimo y ubicación (editables).
- Tabla de movimientos: fecha · tipo (chip) · motivo · referencia (folio de matriz con enlace) · entrada · salida · **saldo acumulado** · quién · nota. Filtro por fechas.

**Inicio**: al terminar la Parte B se conectan el indicador "Lámina y tubo bajo mínimo" y la tarjeta **Inventario · lámina y tubo** (§0.4), y la tarjeta "Contra inventario" de la matriz.

## B.6 Rutas

```php
Route::livewire('/inventarios', InventarioIndice::class)->name('inventarios');
Route::livewire('/inventarios/{material}', Kardex::class)->name('inventarios.kardex');
```

## B.7 Pruebas — `tests/Feature/InventarioTest.php`

Entrada y salida cuadran el saldo · salida mayor que la existencia falla y no guarda nada · ajuste guarda la diferencia correcta y exige nota · un UPDATE o DELETE directo a `inventario_movimientos` lanza excepción · surtir una matriz crea las salidas con el folio, cambia retazos a USADO y estado a SURTIDA · cancelar libera retazos apartados · cerrar crea retazos con `matriz_origen_id`.

## B.8 Listo cuando…

- [ ] Migraciones y rollback limpios.
- [ ] No hay forma (ni desde la pantalla ni con dos pestañas a la vez) de dejar existencia negativa con una salida.
- [ ] La matriz muestra "En almacén / Falta comprar" correcto.
- [ ] Surtir, cancelar y cerrar mueven inventario y retazos como dice §B.4.
- [ ] El kardex cuadra con la existencia.
- [ ] `php artisan test` en verde.

---

## 5. Fuera de esta versión (para después)

- Importar existencias y entradas desde ClickBalance / órdenes de compra.
- Inventario de herrajes, PVC y madera.
- Producto terminado en inventario.
- Acomodo real de lámina (nesting) y archivo para el láser.
- QR en cada hoja de la matriz que abra el plano en el sistema.
- Costos dentro del AS500 (precios reales, M.O. como % sobre materiales, una cotización por plano, precios congelados al enviar).
- Login y permisos por área (Almacén solo inventarios, Corte solo avance).
