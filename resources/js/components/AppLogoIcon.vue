<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <img
        src="/brand/agroasistente-icon.png"
        alt="Agroasistente"
        :class="['object-contain', className]"
        v-bind="$attrs"
    />
</template>
