<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { home, register } from '@/routes';
</script>

<template>
    <Head title="Politica de privacidad" />

    <main class="min-h-screen bg-white px-4 py-8 text-gray-900 dark:bg-gray-950 dark:text-gray-100">
        <div class="mx-auto w-full max-w-3xl space-y-6">
            <header class="space-y-2">
                <h1 class="text-2xl font-semibold">Politica de privacidad</h1>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    Ultima actualizacion: mayo 2026 (version v1.0)
                </p>
            </header>

            <section class="space-y-3 text-sm leading-6 text-gray-700 dark:text-gray-300">
                <p>
                    En AgroAsistente GT usamos datos minimos para operar el servicio: datos basicos de cuenta, historial
                    de conversaciones, imagenes y audios compartidos por el usuario.
                </p>
                <p>
                    Estos datos se usan para autenticarte, mostrar tu historial, procesar consultas y mejorar la
                    continuidad de la experiencia dentro de la plataforma.
                </p>
                <p>
                    El sistema usa inteligencia artificial como apoyo tecnico. La IA puede equivocarse y no reemplaza
                    asesoria profesional agricola.
                </p>
                <p>
                    Conservamos y tratamos la informacion conforme a necesidades operativas y de seguridad del servicio.
                </p>

                <h2 class="pt-2 text-base font-semibold text-gray-900 dark:text-gray-100">
                    Uso de datos para mejora del servicio y publicidad
                </h2>
                <p>
                    AgroAsistente GT podra usar informacion generada por el uso de la plataforma, como consultas,
                    cultivos de interes, ubicacion general, interacciones, imagenes, audios y resultados de analisis
                    para mejorar la calidad del servicio, optimizar respuestas del asistente, generar estadisticas
                    internas, detectar errores, prevenir abusos y ofrecer contenido o publicidad relacionada con el
                    sector agricola.
                </p>
                <p>
                    Para analisis, reportes, estudios, alianzas comerciales o fines publicitarios, se procurara usar
                    datos agregados, anonimizados o no identificables, evitando compartir informacion que identifique
                    directamente al usuario salvo autorizacion expresa, obligacion legal o necesidad operativa del
                    servicio.
                </p>
                <p>
                    La plataforma puede mostrar anuncios, recomendaciones patrocinadas o contenido comercial claramente
                    identificado como "Patrocinado".
                </p>
            </section>

            <footer class="flex flex-wrap items-center gap-3 pt-2">
                <Link
                    :href="register()"
                    class="rounded-md bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700"
                >
                    Volver al registro
                </Link>
                <Link
                    :href="home()"
                    class="rounded-md border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-900"
                >
                    Ir al inicio
                </Link>
            </footer>
        </div>
    </main>
</template>
