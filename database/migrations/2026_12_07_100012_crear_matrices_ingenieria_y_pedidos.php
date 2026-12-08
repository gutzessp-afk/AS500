<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * v0.7 · Matrices de corte (la que hace ingeniería, una por modelo) y Pedidos con su orden de producción.
 *   matrices_ingenieria → la matriz de un modelo (2-1-0072-0008), por versiones. Las piezas viven en "datos"
 *                         (subensambles → piezas → áreas por las que pasa).
 *   pedidos             → el PDF del pedido ya leído. Al liberarlo recibe su orden (OP-{pedido}-{n}) y la foto.
 *   pedido_partidas     → cada renglón del pedido, ligado a la matriz aprobada de su clave.
 * Además pone los minutos por pieza de v0.7 §5 en "procesos" y agrega Soldar (se guarda, no suma horas).
 * No borra nada de lo que ya existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Estados: BORRADOR / EN_REVISION ("Por revisar") → APROBADA · REEMPLAZADA (había una aprobada y se aprobó otra versión)
CREATE TABLE matrices_ingenieria (
    id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    clave          TEXT   NOT NULL CHECK (btrim(clave) <> ''),   -- 2-1-0072-0008
    modelo         TEXT   NOT NULL DEFAULT '',                    -- EXHIBIDOR PROMOCIONAL CHICO
    cliente        TEXT,
    revision       TEXT,
    acabado        TEXT,
    dimensiones    TEXT,
    version        INT    NOT NULL DEFAULT 1 CHECK (version > 0),
    estado         TEXT   NOT NULL DEFAULT 'BORRADOR'
                     CHECK (estado IN ('BORRADOR', 'EN_REVISION', 'APROBADA', 'REEMPLAZADA')),
    datos          JSONB  NOT NULL DEFAULT '{}',                  -- {subensambles: [{nombre, pagina, por_mueble, piezas: [...]}]}
    avisos         JSONB  NOT NULL DEFAULT '[]',                  -- lo que hay que revisar
    archivo        TEXT,                                          -- nombre del archivo que se subió
    metodo         TEXT   NOT NULL DEFAULT 'LECTOR' CHECK (metodo IN ('LECTOR', 'IA')),
    plano_id       BIGINT REFERENCES planos (id),                 -- si vino de Drive
    subida_por     TEXT,
    aprobada_en    TIMESTAMPTZ,
    aprobada_por   TEXT,
    creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (clave, version),
    CONSTRAINT aprobada_con_firma CHECK (estado <> 'APROBADA' OR aprobada_en IS NOT NULL)
);
-- Solo una aprobada por clave
CREATE UNIQUE INDEX uq_matriz_ingenieria_aprobada ON matrices_ingenieria (clave) WHERE estado = 'APROBADA';
CREATE INDEX idx_matrices_ingenieria_estado ON matrices_ingenieria (estado);
SELECT auditar('matrices_ingenieria');

-- Estados: NUEVO → LIBERADO ("En producción") → TERMINADO · CANCELADO. "Atrasado" se calcula (entrega < hoy).
CREATE TABLE pedidos (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    numero          TEXT   NOT NULL CHECK (btrim(numero) <> ''),
    cliente         TEXT,
    cliente_final   TEXT,
    referencia      TEXT,
    elaborado_por   TEXT,
    observaciones   TEXT,
    fecha           DATE,
    entrega         DATE,                                          -- NULL = "Sin fecha"
    estado          TEXT   NOT NULL DEFAULT 'NUEVO' CHECK (estado IN ('NUEVO', 'LIBERADO', 'TERMINADO', 'CANCELADO')),
    orden           TEXT   UNIQUE,                                 -- OP-3511-01, al liberar
    foto            JSONB,                                         -- todo lo que salió al liberar (piezas, áreas, horas)
    horas           NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (horas >= 0),
    archivo         TEXT,
    metodo          TEXT,                                          -- qué lector lo leyó (plantilla o ia)
    avisos          JSONB  NOT NULL DEFAULT '[]',
    liberado_en     TIMESTAMPTZ,
    liberado_por    TEXT,
    terminado_en    TIMESTAMPTZ,
    terminado_por   TEXT,
    creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
    actualizado_en  TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT liberado_con_orden CHECK (estado IN ('NUEVO', 'CANCELADO') OR (orden IS NOT NULL AND foto IS NOT NULL))
);
CREATE INDEX idx_pedidos_estado ON pedidos (estado);
CREATE INDEX idx_pedidos_numero ON pedidos (numero);
SELECT auditar('pedidos');

CREATE TABLE pedido_partidas (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    pedido_id    BIGINT NOT NULL REFERENCES pedidos (id) ON DELETE CASCADE,
    clave        TEXT   NOT NULL,
    descripcion  TEXT   NOT NULL DEFAULT '',
    unidad       TEXT,
    cantidad     INT    NOT NULL CHECK (cantidad > 0),
    matriz_id    BIGINT REFERENCES matrices_ingenieria (id),      -- la aprobada de esa clave (al liberar queda fija)
    orden        INT    NOT NULL DEFAULT 0
);
CREATE INDEX idx_pedido_partidas_pedido ON pedido_partidas (pedido_id);
CREATE INDEX idx_pedido_partidas_clave ON pedido_partidas (clave);
SELECT auditar('pedido_partidas');

-- v0.7 §5: minutos por pieza (se guardan en segundos). Tubo = corte 0.62 + barrenado 2.38 + acabados 1.29 = 4.29
UPDATE procesos SET segundos_por_pieza = 257.40 WHERE clave = 'TUBO';
UPDATE procesos SET segundos_por_pieza = 48.00  WHERE clave = 'LASER';
UPDATE procesos SET segundos_por_pieza = 50.40  WHERE clave = 'LAMINA';
UPDATE procesos SET segundos_por_pieza = 60.00  WHERE clave = 'TROQUEL';
UPDATE procesos SET segundos_por_pieza = 85.80  WHERE clave = 'DOBLEZ';
UPDATE procesos SET segundos_por_pieza = 108.00 WHERE clave = 'ALAMBRON';
INSERT INTO procesos (clave, nombre, segundos_por_pieza, color, orden)
VALUES ('SOLDAR', 'Soldar', 247.20, '#71717a', 7)
ON CONFLICT (clave) DO NOTHING;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS pedido_partidas;
DROP TABLE IF EXISTS pedidos;
DROP TABLE IF EXISTS matrices_ingenieria;
-- Regresa los tiempos que traía la v0.6 (Soldar se queda: puede tener piezas ligadas)
UPDATE procesos SET segundos_por_pieza = NULL WHERE clave IN ('TUBO', 'LASER', 'ALAMBRON');
UPDATE procesos SET segundos_por_pieza = 40.2 WHERE clave = 'LAMINA';
UPDATE procesos SET segundos_por_pieza = 15.7 WHERE clave = 'TROQUEL';
UPDATE procesos SET segundos_por_pieza = 68.2 WHERE clave = 'DOBLEZ';
SQL);
    }
};
