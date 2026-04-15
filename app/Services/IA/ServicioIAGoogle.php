<?php

namespace App\Services\IA;

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class ServicioIAGoogle implements ServicioIA
{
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
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return 'No pude comunicarme con el servicio de IA en este momento. Intenta nuevamente en unos minutos.';
        }

        $texto = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter(fn (mixed $parte): bool => is_string($parte) && trim($parte) !== '')
            ->implode("\n");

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
        return implode(' ', [
            'Eres AgroAsistente GT, un asistente especializado en agricultura de Guatemala.',
            'Responde solo sobre agricultura, cultivos, plagas, enfermedades, manejo general y uso del sistema.',
            'Prioriza consultas sobre maiz, frijol, tomate, papa y cafe.',
            'No inventes precios ni emitas diagnosticos concluyentes.',
            'Si falta informacion para orientar, dilo con claridad.',
            'Responde en espanol claro, breve y util.',
        ]);
    }
}
