<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ChevronLeft, Send, User, Bot } from 'lucide-vue-next';
import { computed, watchEffect, ref, onMounted } from 'vue';
import { index, show } from '@/routes/conversaciones';
import { store as storeMensaje } from '@/routes/conversaciones/mensajes';

type Mensaje = {
    id: number;
    rol: 'usuario' | 'asistente';
    contenido: string;
    created_at: string;
};

type Conversacion = {
    id: number;
    titulo: string | null;
    estado: string;
    mensajes: Mensaje[];
};

const props = defineProps<{
    conversacion: Conversacion;
}>();

const breadcrumbs = computed(() => {
    return [
        {
            title: 'Conversaciones',
            href: index(),
        },
        {
            title: props.conversacion.titulo ?? 'Conversación',
            href: show({ conversacion: props.conversacion.id }),
        },
    ];
});

watchEffect(() => {
    setLayoutProps({
        breadcrumbs: breadcrumbs.value,
    });
});

const form = useForm({
    contenido: '',
});

const scrollContainer = ref<HTMLElement | null>(null);

const scrollToBottom = () => {
    if (scrollContainer.value) {
        scrollContainer.value.scrollTop = scrollContainer.value.scrollHeight;
    }
};

onMounted(() => {
    scrollToBottom();
});

const enviarMensaje = () => {
    if (!form.contenido.trim() || form.processing) return;

    form.post(storeMensaje.url({ conversacion: props.conversacion.id }), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            setTimeout(scrollToBottom, 100);
        },
    });
};
</script>

<template>
    <Head :title="conversacion.titulo ?? 'Conversación'" />

    <div class="flex h-[calc(100vh-theme(spacing.16))] flex-col bg-gray-50 dark:bg-zinc-950">
        <!-- Header Móvil -->
        <div class="flex items-center gap-3 border-b border-sidebar-border/70 bg-white px-4 py-3 dark:border-sidebar-border dark:bg-zinc-900 md:hidden">
            <Link :href="index()" class="text-gray-500 hover:text-gray-700 dark:text-zinc-400 dark:hover:text-zinc-200">
                <ChevronLeft class="h-6 w-6" />
            </Link>
            <h2 class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                {{ conversacion.titulo ?? 'Conversación' }}
            </h2>
        </div>

        <!-- Área de Mensajes -->
        <div ref="scrollContainer" class="flex-1 overflow-y-auto p-4 space-y-4">
            <div v-if="conversacion.mensajes.length === 0" class="flex flex-col items-center justify-center h-full text-center">
                <Bot class="h-12 w-12 text-green-600/50 mb-4" />
                <p class="text-sm font-medium text-gray-500 dark:text-zinc-400">Cuéntame el cultivo y el problema.</p>
                <p class="text-xs text-gray-400 dark:text-zinc-500 mt-1">Te responderé corto, práctico y con lo más importante primero.</p>
            </div>

            <div
                v-for="mensaje in conversacion.mensajes"
                :key="mensaje.id"
                class="flex flex-col"
                :class="mensaje.rol === 'usuario' ? 'items-end' : 'items-start'"
            >
                <div class="flex items-end gap-2 max-w-[85%] md:max-w-[70%]">
                    <!-- Avatar Asistente -->
                    <div v-if="mensaje.rol === 'asistente'" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/40">
                        <Bot class="h-5 w-5 text-green-700 dark:text-green-400" />
                    </div>

                    <!-- Burbuja -->
                    <div
                        class="rounded-2xl px-4 py-2 text-sm shadow-sm"
                        :class="
                            mensaje.rol === 'usuario'
                                ? 'bg-green-600 text-white rounded-br-none'
                                : 'bg-white text-gray-900 dark:bg-zinc-900 dark:text-zinc-100 rounded-bl-none border border-sidebar-border/70'
                        "
                    >
                        {{ mensaje.contenido }}
                    </div>

                    <!-- Avatar Usuario -->
                    <div v-if="mensaje.rol === 'usuario'" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-zinc-200 dark:bg-zinc-800">
                        <User class="h-5 w-5 text-zinc-600 dark:text-zinc-400" />
                    </div>
                </div>
                <span class="mt-1 text-[10px] text-gray-400 dark:text-zinc-500 px-10">
                    {{ mensaje.created_at }}
                </span>
            </div>
        </div>

        <!-- Input fijo al fondo -->
        <div class="border-t border-sidebar-border/70 bg-white p-4 dark:border-sidebar-border dark:bg-zinc-900">
            <div class="mx-auto max-w-4xl">
                <form @submit.prevent="enviarMensaje" class="relative flex items-center gap-2">
                    <input
                        v-model="form.contenido"
                        type="text"
                        placeholder="Escribe tu mensaje..."
                        class="flex-1 rounded-full border border-gray-300 bg-gray-50 px-4 py-2 text-sm focus:border-green-600 focus:outline-none focus:ring-1 focus:ring-green-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:focus:border-green-500 dark:focus:ring-green-500"
                        :disabled="form.processing"
                        autofocus
                    />
                    <button
                        type="submit"
                        :disabled="form.processing || !form.contenido.trim()"
                        class="flex h-10 w-10 items-center justify-center rounded-full bg-green-600 text-white transition-colors hover:bg-green-700 disabled:opacity-50"
                    >
                        <Send class="h-5 w-5" />
                    </button>
                </form>
                <p class="mt-2 text-center text-[10px] text-gray-400 dark:text-zinc-500">
                    AgroAsistente GT puede cometer errores. Verifica la información importante.
                </p>
            </div>
        </div>
    </div>
</template>


