# SPEC AS500 · v0.7 — Rediseño simple (4 módulos) + IA de vuelta a Groq + Despiece y Orden de producción

> Para Claude Code (Orca). Guárdalo en `~/dev/sula-core-laravel/docs/SPEC-AS500-v0.7.md` y léelo **completo** antes de tocar nada.
> 07-dic-2026 · Autor: Gutz (gutzessp-afk) · **Manda sobre `docs/SPEC-AS500-v0.6.md`**: donde choquen, gana este. Lo que este spec no menciona de la v0.6 (lector sin IA, Parte C de matrices y pedidos, tablas de BD) sigue igual.

---

## 0. Reglas (obligatorio)

1. **Escribe todo de una vez**, sin pedir permiso archivo por archivo. Al terminar, entrega un resumen: archivos tocados y para qué sirve cada uno (Gutz está aprendiendo).
2. **No corras `sudo` ni `git push`.**
3. `.env`, `datos-privados/` y los planos **nunca** se suben a git. Nunca escribas en archivos, tests, logs ni comentarios la `GROQ_API_KEY`, el secreto OAuth ni el JSON de la cuenta de servicio.
4. No toques `~/dev/sula-core` (el de Go) ni el contenedor `sula-core-db`. **No uses Docker.**
5. Base en **Neon**: migraciones primero en la rama `dev-gutz`; a `production` solo cuando Gutz lo diga.
6. **No se borran tablas ni datos.** Los módulos que se quitan se esconden (menú y rutas). Sus tablas y migraciones se quedan.
7. Al final: `npm run build`, `php artisan test` en verde y abre `localhost:8000` para revisar que cada pantalla carga sin errores en consola.

---

## 1. Qué cambia y por qué

Gutz probó el diseño actual y cree que en planta y en ingeniería **no lo van a entender**. Tiene demasiadas cosas: 6 módulos, 6 iconos sin texto, tarjetas oscuras, gráficas vacías, la ilustración de la góndola, estados en inglés técnico ("Borrador") y textos chiquitos. Además hay datos mal calculados (ver §3.6).

Decisiones:

| # | Decisión |
|---|---|
| 1 | **Se quitan 3 módulos**: Inventarios, Cotizaciones y Materiales. |
| 2 | **Quedan 4 módulos**: Inicio · Planos · Matrices de corte · Pedidos. |
| 3 | **Diseño simple**: fondo blanco, letra grande, botones con texto, tablas claras y un solo botón principal por pantalla. |
| 4 | **IA: se regresa a Groq.** No se usa Anthropic / Claude en el código del AS500. |
| 5 | El sistema genera solo el **Despiece completo** (ingeniería) y la **Orden de producción** (planta). Viene de la v0.6 §C.6 y se mantiene. |
| 6 | **No se inventa el material.** Si la matriz no trae material (herrajes, PVC), la celda queda como venga. Nada de escribir "COMPRA". |

---

## 2. Quitar Inventarios, Cotizaciones y Materiales

| Qué | Cómo |
|---|---|
| Menú | Se quitan los 3 botones de `layouts/app.blade.php`. |
| Rutas | En `routes/web.php` se comentan o borran sus rutas, con un comentario que diga `// v0.7: módulo oculto`. Si alguien entra a la URL vieja → redirige a `/` con el aviso "Este módulo ya no está disponible". |
| Inicio | Se quita la tarjeta "Lámina y tubo en almacén", el botón "Pedir material" y cualquier conteo de inventario. |
| Matriz / Pedidos | Nada de "descontar inventario", "material en almacén" ni "faltan" de inventarios (v0.6 Parte B y §B.4). Si ya se programó, se apaga con `config('sula.modulos.inventarios') = false` y no se muestra. |
| Código | Los componentes Livewire, vistas y clases de esos módulos **se quedan** en el repo, pero sin ruta. No los borres; Gutz decidirá después. |
| Tests | Los tests de esos módulos se marcan `->skip('v0.7: módulo oculto')`. No se borran. |

`config/sula.php`:
```php
'modulos' => [
    'inventarios'  => false,
    'cotizaciones' => false,
    'materiales'   => false,
],
```

---

## 3. Diseño simple

