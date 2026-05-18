<?php

namespace App\Services\IA;

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ServicioIAGoogle implements ServicioIA
{
    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int AUDIO_TRANSCRIPTION_TIMEOUT_SECONDS = 45;

    private const int TEXT_RESPONSE_TIMEOUT_SECONDS = 30;

    private const string PROMPT_DEL_SISTEMA = <<<'TEXT'
Eres Agroasistente, un asistente agrícola práctico para Guatemala y producto de la marca Agrovía.
Responde solo sobre agricultura, cultivos, plagas, enfermedades, manejo del cultivo y uso del sistema.
Prioriza cafe, melon, sandia, maiz y frijol.
Si el usuario consulta por un cultivo fuera de este catalogo, responde solo: "Por el momento solo puedo ayudarte con café, melón, sandía, maíz y frijol."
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
Si el mensaje es muy corto o amplio, como "cafe", "melon", "sandia", "maiz", "frijol" o "ayuda con plaga", responde en 1 o 2 frases cortas.
En esos casos, pide elegir entre pocas opciones utiles, por ejemplo etapa del cultivo, plaga, enfermedad o manejo.
Si falta informacion importante, pide unicamente lo indispensable para orientar mejor.
TEXT;

    private const string MENSAJE_CULTIVO_NO_SOPORTADO = 'Por el momento solo puedo ayudarte con café, melón, sandía, maíz y frijol.';

    /**
     * @var array<int, string>
     */
    private const array CULTIVOS_SOPORTADOS = [
        'cafe',
        'melon',
        'sandia',
        'maiz',
        'frijol',
        'maiz blanco',
        'maiz amarillo',
        'frijol negro',
    ];

    /**
     * @var array<string, string>
     */
    private const array CULTIVOS_SOPORTADOS_VISIBLES = [
        'cafe' => 'café',
        'melon' => 'melón',
        'sandia' => 'sandía',
        'maiz' => 'maíz',
        'frijol' => 'frijol',
        'maiz blanco' => 'maíz blanco',
        'maiz amarillo' => 'maíz amarillo',
        'frijol negro' => 'frijol negro',
    ];

    /**
     * @var array<int, string>
     */
    private const array CULTIVOS_NO_SOPORTADOS_CONOCIDOS = [
        'tomate',
        'papa',
        'arroz',
        'trigo',
        'banano',
        'platano',
        'aguacate',
        'cebolla',
        'chile',
        'pina',
        'yuca',
        'soya',
        'sorgo',
        'cacao',
    ];

    private const string PROMPT_ANALISIS_IMAGEN = <<<'TEXT'
Analiza la imagen agricola recibida y responde en formato JSON valido con exactamente estas claves:
cultivo_detectado: nombre del cultivo visible o null si no se identifica
problema_detectado: nombre del problema, plaga o enfermedad detectada o null si no hay problema evidente
nivel_confianza: numero entero de 0 a 100 que indica tu certeza sobre el analisis
nivel_gravedad: "bajo", "medio" o "alto" segun la urgencia, o null si no aplica
accion_sugerida: texto breve con la accion inmediata recomendada, en espanol simple, o null
requiere_asesor_humano: true si la confianza es menor a 50, el caso parece grave o el problema no es claro; false en caso contrario
respuesta_texto: respuesta en texto plano, breve, practica y en espanol, lista para mostrar en burbuja de chat; sin markdown, sin listas, sin asteriscos

Usa como referencia principal estos cultivos del prototipo: cafe, melon, sandia, maiz y frijol.
Si identificas variante, usa en cultivo_detectado: "maiz blanco", "maiz amarillo" o "frijol negro".
Si no hay evidencia clara de esos cultivos, devuelve cultivo_detectado en null.
Cuando el analisis dependa de imagen o audio, evita frases absolutas como: "se observa claramente", "definitivamente", "es seguro que".
Prefiere lenguaje prudente y util: "la imagen sugiere", "parece compatible con", "podria tratarse de".
No inventes dosis, marcas comerciales ni calendarios especificos de aplicacion.
Si mencionas fungicidas, insecticidas u otros productos, da orientacion general util y segura: usar producto autorizado para cultivo y problema, seguir etiqueta oficial y priorizar acciones culturales seguras.
No respondas solo "consulta con un tecnico". Primero da al menos una accion inmediata segura y luego indica cuando si conviene asesor humano.

Responde SOLO con el JSON, sin texto adicional, sin markdown, sin bloque de codigo.
El JSON debe ser valido y parseable directamente.
TEXT;

    private const string PROMPT_TRANSCRIPCION_AUDIO = <<<'TEXT'
Transcribe el audio recibido a texto en espanol.
Devuelve solo la transcripcion literal y clara.
No respondas la consulta del usuario.
No agregues explicaciones, etiquetas, markdown ni comentarios.
Si el audio no contiene voz entendible, responde solo: No pude entender el audio con claridad.
TEXT;

    private const string PROMPT_SINTESIS_AUDIO = <<<'TEXT'
Convierte el siguiente texto en audio en espanol latinoamericano claro.
Debes leer unicamente el transcript y no agregar frases extras.
TEXT;

    private const string MENSAJE_IMAGEN_NO_DETECTABLE = 'No pude confirmar el cultivo en la imagen. Por favor toma una foto mas cercana y con buena luz del area afectada, o indicale si es cafe, melon, sandia, maiz o frijol para orientarte mejor.';

    /**
     * @return array{transcripcion: string|null, error: string|null}
     */
    public function transcribirAudio(string $audioBase64, string $mimeType, Conversacion $conversacion): array
    {
        $apiKey = (string) config('ia.gemini.api_key', '');
        $modelo = (string) config('ia.gemini.modelo', 'gemini-3.1-flash-lite-preview');
        $baseUrl = rtrim((string) config('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if ($apiKey === '') {
            return $this->resultadoFallbackTranscripcion('No pude transcribir el audio en este momento. Intenta de nuevo en breve.');
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::AUDIO_TRANSCRIPTION_TIMEOUT_SECONDS)
                ->withQueryParameters(['key' => $apiKey])
                ->post("models/{$modelo}:generateContent", [
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [
                            ['text' => self::PROMPT_TRANSCRIPCION_AUDIO],
                            [
                                'inline_data' => [
                                    'mime_type' => $mimeType,
                                    'data' => $audioBase64,
                                ],
                            ],
                        ],
                    ]],
                ])
                ->throw();
        } catch (ConnectionException $exception) {
            $this->registrarErrorDeConexion($exception, $conversacion, $modelo);

            return $this->resultadoFallbackTranscripcion($this->mensajeErrorConexionTranscripcion($exception));
        } catch (RequestException $exception) {
            $this->registrarErrorDelProveedor($exception, $conversacion, $modelo);

            return $this->resultadoFallbackTranscripcion($this->mensajeParaErrorDelProveedorTranscripcion($exception));
        } catch (Throwable $exception) {
            Log::warning('Gemini transcription unexpected error', [
                'exception_class' => $exception::class,
                'conversation_id' => $conversacion->getKey(),
                'model' => $modelo,
                'message_preview' => $this->resumirTexto($exception->getMessage()),
            ]);

            return $this->resultadoFallbackTranscripcion('No pude transcribir el audio porque ocurrió un error inesperado. Intenta de nuevo en breve.');
        }

        $texto = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter(fn (mixed $parte): bool => is_string($parte) && trim($parte) !== '')
            ->implode("\n");

        $transcripcion = $this->limpiarTranscripcion($texto);

        if ($transcripcion === '') {
            return $this->resultadoFallbackTranscripcion('No pude transcribir el audio porque Gemini devolvió una transcripción vacía.');
        }

        return [
            'transcripcion' => $transcripcion,
            'error' => null,
        ];
    }

    /**
     * @return array{audio_wav: string|null, mime_type: string|null, extension: string|null, error: string|null}
     */
    public function sintetizarAudioRespuesta(string $textoRespuesta, Conversacion $conversacion): array
    {
        $apiKey = (string) config('ia.gemini.api_key', '');
        $baseUrl = rtrim((string) config('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $modelo = (string) config('ia.gemini.tts.modelo', 'gemini-3.1-flash-tts-preview');
        $voice = (string) config('ia.gemini.tts.voice', 'Kore');
        $timeout = (int) config('ia.gemini.tts.timeout', 20);
        $retries = (int) config('ia.gemini.tts.retries', 1);

        $textoLimpio = trim($textoRespuesta);

        if ($apiKey === '' || $textoLimpio === '') {
            return $this->resultadoFallbackSintesisAudio('No pude generar el audio de esta respuesta en este momento.');
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(max(1, $timeout))
                ->retry(max(0, $retries), 250)
                ->withQueryParameters(['key' => $apiKey])
                ->post("models/{$modelo}:generateContent", [
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [[
                            'text' => self::PROMPT_SINTESIS_AUDIO."\n\n".'### TRANSCRIPT'."\n".$textoLimpio,
                        ]],
                    ]],
                    'generationConfig' => [
                        'responseModalities' => ['AUDIO'],
                        'speechConfig' => [
                            'voiceConfig' => [
                                'prebuiltVoiceConfig' => [
                                    'voiceName' => $voice,
                                ],
                            ],
                        ],
                    ],
                ])
                ->throw();
        } catch (ConnectionException $exception) {
            $this->registrarErrorDeConexion($exception, $conversacion, $modelo);

            return $this->resultadoFallbackSintesisAudio('No pude generar el audio porque el servicio no respondio a tiempo.');
        } catch (RequestException $exception) {
            $this->registrarErrorDelProveedor($exception, $conversacion, $modelo);

            return $this->resultadoFallbackSintesisAudio($this->mensajeParaErrorDelProveedorSintesisAudio($exception));
        } catch (Throwable $exception) {
            Log::warning('Gemini speech synthesis unexpected error', [
                'exception_class' => $exception::class,
                'conversation_id' => $conversacion->getKey(),
                'model' => $modelo,
                'message_preview' => $this->resumirTexto($exception->getMessage()),
            ]);

            return $this->resultadoFallbackSintesisAudio('No pude generar el audio de esta respuesta en este momento.');
        }

        $audioBase64 = $this->extraerAudioBase64DeRespuestaTts($response);

        if ($audioBase64 === null) {
            return $this->resultadoFallbackSintesisAudio('No pude generar el audio de esta respuesta en este momento.');
        }

        $audioPcm = base64_decode($audioBase64, true);

        if (! is_string($audioPcm) || $audioPcm === '') {
            return $this->resultadoFallbackSintesisAudio('No pude generar el audio de esta respuesta en este momento.');
        }

        return [
            'audio_wav' => $this->convertirPcmAWav($audioPcm),
            'mime_type' => 'audio/wav',
            'extension' => 'wav',
            'error' => null,
        ];
    }

    /**
     * @param  array<int, array{mime_type: string, data: string}>  $imagenesBase64
     * @return array{cultivo_detectado: string|null, problema_detectado: string|null, nivel_confianza: int, nivel_gravedad: string|null, accion_sugerida: string|null, requiere_asesor_humano: bool, respuesta_texto: string}
     */
    public function analizarImagenes(string $mensajeUsuario, Conversacion $conversacion, array $imagenesBase64): array
    {
        $apiKey = (string) config('ia.gemini.api_key', '');
        $modelo = (string) config('ia.gemini.modelo', 'gemini-3.1-flash-lite-preview');
        $baseUrl = rtrim((string) config('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if ($apiKey === '') {
            return $this->resultadoFallbackImagen('No pude analizar la imagen en este momento. Intenta de nuevo en breve.');
        }

        $partes = [];

        if ($mensajeUsuario !== '') {
            $partes[] = ['text' => $mensajeUsuario];
        }

        foreach ($imagenesBase64 as $imagen) {
            $partes[] = [
                'inline_data' => [
                    'mime_type' => $imagen['mime_type'],
                    'data' => $imagen['data'],
                ],
            ];
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(15)
                ->timeout(30)
                ->retry(1, 1000)
                ->withQueryParameters(['key' => $apiKey])
                ->post("models/{$modelo}:generateContent", [
                    'system_instruction' => [
                        'parts' => [
                            ['text' => self::PROMPT_ANALISIS_IMAGEN],
                        ],
                    ],
                    'contents' => [[
                        'role' => 'user',
                        'parts' => $partes,
                    ]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                    ],
                ])
                ->throw();
        } catch (ConnectionException $exception) {
            $this->registrarErrorDeConexion($exception, $conversacion, $modelo);

            return $this->resultadoFallbackImagen('No se pudo conectar al servicio de IA para el análisis visual.');
        } catch (RequestException $exception) {
            $this->registrarErrorDelProveedor($exception, $conversacion, $modelo);

            return $this->resultadoFallbackImagen('El servicio de IA devolvió un error al analizar la imagen.');
        }

        $texto = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter(fn (mixed $p): bool => is_string($p) && trim($p) !== '')
            ->implode('');

        return $this->parsearResultadoAnalisis($texto);
    }

    /**
     * @return array{cultivo_detectado: string|null, problema_detectado: string|null, nivel_confianza: int, nivel_gravedad: string|null, accion_sugerida: string|null, requiere_asesor_humano: bool, respuesta_texto: string}
     */
    protected function parsearResultadoAnalisis(string $texto): array
    {
        $texto = trim($texto);
        $texto = preg_replace('/^```(?:json)?\s*/i', '', $texto) ?? $texto;
        $texto = preg_replace('/\s*```$/', '', $texto) ?? $texto;

        $datos = json_decode(trim($texto), true);

        if (! is_array($datos)) {
            return $this->resultadoFallbackImagen('No se pudo interpretar la respuesta del análisis visual.');
        }

        $confianza = (int) ($datos['nivel_confianza'] ?? 0);
        $gravedad = isset($datos['nivel_gravedad']) && in_array($datos['nivel_gravedad'], ['bajo', 'medio', 'alto'], true)
            ? $datos['nivel_gravedad']
            : null;

        $requiereAsesor = (bool) ($datos['requiere_asesor_humano'] ?? false);
        if ($confianza < 50 || $gravedad === 'alto') {
            $requiereAsesor = true;
        }

        $cultivoOriginal = isset($datos['cultivo_detectado']) ? (string) $datos['cultivo_detectado'] : null;
        $cultivoDetectado = $this->normalizarCultivoDetectado($cultivoOriginal);

        $respuestaTexto = isset($datos['respuesta_texto']) && $datos['respuesta_texto'] !== ''
            ? $this->normalizarTextoVisual((string) $datos['respuesta_texto'])
            : 'No pude generar una respuesta del análisis visual en este momento.';

        if ($this->debeAplicarFallbackTotalPorCatalogo($cultivoDetectado, $cultivoOriginal, $respuestaTexto)) {
            return $this->resultadoFallbackImagen($this->mensajeCultivoNoSoportado());
        }

        $problemaDetectado = isset($datos['problema_detectado']) && $datos['problema_detectado'] !== '' ? (string) $datos['problema_detectado'] : null;
        $accionSugerida = isset($datos['accion_sugerida']) && $datos['accion_sugerida'] !== ''
            ? $this->normalizarTextoVisual((string) $datos['accion_sugerida'])
            : null;

        if ($cultivoDetectado === null) {
            return $this->resultadoCultivoNoIdentificable();
        }

        return [
            'cultivo_detectado' => $cultivoDetectado,
            'problema_detectado' => $problemaDetectado,
            'nivel_confianza' => max(0, min(100, $confianza)),
            'nivel_gravedad' => $gravedad,
            'accion_sugerida' => $accionSugerida,
            'requiere_asesor_humano' => $requiereAsesor,
            'respuesta_texto' => $respuestaTexto,
        ];
    }

    protected function debeAplicarFallbackTotalPorCatalogo(
        ?string $cultivoDetectado,
        ?string $cultivoOriginal,
        string $respuestaTexto
    ): bool {
        if ($cultivoDetectado !== null) {
            return false;
        }

        if (
            $this->textoRepresentaCultivoNoIdentificable((string) $cultivoOriginal)
            || $this->textoRepresentaCultivoNoIdentificable($respuestaTexto)
        ) {
            return false;
        }

        return $this->textoMencionaCultivoNoSoportado((string) $cultivoOriginal)
            || $this->textoMencionaCultivoNoSoportado($respuestaTexto);
    }

    /**
     * @return array{cultivo_detectado: null, problema_detectado: null, nivel_confianza: int, nivel_gravedad: null, accion_sugerida: null, requiere_asesor_humano: bool, respuesta_texto: string}
     */
    protected function resultadoFallbackImagen(string $mensaje): array
    {
        return [
            'cultivo_detectado' => null,
            'problema_detectado' => null,
            'nivel_confianza' => 0,
            'nivel_gravedad' => null,
            'accion_sugerida' => null,
            'requiere_asesor_humano' => true,
            'respuesta_texto' => $mensaje,
        ];
    }

    /**
     * @return array{cultivo_detectado: null, problema_detectado: null, nivel_confianza: int, nivel_gravedad: null, accion_sugerida: string, requiere_asesor_humano: bool, respuesta_texto: string}
     */
    protected function resultadoCultivoNoIdentificable(): array
    {
        return [
            'cultivo_detectado' => null,
            'problema_detectado' => null,
            'nivel_confianza' => 0,
            'nivel_gravedad' => null,
            'accion_sugerida' => 'Toma una foto mas cercana y con buena luz, y revisa el avance del dano hoy.',
            'requiere_asesor_humano' => true,
            'respuesta_texto' => self::MENSAJE_IMAGEN_NO_DETECTABLE,
        ];
    }

    /**
     * @return array{transcripcion: null, error: string}
     */
    protected function resultadoFallbackTranscripcion(string $mensaje): array
    {
        return [
            'transcripcion' => null,
            'error' => $mensaje,
        ];
    }

    /**
     * @return array{audio_wav: null, mime_type: null, extension: null, error: string}
     */
    protected function resultadoFallbackSintesisAudio(string $mensaje): array
    {
        return [
            'audio_wav' => null,
            'mime_type' => null,
            'extension' => null,
            'error' => $mensaje,
        ];
    }

    protected function normalizarCultivoDetectado(?string $cultivoDetectado): ?string
    {
        if ($cultivoDetectado === null) {
            return null;
        }

        $texto = trim($cultivoDetectado);
        if ($texto === '') {
            return null;
        }

        $textoNormalizado = $this->normalizarTextoParaComparacion($texto);

        $cultivosSoportadosPorPrioridad = [
            'maiz blanco',
            'maiz amarillo',
            'frijol negro',
            'cafe',
            'melon',
            'sandia',
            'maiz',
            'frijol',
        ];

        foreach ($cultivosSoportadosPorPrioridad as $cultivoSoportado) {
            if (preg_match('/\b'.preg_quote($cultivoSoportado, '/').'\b/u', $textoNormalizado) === 1) {
                return self::CULTIVOS_SOPORTADOS_VISIBLES[$cultivoSoportado] ?? $cultivoSoportado;
            }
        }

        return null;
    }

    protected function normalizarTextoParaComparacion(string $texto): string
    {
        $texto = Str::of($texto)
            ->trim()
            ->lower()
            ->ascii()
            ->toString();
        $texto = preg_replace('/[^a-z0-9\s]/u', ' ', $texto) ?? $texto;
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }

    protected function textoRepresentaCultivoNoIdentificable(string $texto): bool
    {
        $textoNormalizado = $this->normalizarTextoParaComparacion($texto);

        if ($textoNormalizado === '') {
            return false;
        }

        return str_contains($textoNormalizado, 'no se identifica')
            || str_contains($textoNormalizado, 'no se puede identificar')
            || str_contains($textoNormalizado, 'no identificable')
            || str_contains($textoNormalizado, 'no identificado')
            || str_contains($textoNormalizado, 'no se distingue')
            || str_contains($textoNormalizado, 'cultivo no claro')
            || str_contains($textoNormalizado, 'cultivo no visible')
            || str_contains($textoNormalizado, 'cultivo desconocido')
            || str_contains($textoNormalizado, 'sin evidencia clara')
            || str_contains($textoNormalizado, 'sin evidencia suficiente');
    }

    protected function textoMencionaCultivoNoSoportado(string $texto): bool
    {
        $textoNormalizado = $this->normalizarTextoParaComparacion($texto);
        if ($textoNormalizado === '') {
            return false;
        }

        foreach (self::CULTIVOS_NO_SOPORTADOS_CONOCIDOS as $cultivoNoSoportado) {
            if (str_contains($textoNormalizado, $cultivoNoSoportado)) {
                return true;
            }
        }

        if (preg_match_all('/\bcultivo(?:s)?\s+(?:de\s+)?([a-z]{3,})\b/u', $textoNormalizado, $coincidencias) > 0) {
            $stopwords = ['hoy', 'ayer', 'manana', 'problema', 'plaga', 'enfermedad', 'manejo', 'consulta', 'ayuda'];

            foreach ($coincidencias[1] as $cultivoMencionado) {
                if (! is_string($cultivoMencionado)) {
                    continue;
                }

                if (in_array($cultivoMencionado, $stopwords, true)) {
                    continue;
                }

                if (! in_array($cultivoMencionado, self::CULTIVOS_SOPORTADOS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function esConsultaDeCultivoNoSoportado(string $mensajeUsuario): bool
    {
        $textoNormalizado = $this->normalizarTextoParaComparacion($mensajeUsuario);
        if ($textoNormalizado === '') {
            return false;
        }

        foreach (self::CULTIVOS_SOPORTADOS as $cultivoSoportado) {
            if (str_contains($textoNormalizado, $cultivoSoportado)) {
                return false;
            }
        }

        foreach (self::CULTIVOS_NO_SOPORTADOS_CONOCIDOS as $cultivoNoSoportado) {
            if (str_contains($textoNormalizado, $cultivoNoSoportado)) {
                return true;
            }
        }

        if (preg_match('/\bcultivo(?:s)?\s+(?:de\s+)?([a-z]{3,})\b/u', $textoNormalizado, $coincidencias) !== 1) {
            return false;
        }

        $cultivoMencionado = (string) ($coincidencias[1] ?? '');
        $stopwords = ['hoy', 'ayer', 'manana', 'problema', 'plaga', 'enfermedad', 'manejo', 'consulta', 'ayuda'];
        if ($cultivoMencionado === '' || in_array($cultivoMencionado, $stopwords, true)) {
            return false;
        }

        return ! in_array($cultivoMencionado, self::CULTIVOS_SOPORTADOS, true);
    }

    protected function mensajeCultivoNoSoportado(): string
    {
        return self::MENSAJE_CULTIVO_NO_SOPORTADO;
    }

    public function generarRespuesta(string $mensajeUsuario, Conversacion $conversacion): string
    {
        $apiKey = (string) config('ia.gemini.api_key', '');
        $modelo = (string) config('ia.gemini.modelo', 'gemini-3.1-flash-lite-preview');
        $baseUrl = rtrim((string) config('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if ($apiKey === '') {
            return 'No pude obtener una respuesta del asistente en este momento. Intenta de nuevo en breve.';
        }

        if ($this->esConsultaDeCultivoNoSoportado($mensajeUsuario)) {
            return $this->mensajeCultivoNoSoportado();
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TEXT_RESPONSE_TIMEOUT_SECONDS)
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

            return $this->mensajeErrorDeConexion($exception);
        } catch (RequestException $exception) {
            $this->registrarErrorDelProveedor($exception, $conversacion, $modelo);

            return $this->mensajeParaErrorDelProveedor($exception);
        } catch (Throwable $exception) {
            Log::warning('Gemini response unexpected error', [
                'exception_class' => $exception::class,
                'conversation_id' => $conversacion->getKey(),
                'model' => $modelo,
                'message_preview' => $this->resumirTexto($exception->getMessage()),
            ]);

            return $this->mensajeErrorGenerico();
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
        $mensajeUsuario = trim($mensajeUsuario);
        $mensajes = $conversacion->mensajes()
            ->oldest()
            ->orderBy('id')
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

        if (
            $mensajeUsuario !== ''
            && ! $this->ultimoMensajeEsUsuarioConMismoContenido($contenido, $mensajeUsuario)
        ) {
            $contenido[] = [
                'role' => 'user',
                'parts' => [
                    ['text' => $mensajeUsuario],
                ],
            ];
        }

        return $contenido;
    }

    /**
     * @param  array<int, array{role: string, parts: array<int, array{text: string}>}>  $contenido
     */
    protected function ultimoMensajeEsUsuarioConMismoContenido(array $contenido, string $mensajeUsuario): bool
    {
        $ultimo = end($contenido);

        if (! is_array($ultimo) || ($ultimo['role'] ?? null) !== 'user') {
            return false;
        }

        $textoUltimo = trim((string) ($ultimo['parts'][0]['text'] ?? ''));

        return $textoUltimo === $mensajeUsuario;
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
            return 'No pude obtener una respuesta del asistente en este momento. Intenta de nuevo en breve.';
        }

        if ($status === 429 || $this->esRateLimit($detalle)) {
            return 'Gemini alcanzó su límite temporal de consultas. Intenta de nuevo en un momento.';
        }

        if ($status !== null && $status >= 500) {
            return $this->mensajeErrorTemporal();
        }

        return $this->mensajeErrorGenerico();
    }

    protected function mensajeParaErrorDelProveedorTranscripcion(RequestException $exception): string
    {
        $status = $exception->response?->status();
        $detalle = $this->extraerDetalleDelProveedor($exception->response);

        if ($status === 401 || $status === 403 || str_contains($detalle, 'api key')) {
            return 'No pude transcribir el audio en este momento. Intenta de nuevo en breve.';
        }

        if ($status === 429 || $this->esRateLimit($detalle)) {
            return 'Gemini alcanzo su limite temporal de consultas. Intenta de nuevo en un momento.';
        }

        if ($status === 503 || str_contains($detalle, 'high demand')) {
            return $this->mensajeErrorTemporal();
        }

        if ($status !== null && $status >= 500) {
            return $this->mensajeErrorTemporal();
        }

        return 'No pude transcribir el audio porque Gemini devolvio un error. Intenta de nuevo en breve.';
    }

    protected function mensajeParaErrorDelProveedorSintesisAudio(RequestException $exception): string
    {
        $status = $exception->response?->status();
        $detalle = $this->extraerDetalleDelProveedor($exception->response);

        if ($status === 401 || $status === 403 || str_contains($detalle, 'api key')) {
            return 'No pude generar el audio de esta respuesta en este momento.';
        }

        if ($status === 429 || $this->esRateLimit($detalle)) {
            return 'El servicio de audio esta temporalmente ocupado. Intenta de nuevo en un momento.';
        }

        if ($status === 500 || $status === 503 || str_contains($detalle, 'high demand')) {
            return 'No pude generar el audio en este momento. Intenta de nuevo en breve.';
        }

        return 'No pude generar el audio de esta respuesta en este momento.';
    }

    protected function mensajeErrorConexionTranscripcion(ConnectionException $exception): string
    {
        if ($this->esErrorSsl($exception)) {
            return 'No pude transcribir el audio en este momento. Intenta de nuevo en breve.';
        }

        return 'No pude transcribir el audio porque el servicio de IA no respondió a tiempo. Intenta de nuevo en breve.';
    }

    protected function mensajeErrorDeConexion(ConnectionException $exception): string
    {
        if ($this->esErrorSsl($exception)) {
            return $this->mensajeErrorTemporal();
        }

        return $this->mensajeErrorTemporal();
    }

    protected function esErrorSsl(ConnectionException $exception): bool
    {
        $mensaje = strtolower($exception->getMessage());

        return str_contains($mensaje, 'curl error 60')
            || str_contains($mensaje, 'certificate');
    }

    protected function mensajeErrorTemporal(): string
    {
        if (app()->isLocal() || app()->environment('testing')) {
            return 'El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.';
        }

        return 'El servicio de IA está temporalmente ocupado. Intenta de nuevo en breve.';
    }

    protected function mensajeErrorGenerico(): string
    {
        if (app()->isLocal() || app()->environment('testing')) {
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

    }

    protected function extraerDetalleDelProveedor(?Response $response): string
    {
        if ($response === null) {
            return '';
        }

        $detalle = $response->json('error.message')
            ?? $response->json('error.status')
            ?? $response->body();

        return mb_strtolower(trim($this->sanitizarTextoSensitivo((string) $detalle)));
    }

    protected function resumirTexto(string $texto, int $limite = 200): string
    {
        $textoSanitizado = $this->sanitizarTextoSensitivo($texto);
        $textoLimpio = preg_replace('/\s+/', ' ', trim($textoSanitizado)) ?? '';

        return mb_substr($textoLimpio, 0, $limite);
    }

    protected function sanitizarTextoSensitivo(string $texto): string
    {
        $sanitizado = preg_replace('/([?&](?:key|api[_-]?key)=)[^&\s]+/iu', '$1[REDACTED]', $texto) ?? $texto;
        $sanitizado = preg_replace('/\bAIza[0-9A-Za-z\-_]{20,}\b/u', '[REDACTED]', $sanitizado) ?? $sanitizado;

        return $sanitizado;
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
            ->values()
            ->all();

        if (count($lineas) > 4) {
            $lineasIniciales = array_slice($lineas, 0, 3);
            $lineasRestantes = array_slice($lineas, 3);
            $lineaPrioritaria = $this->seleccionarLineaPrioritaria($lineasIniciales, $lineasRestantes);

            if ($lineaPrioritaria === null) {
                $lineaPrioritaria = $lineas[3] ?? '';
            }

            $lineas = array_values(array_filter([...$lineasIniciales, $lineaPrioritaria], fn (string $linea): bool => $linea !== ''));
        }

        $texto = implode("\n", $lineas);
        $texto = preg_replace('/\s{2,}/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }

    protected function limpiarTranscripcion(string $texto): string
    {
        $texto = trim($texto);

        if ($texto === '') {
            return '';
        }

        $texto = preg_replace('/^```(?:text)?\s*/i', '', $texto) ?? $texto;
        $texto = preg_replace('/\s*```$/', '', $texto) ?? $texto;
        $texto = preg_replace('/^\s*transcripci[oó]n\s*:\s*/iu', '', $texto) ?? $texto;
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $texto = preg_replace('/[ \t]+/u', ' ', $texto) ?? $texto;
        $texto = preg_replace("/\n{3,}/u", "\n\n", $texto) ?? $texto;

        return trim($texto);
    }

    protected function extraerAudioBase64DeRespuestaTts(Response $response): ?string
    {
        $partes = $response->json('candidates.0.content.parts', []);

        if (! is_array($partes)) {
            return null;
        }

        foreach ($partes as $parte) {
            if (! is_array($parte)) {
                continue;
            }

            $base64 = $parte['inlineData']['data'] ?? $parte['inline_data']['data'] ?? null;

            if (is_string($base64) && trim($base64) !== '') {
                return trim($base64);
            }
        }

        return null;
    }

    protected function convertirPcmAWav(
        string $audioPcm,
        int $sampleRate = 24000,
        int $channels = 1,
        int $bitsPerSample = 16
    ): string {
        $blockAlign = (int) ($channels * ($bitsPerSample / 8));
        $byteRate = $sampleRate * $blockAlign;
        $dataLength = strlen($audioPcm);
        $riffChunkSize = 36 + $dataLength;

        $encabezado = 'RIFF'
            .pack('V', $riffChunkSize)
            .'WAVE'
            .'fmt '
            .pack('V', 16)
            .pack('v', 1)
            .pack('v', $channels)
            .pack('V', $sampleRate)
            .pack('V', $byteRate)
            .pack('v', $blockAlign)
            .pack('v', $bitsPerSample)
            .'data'
            .pack('V', $dataLength);

        return $encabezado.$audioPcm;
    }

    protected function normalizarTextoVisual(string $texto): string
    {
        $texto = $this->limpiarRespuesta($texto);
        $texto = $this->suavizarLenguajeAbsolutoVisual($texto);
        $texto = $this->sanearRecomendacionQuimica($texto);

        return trim($texto);
    }

    protected function suavizarLenguajeAbsolutoVisual(string $texto): string
    {
        $reemplazos = [
            'se observa claramente' => 'la imagen sugiere',
            'definitivamente' => 'probablemente',
            'es seguro que' => 'podria tratarse de',
        ];

        return str_ireplace(array_keys($reemplazos), array_values($reemplazos), $texto);
    }

    protected function sanearRecomendacionQuimica(string $texto): string
    {
        $normalizado = $this->normalizarTextoParaComparacion($texto);
        $mencionaQuimicos = str_contains($normalizado, 'fungicida')
            || str_contains($normalizado, 'insecticida')
            || str_contains($normalizado, 'herbicida')
            || str_contains($normalizado, 'plaguicida')
            || str_contains($normalizado, 'producto');

        if (! $mencionaQuimicos) {
            return $texto;
        }

        $texto = preg_replace('/\b\d+(?:[.,]\d+)?\s*(?:ml|cc|l|lt|litro|litros|g|kg)(?:\s*\/\s*(?:l|lt|ha|manzana))?\b/iu', '', $texto) ?? $texto;
        $texto = preg_replace('/\bcada\s+\d+\s+d[ii]as?\b/iu', 'segun etiqueta', $texto) ?? $texto;
        $texto = preg_replace('/\bmarca\s+[a-z0-9\-]+/iu', 'producto autorizado', $texto) ?? $texto;
        $texto = preg_replace('/\s{2,}/u', ' ', trim($texto)) ?? $texto;

        $patronRiesgoso = preg_match('/\b\d+(?:[.,]\d+)?\s*(?:ml|cc|l|lt|litro|litros|g|kg)\b/iu', $texto) === 1
            || preg_match('/\bcada\s+\d+\s+d[ii]as?\b/iu', $texto) === 1
            || preg_match('/\bmarca\s+[a-z0-9\-]+\b/iu', $texto) === 1;

        if ($patronRiesgoso) {
            return 'Usa un producto autorizado para ese cultivo y problema, sigue la etiqueta oficial y prioriza acciones seguras como retirar partes muy afectadas, mejorar ventilacion y evitar exceso de humedad.';
        }

        if (
            str_contains($this->normalizarTextoParaComparacion($texto), 'fungicida')
            || str_contains($this->normalizarTextoParaComparacion($texto), 'insecticida')
            || str_contains($this->normalizarTextoParaComparacion($texto), 'herbicida')
        ) {
            return trim($texto).' Usa solo productos autorizados y sigue la etiqueta oficial.';
        }

        return $texto;
    }

    /**
     * @param  array<int, string>  $lineasIniciales
     * @param  array<int, string>  $lineasRestantes
     */
    protected function seleccionarLineaPrioritaria(array $lineasIniciales, array $lineasRestantes): ?string
    {
        foreach ($lineasRestantes as $linea) {
            if ($this->lineaEsAlertaImportante($linea)) {
                return $linea;
            }
        }

        $yaHayAccion = collect($lineasIniciales)->contains(fn (string $linea): bool => $this->lineaPareceAccionInmediata($linea));
        if (! $yaHayAccion) {
            foreach ($lineasRestantes as $linea) {
                if ($this->lineaPareceAccionInmediata($linea)) {
                    return $linea;
                }
            }
        }

        return null;
    }

    protected function lineaEsAlertaImportante(string $linea): bool
    {
        $texto = $this->normalizarTextoParaComparacion($linea);

        return str_contains($texto, 'asesor')
            || str_contains($texto, 'tecnico')
            || str_contains($texto, 'grave')
            || str_contains($texto, 'urgente')
            || str_contains($texto, 'de inmediato')
            || str_contains($texto, 'riesgo')
            || str_contains($texto, 'perdida');
    }

    protected function lineaPareceAccionInmediata(string $linea): bool
    {
        return preg_match('/\b(revisa|retira|mejora|evita|aisla|a[ii]sla|aplica|monitorea|observa|ventila|reduce)\b/iu', $linea) === 1;
    }
}
