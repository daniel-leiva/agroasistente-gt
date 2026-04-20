<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ChevronLeft, Send, User, Bot, Paperclip, X, ImageIcon, AlertTriangle } from 'lucide-vue-next';
import { computed, watchEffect, ref, onMounted } from 'vue';
import { index, show } from '@/routes/conversaciones';
import { store as storeMensaje } from '@/routes/conversaciones/mensajes';
import imagenes from '@/routes/imagenes';

type ImagenMensaje = {
    id: number;
    nombre_original: string;
    tipo_mime: string;
};

type ResultadoAnalisis = {
    cultivo_detectado: string | null;
    problema_detectado: string | null;
    nivel_confianza: number;
    nivel_gravedad: string | null;
    accion_sugerida: string | null;
    requiere_asesor_humano: boolean;
    respuesta_texto: string;
};

type Mensaje = {
    id: number;
    rol: 'usuario' | 'asistente';
    contenido: string;
    created_at: string;
    imagenes: ImagenMensaje[];
    resultado_analisis: ResultadoAnalisis | null;
};

type Conversacion = {
    id: number;
    titulo: string | null;
    estado: string;
    mensajes: Mensaje[];
};

type CultivoClave = 'cafe' | 'melon' | 'sandia' | 'maiz' | 'frijol';
type VarianteClave = 'blanco' | 'amarillo' | 'negro';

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
    imagenes: [] as File[],
});

const esConversacionVacia = computed(() => props.conversacion.mensajes.length === 0);

const opcionesCultivo: Array<{ valor: CultivoClave; etiqueta: string }> = [
    { valor: 'cafe', etiqueta: 'Café' },
    { valor: 'melon', etiqueta: 'Melón' },
    { valor: 'sandia', etiqueta: 'Sandía' },
    { valor: 'maiz', etiqueta: 'Maíz' },
    { valor: 'frijol', etiqueta: 'Frijol' },
];

const MENSAJE_CULTIVO_NO_SOPORTADO =
    'por el momento solo puedo ayudarte con cafe melon sandia maiz y frijol';

const normalizarTexto = (texto: string): string => {
    return texto
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}+/gu, '')
        .replace(/[^a-z0-9\s]/gu, ' ')
        .replace(/\s+/gu, ' ')
        .trim();
};

const variantesPorCultivo: Record<'maiz' | 'frijol', Array<{ valor: VarianteClave; etiqueta: string }>> = {
    maiz: [
        { valor: 'blanco', etiqueta: 'Blanco' },
        { valor: 'amarillo', etiqueta: 'Amarillo' },
    ],
    frijol: [{ valor: 'negro', etiqueta: 'Negro' }],
};

const cultivoSeleccionado = ref<CultivoClave | null>(null);
const varianteSeleccionada = ref<VarianteClave | null>(null);

const necesitaVariante = computed(() => cultivoSeleccionado.value === 'maiz' || cultivoSeleccionado.value === 'frijol');

const opcionesVariante = computed(() => {
    if (cultivoSeleccionado.value === 'maiz') {
        return variantesPorCultivo.maiz;
    }

    if (cultivoSeleccionado.value === 'frijol') {
        return variantesPorCultivo.frijol;
    }

    return [];
});

const seleccionGuiadaCompleta = computed(() => {
    if (!cultivoSeleccionado.value) {
        return false;
    }

    if (necesitaVariante.value) {
        return varianteSeleccionada.value !== null;
    }

    return true;
});

const etiquetaCultivoSeleccionado = computed(() => {
    if (!cultivoSeleccionado.value) {
        return null;
    }

    return opcionesCultivo.find((opcion) => opcion.valor === cultivoSeleccionado.value)?.etiqueta ?? null;
});

const etiquetaSeleccionGuiada = computed(() => {
    if (!etiquetaCultivoSeleccionado.value) {
        return null;
    }

    if (!necesitaVariante.value) {
        return etiquetaCultivoSeleccionado.value;
    }

    const etiquetaVariante = opcionesVariante.value.find((opcion) => opcion.valor === varianteSeleccionada.value)?.etiqueta;

    if (!etiquetaVariante) {
        return null;
    }

    return `${etiquetaCultivoSeleccionado.value} ${etiquetaVariante}`;
});

const ultimoMensajeAsistente = computed(() => {
    const mensajesInvertidos = [...props.conversacion.mensajes].reverse();

    return mensajesInvertidos.find((mensaje) => mensaje.rol === 'asistente') ?? null;
});

const asistenteSolicitaCultivoSoportado = computed(() => {
    if (!ultimoMensajeAsistente.value) {
        return false;
    }

    return normalizarTexto(ultimoMensajeAsistente.value.contenido).includes(MENSAJE_CULTIVO_NO_SOPORTADO);
});

