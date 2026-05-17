<script setup lang="ts">
type Props = {
    titulo: string;
    descripcion: string;
    accionTexto?: string;
    ubicacion?: string;
};

withDefaults(defineProps<Props>(), {
    accionTexto: '',
    ubicacion: '',
});
</script>

<template>
    <aside
        class="rounded-lg border border-emerald-200/60 bg-emerald-50/40 px-2.5 py-2 dark:border-emerald-900/40 dark:bg-emerald-950/15"
        :data-ubicacion="ubicacion || undefined"
        aria-label="Anuncio patrocinado"
    >
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span
                class="inline-flex shrink-0 rounded-full border border-emerald-300 bg-white px-1.5 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-emerald-700 dark:border-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
            >
                Patrocinado
            </span>

            <h3 class="text-xs font-medium text-gray-800 dark:text-gray-100">
                {{ titulo }}
            </h3>

            <span class="text-[11px] text-gray-500 dark:text-gray-300">
                —
            </span>

            <p class="text-[11px] leading-4 text-gray-600 dark:text-gray-300">
                {{ descripcion }}
            </p>

            <span
                v-if="ubicacion"
                class="hidden text-[10px] text-emerald-700/80 dark:text-emerald-300/80 sm:inline"
            >
                {{ ubicacion }}
            </span>
            <span
                v-if="accionTexto"
                class="text-[11px] font-medium text-emerald-700 dark:text-emerald-300"
            >
                {{ accionTexto }}
            </span>
        </div>
    </aside>
</template>
