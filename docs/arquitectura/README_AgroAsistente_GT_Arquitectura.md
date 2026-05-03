# AgroAsistente GT — Arquitectura, Tecnologías y Viabilidad Técnica

> Documento de apoyo para el README real del proyecto y para trabajo con agentes IA.  
> Basado en el estado actual del proyecto, memorias técnicas y auditoría de solo lectura realizada por el agente.

---

## 1. Resumen del proyecto

**AgroAsistente GT** es un prototipo web responsivo, mobile-first, orientado al sector agrícola en Guatemala. Su objetivo es ofrecer asistencia agrícola mediante inteligencia artificial a través de un chat capaz de responder consultas, analizar imágenes de cultivos y, progresivamente, trabajar con audio para mejorar la accesibilidad de usuarios con baja alfabetización digital o escrita.

El proyecto se encuentra en una etapa funcional de MVP técnico. Actualmente cuenta con autenticación, conversaciones, mensajes, integración real con Gemini, análisis de imágenes, catálogo agrícola controlado, almacenamiento privado de archivos y soporte inicial para grabar, guardar y reproducir audios dentro del chat.

Este documento resume la arquitectura, tecnologías, avances, requisitos, riesgos y necesidades futuras del proyecto, con enfoque en investigación de marketing, costos, financiación y viabilidad técnica.

---

## 2. Arquitectura actual

El proyecto utiliza una arquitectura **monolítica modular** basada en Laravel e Inertia. Backend y frontend conviven en el mismo repositorio, lo que reduce complejidad operativa y facilita el desarrollo individual del MVP.

### Flujo general observado

```text
Vue 3 + Inertia
        ↓
Laravel 13
        ↓
Controladores / Servicios internos
        ↓
ServicioIA
        ↓
Gemini
        ↓
PostgreSQL + Storage privado
```

### Principios arquitectónicos actuales

- Monolito modular.
- Mobile-first.
- Frontend y backend en un solo proyecto Laravel.
- Laravel centraliza seguridad, validación, persistencia y llamadas a IA.
- Vue/Inertia maneja la experiencia interactiva del usuario.
- El frontend no llama directamente al proveedor de IA.
- La integración de IA está desacoplada mediante el contrato `ServicioIA`.
- Los archivos de imágenes y audios se almacenan en disco privado.
- El acceso a archivos se protege mediante autenticación y validación de propiedad.
- El proyecto trabaja sobre la rama `dev`.

---

## 3. Stack real detectado

Según la auditoría del agente sobre el repositorio real, el stack actual incluye:

### Backend

- PHP 8.4
- Laravel 13.4
- Laravel Fortify 1.36
- Inertia Laravel 3.0
- Laravel Wayfinder 0.1
- Eloquent ORM
- Migraciones y seeders
- Storage privado de Laravel
- Pest + PHPUnit para pruebas

### Frontend

- Vue 3.5
- Inertia Vue 3.0
- Vite 8
- Tailwind CSS 4.2
- TypeScript
- Lucide Vue
- Reka UI / componentes tipo shadcn
- MediaRecorder API para grabación de audio
- Wayfinder para rutas tipadas desde frontend

### Base de datos

- PostgreSQL
- Tablas de autenticación
- Tablas de conversaciones y mensajes
- Tablas de imágenes
- Tablas de resultados de análisis visual
- Tablas de cultivos y variantes
- Tabla de audios de mensajes

### Inteligencia artificial

- Google Gemini
- Integración vía HTTP client de Laravel
- Configuración centralizada en:

```text
config/ia.php
```

Modelo principal actual:

```text
gemini-3.1-flash-lite-preview
```

Modelo planeado para TTS:

```text
gemini-3.1-flash-tts-preview
```

### Storage

- Disco privado local:

```text
storage/app/private
```

Usado para:

- Imágenes del chat
- Audios del chat

### Testing y tooling

- Pest 4
- PHPUnit 12
- Laravel Pint
- ESLint
- Prettier
- Laravel Boost
- MCP de Laravel Boost
- Wayfinder generado en frontend

---

## 4. Módulos implementados

### 4.1 Autenticación y settings

**Estado:** implementado.

#### Tecnologías / archivos principales

- Laravel Fortify
- `FortifyServiceProvider`
- `config/fortify.php`
- Controladores en `app/Http/Controllers/Settings`
- Vistas Inertia en `resources/js/pages/auth`
- Vistas Inertia en `resources/js/pages/settings`

#### Funcionalidades detectadas

