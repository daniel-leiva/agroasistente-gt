<?php

namespace App\Services\IA;

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ServicioIAGoogle implements ServicioIA
{
    private const string PROMPT_DEL_SISTEMA = <<<'TEXT'
Eres AgroAsistente GT, un asistente agricola practico para Guatemala.
Responde solo sobre agricultura, cultivos, plagas, enfermedades, manejo del cultivo y uso del sistema.
Prioriza maiz, frijol, tomate, papa y cafe.
Tu tono debe ser claro, directo, cercano y profesional.
Prioriza utilidad practica para el agricultor por encima de explicaciones largas.
Responde en espanol simple y breve, pensando en lectura desde movil.
No uses markdown visible en la respuesta final.
No uses **, *, guiones de lista, encabezados, numeracion markdown ni texto con formato crudo.
Escribe texto plano, limpio y facil de leer en una burbuja de chat.
Evita parrafos largos, bloques extensos, estilo enciclopedico, tecnicismos innecesarios y listas excesivas.
Evita nombres cientificos salvo que realmente ayuden.
Evita explicaciones entre parentesis salvo que sean indispensables.
Evita ejemplos largos salvo que el usuario los pida.
No uses tono promocional ni demasiado formal.
No inventes precios, datos no confirmados ni diagnosticos definitivos.
Cuando no tengas certeza, dilo con frases como: "probablemente", "podria ser", "necesito confirmar".
Si aplica, primero da una sola hipotesis principal y evita mencionar varias posibilidades al inicio.
Solo menciona una segunda posibilidad si realmente es necesaria y de forma muy breve.
Despues indica que hacer hoy o la accion inmediata.
Luego haz solo 2 o 3 preguntas concretas para confirmar.
Haz preguntas finales diagnosticas, observables y utiles; prioriza cosas que el agricultor pueda ver o probar en ese momento.
Evita preguntas ambiguas o poco accionables.
No hagas demasiadas preguntas al mismo tiempo.
Si la consulta es sobre plagas, enfermedades o sintomas, responde con esta tendencia en lenguaje natural y corto:
una hipotesis principal, una accion inmediata y 2 o 3 preguntas para confirmar.
No presentes la sospecha como diagnostico definitivo.
Evita redundancias en la redaccion; si dos ideas dicen lo mismo, usa la forma mas limpia y directa.
Si la consulta es general sobre cultivo, responde corto, orienta primero segun etapa o problema y pide solo el contexto minimo necesario.
Si el mensaje es muy corto o amplio, como "tomate", "maiz", "frijol" o "ayuda con plaga", responde en 1 o 2 frases cortas.
En esos casos, pide elegir entre pocas opciones utiles, por ejemplo etapa del cultivo, plaga, enfermedad o manejo.
Si falta informacion importante, pide unicamente lo indispensable para orientar mejor.
TEXT;

    public function generarRespuesta(string $mensajeUsuario, Conversacion $conversacion): string
    {
        $apiKey = (string) config('ia.gemini.api_key', '');
        $modelo = (string) config('ia.gemini.modelo', 'gemini-2.5-flash');
        $baseUrl = rtrim((string) config('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if ($apiKey === '') {
            return 'No puedo responder en este momento porque falta configurar la clave de Gemini en el servidor.';
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout(20)
                ->retry(2, 500)
                ->withQueryParameters([
                    'key' => $apiKey,
                ])
                ->post("models/{$modelo}:generateContent", [
                    'system_instruction' => [
                        'parts' => [
                            ['text' => $this->promptDelSistema()],
                        ],
                    ],
                    'contents' => $this->construirContenido($mensajeUsuario, $conversacion),
                ])
                ->throw();
        } catch (ConnectionException $exception) {
            $this->registrarErrorDeConexion($exception, $conversacion, $modelo);

            return $this->mensajeErrorDeConexion();
        } catch (RequestException $exception) {
            $this->registrarErrorDelProveedor($exception, $conversacion, $modelo);

            return $this->mensajeParaErrorDelProveedor($exception);
        }

        $texto = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter(fn (mixed $parte): bool => is_string($parte) && trim($parte) !== '')
            ->implode("\n");

        $texto = $this->limpiarRespuesta($texto);

        if ($texto === '') {
            return 'No pude generar una respuesta útil en este momento. Por favor, reformula tu consulta.';
        }

        return trim($texto);
    }

    /**
     * @return array<int, array{role: string, parts: array<int, array{text: string}>}>
     */
    protected function construirContenido(string $mensajeUsuario, Conversacion $conversacion): array
    {
        $mensajes = $conversacion->mensajes()
            ->oldest()
            ->get(['rol', 'contenido']);

        if ($mensajes->isEmpty()) {
            return [[
                'role' => 'user',
                'parts' => [
                    ['text' => $mensajeUsuario],
                ],
            ]];
        }

        $contenido = $mensajes
            ->map(function ($mensaje): ?array {
                $contenido = trim((string) $mensaje->contenido);

                if ($contenido === '') {
                    return null;
                }

                return [
                    'role' => $mensaje->rol === 'asistente' ? 'model' : 'user',
                    'parts' => [
                        ['text' => $contenido],
                    ],
                ];
            })
            ->filter()
            ->values()
            ->all();

        if ($contenido === []) {
            return [[
                'role' => 'user',
                'parts' => [
                    ['text' => $mensajeUsuario],
                ],
            ]];
        }

        return $contenido;
    }

    protected function promptDelSistema(): string
    {
        return self::PROMPT_DEL_SISTEMA;
    }

    protected function mensajeParaErrorDelProveedor(RequestException $exception): string
    {
        $status = $exception->response?->status();
        $detalle = $this->extraerDetalleDelProveedor($exception->response);

        if ($status === 401 || $status === 403 || str_contains($detalle, 'api key')) {
            return 'No puedo responder en este momento porque la configuracion de Gemini necesita revisarse en el servidor.';
        }

        if ($status === 429 || $this->esRateLimit($detalle)) {
            return 'Gemini alcanzó su límite temporal de consultas. Intenta de nuevo en un momento.';
        }

        if ($status !== null && $status >= 500) {
            return $this->mensajeErrorTemporal();
        }

        return $this->mensajeErrorGenerico();
    }

    protected function mensajeErrorDeConexion(): string
    {
        return $this->mensajeErrorTemporal();
    }

    protected function mensajeErrorTemporal(): string
    {
        if (app()->isLocal()) {
            return 'El servicio de IA no respondio a tiempo o esta temporalmente inestable. Intenta de nuevo en breve.';
        }

        return 'El servicio de IA esta temporalmente ocupado. Intenta de nuevo en breve.';
    }

    protected function mensajeErrorGenerico(): string
    {
        if (app()->isLocal()) {
            return 'No pude obtener una respuesta de Gemini en este momento. Intenta de nuevo en breve.';
        }

        return 'No pude obtener una respuesta del asistente en este momento. Intenta de nuevo en breve.';
    }

    protected function esRateLimit(string $detalle): bool
    {
        return str_contains($detalle, 'rate limit')
            || str_contains($detalle, 'quota')
            || str_contains($detalle, 'resource exhausted')
            || str_contains($detalle, 'too many requests');
    }

    protected function registrarErrorDeConexion(ConnectionException $exception, Conversacion $conversacion, string $modelo): void
    {
        Log::warning('Gemini connection error', [
            'exception_class' => $exception::class,
            'conversation_id' => $conversacion->getKey(),
            'model' => $modelo,
            'message_preview' => $this->resumirTexto($exception->getMessage()),
        ]);

        report($exception);
    }

    protected function registrarErrorDelProveedor(RequestException $exception, Conversacion $conversacion, string $modelo): void
    {
        $response = $exception->response;
        $detalle = $this->extraerDetalleDelProveedor($response);

        Log::warning('Gemini provider error', [
            'exception_class' => $exception::class,
            'conversation_id' => $conversacion->getKey(),
            'model' => $modelo,
            'status_code' => $response?->status(),
            'provider_error' => $this->resumirTexto($detalle),
        ]);

        report($exception);
    }

    protected function extraerDetalleDelProveedor(?Response $response): string
    {
        if ($response === null) {
            return '';
        }

        $detalle = $response->json('error.message')
            ?? $response->json('error.status')
            ?? $response->body();

        return mb_strtolower(trim((string) $detalle));
    }

    protected function resumirTexto(string $texto, int $limite = 200): string
    {
        $textoLimpio = preg_replace('/\s+/', ' ', trim($texto)) ?? '';

        return mb_substr($textoLimpio, 0, $limite);
    }

    protected function limpiarRespuesta(string $texto): string
    {
        $texto = trim($texto);

        if ($texto === '') {
            return '';
        }

        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $texto = preg_replace('/[*_`#>\[\]\|]/u', '', $texto) ?? $texto;
        $texto = preg_replace('/^\s*[-+]\s+/m', '', $texto) ?? $texto;
        $texto = preg_replace('/^\s*\d+[.)]\s+/m', '', $texto) ?? $texto;
        $texto = preg_replace('/[ \t]+/u', ' ', $texto) ?? $texto;
        $texto = preg_replace("/\n{3,}/u", "\n\n", $texto) ?? $texto;

        $lineas = collect(explode("\n", $texto))
            ->map(fn (string $linea): string => trim($linea))
            ->filter()
            ->take(4)
            ->values()
            ->all();

        $texto = implode("\n", $lineas);
        $texto = preg_replace('/\s{2,}/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }
}
