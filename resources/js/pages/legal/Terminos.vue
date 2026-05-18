<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { home, register } from '@/routes';
</script>

<template>
    <Head title="Terminos y condiciones" />

    <main class="min-h-screen bg-white px-4 py-8 text-gray-900 dark:bg-gray-950 dark:text-gray-100">
        <div class="mx-auto w-full max-w-3xl space-y-6">
            <header class="space-y-2">
                <h1 class="text-2xl font-semibold">Terminos y condiciones</h1>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    Ultima actualizacion: mayo 2026 (version v1.0)
                </p>
            </header>

            <section class="space-y-3 text-sm leading-6 text-gray-700 dark:text-gray-300">
                <p>
                    Agroasistente es una herramienta digital de apoyo agricola con inteligencia artificial de Agrovía.
                    Su uso es bajo responsabilidad del usuario.
                </p>
                <p>
                    La informacion entregada por la plataforma puede contener errores, omisiones o resultados no
                    exactos. No reemplaza la asesoria de un profesional agricola, tecnico de campo o entidad oficial.
                </p>
                <p>
                    Al crear una cuenta y usar el servicio, aceptas estos terminos y el tratamiento de datos necesario
                    para operar la plataforma.
                </p>
                <p>
                    Nos reservamos el derecho de actualizar estos terminos cuando sea necesario para mejorar el
                    servicio o cumplir obligaciones legales.
                </p>

                <h2 class="pt-2 text-base font-semibold text-gray-900 dark:text-gray-100">
                    Publicidad y uso de informacion
                </h2>
                <p>
                    El usuario acepta que Agroasistente puede utilizar informacion generada por el uso de la
                    plataforma para mejorar el servicio, generar estadisticas, personalizar la experiencia y mostrar
                    publicidad o contenido patrocinado relacionado con el sector agricola.
                </p>
                <p>
                    Cualquier uso comercial, estadistico o publicitario procurara hacerse de forma agregada,
                    anonimizada o no identificable, salvo autorizacion expresa del usuario o requerimiento legal.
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
