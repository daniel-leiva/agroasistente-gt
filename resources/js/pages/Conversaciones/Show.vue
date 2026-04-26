<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ChevronLeft, Send, User, Bot, Paperclip, X, ImageIcon, AlertTriangle } from 'lucide-vue-next';
import { computed, watch, watchEffect, ref, onMounted, onBeforeUnmount } from 'vue';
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

type ImagenVisor = {
    id: number;
    src: string;
    alt: string;
    nombre: string;
};

type MensajeUsuarioRender = {
    esEnriquecido: boolean;
    etiquetaCultivo: string | null;
    textoVisible: string;
    esSoloImagen: boolean;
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
const imagenesConError = ref<Record<number, boolean>>({});
const imagenVisor = ref<ImagenVisor | null>(null);
const imagenVisorConError = ref(false);
const overflowPrevioBody = ref('');
const ultimoEnvio = ref<{ tieneTexto: boolean; tieneImagenes: boolean } | null>(null);

const scrollContainer = ref<HTMLElement | null>(null);

const scrollToBottom = () => {
    if (scrollContainer.value) {
        scrollContainer.value.scrollTop = scrollContainer.value.scrollHeight;
    }
};

const cerrarVisor = () => {
    imagenVisor.value = null;
    imagenVisorConError.value = false;
};

const abrirVisor = (imagen: ImagenMensaje) => {
    imagenVisor.value = {
        id: imagen.id,
        src: urlImagen(imagen.id),
        alt: altImagen(imagen),
        nombre: imagen.nombre_original.trim() !== '' ? imagen.nombre_original : 'Imagen adjunta',
    };
    imagenVisorConError.value = false;
};

const seleccionarCultivo = (cultivo: CultivoClave) => {
    if (cultivoSeleccionado.value === cultivo) {
        if (cultivo === 'frijol' && varianteSeleccionada.value === null) {
            varianteSeleccionada.value = 'negro';
        }

        return;
    }

    cultivoSeleccionado.value = cultivo;

    if (cultivo === 'frijol') {
        varianteSeleccionada.value = 'negro';

        return;
    }

    varianteSeleccionada.value = null;
};

const seleccionarVariante = (variante: VarianteClave) => {
    varianteSeleccionada.value = variante;
};

const limpiarSeleccionGuiada = () => {
    cultivoSeleccionado.value = null;
    varianteSeleccionada.value = null;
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

const altImagen = (imagen: ImagenMensaje): string => {
    const nombreOriginal = imagen.nombre_original.trim();

    if (nombreOriginal !== '') {
        return `Imagen adjunta: ${nombreOriginal}`;
    }

    return 'Imagen adjunta del chat';
};

const imagenCargada = (imagenId: number): boolean => {
    return !imagenesConError.value[imagenId];
};

const marcarErrorImagen = (imagenId: number) => {
    imagenesConError.value = {
        ...imagenesConError.value,
        [imagenId]: true,
    };
};

const marcarErrorVisor = () => {
    imagenVisorConError.value = true;
};

const manejarEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && imagenVisor.value) {
        cerrarVisor();
    }
};

watch(imagenVisor, (valorActual) => {
    if (typeof document === 'undefined') {
        return;
    }

    if (valorActual) {
        overflowPrevioBody.value = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return;
    }

    document.body.style.overflow = overflowPrevioBody.value;
});

onMounted(() => {
    scrollToBottom();
    window.addEventListener('keydown', manejarEscape);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', manejarEscape);

    if (typeof document !== 'undefined') {
        document.body.style.overflow = overflowPrevioBody.value;
    }
});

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

const cacheRenderMensajeUsuario = new Map<string, MensajeUsuarioRender>();

const formatearEtiquetaCultivo = (etiqueta: string): string => {
    return etiqueta
        .trim()
        .split(/\s+/u)
        .map((palabra) => {
            if (palabra === '') {
                return '';
            }

            return palabra.charAt(0).toLocaleUpperCase('es-GT') + palabra.slice(1);
        })
        .join(' ');
};

