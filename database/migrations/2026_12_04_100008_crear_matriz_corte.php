<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Parte A · Matriz corte (spec AS500 v0.6 §A.2).
 *   procesos                 → catálogo de áreas con su tiempo estándar (segundos por pieza)
 *   despiece_pieza_procesos  → qué procesos lleva cada pieza del despiece (las "X" del Excel)
 *   matrices_corte           → una matriz por PROYECTO / pedido (varios modelos)
 *   matriz_modelos           → cada plano del proyecto con su despiece aprobado y cuántos muebles van
 *   matriz_avance            → piezas hechas por código de pieza
 * El despiece sin IA usa el origen LECTOR que ya existe (migración 2026_11_10_100007): aquí no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- PROCESOS: tiempo estándar en segundos por pieza (lo midió el piso con cronómetro)
CREATE TABLE procesos (
    id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    clave               TEXT NOT NULL UNIQUE CHECK (clave = upper(clave) AND clave <> ''),
    nombre              TEXT NOT NULL,
    segundos_por_pieza  NUMERIC(10,2) CHECK (segundos_por_pieza > 0),   -- NULL = aún sin medir: cuenta piezas, no horas
    color               TEXT NOT NULL DEFAULT '#a1a1aa',
    orden               INT  NOT NULL DEFAULT 0,
    activo              BOOLEAN NOT NULL DEFAULT true,
    actualizado_en      TIMESTAMPTZ NOT NULL DEFAULT now()
);
SELECT auditar('procesos');
-- Las 6 áreas del Excel, en su orden. Tiempos medidos en el pizarrón: Lámina ("Corte lámina"), Troquel, Doblez.
INSERT INTO procesos (clave, nombre, segundos_por_pieza, color, orden) VALUES
    ('TUBO',      'Tubo',      NULL, '#52525b', 1),
    ('LASER',     'Láser',     NULL, '#f97316', 2),
    ('LAMINA',    'Lámina',    40.2, '#17171a', 3),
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
CREATE INDEX idx_pieza_procesos_proceso ON despiece_pieza_procesos (proceso_id);
SELECT auditar('despiece_pieza_procesos', 'pieza_id');

-- MATRICES DE CORTE: una por pedido de un proyecto (varios modelos)
-- Estados: BORRADOR → EMITIDA → SURTIDA → CERRADA   ·   CANCELADA
CREATE TABLE matrices_corte (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    folio            TEXT UNIQUE,                      -- se asigna al emitir: MC-2-1-0071-01
    nombre           TEXT   NOT NULL,                  -- "CHEDRAUI GLOBAL"
    proyecto         TEXT   NOT NULL,                  -- prefijo de las claves: 2-1-0071
    pedido           TEXT,                             -- PED-3492, OT…
    cliente          TEXT,
    entrega          DATE,
    programada_para  DATE,                             -- día en que el piso la trabaja (carga de trabajo del Inicio)
    parametros       JSONB  NOT NULL DEFAULT '{}',     -- barra_mm, disco_mm, despunte_mm, retazo_minimo_mm, merma
    estado           TEXT   NOT NULL DEFAULT 'BORRADOR'
                       CHECK (estado IN ('BORRADOR', 'EMITIDA', 'SURTIDA', 'CERRADA', 'CANCELADA')),
    contenido        JSONB,                            -- foto congelada al emitir: ficha, árbol, tiempos, plan, resumen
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
    ),
    CONSTRAINT cancelada_con_motivo CHECK (estado <> 'CANCELADA' OR nullif(btrim(cancelada_motivo), '') IS NOT NULL)
);
CREATE INDEX idx_matrices_estado ON matrices_corte (estado);
CREATE INDEX idx_matrices_proyecto ON matrices_corte (proyecto);
CREATE INDEX idx_matrices_programa ON matrices_corte (programada_para) WHERE estado IN ('EMITIDA', 'SURTIDA');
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
CREATE INDEX idx_matriz_modelos_plano ON matriz_modelos (plano_id);
SELECT auditar('matriz_modelos');

-- AVANCE: cuántas piezas lleva hechas el piso, por código de pieza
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS matriz_avance;
DROP TABLE IF EXISTS matriz_modelos;
DROP TABLE IF EXISTS matrices_corte;
DROP TABLE IF EXISTS despiece_pieza_procesos;
DROP TABLE IF EXISTS procesos;
SQL);
    }
};