### 3.1 Principios (aplican a TODAS las pantallas)

1. **Palabras antes que iconos.** Cada botón dice lo que hace ("Subir matriz", "Descargar orden de producción"). Si lleva icono, va junto al texto, nunca solo.
2. **Un botón rojo por pantalla**: la acción principal. Las demás acciones van como botones blancos con borde.
3. **Letra grande**: texto normal de 16 px; nada menor a 14 px; títulos de página de 28 px.
4. **Fondo blanco y gris muy claro.** Se quitan las tarjetas negras, el panel rojo de detalle y los degradados. El rojo SULA se usa solo para el botón principal, la pestaña activa y lo que está **atrasado**.
5. **Cada pantalla tiene una línea de ayuda** debajo del título que dice qué se hace ahí (ver los textos en §3.4).
6. **Tablas en lugar de tarjetas** para las listas. Columnas con nombres claros y fechas reales.
7. **Estados en español simple**, con color fijo (§3.3).
8. **Sin gráficas** en esta versión: nada de barras por mes, góndolas ni "avance %". Solo números que importan.
9. **Funciona en tablet** (para planta): a partir de 768 px de ancho la tabla se ve completa; en pantallas más chicas, cada renglón se vuelve una tarjeta simple.
10. **Mensajes vacíos que guían**: si no hay datos, dice qué hacer ("Todavía no hay pedidos. Sube el PDF de un pedido para empezar." + botón).

### 3.2 Tokens (`resources/css/app.css`, dentro de `@theme`)

Reemplazan a los de la v0.6 Parte 0.

```css
@theme {
  --color-rojo: #d7141a;        /* botón principal, pestaña activa, atrasado */
  --color-rojo-suave: #fdecec;  /* fondo de aviso rojo */
  --color-negro: #17171a;       /* texto principal y menú */
  --color-texto-2: #52525b;     /* texto secundario */
  --color-borde: #e4e4e7;
  --color-fondo: #f7f7f5;       /* fondo de la página */
  --color-blanco: #ffffff;      /* tarjetas y tablas */
  --color-verde: #15803d;  --color-verde-suave: #dcfce7;
  --color-ambar: #b45309;  --color-ambar-suave: #fef3c7;
  --color-azul: #1d4ed8;   --color-azul-suave: #dbeafe;
  --font-sans: "Inter", ui-sans-serif, system-ui, sans-serif;
  --text-base: 16px;
  --radius-caja: 12px;
}
```

Se quitan: tarjetas de vidrio, tarjeta negra (`panel-lista`), `detalle-rojo`, `ilus-gondola`, `barras-mes` y `linea-avance`. Los componentes Blade de la v0.6 que ya no se usen se borran de las vistas (los archivos se pueden quedar).

### 3.3 Estados (los únicos que se ven)

| Dónde | Estado en BD (no cambia) | Se muestra como | Color |
|---|---|---|---|
| Matriz | `BORRADOR` / `EN_REVISION` | **Por revisar** | ámbar |
| Matriz | `APROBADA` | **Aprobada** | verde |
| Pedido | `NUEVO` / capturado | **Nuevo** | azul |
| Pedido | `LIBERADO` / en producción | **En producción** | negro |
| Pedido | `TERMINADO` | **Terminado** | verde |
| Pedido (calculado) | entrega < hoy y no terminado | **Atrasado** | rojo |

Un helper `app/Support/Estado.php` con `etiqueta($estado)` y `color($estado)`, y un componente `<x-estado :valor="..."/>` (pastilla con texto). Ninguna vista escribe el nombre técnico del estado.

### 3.4 Layout (`layouts/app.blade.php`)

```
┌───────────────────────────────────────────────────────────────────────────┐
│ [logo SULA] AS500     Inicio   Planos   Matrices de corte   Pedidos    🔍 Buscar   Gutz ▾ │
└───────────────────────────────────────────────────────────────────────────┘
```

