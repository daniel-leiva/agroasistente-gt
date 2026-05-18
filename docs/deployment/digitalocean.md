# Despliegue en DigitalOcean — Agroasistente

## Resumen

- Despliegue recomendado: DigitalOcean Droplet.
- Motivo: el proyecto usa Laravel, PostgreSQL, queue database, storage privado para imágenes/audios/TTS y worker de colas.
- App Platform queda como alternativa futura si se migra storage a Spaces/S3.

## Requisitos del servidor

- Ubuntu LTS.
- Nginx o Apache.
- PHP compatible con el proyecto.
- Composer.
- Node.js y npm.
- PostgreSQL o conexión a PostgreSQL Managed Database.
- Supervisor o systemd para queue worker.
- Git.
- Certificado SSL.

## Variables .env de producción

```env
APP_NAME=Agroasistente
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://dominio.com

DB_CONNECTION=pgsql
DB_HOST=
DB_PORT=5432
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=150

GEMINI_API_KEY=
GEMINI_MODELO=gemini-3.1-flash-lite-preview
GEMINI_BASE_URL=https://generativelanguage.googleapis.com/v1beta

GEMINI_TTS_MODELO=gemini-3.1-flash-tts-preview
GEMINI_TTS_VOICE=
GEMINI_TTS_TIMEOUT=30
GEMINI_TTS_RETRIES=1
```

## Comandos de despliegue

```bash
composer install --no-dev --optimize-autoloader
npm ci
php artisan wayfinder:generate --with-form --no-interaction
npm run build
php artisan key:generate
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
php artisan queue:restart
```

## Permisos

- `storage/` debe permitir escritura por el usuario del servidor web/proceso PHP.
- `bootstrap/cache/` debe permitir escritura por el usuario del servidor web/proceso PHP.
- `storage/app/private` debe persistir porque contiene imágenes, audios y TTS.

## Queue worker

Comando base:

```bash
php artisan queue:work database --queue=default --sleep=1 --tries=2 --timeout=120 --max-time=3600 --memory=256
```

- En producción debe manejarse con Supervisor o systemd.
- Debe reiniciarse después de deploy con `php artisan queue:restart`.

## Nginx

- Document root debe apuntar a `public/`.
- Activar HTTPS.
- Asegurar que las rutas Laravel pasen por `index.php`.
- No exponer `.env` ni storage privado directamente.

## Storage privado

- No mover `storage/app/private` a `public`.
- Las imágenes, audios y TTS deben servirse por rutas privadas controladas por Laravel.
- Confirmar permisos de escritura.

## Checklist antes de apuntar dominio

- `git status` limpio local.
- Rama `dev` o rama de deploy actualizada.
- `npm run build` pasa.
- Migraciones listas.
- Worker configurado.
- `APP_URL` correcto.
- HTTPS activo.
- `GEMINI_API_KEY` configurada solo en servidor.
- Pruebas básicas: login, registro, dashboard, chat texto, imagen, audio, TTS, términos, privacidad.

## Riesgos/notas

- No subir `.env` real.
- No exponer API keys.
- No borrar `storage/app/private` entre despliegues.
- Si se usa App Platform en el futuro, migrar archivos privados a Spaces/S3.
- Los documentos antiguos pueden mencionar AgroAsistente GT y deben actualizarse luego, pero no bloquean el deploy técnico.
