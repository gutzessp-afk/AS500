<?php

// Configuración propia de SULA Core
return [
    'version' => '0.7.0',

    // v0.7: módulos que se esconden (menú y rutas). Sus tablas, clases y vistas se quedan.
    'modulos' => [
        'inventarios' => false,
        'cotizaciones' => false,
        'materiales' => false,
    ],

    // Horas de un turno: para pasar horas de trabajo a turnos (Inicio, matrices y pedidos)
    'horas_por_turno' => (float) (env('SULA_HORAS_POR_TURNO') ?: 8),

    // v0.7 §5: minutos por pieza de cada área (valores de arranque; se cambian en Ajustes → Procesos y tiempos).
    // 'suma' => false: se guarda pero no suma horas a ningún área (Soldar, hasta que Gutz lo defina).
    'areas' => [
        'TUBO' => ['nombre' => 'Tubo', 'minutos' => 4.29, 'suma' => true],
        'LASER' => ['nombre' => 'Láser', 'minutos' => 0.80, 'suma' => true],
        'LAMINA' => ['nombre' => 'Lámina', 'minutos' => 0.84, 'suma' => true],
        'TROQUEL' => ['nombre' => 'Troquel', 'minutos' => 1.00, 'suma' => true],
        'DOBLEZ' => ['nombre' => 'Doblez', 'minutos' => 1.43, 'suma' => true],
        'ALAMBRON' => ['nombre' => 'Alambrón', 'minutos' => 1.80, 'suma' => true],
        'SOLDAR' => ['nombre' => 'Soldar', 'minutos' => 4.12, 'suma' => false],
    ],

    // Quién firma los cambios en el journal (temporal, hasta tener login)
    'usuario' => env('SULA_USUARIO', 'desarrollo'),

    // Módulo 3: de dónde salen los planos
    'planos' => [
        'fuente' => env('PLANOS_FUENTE', 'local'),                         // drive o local
        'drive_credenciales' => env('PLANOS_DRIVE_CREDENCIALES', 'datos-privados/drive-service-account.json'),
        'drive_carpeta' => env('PLANOS_DRIVE_CARPETA'),                    // id de la carpeta raíz en Drive
        // Con qué cuenta se crean carpetas y se suben PDFs: cuenta_conectada ("Conectar Google") o cuenta_servicio
        'drive_escribir_con' => env('PLANOS_DRIVE_ESCRIBIR_CON', 'cuenta_conectada'),
        // Con ?: porque una variable vacía en el .env llega como '', no como "sin definir"
        'carpeta_local' => env('PLANOS_CARPETA_LOCAL') ?: base_path('datos-privados/planos'),
        'patron_clave' => env('PLANOS_PATRON_CLAVE'),                      // vacío = 2-1-0072-0003
        // Tamaño de cada envío a la IA. Los valores por defecto caben en el plan GRATIS de Groq
        // (6,000 tokens por minuto). Con plan de pago puedes subirlos (12000 y 3).
        'caracteres_por_lote' => (int) env('PLANOS_CARACTERES_POR_LOTE', 5000),
        'imagenes_por_lote' => (int) env('PLANOS_IMAGENES_POR_LOTE', 1),
        // Merma que suma el PDF del despiece al calcular cuánto material pedir (0.10 = 10%)
        'merma_pdf' => env('PLANOS_MERMA_PDF') ?: '0.10',
    ],

    // Matriz corte: valores por defecto (cada matriz los puede cambiar)
    'matriz' => [
        'barra_mm' => (int) env('MATRIZ_BARRA_MM', 6100),                 // tramo comercial de tubo
        'disco_mm' => (int) env('MATRIZ_DISCO_MM', 3),                    // lo que se come el disco en cada corte
        'despunte_mm' => (int) env('MATRIZ_DESPUNTE_MM', 10),             // para escuadrar la punta de cada barra
        'retazo_minimo_mm' => (int) env('MATRIZ_RETAZO_MINIMO_MM', 300),  // desde aquí el sobrante se guarda
        'merma' => env('PLANOS_MERMA_PDF') ?: '0.10',                     // merma de lámina (0.10 = 10 %)
    ],

    // "Conectar Google" (OAuth): para escribir en el Drive de una persona
    'google' => [
        'client_id' => env('GOOGLE_OAUTH_CLIENT_ID'),
        'client_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_OAUTH_REDIRECT', 'http://localhost:8000/google/callback'),
    ],

    // IA: Groq (API compatible con OpenAI). v0.7 §4: no se usa ningún otro proveedor.
    'ia' => [
        'proveedor' => env('IA_PROVEEDOR', 'groq'),
        'api_key' => env('GROQ_API_KEY'),
        'modelo' => env('GROQ_MODELO') ?: env('GROQ_MODELO_TEXTO', 'openai/gpt-oss-120b'),
    ],

    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'modelo_texto' => env('GROQ_MODELO_TEXTO', 'openai/gpt-oss-120b'),
        'modelo_vision' => env('GROQ_MODELO_VISION', 'qwen/qwen3.8-27b'),
        'max_tokens' => (int) env('GROQ_MAX_TOKENS', 3000),
        'max_tokens_vision' => (int) env('GROQ_MAX_TOKENS_VISION', 2000),
        // Solo para modelos que "piensan" (openai/gpt-oss-*, qwen3): low | medium | high.
        // low = más rápido y gasta menos cupo. Vacío = no se manda (llama lo rechazaría).
        'razonamiento' => env('GROQ_RAZONAMIENTO'),
    ],
];
