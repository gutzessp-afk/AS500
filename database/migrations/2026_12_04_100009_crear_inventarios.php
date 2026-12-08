<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Parte B · Inventarios de lámina y tubo (spec AS500 v0.6 §B.2).
 *   inventario_materiales   → mínimo y ubicación por material
 *   inventario_movimientos  → entradas (+), salidas (-) y ajustes. INMUTABLES: se corrige con otro movimiento
 *   inventario_retazos      → sobrantes reusables, uno por uno
 *   inventario_existencias  → VISTA: existencia = suma de movimientos (solo lámina y tubo)
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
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
       m.clave, m.descripcion, m.categoria, m.tipo_calculo, m.unidad, m.presentacion, m.contenido, m.calibre,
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP VIEW IF EXISTS inventario_existencias;
DROP TABLE IF EXISTS inventario_retazos;
DROP TABLE IF EXISTS inventario_movimientos;
DROP FUNCTION IF EXISTS inventario_movimientos_inmutable();
DROP TABLE IF EXISTS inventario_materiales;
SQL);
    }
};