const obtenerRenderMensajeUsuario = (contenido: string): MensajeUsuarioRender => {
    const contenidoLimpio = contenido.trim();

    if (contenidoLimpio === '') {
        return {
            esEnriquecido: false,
            etiquetaCultivo: null,
            textoVisible: '',
            esSoloImagen: false,
        };
    }

    const cacheado = cacheRenderMensajeUsuario.get(contenidoLimpio);

    if (cacheado) {
        return cacheado;
    }

    const consultaMatch = contenidoLimpio.match(/^Cultivo seleccionado:\s*(.+?)\.\s*Consulta del usuario:\s*([\s\S]+)$/iu);

    if (consultaMatch) {
        const render: MensajeUsuarioRender = {
            esEnriquecido: true,
            etiquetaCultivo: formatearEtiquetaCultivo(consultaMatch[1]),
            textoVisible: consultaMatch[2].trim(),
            esSoloImagen: false,
        };

        cacheRenderMensajeUsuario.set(contenidoLimpio, render);

        return render;
    }

    const imagenUnaMatch = contenidoLimpio.match(
        /^Cultivo seleccionado:\s*(.+?)\.\s*El usuario adjunt[oó]\s+una imagen para an[aá]lisis\.\s*$/iu
    );

    if (imagenUnaMatch) {
        const render: MensajeUsuarioRender = {
            esEnriquecido: true,
            etiquetaCultivo: formatearEtiquetaCultivo(imagenUnaMatch[1]),
            textoVisible: 'Imagen adjunta para análisis',
            esSoloImagen: true,
        };

        cacheRenderMensajeUsuario.set(contenidoLimpio, render);

        return render;
    }

    const imagenVariasMatch = contenidoLimpio.match(
        /^Cultivo seleccionado:\s*(.+?)\.\s*El usuario adjunt[oó]\s+(?:\d+|varias)\s+im[aá]genes para an[aá]lisis\.\s*$/iu
    );

    if (imagenVariasMatch) {
        const render: MensajeUsuarioRender = {
            esEnriquecido: true,
            etiquetaCultivo: formatearEtiquetaCultivo(imagenVariasMatch[1]),
            textoVisible: 'Imágenes adjuntas para análisis',
            esSoloImagen: true,
        };

        cacheRenderMensajeUsuario.set(contenidoLimpio, render);

        return render;
    }

    const normal: MensajeUsuarioRender = {
        esEnriquecido: false,
        etiquetaCultivo: null,
        textoVisible: contenidoLimpio,
        esSoloImagen: false,
    };
    cacheRenderMensajeUsuario.set(contenidoLimpio, normal);

    return normal;
};

const mensajeUsuarioEsEnriquecido = (contenido: string): boolean => {
    return obtenerRenderMensajeUsuario(contenido).esEnriquecido;
};

const etiquetaCultivoMensajeUsuario = (contenido: string): string | null => {
    return obtenerRenderMensajeUsuario(contenido).etiquetaCultivo;
};

const textoVisibleMensajeUsuario = (contenido: string): string => {
    return obtenerRenderMensajeUsuario(contenido).textoVisible;
};

const textoYaIncluyeContextoCultivo = (texto: string, etiquetaCultivo: string): boolean => {
    const textoNormalizado = normalizarTexto(texto);
    const cultivoNormalizado = normalizarTexto(etiquetaCultivo);

    return textoNormalizado.includes('cultivo seleccionado') || textoNormalizado.includes(cultivoNormalizado);
};