- Barra blanca con borde inferior (ya no es una píldora negra). Pestaña activa: texto rojo y subrayado rojo de 3 px.
- Cada pestaña lleva icono + palabra, a 16 px.
- A la derecha solo quedan **Buscar** (con texto) y el **menú del usuario** ("Gutz ▾" → Ajustes, IA este mes, Salir). Se quitan los iconos de calendario, historial, campana y tema, y el contador "0" junto al logo.
- En pantallas menores a 768 px, las pestañas pasan a una barra fija abajo con 4 botones.

Línea de ayuda por pantalla:

| Pantalla | Título | Línea de ayuda |
|---|---|---|
| Inicio | Buenos días, {nombre} | Esto es lo que hay que hacer hoy. |
| Planos | Planos | Busca un plano y saca su despiece. |
| Matrices de corte | Matrices de corte | Sube la matriz que hizo ingeniería, revísala y apruébala. |
| Pedidos | Pedidos | Sube el PDF del pedido y genera la orden de producción. |

### 3.5 Pantallas

#### Inicio (`livewire/inicio.blade.php` + `app/Support/Tablero.php`)

```
Buenos días, Gutz
Esto es lo que hay que hacer hoy.                              [ + Subir pedido ]  ← rojo

┌──────────────────┐ ┌──────────────────┐ ┌──────────────────┐
│ Pedidos en       │ │ Horas de trabajo │ │ Matrices por     │
│ producción       │ │ pendientes       │ │ revisar          │
│ 3                │ │ 41.8 h           │ │ 2                │
│ 1 atrasado       │ │ ≈ 5.2 turnos     │ │ Ver →            │
└──────────────────┘ └──────────────────┘ └──────────────────┘

Pedidos                                             [Buscar cliente o pedido…] [Estado ▾]
┌────────────┬───────────┬─────────────────────────┬───────────────┬────────┬────────┐
│ Cliente    │ Pedido    │ Entrega                 │ Estado        │ Horas  │        │
├────────────┼───────────┼─────────────────────────┼───────────────┼────────┼────────┤
│ CARLS JR   │ 2-1-0068  │ 11 dic · faltan 4 días  │ En producción │ 0.1 h  │ Ver →  │
│ MANGO      │ 4500123   │ 03 dic · atrasado 4 días│ Atrasado      │ 12.3 h │ Ver →  │
│ KFC        │ —         │ Sin fecha               │ Nuevo         │ 0.0 h  │ Ver →  │
└────────────┴───────────┴─────────────────────────┴───────────────┴────────┴────────┘
```

- Son 3 tarjetas blancas, con número grande y una línea abajo. Al dar clic, cada una lleva a su lista ya filtrada.
- "Horas de trabajo pendientes" es la suma de las horas estimadas de los pedidos **En producción**. Los turnos salen de dividir entre `config('sula.horas_por_turno', 8)`.
- La tabla trae los pedidos no terminados, ordenados por entrega (los atrasados arriba), con 10 por página.
- Botón principal: **Subir pedido**. "Nueva matriz" se va a la pantalla de Matrices.

#### Planos (`/planos`)

- Arriba: buscador grande ("Busca por clave o nombre…") y un filtro **Carpeta ▾**.
- Tabla: Clave · Nombre · Carpeta · Revisión · Despiece (Sin despiece / Por revisar / Aprobado) · **Ver**.
- Detalle del plano: el PDF a la izquierda y el despiece a la derecha. Botones: **Sacar despiece** (rojo; si no tiene) y **Volver a leer con IA** (blanco).
- La selección del catálogo de Drive (v0.6) se queda, pero como **modal simple**: carpetas a la izquierda, archivos a la derecha con casillas y un botón "Agregar seleccionados (n)".

#### Matrices de corte (`/matrices`) — reemplaza la pantalla "Matriz corte"

- La ruta vieja `/matriz-corte` redirige a `/matrices`.
- Guía de 3 pasos arriba (fija, informativa):
  `① Sube la matriz de ingeniería  →  ② Revisa piezas y áreas  →  ③ Aprueba`
- Botón principal: **Subir matriz** (PDF o Excel, desde la compu o desde Drive, varios a la vez).
- Tabla: Clave · Modelo · Cliente · Piezas · Horas por mueble · Estado · **Ver**.
- **Detalle de la matriz** (`/matrices/{id}`):

