<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MessageSquare, Plus } from 'lucide-vue-next';
import AnuncioPatrocinado from '@/components/anuncios/AnuncioPatrocinado.vue';
import { anunciosMock } from '@/components/anuncios/anunciosMock';
import { index, show, store } from '@/routes/conversaciones';

type Conversacion = {
    id: number;
    titulo: string | null;
    estado: string;
    created_at: string;
};

defineProps<{
    conversaciones: Conversacion[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Conversaciones',
                href: index(),
            },
        ],
    },
});

const form = useForm({});

const createConversacion = () => {
    form.post(store.url());
};

const anuncioConversaciones = anunciosMock.conversaciones;
</script>

<template>
    <Head title="Conversaciones" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <!-- Encabezado -->
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                    Conversaciones
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Historial de consultas con AgroAsistente GT.
                </p>
            </div>
            <button
                @click="createConversacion"
                :disabled="form.processing"
                class="flex items-center gap-2 rounded-md bg-green-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-green-700 disabled:opacity-50"
            >
                <Plus class="h-4 w-4" />
                Nueva conversación
            </button>
        </div>

        <AnuncioPatrocinado
            :titulo="anuncioConversaciones.titulo"
            :descripcion="anuncioConversaciones.descripcion"
            :accion-texto="anuncioConversaciones.accionTexto"
            :ubicacion="anuncioConversaciones.ubicacion"
        />

        <!-- Lista vacía -->
        <div
            v-if="conversaciones.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-gray-300 px-6 py-16 text-center dark:border-gray-700"
        >
            <MessageSquare class="mb-3 h-10 w-10 text-gray-300 dark:text-gray-600" />
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                Aún no hay conversaciones
            </p>
            <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                Inicia una nueva conversación para recibir asistencia técnica.
            </p>
        </div>

        <!-- Lista con datos -->
        <ul v-else class="flex flex-col gap-2">
            <li v-for="conversacion in conversaciones" :key="conversacion.id">
                <Link
                    :href="show({ conversacion: conversacion.id })"
                    class="flex items-center gap-4 rounded-xl border border-sidebar-border/70 bg-white px-5 py-4 transition-colors hover:bg-gray-50 dark:border-sidebar-border dark:bg-gray-900 dark:hover:bg-gray-800/50"
                >
                    <MessageSquare class="h-5 w-5 shrink-0 text-green-600 dark:text-green-400" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-gray-900 dark:text-white">
                            {{ conversacion.titulo ?? 'Sin título' }}
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500">
                            {{ conversacion.created_at }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium capitalize"
                        :class="
                            conversacion.estado === 'activa'
                                ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400'
                                : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400'
                        "
                    >
                        {{ conversacion.estado }}
                    </span>
                </Link>
            </li>
        </ul>
    </div>
</template>