const mostrarReorientacionCultivos = computed(() => !esConversacionVacia.value && asistenteSolicitaCultivoSoportado.value);

const previsualizaciones = ref<string[]>([]);
const fileInputRef = ref<HTMLInputElement | null>(null);

const scrollContainer = ref<HTMLElement | null>(null);

const scrollToBottom = () => {
    if (scrollContainer.value) {
        scrollContainer.value.scrollTop = scrollContainer.value.scrollHeight;
    }
};

onMounted(() => {
    scrollToBottom();
});

const seleccionarCultivo = (cultivo: CultivoClave) => {
    if (cultivoSeleccionado.value === cultivo) {
        return;
    }

    cultivoSeleccionado.value = cultivo;
    varianteSeleccionada.value = null;
};

const seleccionarVariante = (variante: VarianteClave) => {
    varianteSeleccionada.value = variante;
};

const seleccionarImagenes = (event: Event) => {
    const input = event.target as HTMLInputElement;

    if (!input.files) {
        return;
    }

    const nuevos = Array.from(input.files).slice(0, 5 - form.imagenes.length);

    for (const archivo of nuevos) {
        if (form.imagenes.length >= 5) {
            break;
        }

        form.imagenes.push(archivo);
        const lector = new FileReader();
        lector.onload = (e) => {
            previsualizaciones.value.push(e.target?.result as string);
        };
        lector.readAsDataURL(archivo);
    }

    input.value = '';
};

const quitarImagen = (indice: number) => {
    form.imagenes.splice(indice, 1);
    previsualizaciones.value.splice(indice, 1);
};

const urlImagen = (imagenId: number) => imagenes.ver.url({ imagenMensaje: imagenId });

const etiquetaGravedad = (nivel: string | null) => {
    const etiquetas: Record<string, string> = { bajo: 'Baja', medio: 'Media', alto: 'Alta' };

    return nivel ? etiquetas[nivel] ?? nivel : null;
};

const colorGravedad = (nivel: string | null) => {
    if (nivel === 'alto') {
        return 'text-red-600 dark:text-red-400';
    }

    if (nivel === 'medio') {
        return 'text-yellow-600 dark:text-yellow-400';
    }

    return 'text-green-600 dark:text-green-400';
};

const esResultadoNoSoportado = (resultado: ResultadoAnalisis): boolean => {
    const textoNormalizado = normalizarTexto(resultado.respuesta_texto);

    return (
        textoNormalizado.includes(MENSAJE_CULTIVO_NO_SOPORTADO) ||
        (resultado.cultivo_detectado === null &&
            resultado.problema_detectado === null &&
            resultado.nivel_gravedad === null &&
            resultado.nivel_confianza === 0)
    );
};

const esResultadoSoportado = (resultado: ResultadoAnalisis): boolean => {
    return !esResultadoNoSoportado(resultado);
};

const mostrarConfianza = (resultado: ResultadoAnalisis): boolean => {
    return resultado.nivel_confianza > 0 && resultado.cultivo_detectado !== null && esResultadoSoportado(resultado);
};

