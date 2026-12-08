# SPEC AS500 · v0.7.1 — Despiece y Orden de producción en Excel **o** PDF

> Para Claude Code (Orca). Guárdalo en `~/dev/sula-core-laravel/docs/SPEC-AS500-v0.7.1.md` y léelo completo.
> 07-dic-2026 · Autor: Gutz · Se suma a `docs/SPEC-AS500-v0.7.md` (que sigue mandando en todo lo demás).

## 0. Reglas
- Escribe todo de una vez, sin pedir permiso. Al terminar, dame la lista de archivos tocados y qué hace cada uno.
- Sin `sudo`, sin `git push`, sin Docker. La BD es la rama `dev-gutz` de Neon; no hay migraciones nuevas en este spec.
- No uses Anthropic. Nada de lo de aquí usa IA.
- Al final: `npm run build`, `php artisan test` en verde, y prueba las 4 descargas con la matriz `/matrices/7` (2-1-0037-0092).

## 1. Qué se pide
Hoy cada documento se baja en un solo formato. Gutz quiere poder bajar **los dos documentos en los dos formatos**:

| Documento | Para quién | Excel (.xlsx) | PDF |
|---|---|---|---|
| **Despiece completo** | Ingeniería | Sí (ya existe, v0.6 §C.6) | **Nuevo** |
| **Orden de producción** | Planta | Sí (ya existe) | **Nuevo** (o el que ya haya, corregido según §4) |

Se puede bajar desde el **detalle de la matriz** (`/matrices/{id}`) y desde el **detalle del pedido** (`/pedidos/{id}`).

## 2. Botones (diseño simple de la v0.7)
En lugar de los dos botones actuales, cada documento tiene un botón con menú:

```
[ Descargar despiece (ingeniería) ▾ ]   [ Descargar orden de producción (planta) ▾ ]   [Corregir clave o nombre]   [Aprobar]
        ├─ Excel (.xlsx)                          ├─ Excel (.xlsx)
        └─ PDF                                    └─ PDF (abre para imprimir)
```

- El menú se abre al dar clic (no al pasar el mouse, para que funcione en tablet). Cada opción lleva su icono **y** su palabra.
- **Excel** se descarga (`Content-Disposition: attachment`).
- **PDF** se abre en una pestaña nueva (`inline`) para que lo impriman directo; ahí mismo se puede guardar.
- En el pedido, el "Imprimir orden" de la v0.7 se quita: ya lo cubre "Orden de producción → PDF".
- Mientras se genera: el botón dice "Generando…" y se desactiva (con `wire:loading`), para que no le den doble clic.

## 3. Una sola fuente de datos para los dos formatos
Para que el Excel y el PDF **siempre** den los mismos números:

| Archivo | Qué hace |
|---|---|
| `app/Matriz/Salidas/DatosDespiece.php` | **Nuevo.** Recibe una matriz (o un pedido) y la cantidad de muebles, y arma un arreglo: encabezado, subensambles con sus piezas, X por área, cantidades, minutos por área, totales, turnos y avisos. Usa los tiempos de la tabla `procesos`/`areas` (v0.6 §C.6). |
| `app/Matriz/Salidas/DatosOrden.php` | **Nuevo.** Igual, pero para la orden: cliente, pedido, Nº de orden, entrega, piezas por subensamble con sus áreas, piezas y horas por área. |
| `app/Matriz/Salidas/DespieceExcel.php` | **Cambia.** Ya no calcula nada: pinta lo que trae `DatosDespiece` (con sus fórmulas, como el ejemplo). |
| `app/Matriz/Salidas/OrdenProduccionExcel.php` | **Cambia.** Pinta lo que trae `DatosOrden`. |
| `app/Matriz/Salidas/DespiecePdf.php` | **Nuevo.** `DatosDespiece` → vista `pdf/despiece` → dompdf. |
| `app/Matriz/Salidas/OrdenProduccionPdf.php` | **Nuevo** (o cambia el que exista). `DatosOrden` → vista `pdf/orden-produccion` → dompdf. |
| `resources/views/pdf/despiece.blade.php` | **Nuevo.** |
| `resources/views/pdf/orden-produccion.blade.php` | **Nuevo o cambia.** |
| `resources/views/pdf/_encabezado.blade.php` | **Nuevo.** Logo SULA, título, datos y "Página x de y", compartido por los dos PDF. |
| `app/Http/Controllers/DescargasController.php` | **Nuevo.** Las 4 rutas de §5; valida el formato y arma el nombre del archivo. |
| `resources/views/components/menu-descarga.blade.php` | **Nuevo.** El botón con menú Excel / PDF. |
| `tests/Feature/DescargasTest.php` | **Nuevo.** Pruebas de §7. |