const construirContenidoConContextoGuiado = (
    contenidoOriginal: string,
    tieneImagenes: boolean,
    cantidadImagenes: number
): string => {
    const contenidoLimpio = contenidoOriginal.trim();
    const etiquetaSeleccion = etiquetaSeleccionGuiada.value;

    if (!etiquetaSeleccion) {
        return contenidoLimpio;
    }

    const cultivoContexto = etiquetaSeleccion.toLowerCase();

    if (contenidoLimpio !== '') {
        if (textoYaIncluyeContextoCultivo(contenidoLimpio, cultivoContexto)) {
            return contenidoLimpio;
        }

        return `Cultivo seleccionado: ${cultivoContexto}. Consulta del usuario: ${contenidoLimpio}`;
    }

    if (tieneImagenes) {
        if (cantidadImagenes > 1) {
            return `Cultivo seleccionado: ${cultivoContexto}. El usuario adjuntó ${cantidadImagenes} imágenes para análisis.`;
        }

        return `Cultivo seleccionado: ${cultivoContexto}. El usuario adjuntó una imagen para análisis.`;
    }

    return contenidoLimpio;
};

const textoIndicadorProcesando = computed(() => {
    if (!form.processing) {
        return '';
    }

    if (ultimoEnvio.value?.tieneImagenes && ultimoEnvio.value?.tieneTexto) {
        return 'Analizando imagen y consulta...';
    }

    if (ultimoEnvio.value?.tieneImagenes) {
        return 'Analizando imagen...';
    }

    return 'Analizando tu consulta...';
});