const enviarMensaje = () => {
    const tieneContenido = form.contenido.trim() !== '';
    const tieneImagenes = form.imagenes.length > 0;

    if ((!tieneContenido && !tieneImagenes) || form.processing) {
        return;
    }

    form.post(storeMensaje.url({ conversacion: props.conversacion.id }), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            previsualizaciones.value = [];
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
            <div v-if="esConversacionVacia" class="mx-auto w-full max-w-md space-y-3 py-3">
                <div class="flex items-end gap-2">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/40">
                        <Bot class="h-5 w-5 text-green-700 dark:text-green-400" />
                    </div>
                    <div class="rounded-2xl rounded-bl-none border border-sidebar-border/70 bg-white px-4 py-2 text-sm text-gray-900 shadow-sm dark:border-sidebar-border dark:bg-zinc-900 dark:text-zinc-100">
                        Hola, soy AgroAsistente GT. ¿Con qué cultivo necesitas ayuda hoy?
                    </div>
                </div>

                <div class="ml-10 grid grid-cols-2 gap-2">
                    <button
                        v-for="cultivo in opcionesCultivo"
                        :key="cultivo.valor"
                        type="button"
                        @click="seleccionarCultivo(cultivo.valor)"
                        class="min-h-10 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                        :class="
                            cultivoSeleccionado === cultivo.valor
                                ? 'border-green-600 bg-green-50 text-green-700 dark:border-green-500 dark:bg-green-950/30 dark:text-green-300'
                                : 'border-gray-300 bg-white text-gray-700 hover:border-green-500 hover:text-green-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-green-500 dark:hover:text-green-300'
                        "
                    >
                        {{ cultivo.etiqueta }}
                    </button>
                </div>

                <div v-if="necesitaVariante" class="ml-10 rounded-lg border border-gray-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
                    <p class="text-xs font-medium text-gray-500 dark:text-zinc-400">
                        Selecciona una variante:
                    </p>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <button
                            v-for="variante in opcionesVariante"
                            :key="variante.valor"
                            type="button"
                            @click="seleccionarVariante(variante.valor)"
                            class="min-h-10 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                            :class="
                                varianteSeleccionada === variante.valor
                                    ? 'border-green-600 bg-green-50 text-green-700 dark:border-green-500 dark:bg-green-950/30 dark:text-green-300'
                                    : 'border-gray-300 bg-white text-gray-700 hover:border-green-500 hover:text-green-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-green-500 dark:hover:text-green-300'
                            "
                        >
                            {{ variante.etiqueta }}
                        </button>
                    </div>
                </div>

                <div v-if="seleccionGuiadaCompleta" class="flex items-end gap-2">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/40">
                        <Bot class="h-5 w-5 text-green-700 dark:text-green-400" />
                    </div>
                    <div class="rounded-2xl rounded-bl-none border border-sidebar-border/70 bg-white px-4 py-2 text-sm text-gray-900 shadow-sm dark:border-sidebar-border dark:bg-zinc-900 dark:text-zinc-100">
                        <p v-if="etiquetaSeleccionGuiada" class="font-medium text-green-700 dark:text-green-300">
                            Perfecto, trabajaremos con {{ etiquetaSeleccionGuiada }}.
                        </p>
                        <p class="mt-1">
                            Cuéntame qué problema observas y, si puedes, sube una foto.
                        </p>
                    </div>
                </div>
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
                        <!-- Imágenes adjuntas (mensajes del usuario) -->
                        <div v-if="mensaje.imagenes && mensaje.imagenes.length > 0" class="mb-2 flex flex-wrap gap-2">
                            <a
                                v-for="imagen in mensaje.imagenes"
                                :key="imagen.id"
                                :href="urlImagen(imagen.id)"
                                target="_blank"
                                class="flex items-center gap-1 rounded-lg bg-white/20 px-2 py-1 text-xs hover:bg-white/30"
                            >
                                <ImageIcon class="h-3 w-3" />
                                <span class="max-w-[120px] truncate">{{ imagen.nombre_original }}</span>
                            </a>
                        </div>

                        {{ mensaje.contenido }}
                    </div>

                    <!-- Avatar Usuario -->
                    <div v-if="mensaje.rol === 'usuario'" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-zinc-200 dark:bg-zinc-800">
                        <User class="h-5 w-5 text-zinc-600 dark:text-zinc-400" />
                    </div>
                </div>

                <!-- Resultado del análisis visual (debajo del mensaje del usuario con imágenes) -->
                <div
                    v-if="
                        mensaje.rol === 'usuario' &&
                        mensaje.resultado_analisis &&
                        esResultadoSoportado(mensaje.resultado_analisis)
                    "
                    class="mt-2 max-w-[85%] md:max-w-[70%] w-full"
                >
                    <div class="rounded-xl border border-green-200 bg-green-50 px-3 py-2 text-xs dark:border-green-900/40 dark:bg-green-950/30">
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            <span v-if="mensaje.resultado_analisis.cultivo_detectado" class="text-gray-700 dark:text-zinc-300">
                                🌱 <strong>Cultivo:</strong> {{ mensaje.resultado_analisis.cultivo_detectado }}
                            </span>
                            <span v-if="mensaje.resultado_analisis.problema_detectado" class="text-gray-700 dark:text-zinc-300">
                                🔍 <strong>Problema:</strong> {{ mensaje.resultado_analisis.problema_detectado }}
                            </span>
                            <span v-if="mensaje.resultado_analisis.nivel_gravedad" :class="colorGravedad(mensaje.resultado_analisis.nivel_gravedad)">
                                ⚠️ <strong>Gravedad:</strong> {{ etiquetaGravedad(mensaje.resultado_analisis.nivel_gravedad) }}
                            </span>
                            <span
                                v-if="mostrarConfianza(mensaje.resultado_analisis)"
                                class="text-gray-500 dark:text-zinc-400"
                            >
                                Confianza: {{ mensaje.resultado_analisis.nivel_confianza }}%
                            </span>
                        </div>
                        <div v-if="mensaje.resultado_analisis.requiere_asesor_humano" class="mt-1 flex items-center gap-1 text-amber-700 dark:text-amber-400">
                            <AlertTriangle class="h-3 w-3" />
                            <span>Se recomienda consultar con un asesor agrícola.</span>
                        </div>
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
                <div v-if="mostrarReorientacionCultivos" class="mb-3 rounded-lg border border-green-200 bg-green-50 p-3 dark:border-green-900/40 dark:bg-green-950/20">
                    <p class="text-xs font-medium text-green-800 dark:text-green-300">
                        Selecciona uno de los cultivos soportados:
                    </p>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">
                        <button
                            v-for="cultivo in opcionesCultivo"
                            :key="`reorientacion-${cultivo.valor}`"
                            type="button"
                            @click="seleccionarCultivo(cultivo.valor)"
                            class="min-h-10 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                            :class="
                                cultivoSeleccionado === cultivo.valor
                                    ? 'border-green-600 bg-green-100 text-green-800 dark:border-green-500 dark:bg-green-950/40 dark:text-green-200'
                                    : 'border-gray-300 bg-white text-gray-700 hover:border-green-500 hover:text-green-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-green-500 dark:hover:text-green-300'
                            "
                        >
                            {{ cultivo.etiqueta }}
                        </button>
                    </div>

                    <div v-if="necesitaVariante" class="mt-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
                        <p class="text-xs font-medium text-gray-500 dark:text-zinc-400">
                            Selecciona una variante:
                        </p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <button
                                v-for="variante in opcionesVariante"
                                :key="`reorientacion-variante-${variante.valor}`"
                                type="button"
                                @click="seleccionarVariante(variante.valor)"
                                class="min-h-10 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                                :class="
                                    varianteSeleccionada === variante.valor
                                        ? 'border-green-600 bg-green-50 text-green-700 dark:border-green-500 dark:bg-green-950/30 dark:text-green-300'
                                        : 'border-gray-300 bg-white text-gray-700 hover:border-green-500 hover:text-green-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-green-500 dark:hover:text-green-300'
                                "
                            >
                                {{ variante.etiqueta }}
                            </button>
                        </div>
                    </div>

                    <p v-if="seleccionGuiadaCompleta" class="mt-2 text-xs text-green-800 dark:text-green-300">
                        Cuéntame qué problema observas y, si puedes, sube una foto.
                    </p>
                </div>

                <!-- Previsualización de imágenes seleccionadas -->
                <div v-if="previsualizaciones.length > 0" class="mb-2 flex flex-wrap gap-2">
                    <div
                        v-for="(src, i) in previsualizaciones"
                        :key="i"
                        class="relative"
                    >
                        <img :src="src" alt="Imagen adjunta" class="h-16 w-16 rounded-lg object-cover border border-gray-300 dark:border-zinc-700" />
                        <button
                            type="button"
                            @click="quitarImagen(i)"
                            class="absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-red-500 text-white hover:bg-red-600"
                        >
                            <X class="h-3 w-3" />
                        </button>
                    </div>
                </div>

                <form @submit.prevent="enviarMensaje" class="relative flex items-center gap-2">
                    <!-- Botón adjuntar imagen -->
                    <button
                        type="button"
                        :disabled="form.imagenes.length >= 5 || form.processing"
                        @click="fileInputRef?.click()"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-gray-300 text-gray-500 transition-colors hover:border-green-600 hover:text-green-600 disabled:opacity-40 dark:border-zinc-700 dark:text-zinc-400"
                        title="Adjuntar imagen"
                    >
                        <Paperclip class="h-5 w-5" />
                    </button>

                    <input
                        ref="fileInputRef"
                        type="file"
                        accept="image/jpeg,image/jpg,image/png,image/webp"
                        multiple
                        class="hidden"
                        @change="seleccionarImagenes"
                    />

                    <input
                        v-model="form.contenido"
                        type="text"
                        :placeholder="
                            seleccionGuiadaCompleta && etiquetaSeleccionGuiada
                                ? `Ej: En ${etiquetaSeleccionGuiada.toLowerCase()} veo hojas con manchas...`
                                : 'Escribe tu mensaje o adjunta una imagen...'
                        "
                        maxlength="5000"
                        enterkeyhint="send"
                        aria-label="Mensaje para AgroAsistente GT"
                        class="flex-1 rounded-full border border-gray-300 bg-gray-50 px-4 py-2 text-sm focus:border-green-600 focus:outline-none focus:ring-1 focus:ring-green-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:focus:border-green-500 dark:focus:ring-green-500"
                        :disabled="form.processing"
                        autofocus
                    />
                    <button
                        type="submit"
                        :disabled="form.processing || (form.contenido.trim() === '' && form.imagenes.length === 0)"
                        class="flex h-10 w-10 items-center justify-center rounded-full bg-green-600 text-white transition-colors hover:bg-green-700 disabled:opacity-50"
                    >
                        <Send class="h-5 w-5" />
                    </button>
                </form>
                <p class="mt-2 text-center text-[10px] text-gray-400 dark:text-zinc-500">
                    AgroAsistente GT puede cometer errores. Verifica informacion importante antes de aplicar una accion.
                </p>
            </div>
        </div>
    </div>
</template>