- Login
- Registro
- Logout
- Recuperación de contraseña
- Verificación de correo
- Confirmación de contraseña
- Two-factor authentication
- Perfil de usuario
- Seguridad y contraseña

#### Observación

El módulo de auth/settings tiene buena base técnica, pero sigue siendo un bloque importante para validar globalmente antes de escalar el producto.

---

### 4.2 Conversaciones

**Estado:** implementado.

#### Archivos principales

- `ConversacionController.php`
- `Conversacion.php`
- `resources/js/pages/Conversaciones/Index.vue`
- `resources/js/pages/Conversaciones/Show.vue`

#### Funcionalidades

- Crear conversaciones.
- Listar conversaciones.
- Abrir conversación.
- Asociar conversaciones al usuario autenticado.
- Proteger acceso con `auth` y `verified`.

---

### 4.3 Mensajes

**Estado:** implementado.

#### Archivos principales

- `Mensaje.php`
- Migración de `mensajes`
- `ConversacionController@storeMensaje`
- `Show.vue`

#### Funcionalidades

- Mensajes del usuario.
- Mensajes del asistente.
- Persistencia por conversación.
- Render dentro del hilo del chat.
- Integración con texto, imágenes y audio.

---

### 4.4 Servicio de IA

**Estado:** implementado y desacoplado.

#### Archivos principales

- `app/Contracts/ServicioIA.php`
- `app/Services/IA/ServicioIAGoogle.php`
- `app/Services/IA/ServicioIADummy.php`
- `AppServiceProvider.php`
- `config/ia.php`

#### Funcionalidades

- Generar respuestas de texto.
- Analizar imágenes.
- Manejar errores del proveedor.
- Aplicar fallback para cultivos fuera de catálogo.
- Mantener a Gemini fuera del frontend.

#### Observación

Existe una implementación dummy, pero la activa actualmente es `ServicioIAGoogle`.

---

### 4.5 Integración Gemini

**Estado:** implementada.

#### Configuración

La configuración válida es:

```text
config/ia.php
```

Variables esperadas:

```env
GEMINI_API_KEY=
GEMINI_MODELO=
GEMINI_BASE_URL=
```

#### Capacidades actuales

- Chat agrícola.
- Respuestas breves y prácticas.
- Análisis de imágenes.
- Control de errores del proveedor.
- Manejo de rate limit, errores de autenticación, errores de red y errores genéricos.

#### Observación importante

La auditoría no encontró referencias activas a `config('api...')` ni un `config/api.php` vigente dentro de las áreas revisadas.

---

### 4.6 Catálogo agrícola

**Estado:** implementado.

#### Cultivos soportados

- Café
- Melón
- Sandía
- Maíz
- Frijol

#### Variantes

- Maíz blanco
- Maíz amarillo
- Frijol negro

#### Archivos principales

- `Cultivo.php`
- `VarianteCultivo.php`
- `CultivosSeeder.php`
- Migraciones de `cultivos`
- Migraciones de `variantes_cultivo`
- Constantes o reglas en `ServicioIAGoogle`
- Flujo guiado en `Show.vue`

#### Regla clave

Si el cultivo está fuera del catálogo, el sistema debe responder con fallback y no mostrar:

- Diagnóstico técnico
- Tarjeta estructurada
- Problema detectado
- Gravedad
- Confianza

---

### 4.7 Imágenes en chat

**Estado:** implementado.

#### Archivos principales

- `ImagenMensaje.php`
- `ResultadoAnalisisImagen.php`
- Migraciones de imágenes
- Migración de resultados de análisis visual
- `ConversacionController@verImagen`
- `Show.vue`

#### Funcionalidades

- Adjuntar imágenes en mensajes.
- Guardar imágenes en storage privado.
- Analizar imágenes con Gemini.
- Guardar resultado estructurado.
- Mostrar tarjeta visual cuando el cultivo es soportado.
- Bloquear diagnóstico estructurado cuando el cultivo está fuera del catálogo.

#### Observación

El resultado visual está asociado al mensaje completo, lo cual es aceptable para el MVP.

---

### 4.8 Audio en chat

**Estado:** implementado parcialmente.

#### Archivos principales

- `AudioMensaje.php`
- Migración `audios_mensajes`
- `ConversacionController@verAudio`
- `Show.vue`
- `AudioChatTest.php`

#### Flujo actual

```text
grabar audio → previsualizar → enviar → guardar → renderizar → reproducir
```

#### Funcionalidades actuales