const enviarMensaje = () => {
    const contenidoOriginal = form.contenido;
    const contenidoLimpio = contenidoOriginal.trim();
    const tieneContenido = contenidoLimpio !== '';
    const tieneImagenes = form.imagenes.length > 0;

    if ((!tieneContenido && !tieneImagenes) || form.processing) {
        return;
    }

    const contenidoParaEnviar = construirContenidoConContextoGuiado(
        contenidoOriginal,
        tieneImagenes,
        form.imagenes.length
    );
    const contenidoFueEnriquecido = contenidoParaEnviar !== contenidoOriginal;

    if (contenidoFueEnriquecido) {
        form.contenido = contenidoParaEnviar;
    }

    ultimoEnvio.value = {
        tieneTexto: tieneContenido,
        tieneImagenes,
    };

    let envioExitoso = false;

    form.post(storeMensaje.url({ conversacion: props.conversacion.id }), {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => {
            setTimeout(scrollToBottom, 0);
        },
        onSuccess: () => {
            envioExitoso = true;
            form.reset();
            previsualizaciones.value = [];
            setTimeout(scrollToBottom, 100);
        },
        onError: () => {
            if (contenidoFueEnriquecido) {
                form.contenido = contenidoOriginal;
            }
        },
        onFinish: () => {
            if (!envioExitoso && contenidoFueEnriquecido) {
                form.contenido = contenidoOriginal;
            }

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
                        <div
                            v-if="mensaje.rol === 'usuario' && mensaje.imagenes && mensaje.imagenes.length > 0"
                            class="mb-3 grid gap-2"
                            :class="mensaje.imagenes.length === 1 ? 'grid-cols-1' : 'grid-cols-2 md:grid-cols-3'"
                        >
                            <div
                                v-for="imagen in mensaje.imagenes"
                                :key="imagen.id"
                                class="w-full max-w-[220px]"
                            >
                                <button
                                    v-if="imagenCargada(imagen.id)"
                                    type="button"
                                    @click="abrirVisor(imagen)"
                                    class="block"
                                >
                                    <img
                                        :src="urlImagen(imagen.id)"
                                        :alt="altImagen(imagen)"
                                        loading="lazy"
                                        class="h-auto max-h-56 w-full rounded-xl border border-white/30 bg-white/10 object-cover"
                                        @error="marcarErrorImagen(imagen.id)"
                                    />
                                </button>

                                <button
                                    v-else
                                    type="button"
                                    @click="abrirVisor(imagen)"
                                    class="flex min-h-20 w-full items-center justify-center gap-2 rounded-xl border border-white/30 bg-black/10 px-3 py-2 text-xs hover:bg-black/15"
                                >
                                    <ImageIcon class="h-4 w-4 shrink-0" />
                                    <span class="break-all text-left">{{ imagen.nombre_original || 'Intentar abrir imagen adjunta' }}</span>
                                </button>

                                <p class="mt-1 truncate text-[10px] text-white/80">
                                    {{ imagen.nombre_original || 'Imagen adjunta' }}
                                </p>
                            </div>
                        </div>

                        <template v-if="mensaje.rol === 'usuario' && mensajeUsuarioEsEnriquecido(mensaje.contenido)">
                            <p
                                v-if="etiquetaCultivoMensajeUsuario(mensaje.contenido)"
                                class="mb-1 inline-flex rounded-full border border-white/35 bg-white/20 px-2 py-0.5 text-[10px] font-semibold tracking-wide text-white"
                            >
                                {{ etiquetaCultivoMensajeUsuario(mensaje.contenido) }}
                            </p>
                            <p>{{ textoVisibleMensajeUsuario(mensaje.contenido) }}</p>
                        </template>
                        <template v-else>
                            {{ mensaje.contenido }}
                        </template>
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

            <div v-if="form.processing" class="flex flex-col items-start">
                <div class="flex items-end gap-2 max-w-[85%] md:max-w-[70%]">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/40">
                        <Bot class="h-5 w-5 text-green-700 dark:text-green-400" />
                    </div>

                    <div class="rounded-2xl rounded-bl-none border border-sidebar-border/70 bg-white px-4 py-2 text-sm text-gray-900 shadow-sm dark:border-sidebar-border dark:bg-zinc-900 dark:text-zinc-100">
                        <p>{{ textoIndicadorProcesando }}</p>
                        <div class="mt-1 flex items-center gap-1.5">
                            <span class="h-2 w-2 rounded-full bg-green-500/85 animate-bounce [animation-delay:-0.2s]" />
                            <span class="h-2 w-2 rounded-full bg-green-500/85 animate-bounce [animation-delay:-0.1s]" />
                            <span class="h-2 w-2 rounded-full bg-green-500/85 animate-bounce" />
                        </div>
                    </div>
                </div>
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

                <div
                    v-if="etiquetaSeleccionGuiada"
                    class="mb-3 flex items-start justify-between gap-3 rounded-lg border border-green-200 bg-green-50 p-3 dark:border-green-900/40 dark:bg-green-950/20"
                >
                    <div>
                        <p class="text-xs font-medium text-green-800 dark:text-green-300">
                            Cultivo seleccionado: {{ etiquetaSeleccionGuiada }}
                        </p>
                        <p class="mt-1 text-[11px] text-green-700/90 dark:text-green-300/90">
                            Este contexto se enviará junto con tu consulta.
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="limpiarSeleccionGuiada"
                        class="shrink-0 rounded-md border border-green-300 bg-white px-2.5 py-1 text-xs font-medium text-green-700 transition-colors hover:bg-green-100 dark:border-green-700 dark:bg-green-950/40 dark:text-green-300 dark:hover:bg-green-950/60"
                    >
                        Limpiar
                    </button>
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

        <div
            v-if="imagenVisor"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
            @click.self="cerrarVisor"
        >
            <div class="relative w-full max-w-4xl">
                <button
                    type="button"
                    @click="cerrarVisor"
                    class="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center rounded-full border border-white/30 bg-black/55 text-white hover:bg-black/75"
                    aria-label="Cerrar visor de imagen"
                >
                    <X class="h-4 w-4" />
                </button>

                <div class="rounded-2xl bg-black/30 p-2">
                    <img
                        v-if="!imagenVisorConError"
                        :src="imagenVisor.src"
                        :alt="imagenVisor.alt"
                        class="mx-auto max-h-[78vh] w-auto max-w-full rounded-xl object-contain"
                        @error="marcarErrorVisor"
                    />

                    <div
                        v-else
                        class="flex min-h-52 flex-col items-center justify-center gap-2 rounded-xl border border-white/20 bg-black/40 px-4 py-6 text-center text-sm text-white"
                    >
                        <ImageIcon class="h-6 w-6" />
                        <p>No se pudo cargar la imagen en el visor.</p>
                        <p class="text-xs text-white/80">{{ imagenVisor.nombre }}</p>
                    </div>

                    <p class="mt-2 truncate px-2 text-center text-xs text-white/85">
                        {{ imagenVisor.nombre }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
