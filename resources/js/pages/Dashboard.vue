<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ImageIcon, MessageSquare, Mic, Plus, Volume2 } from 'lucide-vue-next';
import AnuncioPatrocinado from '@/components/anuncios/AnuncioPatrocinado.vue';
import { anunciosMock } from '@/components/anuncios/anunciosMock';
import { dashboard } from '@/routes';
import {
    index as conversacionesIndex,
    store as conversacionesStore,
} from '@/routes/conversaciones';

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
const form = useForm({});

const iniciarConsulta = () => {
    form.post(conversacionesStore.url());
};

const capacidades = [
    {
        titulo: 'Consultar dudas agrícolas por texto.',
        descripcion: 'Describe síntomas, manejo del cultivo o preguntas puntuales.',
        icono: MessageSquare,
    },
    {
        titulo: 'Adjuntar fotos de cultivos para análisis visual dentro del chat.',
        descripcion:
            'Comparte imágenes del caso para recibir orientación visual inicial.',
        icono: ImageIcon,
    },
    {
        titulo: 'Grabar audio para explicar tu caso.',
        descripcion: 'Habla con más detalle y Agroasistente transcribe el mensaje.',
        icono: Mic,
    },
    {
        titulo: 'Escuchar respuestas del asistente cuando lo necesites.',
        descripcion:
            'Genera audio de las respuestas del asistente cuando lo necesites.',
        icono: Volume2,
    },
];
</script>

<template>
    <Head title="Panel principal" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                Bienvenido, {{ auth.user.name }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Agroasistente es tu asistente agrícola inteligente de Agrovía para Guatemala.
            </p>
        </div>

        <div
            class="rounded-xl border border-sidebar-border/70 bg-white p-5 dark:border-sidebar-border dark:bg-gray-900 sm:p-6"
        >
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-xl">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                        Inicia una consulta agrícola
                    </h3>
                    <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-400">
                        Usa el chat para describir tu caso, adjuntar fotos o grabar audio.
                        Agroasistente mantiene el historial para que puedas continuar tus consultas.
                    </p>
                </div>

                <div class="flex flex-col gap-2 sm:min-w-52">
                    <button
                        type="button"
                        @click="iniciarConsulta"
                        :disabled="form.processing"
                        class="inline-flex h-10 items-center justify-center gap-2 rounded-md bg-green-600 px-4 text-sm font-medium text-white transition-colors hover:bg-green-700 disabled:opacity-50"
                    >
                        <Plus class="h-4 w-4" />
                        Nueva consulta agrícola
                    </button>
                    <Link
                        :href="conversacionesIndex()"
                        class="inline-flex h-10 items-center justify-center rounded-md border border-gray-300 px-4 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800"
                    >
                        Ver conversaciones
                    </Link>
                </div>
            </div>
        </div>

        <section class="space-y-4">
            <div>
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                    Qué puedes hacer con Agroasistente
                </h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Capacidades disponibles dentro del flujo de conversación.
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div
                    v-for="capacidad in capacidades"
                    :key="capacidad.titulo"
                    class="rounded-xl border border-sidebar-border/70 bg-white p-4 dark:border-sidebar-border dark:bg-gray-900"
                >
                    <div class="flex gap-3">
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-green-50 dark:bg-green-950/40"
                        >
                            <component
                                :is="capacidad.icono"
                                class="h-5 w-5 text-green-600 dark:text-green-400"
                            />
                        </div>
                        <div>
                            <h4 class="text-sm font-medium text-gray-900 dark:text-white">
                                {{ capacidad.titulo }}
                            </h4>
                            <p class="mt-1 text-sm leading-5 text-gray-500 dark:text-gray-400">
                                {{ capacidad.descripcion }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <p
            class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-6 text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200"
        >
            Agroasistente brinda orientación inicial y puede cometer errores.
            Verifica información importante antes de aplicar una acción.
        </p>

        <div class="pt-1">
            <AnuncioPatrocinado
                :titulo="anuncioDashboard.titulo"
                :descripcion="anuncioDashboard.descripcion"
                :accion-texto="anuncioDashboard.accionTexto"
                :ubicacion="anuncioDashboard.ubicacion"
            />
        </div>
    </div>
</template>