- Pedir permiso de micrófono.
- Grabar audio.
- Previsualizar audio.
- Eliminar audio antes de enviarlo.
- Enviar audio.
- Guardar audio en storage privado.
- Registrar metadata.
- Servir audio por ruta protegida.
- Reproducir audio dentro del hilo.

#### Pendiente

Todavía no existe este flujo:

```text
audio → transcripción → respuesta IA → audio de respuesta
```

#### Estado actual de IA en audio

El audio funciona como adjunto reproducible, pero todavía no participa en la generación de respuesta del asistente.

---

### 4.9 Rutas privadas de archivos

**Estado:** implementado.

#### Rutas principales

```text
GET /imagenes/{imagenMensaje}
GET /audios/{audioMensaje}
```

#### Seguridad

Ambas rutas están protegidas por:

- `web`
- `auth`
- `verified`
- validación de propiedad del usuario

#### Observación

El enfoque actual es correcto para proteger archivos sensibles del usuario.

---

### 4.10 Tests

**Estado:** implementados.

La auditoría detectó 78 tests listados.

#### Áreas cubiertas

- Auth
- Settings
- Seguridad
- Conversaciones
- Mensajes
- Gemini
- Imágenes
- Fallback de catálogo
- Audio

#### Observación

Hay buena base de pruebas, aunque la auditoría no ejecutó la suite completa, solo listó y revisó cobertura.

---

## 5. Tecnologías utilizadas actualmente

### Lenguajes

- PHP
- TypeScript
- JavaScript
- SQL

### Frameworks

- Laravel
- Vue 3
- Inertia.js
- Tailwind CSS

### Base de datos

- PostgreSQL

### IA

- Google Gemini

### Testing

- Pest
- PHPUnit

### Desarrollo asistido

- Laravel Boost
- Codex / agente en PHPStorm
- MCP Laravel Boost

### APIs del navegador

- MediaRecorder API
- File API
- FormData

---

## 6. Tecnologías potenciales o futuras

### Audio y accesibilidad

- Gemini para transcripción multimodal
- Gemini TTS
- Google Cloud Text-to-Speech
- Whisper
- Google Speech-to-Text
- ElevenLabs

### Hosting

- Laravel Cloud
- VPS con Nginx + PHP-FPM
- Docker en fase futura
- Servicios administrados para PostgreSQL

### Storage escalable

- AWS S3
- Cloudflare R2
- DigitalOcean Spaces
- Backblaze B2

### Monitoreo

- Sentry
- Laravel Pail
- Logs centralizados
- Métricas de latencia IA
- Métricas de uso por usuario

### Analítica

- PostHog
- Google Analytics 4
- Eventos internos en base de datos

### Panel administrativo

- Filament
- Laravel Nova
- Panel propio con Inertia/Vue

### Pagos futuros

- Stripe
- PayPal
- Pagos manuales o simulados para MVP
- Integración local futura según mercado guatemalteco

### Publicidad

- Sistema interno de campañas
- Patrocinios agrícolas
- Redes publicitarias externas
- Segmentación por cultivo o zona

---

## 7. Avances reales identificados

El proyecto ya cuenta con una base funcional importante:

- Autenticación con Fortify.
- Settings de usuario.
- Chat agrícola con conversaciones.
- Mensajes persistidos.
- Integración real con Gemini.
- Servicio de IA desacoplado.
- Análisis de imágenes con IA.
- Catálogo agrícola restringido.
- Fallback fuera de catálogo.
- Flujo guiado por cultivo.
- Storage privado para imágenes y audios.
- Reproducción de audio en chat.
- Rutas protegidas para archivos.
- Tests para módulos principales.
- Remote Git correcto con `github-personal`.
- Rama `dev` como rama activa de desarrollo.

---

## 8. Requisitos generales actuales

### 8.1 Requisitos funcionales

- El usuario debe poder registrarse e iniciar sesión.
- El usuario debe poder crear conversaciones.
- El usuario debe poder enviar mensajes de texto.
- El asistente debe responder usando Gemini.
- El usuario debe poder adjuntar imágenes.
- El sistema debe analizar imágenes de cultivos soportados.
- El sistema debe bloquear diagnósticos para cultivos fuera de catálogo.
- El usuario debe poder grabar y reproducir audios.
- Los archivos deben estar protegidos.
- El historial debe conservar conversaciones y mensajes.

### 8.2 Requisitos no funcionales

- Diseño mobile-first.
- Seguridad en rutas privadas.
- Validación de ownership.
- Control de errores de IA.
- Separación entre frontend y proveedor IA.
- Arquitectura mantenible para un solo desarrollador.
- Bajo acoplamiento con el proveedor de IA.
- Control de costos por uso de IA.
- Preparación para crecimiento gradual.

