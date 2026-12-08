<?php

namespace App\Planos;

use App\Jobs\DespieceAutomaticoJob;
use App\Models\Configuracion;
use App\Models\Despiece;
use App\Models\Plano;

/**
 * Despiece automático: el sistema saca solo el despiece de TODOS los planos que no tienen,
 * uno por uno y en segundo plano, para que al abrir un plano ya esté listo.
 *
 *   - Se prende/pausa desde Producción o con  php artisan sula:despiece-auto [--pausar]
 *   - Primero SIN IA (gratis e instantáneo): copia la revisión aprobada del mismo plano, o lee sus tablas
 *     de partes y su cuadro de datos (LectorSinIa).
 *   - Solo si el plano no trae nada legible y está permitido ("usar IA"), lo lee la IA.
 *     Si se acaba el cupo del DÍA de Groq, espera y vuelve a intentar cada hora.
 *   - Los planos nuevos que traiga "Actualizar desde Drive" entran solos a la fila.
 *   - Lo que la IA lea queda EN REVISIÓN: una persona lo revisa y lo aprueba, como siempre.
 */
class DespieceAutomatico
{
    public const COLA = 'despieces';   // cola de baja prioridad: lo que pide una persona va primero

    public static function activo(): bool
    {
        return Configuracion::valor('despiece_auto') === '1';
    }

    /** ¿Se permite usar la IA cuando un plano no trae tablas legibles? (apagado por defecto: cuesta cupo de Groq) */
    public static function usaIa(): bool
    {
        return Configuracion::valor('despiece_auto_ia') === '1';
    }

    public static function permitirIa(bool $si): void
    {
        self::guardar('despiece_auto_ia', $si ? '1' : '0', 'Despiece automático: usar IA si el plano no trae tablas (1 = sí)');
    }

    public static function activar(): void
    {
        self::guardar('despiece_auto', '1', 'Despiece automático de todos los planos (1 = prendido)');
        self::avisar(null);
        DespieceAutomaticoJob::dispatch()->onQueue(self::COLA);
    }

    public static function pausar(): void
    {
        self::guardar('despiece_auto', '0', 'Despiece automático de todos los planos (1 = prendido)');
    }

    /** Si está prendido, despierta la fila (por ejemplo después de sincronizar y traer planos nuevos). */
    public static function despertar(): void
    {
        if (self::activo()) {
            DespieceAutomaticoJob::dispatch()->onQueue(self::COLA);
        }
    }

    /** El siguiente plano que todavía no tiene ningún despiece. */
    public static function siguiente(): ?Plano
    {
        return Plano::where('activo', true)->whereDoesntHave('despieces')->orderBy('id')->first();
    }

    public static function pendientes(): int
    {
        return Plano::where('activo', true)->whereDoesntHave('despieces')->count();
    }

    /** Para la pantalla: prendido, pendientes, plano en curso y último aviso. */
    public static function estado(?int $pendientes = null): array
    {
        $enCurso = Despiece::with('plano')->where('estado', 'LEYENDO')->orderByDesc('id')->first();

        return [
            'activo' => self::activo(),
            'pendientes' => $pendientes ?? self::pendientes(),
            'en_curso' => $enCurso,
            'aviso' => Configuracion::valor('despiece_auto_aviso'),
            'usa_ia' => self::usaIa(),
        ];
    }

    public static function avisar(?string $mensaje): void
    {
        self::guardar('despiece_auto_aviso', (string) $mensaje, 'Último aviso del despiece automático');
    }

    private static function guardar(string $clave, string $valor, string $descripcion): void
    {
        Configuracion::updateOrCreate(['clave' => $clave], ['valor' => $valor, 'descripcion' => $descripcion]);
    }
}
