# Agroasistente (AgroAsistente GT)

Plataforma web responsiva (*mobile-first*) con inteligencia artificial para el sector agrícola en Guatemala, orientada a consultas por texto, voz e imágenes de cultivos mediante Laravel, Vue 3, Inertia y PostgreSQL.

## Vista previa

| Portada, registro, panel y conversaciones | Análisis de imagen, audio TTS, navegación y perfil |
| :---: | :---: |
| ![Portada, registro, panel y conversaciones](docs/screenshots/12.jpg) | ![Análisis de imagen, audio TTS, navegación y perfil](docs/screenshots/13.jpg) |

## Características principales

- **Asistente agrícola multimodal con Google Gemini (`ServicioIAGoogle`):** Chat especializado bajo un catálogo controlado para Guatemala (**café, melón, sandía, maíz** blanco/amarillo y **frijol** negro), desacoplado mediante el contrato `ServicioIA` (con `ServicioIADummy` para pruebas).
- **Análisis visual estructurado de cultivos:** Subida de imágenes al disco privado (`storage/app/private`) y extracción JSON estructurada con cultivo detectado, problema o plaga, nivel de confianza, gravedad, acción inmediata sugerida y derivación a asesor humano.
- **Accesibilidad por voz (STT y TTS):** Grabación/envío de audio en el chat con transcripción en segundo plano mediante colas (`ProcesarAudioMensajeConIA` y `ProcesarImagenAudioMensajeConIA`) y síntesis de voz bajo demanda (TTS) para escuchar las respuestas del asistente.
- **Seguridad, privacidad y control de propiedad:** Archivos multimedia servidos exclusivamente a usuarios autenticados tras verificar la propiedad de la conversación, sanitización de claves API en logs, autenticación con Laravel Fortify (incluyendo 2FA) y aceptación explícita de Términos y Política de privacidad.
- **Espacios patrocinados de demostración y CI:** Tarjetas de contenido patrocinado simulado (`AnuncioPatrocinado.vue` / `anunciosMock.ts`), suite de pruebas con Pest/PHPUnit y flujos de GitHub Actions (`lint.yml` y `tests.yml`).

## Tecnologías utilizadas

- **Backend:** PHP (`^8.3`), Laravel (`^13.0`), Laravel Fortify (`^1.34`), Inertia Laravel (`^3.0`), Laravel Wayfinder (`^0.1.14`), Colas en base de datos, Storage privado
- **Frontend:** Vue 3 (`^3.5.13`), Inertia Vue (`^3.0.0`), TypeScript (`^5.2.2`), Tailwind CSS (`^4.1.1`), Reka UI, Lucide Vue, Vite (`^8.0.0`)
- **Base de datos:** PostgreSQL (migraciones, `CultivosSeeder` y factories)
- **Inteligencia artificial:** Google Gemini API (`gemini-3.1-flash-lite-preview` y `gemini-3.1-flash-tts-preview`) mediante el cliente HTTP de Laravel
- **Calidad y pruebas:** Pest (`^4.5`), Laravel Pint (`^1.27`), ESLint, Prettier, `vue-tsc`, GitHub Actions

## Contexto y estado del proyecto

Prototipo funcional en etapa de **MVP técnico** desarrollado bajo la marca conceptual **Agrovía S.A. / Agroasistente** para orientación agrícola inicial en Guatemala (incluye documentación técnica, guía de despliegue en DigitalOcean y documento de viabilidad en `docs/`).

Limitaciones comprobadas en el repositorio actual:
- Requiere configurar variables de entorno (`GEMINI_API_KEY`, conexión PostgreSQL) y un worker de colas activo (`php artisan queue:work`) para la transcripción asíncrona de audios.
- Los espacios patrocinados utilizan datos estáticos de demostración (`anunciosMock.ts`) sin gestor comercial en base de datos.
- La orientación generada por IA funciona como apoyo inicial y no reemplaza asesoría agronómica profesional.

## Autor y colaboradores

- **Daniel Alejandro Arita Leiva** — Desarrollo completo del proyecto (único contribuyente registrado en el historial Git).