```
2-1-0072-0008 · EXHIBIDOR PROMOCIONAL CHICO                         [Por revisar]
Cliente VENTO · versión 1 · subida el 07 dic por Gutz

111 piezas · 2.47 h por mueble · 0.31 turnos

[ Piezas ]  [ Por área ]                     ← pestañas

Piezas: tabla agrupada por subensamble (renglón gris "CUERPO — MARCO SUPERIOR · ×2 por mueble")
Descripción | Material | Cant. | Largo | Ancho | Pág. | Tubo | Láser | Lámina | Troquel | Doblez | Alambrón
            casillas ☑ editables mientras está "Por revisar"; al cambiar una se recalculan las horas

Por área: una fila por área → Área | Piezas | Horas | (ver piezas)

[ Descargar despiece (ingeniería) ]  [ Descargar orden de producción (planta) ]  [ Aprobar ] ← rojo
```

- Cuando la matriz ya está "Aprobada", el botón rojo cambia a **Crear nueva versión** y las casillas se bloquean.
- Debajo del título, un aviso ámbar con la lista de cosas por revisar si las hay (contradicciones, piezas sin medida, áreas no definidas).

#### Pedidos (`/pedidos`)

- Botón principal: **Subir pedido** (PDF). Se lee con el parser de pedidos (v0.6 Parte C, portado de `parse-pedido.ts`).
- Tabla: Cliente · Pedido · Entrega · Partidas · Horas · Estado · **Ver**.
- **Subir pedido** es un asistente de 3 pasos en la misma página:
  1. **Sube el PDF** → muestra lo que leyó (cliente, número de pedido, fecha de entrega, partidas).
  2. **Revisa las partidas** → cada partida se liga a su matriz. Si no hay matriz aprobada para esa clave, el renglón sale en ámbar: "Falta la matriz de este modelo · Subir matriz".
  3. **Liberar a producción** (rojo) → genera la orden de producción con su número (`OP-{pedido}-{consecutivo}`) y el pedido pasa a **En producción**. No se puede liberar si falta alguna matriz aprobada.
- **Detalle del pedido** (`/pedidos/{id}`):
  - Encabezado: cliente, pedido, Nº de orden, entrega ("faltan n días" / "atrasado n días"), estado.
  - Números: muebles, piezas, horas y turnos.
  - Pestañas: **Partidas** (modelo, cantidad, horas; clic → piezas de ese modelo) · **Por área** (Área | Piezas | Horas).
  - Botones: **Descargar orden de producción (planta)** (rojo) · **Descargar despiece (ingeniería)** · **Imprimir orden** (PDF) · **Marcar terminado**.

### 3.6 Errores que se ven hoy y hay que corregir

Se ven en la captura del 07-dic:

| Lo que se ve | Corrección |
|---|---|
| El título del detalle dice "Borrador" | El título es la **clave + nombre del modelo**; el estado va en la pastilla. |
| "atrasada 8397 d" | La fecha de entrega viene nula y se calcula contra 1970. Si no hay fecha → **"Sin fecha"**; nunca calcules días con null. |
| "entrega en 359 días" en KFC | Revisa el parseo de la fecha (probablemente toma el año o el formato dd/mm al revés). Agrega un test con `03/12/2026` → 3 de diciembre. |
| "40.2 s por pieza", "sin tiempo medido" | Los tiempos son los **minutos por pieza** de la v0.6 §C.6 (Tubo 4.29, Láser 0.80, Lámina 0.84, Troquel 1.00, Doblez 1.43, Alambrón 1.80). Siempre en minutos y horas; nunca en segundos ni "sin tiempo". |
| "Planos con despiece 0 / 1,096" pero "21 con despiece" | Usa **una sola consulta** para el número grande y el subtítulo. Esta tarjeta se quita del Inicio (§3.5). |
| Iconos sin texto arriba a la derecha | Se quitan (§3.4). |
| "Ver las 6 áreas" escondido en una tarjeta | Las áreas se ven en la pestaña **Por área**. |

---

## 4. IA: de vuelta a Groq (sin Anthropic)

> Gutz decidió **no usar la API de Anthropic**. Se revierte la v0.6 §A.3b. La IA del AS500 es **Groq**, como estaba antes de la revisión 4.

