<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Camera, MessageSquare, TrendingUp } from 'lucide-vue-next';
import AnuncioPatrocinado from '@/components/anuncios/AnuncioPatrocinado.vue';
import { anunciosMock } from '@/components/anuncios/anunciosMock';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Panel principal',
                href: dashboard(),
            },
        ],
    },
});

const { auth } = usePage().props;
const anuncioDashboard = anunciosMock.dashboard;
</script>

<template>
    <Head title="Panel principal" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <!-- Saludo -->
        <div>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                Bienvenido, {{ auth.user.name }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                AgroAsistente GT es tu asistente agrícola inteligente para Guatemala.
            </p>
        </div>

        <!-- Tarjetas de módulos -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div
                class="rounded-xl border border-sidebar-border/70 bg-white p-5 dark:border-sidebar-border dark:bg-gray-900"
            >
                <div
                    class="mb-3 flex h-10 w-10 items-center justify-center rounded-lg bg-green-50 dark:bg-green-950"
                >
                    <MessageSquare class="h-5 w-5 text-green-600 dark:text-green-400" />
                </div>
                <h3 class="font-medium text-gray-900 dark:text-white">Chat agrícola</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Consulta sobre cultivos, plagas y prácticas agrícolas con IA especializada.
                </p>
                <span
                    class="mt-3 inline-block rounded-full bg-yellow-100 px-2.5 py-0.5 text-xs font-medium text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-400"
                >
                    En desarrollo
                </span>
            </div>

            <div
                class="rounded-xl border border-sidebar-border/70 bg-white p-5 dark:border-sidebar-border dark:bg-gray-900"
            >
                <div
                    class="mb-3 flex h-10 w-10 items-center justify-center rounded-lg bg-green-50 dark:bg-green-950"
                >
                    <TrendingUp class="h-5 w-5 text-green-600 dark:text-green-400" />
                </div>
                <h3 class="font-medium text-gray-900 dark:text-white">Precios de cultivos</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Precios actualizados de los principales cultivos de Guatemala.
                </p>
                <span
                    class="mt-3 inline-block rounded-full bg-yellow-100 px-2.5 py-0.5 text-xs font-medium text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-400"
                >
                    En desarrollo
                </span>
            </div>

            <div
                class="rounded-xl border border-sidebar-border/70 bg-white p-5 dark:border-sidebar-border dark:bg-gray-900"
            >
                <div
                    class="mb-3 flex h-10 w-10 items-center justify-center rounded-lg bg-green-50 dark:bg-green-950"
                >
                    <Camera class="h-5 w-5 text-green-600 dark:text-green-400" />
                </div>
                <h3 class="font-medium text-gray-900 dark:text-white">Análisis de imágenes</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Sube fotos de tus cultivos para detectar enfermedades o plagas.
                </p>
                <span
                    class="mt-3 inline-block rounded-full bg-yellow-100 px-2.5 py-0.5 text-xs font-medium text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-400"
                >
                    En desarrollo
                </span>
            </div>
        </div>

        <!-- Estado del prototipo -->
        <div
            class="rounded-xl border border-sidebar-border/70 bg-gray-50 p-5 dark:border-sidebar-border dark:bg-gray-900/50"
        >
            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300">
                Estado del prototipo
            </h3>
            <ul class="mt-3 space-y-2 text-sm text-gray-600 dark:text-gray-400">
                <li class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-green-500"></span>
                    Autenticación y perfil de usuario
                </li>
                <li class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-yellow-400"></span>
                    Chat agrícola con IA — en progreso
                </li>
                <li class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-gray-300 dark:bg-gray-600"></span>
                    Precios de cultivos — pendiente
                </li>
                <li class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-gray-300 dark:bg-gray-600"></span>
                    Análisis de imágenes — pendiente
                </li>
            </ul>
        </div>

        <AnuncioPatrocinado
            :titulo="anuncioDashboard.titulo"
            :descripcion="anuncioDashboard.descripcion"
            :accion-texto="anuncioDashboard.accionTexto"
            :ubicacion="anuncioDashboard.ubicacion"
        />
    </div>
</template>