## 4. Cómo se ven los PDF
Comunes a los dos:
- Hecho con dompdf, **carta horizontal**, márgenes de 1 cm, fuente DejaVu Sans (trae acentos, Ø, ° y ″).
- Encabezado en cada hoja: logo SULA a la izquierda, título del documento en rojo `#d7141a` y, a la derecha, la fecha de impresión y "Página x de y".
- El encabezado de la tabla se repite en cada hoja (`thead { display: table-header-group; }`) y ningún renglón se parte a la mitad (`tr { page-break-inside: avoid; }`).
- Texto mínimo de 8 pt en tablas y 10 pt en datos generales.
- Si la matriz está **Por revisar**, arriba sale una franja ámbar: **"POR REVISAR · no liberar a planta"**. Si está Aprobada, no sale.
- No uses imágenes remotas: el logo se lee de `public/img/logo-sula.png` en base64.

### 4.1 PDF del Despiece completo (ingeniería)
Un PDF no cabe con las 30 columnas del Excel, así que se compacta sin perder información:

```
DESPIECE COMPLETO · 2-1-0037-0092 MESA COMUNITARIA LISA          Cliente KFC · versión 1 · 1 mueble
──────────────────────────────────────────────────────────────────────────────────────────────────
Descripción / notas          | Material          | Cant | Total | Largo | Ancho | Pág | Tubo | Láser | Lámina | Troquel | Doblez | Alambrón | Min
GENERAL · ×1 por mueble   (renglón gris)
PATA LATERAL                 | SOLERA 3" X 5/16" |  4   |   4   | 1217  | 3"x5/16"| 6 |      |       |   4    |    4    |   4    |          | 12.9
  desarrollo para doblez…   (notas en gris, debajo de la descripción)
...
──────────────────────────────────────────────────────────────────────────────────────────────────
RESUMEN POR ÁREA     Tubo | Láser | Lámina | Troquel | Doblez | Alambrón | TOTAL
Piezas                …
Horas                 …                                                  0.74 h · 0.09 turnos (8 h)
Avisos: Soldar se guarda pero no suma horas · (lista de "cosas por revisar" de la matriz)
```

- En cada columna de área va **la cantidad de piezas** si la pieza pasa por ahí, y vacío si no (sustituye a la "X + cantidad" del Excel).
- "Min" = minutos de esa pieza sumando todas sus áreas.
- Al final, el resumen por área con piezas y horas, el total de piezas, las horas y los turnos.

