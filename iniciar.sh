#!/usr/bin/env bash
# =====================================================================
#  AS500 / SULA Core — prende TODO con un solo comando:
#    1. el servidor web      → http://localhost:8000
#    2. el proceso de fondo  → lee los planos con la IA (despiece)
#  Uso:      ./iniciar.sh
#  Apagar:   Ctrl+C (apaga los dos)
#
#  Sin el proceso de fondo el despiece se queda "En la fila…" para siempre.
#  Se usa queue:listen (no queue:work): vuelve a leer el código en cada
#  trabajo, así no hay que reiniciarlo cuando cambias algo.
# =====================================================================
set -uo pipefail
cd "$(dirname "$0")"

# Todo va dentro de main(): bash lee la función COMPLETA antes de ejecutarla.
# Así, si alguien edita este archivo mientras está prendido, al apagar no truena
# (sin esto bash sigue leyendo el archivo nuevo a la mitad y marca errores raros).
main() {

    # La base de datos vive en Neon (PostgreSQL, compartida con el equipo).
    # Este script NUNCA migra Neon: solo avisa si hay migraciones pendientes.
    # Las migraciones las corre una persona a mano (primero en su rama de pruebas).
    if ! php artisan db:show >/dev/null 2>&1; then
        echo "✗ No hay conexión con la base de datos (Neon)."
        echo "  Revisa DB_HOST, DB_USERNAME, DB_PASSWORD y DB_SSLMODE en el .env y corre 'php artisan db:show'."
        exit 1
    fi
    if php artisan migrate:status 2>/dev/null | grep -q "Pending"; then
        echo "⚠ Hay migraciones pendientes en la base de datos. No se corrieron solas."
        echo "  Revísalas con: php artisan migrate:status"
    fi

    # La cola SÍ es local (database/cola.sqlite): se crea si falta y se preparan sus tablas
    [ -f database/cola.sqlite ] || touch database/cola.sqlite
    if ! php artisan migrate --database=cola --path=database/migrations/0001_01_01_000002_create_jobs_table.php --force >/dev/null 2>&1; then
        echo "✗ No se pudo preparar la cola local (database/cola.sqlite)."
        echo "  Corre: php artisan migrate --database=cola --path=database/migrations/0001_01_01_000002_create_jobs_table.php"
        exit 1
    fi

    # DB_QUEUE_RETRY_AFTER debe ser mayor que el tiempo máximo del despiece (1800 s)
    RETRY=$(grep -E '^DB_QUEUE_RETRY_AFTER=' .env | cut -d= -f2)
    if ! [[ "${RETRY}" =~ ^[0-9]+$ ]] || [ "${RETRY}" -le 1800 ]; then
        echo "⚠ En el .env pon DB_QUEUE_RETRY_AFTER=2000 (ahora: ${RETRY:-sin valor})."
        echo "  Si no, un despiece largo se marca como fallido mientras todavía corre."
    fi

    php artisan optimize:clear >/dev/null

    # localhost (no 127.0.0.1): "Conectar Google" guarda la sesión con ese nombre
    php artisan serve --host=localhost --port=8000 --no-reload &
    WEB=$!
    # Primero lo que pide una persona (default); luego el despiece automático (despieces)
    php artisan queue:listen --queue=default,despieces --timeout=1800 --tries=1 &
    COLA=$!

    apagar() {
        kill "$WEB" "$COLA" 2>/dev/null
        wait 2>/dev/null
        echo ""
        echo "AS500 apagado."
    }
    trap apagar INT TERM

    echo ""
    echo "✓ AS500 prendido en http://localhost:8000  ·  proceso de fondo listo para despieces"
    echo "  Ctrl+C para apagar."
    echo ""
    wait
}

main "$@"
exit
