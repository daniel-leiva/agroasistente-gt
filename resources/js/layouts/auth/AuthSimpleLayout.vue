<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="min-h-svh bg-gray-50 dark:bg-gray-950">
        <div
            class="mx-auto flex min-h-svh w-full max-w-md flex-col justify-center px-5 py-8 sm:px-6"
        >
            <Link
                :href="home()"
                class="mx-auto inline-flex items-center gap-2 text-sm font-semibold text-gray-900 transition-colors hover:text-green-700 dark:text-white dark:hover:text-green-400"
            >
                <div
                    class="flex h-9 w-9 items-center justify-center rounded-md bg-green-600 text-white"
                >
                    <AppLogoIcon class="size-5 fill-current" />
                </div>
                AgroAsistente GT
            </Link>

            <div
                class="mt-6 rounded-lg border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-800 dark:bg-gray-900 sm:p-7"
            >
                <div class="mb-5 space-y-2 text-center">
                    <p
                        class="mx-auto inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700 dark:bg-green-950/40 dark:text-green-300"
                    >
                        Acceso seguro
                    </p>
                    <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                        {{ title }}
                    </h1>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        {{ description }}
                    </p>
                </div>

                <slot />
            </div>

            <p class="mt-4 text-center text-xs text-gray-500 dark:text-gray-500">
                Chat, análisis de imágenes y herramientas agrícolas en una sola cuenta.
            </p>
        </div>
    </div>
</template>