### 4.2 PDF de la Orden de producción (planta)
Igual a la hoja "FORMATO DE OP PLANTA" del ejemplo (`docs/diseno-as500/ejemplo-despiece-y-op-0008.xlsx`):
- Franja roja "ORDEN DE PRODUCCIÓN" y datos: CLIENTE · PEDIDO · Nº DE ORDEN · ENTREGA (si no hay fecha: una línea en blanco para escribirla a mano).
- Columnas: Modelo · Descripción · Material · Pág. · Largo · Ancho · **Notas (por encargado de área)** (espacio en blanco, de al menos 5 cm de ancho) · Cant. total · Tubo · Láser · Lámina · Troquel · Doblez · Alambrón.
- Donde la pieza pasa: un **cuadro vacío para palomear** de 4 mm, dibujado con CSS (`border: 1.2px solid #17171a`), no con el carácter ☐ para que no dependa de la fuente. Donde no pasa: "—" gris.
- Renglón gris por subensamble ("GENERAL · ×1 por mueble").
- Al final: PIEZAS POR ÁREA y HORAS ESTIMADAS POR ÁREA, la instrucción "Palomea el cuadro cuando el área termine la pieza" y 4 firmas (Elaboró · Ingeniería / Autorizó · Planeación / Recibió · Encargado de área / Fecha de terminado).
- Renglones de al menos 9 mm de alto para poder escribir.
- Las notas de corte largas **no** van en la orden de planta (ya están en el despiece); solo la descripción.

## 5. Rutas
```php
Route::get('/matrices/{matriz}/despiece.{formato}', [DescargasController::class, 'despieceMatriz'])->whereIn('formato', ['xlsx', 'pdf']);
Route::get('/matrices/{matriz}/orden.{formato}',    [DescargasController::class, 'ordenMatriz'])->whereIn('formato', ['xlsx', 'pdf']);
Route::get('/pedidos/{pedido}/despiece.{formato}',  [DescargasController::class, 'despiecePedido'])->whereIn('formato', ['xlsx', 'pdf']);
Route::get('/pedidos/{pedido}/orden.{formato}',     [DescargasController::class, 'ordenPedido'])->whereIn('formato', ['xlsx', 'pdf']);
```
- Parámetro opcional `?muebles=n` en las de matriz (por defecto 1; entero de 1 a 9999; si no es válido → 1).
- En el pedido, si ya fue liberado, se usa la **foto** guardada (`pedidos.foto`) para que la orden salga igual aunque luego cambie la matriz.
- Solo usuarios con sesión; aplica los mismos permisos que la pantalla del detalle.

Nombres de archivo (sin acentos ni caracteres raros, para que abran bien en Windows):
- `DESPIECE 2-1-0037-0092 v1.xlsx` / `.pdf`
- `ORDEN DE PRODUCCION 2-1-0037-0092 v1.xlsx` / `.pdf` (desde la matriz)
- `ORDEN DE PRODUCCION OP-4500123-01.xlsx` / `.pdf` (desde el pedido)

## 6. Corrección que se ve en la captura (de paso)
En `/matrices/7`, el renglón **"MCO-05B ESTRUCTURA BASE"** tiene **"Pág. 5"** en la columna Material. El lector de la matriz de ingeniería metió la página en el material. En `LectorMatrizIngenieria`:
- Si el valor de material coincide con `/^p[aá]g\.?\s*\d+$/i`, se manda a `pagina` y el material queda vacío.
- Ese renglón es un **subensamble/estructura** (no lleva medidas ni áreas): si un renglón tiene clave tipo `MCO-..`/`ENS-..` y no trae medidas, guárdalo como encabezado de subensamble, no como pieza.
- Agrega un test con ese renglón.

## 7. Listo cuando…
- [ ] En `/matrices/7` los dos botones abren su menú con **Excel** y **PDF**, y las 4 opciones funcionan.
- [ ] El Excel y el PDF de cada documento dan **los mismos números** (piezas por área, horas, turnos). Hay un test que lo compara usando `DatosDespiece`/`DatosOrden`.
- [ ] El PDF de la orden se imprime en carta horizontal, con cuadros para palomear, espacio para notas y firmas, y el encabezado de tabla en cada hoja.
- [ ] El PDF del despiece trae el resumen por área y los avisos al final.
- [ ] Con la matriz "Por revisar" sale la franja ámbar; aprobada, no.
- [ ] `?muebles=3` multiplica las cantidades y las horas en los dos formatos.
- [ ] Desde un pedido liberado se bajan los 4 archivos con el Nº de orden en el nombre.
- [ ] "Pág. 5" ya no aparece como material.
- [ ] `npm run build` y `php artisan test` en verde.
