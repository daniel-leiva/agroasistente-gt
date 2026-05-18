<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, login, register } from '@/routes';

withDefaults(
    defineProps<{
        canRegister: boolean;
    }>(),
    {
        canRegister: true,
    },
);
</script>

<template>
    <Head title="Bienvenido" />

    <div class="flex min-h-screen flex-col bg-white dark:bg-gray-950">
        <header class="flex items-center justify-between px-6 py-5">
            <span class="flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-white">
                <AppLogoIcon class="size-8 object-contain" />
                Agroasistente
            </span>
            <nav class="flex items-center gap-3">
                <Link
                    v-if="$page.props.auth.user"
                    :href="dashboard()"
                    class="rounded-md border border-gray-300 px-4 py-1.5 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-900"
                >
                    Panel principal
                </Link>
                <template v-else>
                    <Link
                        :href="login()"
                        class="text-sm text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white"
                    >
                        Iniciar sesión
                    </Link>
                    <Link
                        v-if="canRegister"
                        :href="register()"
                        class="rounded-md bg-green-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-green-700"
                    >
                        Registrarse
                    </Link>
                </template>
            </nav>
        </header>

        <main
            class="flex flex-1 flex-col items-center justify-center px-6 py-16 text-center"
        >
            <h1
                class="text-4xl font-bold tracking-tight text-gray-900 sm:text-5xl dark:text-white"
            >
                Agroasistente
            </h1>
            <p class="mt-4 max-w-md text-lg text-gray-500 dark:text-gray-400">
                Una aplicación de Agrovía para asistencia agrícola inteligente en Guatemala. Consulta precios
                de cultivos, analiza imágenes de campo y recibe orientación
                especializada.
            </p>

            <ul class="mt-8 space-y-2 text-left text-sm text-gray-600 dark:text-gray-400">
                <li class="flex items-center gap-2">
                    <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>
                    Chat agrícola con IA especializada
                </li>
                <li class="flex items-center gap-2">
                    <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>
                    Precios actualizados de cultivos
                </li>
                <li class="flex items-center gap-2">
                    <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>
                    Análisis de imágenes de campo
                </li>
            </ul>

            <div class="mt-10 flex flex-col gap-3 sm:flex-row">
                <Link
                    v-if="canRegister"
                    :href="register()"
                    class="rounded-md bg-green-600 px-6 py-2.5 text-sm font-medium text-white hover:bg-green-700"
                >
                    Registrarse
                </Link>
                <Link
                    :href="login()"
                    class="rounded-md border border-gray-300 px-6 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-900"
                >
                    Iniciar sesión
                </Link>
            </div>
        </main>
    </div>
</template>