---

## 9. Implicaciones para marketing

AgroAsistente GT tiene una propuesta de valor clara para el mercado agrícola guatemalteco:

- Asistencia agrícola rápida desde el celular.
- Chat simple para consultas sobre cultivos.
- Análisis de imágenes para orientar al usuario.
- Accesibilidad futura mediante audio.
- Enfoque local y catálogo agrícola controlado.
- Potencial para agricultores, cooperativas, agroservicios y pequeños productores.

### Fortalezas de mercado

- Producto con impacto social.
- Diferenciación por IA aplicada al agro.
- Experiencia mobile-first.
- Posibilidad de atender usuarios con baja alfabetización.
- Potencial de alianzas con comercios agrícolas.
- Futuro modelo freemium o patrocinado.

### Mensaje de valor posible

AgroAsistente GT ayuda al agricultor guatemalteco a recibir orientación rápida sobre sus cultivos usando texto, imágenes y próximamente audio, desde una plataforma sencilla y accesible.

---

## 10. Implicaciones para costos

### Costos técnicos esperados

- Uso de Gemini.
- Tokens de entrada y salida.
- Análisis de imágenes.
- Futuro procesamiento de audio.
- Futuro TTS.
- Hosting.
- Base de datos PostgreSQL.
- Almacenamiento privado.
- Ancho de banda para imágenes y audios.
- Backups.
- Monitoreo.
- Dominio y SSL.

### Factores que pueden elevar costos

- Muchos mensajes por usuario.
- Uso frecuente de imágenes.
- Audios largos.
- Generación de audio con TTS.
- Retención indefinida de archivos.
- Usuarios gratuitos sin límites.
- Falta de métricas por consumo.

### Recomendación de control de costos

El proyecto debe medir desde temprano:

- Mensajes por usuario.
- Imágenes por usuario.
- Audios por usuario.
- Tamaño promedio de archivos.
- Errores de Gemini.
- Rate limits.
- Costo aproximado por conversación.

---

## 11. Implicaciones para financiación

### Posibles fuentes de ingresos

- Plan gratuito con límites.
- Plan Pro con más consultas.
- Plan empresarial para cooperativas.
- Patrocinios agrícolas.
- Anuncios de agroservicios.
- Campañas por cultivo.
- Alianzas con instituciones agrícolas.
- Apoyo universitario o incubadoras.
- Servicios B2B para asociaciones o empresas del agro.

### Modelo sostenible inicial

Una ruta viable sería:

1. MVP gratuito controlado.
2. Medición de uso real.
3. Identificación de cultivos más consultados.
4. Incorporación de patrocinadores agrícolas.
5. Plan pagado para usuarios intensivos.
6. Plan empresarial para entidades agrícolas.

---

## 12. Riesgos técnicos

### Riesgos actuales

- Alta dependencia de Gemini.
- Límites de cuota del proveedor IA.
- Costos variables por texto, imagen y audio.
- Audio sin transcripción todavía.
- TTS pendiente.
- Diagnósticos visuales pueden ser imprecisos.
- Crecimiento del storage privado.
- Catálogo duplicado entre BD, frontend y servicio IA.
- Posible desalineación entre documentación y código.
- Suite completa de tests no ejecutada durante la auditoría.
- Exposición de rutas vendor como `storage/*` y `_boost/browser-logs` que conviene revisar según entorno.

### Riesgos de producto

- Usuarios pueden interpretar la IA como diagnóstico definitivo.
- El sistema aún no reemplaza asesoría profesional.
- La conectividad rural puede limitar imágenes y audios.
- Los costos pueden crecer si no hay límites por usuario.
- El catálogo restringido puede limitar percepción inicial del producto.
- Los anuncios deben manejarse sin afectar confianza.

---

## 13. Hallazgos e inconsistencias detectadas

La auditoría del agente identificó estos puntos relevantes:

1. **README.md no existe o está vacío.**

2. **`.env.example` no incluye variables `GEMINI_*`**, aunque `config/ia.php` las requiere.

3. Algunas pantallas públicas mencionan funcionalidades amplias como precios actualizados, pero **precios agrícolas no son prioridad actual**.

4. `Mensaje.php` referencia `MensajeFactory`, pero no existe `database/factories/MensajeFactory.php`.

5. Wayfinder generado para audios/imágenes tiene comentarios desalineados con métodos reales `verAudio` y `verImagen`.