1. Si ya existen `app/Ia/Claude.php`, `app/Ia/LoteClaude.php` o cualquier llamada a `api.anthropic.com`, **se borran** junto con sus tests, y `ANTHROPIC_API_KEY` sale de `.env.example` y de `config/sula.php`.
2. Se usa el cliente de Groq que ya existía (revisa el historial de git: `git log -p -- app/Ia app/Planos config/sula.php`). Si no existe un cliente limpio, crea `app/Ia/Groq.php`:
   - `POST https://api.groq.com/openai/v1/chat/completions` con `Authorization: Bearer config('sula.ia.api_key')`.
   - Salida estructurada con `tools` + `tool_choice` forzado (`guardar_despiece`, `guardar_matriz`), o `response_format: json_object` si el modelo no soporta tools. Valida el JSON contra el esquema; si falla, reintenta 1 vez y luego marca error.
   - Reintentos con espera ante 429 (respeta `retry-after`), con un máximo de 3.
   - Groq **recibe texto, no el PDF**: se le manda lo que saca `pdftotext -layout` de las hojas necesarias (solo las hojas con dudas, no todo el plano).
3. Orden de lectura, sin cambios: **primero el lector sin IA** (`LectorSinIa`, origen `LECTOR`) y Groq solo para completar lo que falte o para "Volver a leer con IA". Para la matriz de ingeniería (`LectorMatrizIngenieria`), el texto del PDF casi siempre basta; Groq solo si quedan renglones sin leer.
4. `ia_llamadas` se queda (proveedor `groq`, modelo, tokens, segundos, estado). El costo en USD se deja en 0 si no se conoce.
5. "IA este mes" (menú del usuario) muestra cuántas llamadas, cuántas fallaron y cuántos planos se leyeron sin IA. Sin montos de Anthropic.
6. `.env.example`:

```
IA_PROVEEDOR=groq
GROQ_API_KEY=
GROQ_MODELO=      # el que ya se usaba; ver config/sula.php
```

7. Tests con `Http::fake()` (nunca contra la API real): respuesta válida → guardado; JSON inválido → reintento y error; 429 → espera y reintento.

> Recordatorio para Gutz (no es tarea de Orca): rota la `GROQ_API_KEY` porque se pegó en un chat, y pon el repo `gutzessp-afk/AS500` como **privado**.

---

## 5. Despiece completo y Orden de producción (se mantiene la v0.6 §C.6)

Sin cambios de fondo; aquí solo se resume y se corrige lo del material.

- Referencia exacta: `docs/diseno-as500/ejemplo-despiece-y-op-0008.xlsx`. Copia sus columnas, fórmulas, colores y el acomodo de impresión.
- **Hoja DESP COMPLETO** (ingeniería): columnas del formato maestro, RUTA con X por área, minutos por área, total de piezas y turnos.
- **Hoja FORMATO DE OP PLANTA** (operadores): encabezado ORDEN DE PRODUCCIÓN (cliente, pedido, Nº de orden, entrega); piezas por subensamble con ☐ donde pasan y — donde no; notas en blanco para el encargado de área; piezas y horas por área; firmas.
- **Hoja TIEMPO DE FABRICACIÓN**: los promedios históricos (1,140 registros).
- **Material**: se escribe tal cual viene en la matriz de ingeniería. Si viene vacío, queda vacío. **Nunca escribas "COMPRA" ni otro material inventado.** Las piezas sin ninguna área llevan en notas "No pasa por áreas" (gris).
- **Soldar** (4.12 min/pz) se guarda en `procesos`, pero no suma a ninguna área hasta que Gutz lo defina. En el detalle de la matriz sale como aviso: "Soldar: falta definir a qué área se suma".
- Se generan con los botones de §3.5 (matriz y pedido) y al **liberar** un pedido (se guarda en `pedidos.foto`).
- La orden también sale en **PDF** (dompdf, carta horizontal), con el mismo contenido que la hoja de planta.
- Prueba de referencia: matriz del 0008 → **111 piezas, 2.47 h por mueble** (Tubo 21 pzas 1.50 h · Láser 4 · 0.05 h · Lámina 19 · 0.27 h · Troquel 12 · 0.20 h · Doblez 19 · 0.45 h).

