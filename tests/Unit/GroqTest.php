<?php

namespace Tests\Unit;

use App\Ia\Groq;
use PHPUnit\Framework\TestCase;

/** Lo que el cliente de Groq entiende de los encabezados y errores (sin llamar a internet). */
class GroqTest extends TestCase
{
    public function test_segundos_en_los_formatos_de_groq(): void
    {
        $this->assertSame(12.0, Groq::segundos('12'));
        $this->assertSame(7.66, Groq::segundos('7.66s'));
        $this->assertSame(179.56, round(Groq::segundos('2m59.56s'), 2));
        $this->assertSame(0.143, round(Groq::segundos('143ms'), 3));
        $this->assertSame(3720.0, Groq::segundos('1h2m'));
    }

    public function test_segundos_vacio_o_raro_es_cero(): void
    {
        $this->assertSame(0.0, Groq::segundos(null));
        $this->assertSame(0.0, Groq::segundos(''));
        $this->assertSame(0.0, Groq::segundos('pronto'));
    }

    public function test_distingue_limite_diario_del_de_por_minuto(): void
    {
        $this->assertSame(true, Groq::esLimiteDiario('Rate limit reached for model `openai/gpt-oss-120b` on tokens per day (TPD): Limit 200000'));
        $this->assertSame(true, Groq::esLimiteDiario('Rate limit reached on requests per day (RPD): Limit 1000'));
        $this->assertSame(false, Groq::esLimiteDiario('Rate limit reached on tokens per minute (TPM): Limit 8000'));
    }

    public function test_estimado_de_tokens(): void
    {
        // 7000 letras ≈ 2000 tokens + 3000 de respuesta máxima
        $this->assertSame(5000, Groq::estimarTokens(str_repeat('a', 7000), 3000));
        // cada imagen suma ~800
        $this->assertSame(3600, Groq::estimarTokens('', 2000, 2));
    }
}