6. `npm ls --depth=0` reporta paquetes `extraneous` y dependencias opcionales no instaladas. No parece bloqueo funcional inmediato, pero conviene revisarlo.

7. No se encontraron referencias activas a `config('api...')` ni `config/api.php`.

8. El catálogo agrícola aparece en más de una capa: base de datos, frontend y servicio IA. Esto puede generar riesgo de desalineación futura.

---

## 14. Recomendaciones técnicas

### Prioridad inmediata recomendada

Implementar solo el siguiente paso del audio:

```text
audio del usuario → transcripción con Gemini → respuesta normal en texto
```

No implementar todavía:

- TTS.
- Audio de respuesta del asistente.
- Render de audio del asistente.
- Mezcla compleja de audio + imagen.

### Recomendaciones generales

1. Crear o completar el README técnico del proyecto.
2. Agregar variables `GEMINI_*` al `.env.example`.
3. Mantener `config/ia.php` como única fuente de configuración IA.
4. Mantener el proveedor IA detrás de `ServicioIA`.
5. No llamar Gemini directamente desde Vue.
6. Medir consumo de IA por usuario.
7. Definir política de retención de imágenes y audios.
8. Centralizar el catálogo para evitar duplicación.
9. Documentar el fallback fuera de catálogo.
10. Revisar rutas vendor expuestas según entorno.
11. Ejecutar la suite completa de tests antes de cambios grandes.
12. Mantener precios agrícolas fuera de prioridad hasta que el MVP principal esté más sólido.

---

## 15. Recomendaciones para marketing y viabilidad

### Para marketing

- Enfatizar asistencia agrícola práctica.
- Comunicar que es una herramienta de orientación, no diagnóstico definitivo.
- Resaltar uso de imágenes y futura voz como diferenciadores.
- Dirigir el mensaje a agricultores, cooperativas y agroservicios.
- Validar interés por cultivo antes de expandir el catálogo.

### Para costos

- Definir límites por plan desde temprano.
- Medir consumo real de Gemini.
- Controlar tamaño y retención de archivos.
- Separar costos de texto, imagen y audio.
- Evaluar costos antes de activar TTS masivo.

### Para financiación

- Preparar escenarios freemium.
- Explorar patrocinios de agroservicios.
- Evaluar plan Pro para usuarios intensivos.
- Evaluar plan empresarial para cooperativas.
- Presentar el impacto social como argumento para incubadoras o fondos universitarios.

---

## 16. Roadmap técnico recomendado

### Corto plazo

1. Transcripción de audio con Gemini.
2. Mostrar transcripción o usarla como entrada al asistente.
3. Mejorar estado de carga/typing en chat.
4. Mostrar foto enviada dentro del hilo.
5. Ejecutar suite global de auth/settings/Fortify/CSRF.

### Mediano plazo

1. TTS para respuestas del asistente.
2. Audio reproducible del asistente.
3. Métricas de uso por usuario.
4. Límites por plan.
5. Política de retención de archivos.
6. Panel administrativo inicial.

### Largo plazo

1. Anuncios y patrocinios.
2. Planes pagos.
3. Analítica de mercado.
4. Expansión del catálogo agrícola.
5. Soporte humano por tickets.
6. Integración con servicios cloud escalables.

---

## 17. Estado general auditado

AgroAsistente GT se encuentra en una etapa sólida de MVP técnico inicial.

Ya existe una base funcional para:

- Chat autenticado.
- Conversaciones.
- Mensajes.
- Gemini real.
- Análisis de imágenes.
- Catálogo agrícola restringido.
- Fallback seguro fuera de catálogo.
- Grabación y reproducción de audio.
- Storage privado.
- Rutas protegidas.
- Tests en módulos clave.

El proyecto todavía necesita fortalecer:

- Documentación técnica.
- Variables de entorno de ejemplo.
- Observabilidad de costos.
- Transcripción de audio.
- TTS futuro.
- Retención de archivos.
- Centralización del catálogo.
- Revisión completa de auth/settings/tests.
- Estrategia de monetización y límites por plan.

En términos de viabilidad técnica, el proyecto es realista para un MVP si mantiene el enfoque incremental, controla el uso de IA y evita implementar demasiadas funcionalidades complejas al mismo tiempo.

---

## 18. Uso recomendado de este documento

Este documento puede usarse como:

- Base para el `README.md` real del proyecto.
- Contexto para agentes IA como Codex, Junie o Laravel Boost.
- Insumo para análisis de marketing.
- Insumo para estimación de costos.
- Base para justificar financiación.
- Referencia técnica para mantener continuidad entre conversaciones.