---

## 6. Archivos que se tocan

| Archivo | Cambio | Para qué |
|---|---|---|
| `resources/css/app.css` | Cambia | Tokens nuevos (§3.2), quita estilos de vidrio y de tarjetas oscuras. |
| `resources/views/layouts/app.blade.php` | Cambia | Barra blanca con 4 pestañas, Buscar y menú del usuario. |
| `resources/views/components/estado.blade.php` | Nuevo | Pastilla de estado en español. |
| `resources/views/components/vacio.blade.php` | Nuevo | Mensaje de "todavía no hay…" con botón. |
| `resources/views/components/guia-pasos.blade.php` | Nuevo | Guía ①②③ de Matrices y del asistente de Pedidos. |
| `app/Support/Estado.php` | Nuevo | Etiqueta y color de cada estado. |
| `app/Support/Fechas.php` | Nuevo | "faltan n días" / "atrasado n días" / "Sin fecha" (seguro con null). |
| `app/Support/Tablero.php` | Cambia | Solo los 3 números del Inicio y la lista de pedidos. |
| `app/Livewire/Inicio.php` + vista | Cambia | Inicio nuevo (§3.5). |
| `app/Livewire/Planos/*` + vistas | Cambia | Lista y detalle simples; modal de Drive simple. |
| `app/Livewire/Matrices/Lista.php`, `Detalle.php` + vistas | Nuevo/cambia | Pantallas de matrices (§3.5). |
| `app/Livewire/Pedidos/Lista.php`, `Subir.php`, `Detalle.php` + vistas | Nuevo/cambia | Pedidos con asistente de 3 pasos. |
| `app/Matriz/Salidas/DespieceExcel.php` | Nuevo | Hoja DESP COMPLETO (PhpSpreadsheet). |
| `app/Matriz/Salidas/OrdenProduccionExcel.php` | Nuevo | Hojas OP PLANTA + TIEMPO DE FABRICACIÓN. |
| `resources/views/pdf/orden-produccion.blade.php` | Nuevo | Orden de producción en PDF. |
| `app/Ia/Groq.php` | Nuevo o restaurado | Cliente de Groq (§4). |
| `app/Ia/Claude.php`, `LoteClaude.php` | Se borran | Sin Anthropic. |
| `config/sula.php` | Cambia | `modulos`, `horas_por_turno`, IA con Groq. |
| `.env.example` | Cambia | Variables de Groq; quita las de Anthropic. |
| `routes/web.php` | Cambia | 4 módulos; oculta los 3; redirige `/matriz-corte` → `/matrices`. |
| `tests/Feature/RediseñoTest.php` | Nuevo | Pruebas de §7. |

---

## 7. Listo cuando…

- [ ] El menú solo tiene **Inicio · Planos · Matrices de corte · Pedidos**; entrar a `/inventarios`, `/cotizaciones` o `/materiales` regresa a Inicio con aviso, y sus tablas siguen en la BD.
- [ ] Ninguna pantalla tiene botones con solo icono, tarjetas negras, gráficas, góndola ni texto menor a 14 px.
- [ ] Ningún estado técnico (BORRADOR, LIBERADO…) aparece en pantalla: todo sale como en §3.3.
- [ ] Un pedido sin fecha dice "Sin fecha" (no "atrasada 8397 d"); `03/12/2026` se lee como 3 de diciembre.
- [ ] Todos los tiempos salen en minutos y horas con los valores de §5.
- [ ] Subo el PDF del 0008 en Matrices → 111 piezas y 2.47 h; descargo el despiece y la orden y se ven como `ejemplo-despiece-y-op-0008.xlsx`; los herrajes salen sin "COMPRA".
- [ ] Subo un pedido → reviso partidas → Liberar → se crea la OP con su número y el pedido pasa a "En producción".
- [ ] No queda ninguna llamada a `api.anthropic.com` (`grep -ri anthropic app config` vacío) y la IA funciona con Groq.
- [ ] Se ve bien en una tablet (768 px) y en celular (barra de abajo).
- [ ] `npm run build` y `php artisan test` en verde.
