<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm, usePoll } from '@inertiajs/vue3';
import { ChevronLeft, Send, User, Bot, Plus, Paperclip, Camera, X, ImageIcon, AlertTriangle, Mic, Square, Trash2, Volume2 } from 'lucide-vue-next';
import { computed, watch, watchEffect, ref, onMounted, onBeforeUnmount } from 'vue';
import AnuncioPatrocinado from '@/components/anuncios/AnuncioPatrocinado.vue';
import { anunciosMock } from '@/components/anuncios/anunciosMock';
import audios from '@/routes/audios';
import { index, show } from '@/routes/conversaciones';
import { store as storeMensaje } from '@/routes/conversaciones/mensajes';
import imagenes from '@/routes/imagenes';
import { store as storeTtsMensaje } from '@/routes/mensajes/tts';

type ImagenMensaje = {
    id: number;
    nombre_original: string;
    tipo_mime: string;
};

type AudioMensaje = {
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
    estado_ia: 'pendiente' | 'procesando' | 'completado' | 'error' | null;
    error_ia: string | null;
    procesado_ia_en: string | null;
    created_at: string;
    imagenes: ImagenMensaje[];
    audios: AudioMensaje[];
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
type AudioEstado = 'inactivo' | 'solicitando_permiso' | 'grabando' | 'grabacion_lista' | 'error' | 'cancelado';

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
    audio: null as File | null,
});

const anuncioChat = anunciosMock.chat;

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
const hayMensajesProcesando = computed(() => props.conversacion.mensajes.some((mensaje) => mensaje.estado_ia === 'procesando'));

const previsualizaciones = ref<string[]>([]);
const fileInputRef = ref<HTMLInputElement | null>(null);
const cameraInputRef = ref<HTMLInputElement | null>(null);
const botonAdjuntosRef = ref<HTMLButtonElement | null>(null);
const menuAdjuntosRef = ref<HTMLElement | null>(null);
const menuAdjuntosAbierto = ref(false);
const imagenesConError = ref<Record<number, boolean>>({});
const imagenVisor = ref<ImagenVisor | null>(null);
const imagenVisorConError = ref(false);
const overflowPrevioBody = ref('');
const ultimoEnvio = ref<{ tieneTexto: boolean; tieneImagenes: boolean; tieneAudio: boolean } | null>(null);
const audioEstado = ref<AudioEstado>('inactivo');
const mensajeAudio = ref('');
const mensajeErrorEnvio = ref('');
const audiosAsistenteGenerados = ref<Record<number, AudioMensaje[]>>({});
const ttsProcesandoPorMensaje = ref<Record<number, boolean>>({});
const ttsErrorPorMensaje = ref<Record<number, string>>({});
const audioTemporal = ref<{ blob: Blob; file: File; url: string; mimeType: string } | null>(null);
const mediaRecorderRef = ref<MediaRecorder | null>(null);
const mediaStreamRef = ref<MediaStream | null>(null);
const partesAudio = ref<Blob[]>([]);
const tiempoGrabacionSegundos = ref(0);
const intervaloDuracionGrabacion = ref<ReturnType<typeof setInterval> | null>(null);
const timeoutLimiteGrabacion = ref<ReturnType<typeof setTimeout> | null>(null);
const cancelandoGrabacion = ref(false);

const scrollContainer = ref<HTMLElement | null>(null);
const montado = ref(false);
const DURACION_MAXIMA_AUDIO_SEGUNDOS = 90;
const MIME_TYPES_AUDIO_PREFERIDOS = [
    'audio/webm;codecs=opus',
    'audio/webm',
    'audio/ogg;codecs=opus',
    'audio/ogg',
];

const audioGrabando = computed(() => audioEstado.value === 'grabando');
const audioListo = computed(() => audioEstado.value === 'grabacion_lista');
const tieneAudioListo = computed(() => audioTemporal.value !== null);
const accionesAdjuntosDeshabilitadas = computed(() => {
    return form.imagenes.length >= 5 || form.processing || audioGrabando.value || audioEstado.value === 'solicitando_permiso';
});
const duracionGrabacionFormateada = computed(() => formatearDuracion(tiempoGrabacionSegundos.value));
const duracionMaximaAudioFormateada = computed(() => formatearDuracion(DURACION_MAXIMA_AUDIO_SEGUNDOS));
const tamanoAudioFormateado = computed(() => {
    if (!audioTemporal.value) {
        return null;
    }

    const tamanoBytes = audioTemporal.value.file.size;

    if (tamanoBytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(tamanoBytes / 1024))} KB`;
    }

    return `${(tamanoBytes / (1024 * 1024)).toFixed(1)} MB`;
});
const puedeIniciarGrabacion = computed(() => {
    return !form.processing && !audioGrabando.value && audioEstado.value !== 'solicitando_permiso';
});
const clasesEstadoAudio = computed(() => {
    if (audioEstado.value === 'error') {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-900/40 dark:bg-red-950/20 dark:text-red-200';
    }

    if (audioEstado.value === 'grabando') {
        return 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/40 dark:bg-amber-950/20 dark:text-amber-200';
    }

    if (audioEstado.value === 'cancelado') {
        return 'border-zinc-300 bg-zinc-50 text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-300';
    }

    return 'border-green-200 bg-green-50 text-green-800 dark:border-green-900/40 dark:bg-green-950/20 dark:text-green-200';
});
const tituloEstadoAudio = computed(() => {
    if (audioEstado.value === 'solicitando_permiso') {
        return 'Solicitando permiso de micrófono...';
    }

    if (audioEstado.value === 'grabando') {
        return 'Grabando audio';
    }

    if (audioEstado.value === 'grabacion_lista') {
        return 'Grabación lista';
    }

    if (audioEstado.value === 'error') {
        return 'No se pudo grabar audio';
    }

    if (audioEstado.value === 'cancelado') {
        return 'Grabación cancelada';
    }

    return '';
});

const scrollToBottom = () => {
    if (scrollContainer.value) {
        scrollContainer.value.scrollTop = scrollContainer.value.scrollHeight;
    }
};

const { start: iniciarPollingProcesamiento, stop: detenerPollingProcesamiento } = usePoll(
    2000,
    {
        only: ['conversacion'],
        onFinish: () => {
            if (hayMensajesProcesando.value) {
                setTimeout(scrollToBottom, 100);
            }
        },
    },
    {
        autoStart: false,
    },
);

watch(
    hayMensajesProcesando,
    (hayProcesamiento) => {
        if (hayProcesamiento) {
            iniciarPollingProcesamiento();

            return;
        }

        detenerPollingProcesamiento();
    },
    { immediate: true },
);

const obtenerCompatibilidadGrabacion = (): {
    mediaDevices: boolean;
    getUserMedia: boolean;
    mediaRecorder: boolean;
    mediaRecorderCtor: typeof MediaRecorder | undefined;
} => {
    const mediaDevices = typeof navigator !== 'undefined' && !!navigator.mediaDevices;
    const getUserMedia = mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function';
    const mediaRecorderCtor = typeof globalThis !== 'undefined' ? globalThis.MediaRecorder : undefined;
    const mediaRecorder = typeof mediaRecorderCtor !== 'undefined';

    return {
        mediaDevices,
        getUserMedia,
        mediaRecorder,
        mediaRecorderCtor,
    };
};

const obtenerContextoSeguridadMicrofono = (): {
    isSecureContext: boolean;
    protocol: string;
    hostname: string;
    esLocalhost: boolean;
    esHttps: boolean;
    esContextoSeguro: boolean;
} => {
    const protocol = typeof location !== 'undefined' ? location.protocol : '';
    const hostname = typeof location !== 'undefined' ? location.hostname : '';
    const esLocalhost = hostname === 'localhost' || hostname === '127.0.0.1' || hostname === '::1' || hostname === '[::1]';
    const esHttps = protocol === 'https:';
    const isSecureContext = typeof window !== 'undefined' ? !!window.isSecureContext : false;
    const esContextoSeguro = isSecureContext || esHttps || esLocalhost;

    return {
        isSecureContext,
        protocol,
        hostname,
        esLocalhost,
        esHttps,
        esContextoSeguro,
    };
};

const formatearDuracion = (segundosTotales: number): string => {
    const minutos = Math.floor(segundosTotales / 60)
        .toString()
        .padStart(2, '0');
    const segundos = Math.floor(segundosTotales % 60)
        .toString()
        .padStart(2, '0');

    return `${minutos}:${segundos}`;
};

const obtenerExtensionAudio = (mimeType: string): string => {
    if (mimeType.includes('webm')) {
        return 'webm';
    }

    if (mimeType.includes('ogg')) {
        return 'ogg';
    }

    if (mimeType.includes('mp4')) {
        return 'm4a';
    }

    if (mimeType.includes('mpeg') || mimeType.includes('mp3')) {
        return 'mp3';
    }

    return 'wav';
};

const obtenerMimeTypeGrabacion = (mediaRecorderCtor: typeof MediaRecorder | undefined): string | undefined => {
    if (!mediaRecorderCtor) {
        return undefined;
    }

    if (typeof mediaRecorderCtor.isTypeSupported !== 'function') {
        return undefined;
    }

    return MIME_TYPES_AUDIO_PREFERIDOS.find((mimeType) => mediaRecorderCtor.isTypeSupported(mimeType));
};

const detenerTemporizadoresGrabacion = () => {
    if (intervaloDuracionGrabacion.value !== null) {
        clearInterval(intervaloDuracionGrabacion.value);
        intervaloDuracionGrabacion.value = null;
    }

    if (timeoutLimiteGrabacion.value !== null) {
        clearTimeout(timeoutLimiteGrabacion.value);
        timeoutLimiteGrabacion.value = null;
    }
};

const detenerTracksMicrofono = () => {
    if (!mediaStreamRef.value) {
        return;
    }

    for (const track of mediaStreamRef.value.getTracks()) {
        track.stop();
    }

    mediaStreamRef.value = null;
};

const liberarAudioTemporal = () => {
    if (!audioTemporal.value) {
        return;
    }

    URL.revokeObjectURL(audioTemporal.value.url);
    audioTemporal.value = null;
};

const iniciarTemporizadoresGrabacion = () => {
    detenerTemporizadoresGrabacion();
    tiempoGrabacionSegundos.value = 0;

    intervaloDuracionGrabacion.value = setInterval(() => {
        tiempoGrabacionSegundos.value += 1;
    }, 1000);

    timeoutLimiteGrabacion.value = setTimeout(() => {
        if (!audioGrabando.value) {
            return;
        }

        mensajeAudio.value = `Se alcanzó el límite de ${DURACION_MAXIMA_AUDIO_SEGUNDOS} segundos.`;
        detenerGrabacion();
    }, DURACION_MAXIMA_AUDIO_SEGUNDOS * 1000);
};

const mensajeErrorAudio = (error: unknown): string => {
    if (error instanceof DOMException) {
        if (error.name === 'NotAllowedError' || error.name === 'SecurityError') {
            return 'No se concedió permiso para usar el micrófono.';
        }

        if (error.name === 'NotFoundError' || error.name === 'DevicesNotFoundError') {
            return 'No se encontró un micrófono disponible.';
        }

        if (error.name === 'NotReadableError') {
            return 'No fue posible acceder al micrófono en este momento.';
        }
    }

    return 'Ocurrió un error inesperado al intentar grabar audio.';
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

const cerrarMenuAdjuntos = () => {
    menuAdjuntosAbierto.value = false;
};

const alternarMenuAdjuntos = () => {
    if (accionesAdjuntosDeshabilitadas.value) {
        return;
    }

    menuAdjuntosAbierto.value = !menuAdjuntosAbierto.value;
};

const abrirSelectorGaleria = () => {
    if (accionesAdjuntosDeshabilitadas.value) {
        return;
    }

    cerrarMenuAdjuntos();
    fileInputRef.value?.click();
};

const abrirSelectorCamara = () => {
    if (accionesAdjuntosDeshabilitadas.value) {
        return;
    }

    cerrarMenuAdjuntos();
    cameraInputRef.value?.click();
};

const seleccionarImagenes = (event: Event) => {
    cerrarMenuAdjuntos();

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

const manejarClickFueraAdjuntos = (event: MouseEvent) => {
    if (!menuAdjuntosAbierto.value) {
        return;
    }

    const target = event.target as Node | null;

    if (!target) {
        return;
    }

    if (menuAdjuntosRef.value?.contains(target) || botonAdjuntosRef.value?.contains(target)) {
        return;
    }

    cerrarMenuAdjuntos();
};

const iniciarGrabacion = async () => {
    if (!puedeIniciarGrabacion.value) {
        return;
    }

    const compatibilidad = obtenerCompatibilidadGrabacion();
    const contextoSeguridad = obtenerContextoSeguridadMicrofono();

    const sinGetUserMedia = !compatibilidad.getUserMedia;
    const sinMediaRecorder = !compatibilidad.mediaRecorder || !compatibilidad.mediaRecorderCtor;

    if (sinGetUserMedia || sinMediaRecorder) {
        audioEstado.value = 'error';

        if (sinGetUserMedia && !contextoSeguridad.esContextoSeguro) {
            mensajeAudio.value = 'Para grabar audio, abre la aplicación con HTTPS o localhost.';
        } else {
            mensajeAudio.value = 'Tu navegador no soporta grabación de audio.';
        }

        return;
    }

    const mediaRecorderCtor = compatibilidad.mediaRecorderCtor;

    if (!mediaRecorderCtor) {
        audioEstado.value = 'error';
        mensajeAudio.value = 'Tu navegador no soporta grabación de audio.';

        return;
    }

    liberarAudioTemporal();
    partesAudio.value = [];
    mensajeAudio.value = '';
    form.audio = null;
    cancelandoGrabacion.value = false;
    audioEstado.value = 'solicitando_permiso';

    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        mediaStreamRef.value = stream;

        const mimeTypePreferido = obtenerMimeTypeGrabacion(compatibilidad.mediaRecorderCtor);
        let mimeTypeSeleccionado: string | undefined = mimeTypePreferido;
        let mediaRecorder: MediaRecorder;

        try {
            mediaRecorder = mimeTypePreferido
                ? new mediaRecorderCtor(stream, { mimeType: mimeTypePreferido })
                : new mediaRecorderCtor(stream);
        } catch {
            mimeTypeSeleccionado = undefined;
            mediaRecorder = new mediaRecorderCtor(stream);
        }

        mediaRecorderRef.value = mediaRecorder;
        partesAudio.value = [];

        mediaRecorder.onstart = () => {
            audioEstado.value = 'grabando';
            mensajeAudio.value = '';
            iniciarTemporizadoresGrabacion();
        };

        mediaRecorder.ondataavailable = (event: BlobEvent) => {
            if (event.data.size > 0) {
                partesAudio.value.push(event.data);
            }
        };

        mediaRecorder.onerror = () => {
            audioEstado.value = 'error';
            mensajeAudio.value = 'Ocurrió un error durante la grabación.';
            detenerTemporizadoresGrabacion();
            detenerTracksMicrofono();
            mediaRecorderRef.value = null;
        };

        mediaRecorder.onstop = () => {
            detenerTemporizadoresGrabacion();
            detenerTracksMicrofono();
            mediaRecorderRef.value = null;

            if (cancelandoGrabacion.value) {
                cancelandoGrabacion.value = false;

                return;
            }

            if (partesAudio.value.length === 0) {
                audioEstado.value = 'error';
                mensajeAudio.value = 'No se pudo generar una grabación válida.';

                return;
            }

            const tipoMime = mediaRecorder.mimeType || mimeTypeSeleccionado || 'audio/webm';
            const blobAudio = new Blob(partesAudio.value, { type: tipoMime });

            if (blobAudio.size === 0) {
                audioEstado.value = 'error';
                mensajeAudio.value = 'La grabación quedó vacía, intenta nuevamente.';

                return;
            }

            const extension = obtenerExtensionAudio(tipoMime);
            const archivoAudio = new File([blobAudio], `grabacion-${Date.now()}.${extension}`, { type: tipoMime });
            const urlAudio = URL.createObjectURL(blobAudio);

            audioTemporal.value = {
                blob: blobAudio,
                file: archivoAudio,
                url: urlAudio,
                mimeType: tipoMime,
            };
            audioEstado.value = 'grabacion_lista';
            mensajeAudio.value = '';
            partesAudio.value = [];
        };

        mediaRecorder.start(1000);
    } catch (error) {
        detenerTemporizadoresGrabacion();
        detenerTracksMicrofono();
        mediaRecorderRef.value = null;
        audioEstado.value = 'error';
        mensajeAudio.value = mensajeErrorAudio(error);
    }
};

const detenerGrabacion = () => {
    if (!mediaRecorderRef.value || mediaRecorderRef.value.state !== 'recording') {
        return;
    }

    mediaRecorderRef.value.stop();
};

const cancelarGrabacion = () => {
    if (audioEstado.value === 'solicitando_permiso') {
        audioEstado.value = 'cancelado';
        mensajeAudio.value = 'Se canceló la solicitud de grabación.';
        detenerTemporizadoresGrabacion();
        detenerTracksMicrofono();
        mediaRecorderRef.value = null;
        partesAudio.value = [];
        form.audio = null;

        return;
    }

    cancelandoGrabacion.value = true;
    detenerTemporizadoresGrabacion();
    detenerTracksMicrofono();
    partesAudio.value = [];
    liberarAudioTemporal();
    tiempoGrabacionSegundos.value = 0;

    if (mediaRecorderRef.value && mediaRecorderRef.value.state !== 'inactive') {
        mediaRecorderRef.value.stop();
    }

    mediaRecorderRef.value = null;
    form.audio = null;
    audioEstado.value = 'cancelado';
    mensajeAudio.value = 'Grabación cancelada.';
};

const eliminarGrabacion = () => {
    liberarAudioTemporal();
    partesAudio.value = [];
    tiempoGrabacionSegundos.value = 0;
    form.audio = null;
    audioEstado.value = 'inactivo';
    mensajeAudio.value = '';
};

const urlImagen = (imagenId: number) => imagenes.ver.url({ imagenMensaje: imagenId });
const urlAudio = (audioId: number) => audios.ver.url({ audioMensaje: audioId });
const urlTtsMensaje = (mensajeId: number) => storeTtsMensaje.url({ mensaje: mensajeId });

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

        return;
    }

    if (event.key === 'Escape' && menuAdjuntosAbierto.value) {
        cerrarMenuAdjuntos();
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
    montado.value = true;
    scrollToBottom();
    window.addEventListener('keydown', manejarEscape);
    window.addEventListener('click', manejarClickFueraAdjuntos);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', manejarEscape);
    window.removeEventListener('click', manejarClickFueraAdjuntos);
    detenerPollingProcesamiento();

    if (mediaRecorderRef.value && mediaRecorderRef.value.state !== 'inactive') {
        cancelandoGrabacion.value = true;
        mediaRecorderRef.value.stop();
    }

    detenerTemporizadoresGrabacion();
    detenerTracksMicrofono();
    liberarAudioTemporal();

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
            textoVisible: 'Imagen adjunta.',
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
            textoVisible: 'Imagen adjunta.',
            esSoloImagen: true,
        };

        cacheRenderMensajeUsuario.set(contenidoLimpio, render);

        return render;
    }

    if (/^audio adjunto\.\s*transcripci[oó]n pendiente\.?$/iu.test(contenidoLimpio)) {
        const render: MensajeUsuarioRender = {
            esEnriquecido: false,
            etiquetaCultivo: null,
            textoVisible: 'Audio adjunto.',
            esSoloImagen: false,
        };

        cacheRenderMensajeUsuario.set(contenidoLimpio, render);

        return render;
    }

    if (/^imagen y audio adjuntos\.\s*procesamiento pendiente\.?$/iu.test(contenidoLimpio)) {
        const render: MensajeUsuarioRender = {
            esEnriquecido: false,
            etiquetaCultivo: null,
            textoVisible: 'Imagen y audio adjuntos.',
            esSoloImagen: false,
        };

        cacheRenderMensajeUsuario.set(contenidoLimpio, render);

        return render;
    }

    if (/^imagen adjunta para analisis\.?$/iu.test(contenidoLimpio)) {
        const render: MensajeUsuarioRender = {
            esEnriquecido: false,
            etiquetaCultivo: null,
            textoVisible: 'Imagen adjunta.',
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

const audiosDelMensaje = (mensaje: Mensaje): AudioMensaje[] => {
    if (mensaje.rol === 'asistente') {
        return audiosAsistenteGenerados.value[mensaje.id] ?? mensaje.audios ?? [];
    }

    return mensaje.audios ?? [];
};

const mensajeAsistentePuedeGenerarTts = (mensaje: Mensaje): boolean => {
    if (mensaje.rol !== 'asistente') {
        return false;
    }

    return audiosDelMensaje(mensaje).length === 0 && mensaje.estado_ia !== 'procesando' && mensaje.contenido.trim() !== '';
};

const ttsMensajeProcesando = (mensajeId: number): boolean => {
    return ttsProcesandoPorMensaje.value[mensajeId] === true;
};

const ttsErrorMensaje = (mensajeId: number): string => {
    return ttsErrorPorMensaje.value[mensajeId] ?? '';
};

const esMensajeConAudio = (mensaje: Mensaje): boolean => {
    return mensaje.rol === 'usuario' && Array.isArray(mensaje.audios) && mensaje.audios.length > 0;
};

const esMensajeConImagen = (mensaje: Mensaje): boolean => {
    return mensaje.rol === 'usuario' && Array.isArray(mensaje.imagenes) && mensaje.imagenes.length > 0;
};

const contextoProcesamientoAsistente = (indiceMensaje: number): 'audio' | 'imagen_audio' | 'general' => {
    for (let indice = indiceMensaje - 1; indice >= 0; indice -= 1) {
        const mensajePrevio = props.conversacion.mensajes[indice];

        if (!mensajePrevio || mensajePrevio.rol !== 'usuario') {
            continue;
        }

        if (esMensajeConAudio(mensajePrevio) && esMensajeConImagen(mensajePrevio)) {
            return 'imagen_audio';
        }

        if (esMensajeConAudio(mensajePrevio)) {
            return 'audio';
        }

        return 'general';
    }

    return 'general';
};

const textoEstadoIA = (mensaje: Mensaje, indiceMensaje: number): string | null => {
    if (mensaje.estado_ia === 'error') {
        return 'No se pudo procesar este mensaje. Intenta de nuevo.';
    }

    if (mensaje.estado_ia !== 'procesando') {
        return null;
    }

    if (mensaje.rol === 'usuario') {
        if (esMensajeConAudio(mensaje) && esMensajeConImagen(mensaje)) {
            return 'Analizando imagen y audio...';
        }

        if (esMensajeConAudio(mensaje)) {
            return 'Transcribiendo audio...';
        }

        return 'Preparando respuesta...';
    }

    const contexto = contextoProcesamientoAsistente(indiceMensaje);

    if (contexto === 'imagen_audio') {
        return 'Analizando imagen y audio...';
    }

    if (contexto === 'audio') {
        return 'Transcribiendo audio...';
    }

    return 'Preparando respuesta...';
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

    if (ultimoEnvio.value?.tieneImagenes && ultimoEnvio.value?.tieneAudio) {
        return 'Analizando imagen y audio...';
    }

    if (ultimoEnvio.value?.tieneImagenes && ultimoEnvio.value?.tieneTexto) {
        return 'Analizando imagen y consulta...';
    }

    if (ultimoEnvio.value?.tieneImagenes) {
        return 'Analizando imagen...';
    }

    if (ultimoEnvio.value?.tieneAudio && !ultimoEnvio.value?.tieneTexto) {
        return 'Transcribiendo audio...';
    }

    if (ultimoEnvio.value?.tieneAudio && ultimoEnvio.value?.tieneTexto) {
        return 'Enviando consulta con audio adjunto...';
    }

    return 'Analizando tu consulta...';
});

const primerMensajeError = (errors: Record<string, string | string[] | undefined>): string | null => {
    const claves = ['audio', 'contenido', 'imagenes', 'imagenes.0'];

    for (const clave of claves) {
        const valor = errors[clave];

        if (typeof valor === 'string' && valor.trim() !== '') {
            return valor;
        }

        if (Array.isArray(valor) && valor.length > 0) {
            const primerValor = valor[0];

            if (typeof primerValor === 'string' && primerValor.trim() !== '') {
                return primerValor;
            }
        }
    }

    return null;
};

const csrfTokenDesdeCookie = (): string | null => {
    if (typeof document === 'undefined') {
        return null;
    }

    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));

    if (!cookie) {
        return null;
    }

    const [, value] = cookie.split('=');

    if (!value) {
        return null;
    }

    return decodeURIComponent(value);
};

const generarAudioAsistente = async (mensaje: Mensaje) => {
    if (!mensajeAsistentePuedeGenerarTts(mensaje) || ttsMensajeProcesando(mensaje.id)) {
        return;
    }

    ttsErrorPorMensaje.value = {
        ...ttsErrorPorMensaje.value,
        [mensaje.id]: '',
    };

    ttsProcesandoPorMensaje.value = {
        ...ttsProcesandoPorMensaje.value,
        [mensaje.id]: true,
    };

    try {
        const headers: HeadersInit = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        const csrfToken = csrfTokenDesdeCookie();

        if (csrfToken) {
            headers['X-XSRF-TOKEN'] = csrfToken;
        }

        const response = await fetch(urlTtsMensaje(mensaje.id), {
            method: 'POST',
            credentials: 'same-origin',
            headers,
        });

        const payload = (await response.json().catch(() => null)) as
            | { ok?: boolean; audio?: AudioMensaje; message?: string }
            | null;

        if (response.ok && payload?.ok && payload.audio) {
            audiosAsistenteGenerados.value = {
                ...audiosAsistenteGenerados.value,
                [mensaje.id]: [payload.audio],
            };

            ttsErrorPorMensaje.value = {
                ...ttsErrorPorMensaje.value,
                [mensaje.id]: '',
            };
        } else {
            ttsErrorPorMensaje.value = {
                ...ttsErrorPorMensaje.value,
                [mensaje.id]: payload?.message?.trim() || 'No pude generar el audio de esta respuesta en este momento.',
            };
        }
    } catch {
        ttsErrorPorMensaje.value = {
            ...ttsErrorPorMensaje.value,
            [mensaje.id]: 'No pude generar el audio de esta respuesta en este momento.',
        };
    } finally {
        ttsProcesandoPorMensaje.value = {
            ...ttsProcesandoPorMensaje.value,
            [mensaje.id]: false,
        };
    }
};

const enviarMensaje = () => {
    cerrarMenuAdjuntos();

    const contenidoOriginal = form.contenido;
    const contenidoLimpio = contenidoOriginal.trim();
    const tieneContenido = contenidoLimpio !== '';
    const tieneImagenes = form.imagenes.length > 0;
    const tieneAudio = audioTemporal.value !== null;

    if ((!tieneContenido && !tieneImagenes && !tieneAudio) || form.processing) {
        return;
    }

    mensajeErrorEnvio.value = '';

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
        tieneAudio,
    };

    form.audio = audioTemporal.value?.file ?? null;

    let envioExitoso = false;

    form.post(storeMensaje.url({ conversacion: props.conversacion.id }), {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => {
            setTimeout(scrollToBottom, 0);
        },
        onSuccess: () => {
            envioExitoso = true;
            mensajeErrorEnvio.value = '';
            form.reset();
            previsualizaciones.value = [];
            eliminarGrabacion();
            setTimeout(scrollToBottom, 100);
        },
        onError: (errors) => {
            mensajeErrorEnvio.value = primerMensajeError(errors) ?? 'No se pudo enviar el mensaje. Intenta nuevamente.';

            if (contenidoFueEnriquecido) {
                form.contenido = contenidoOriginal;
            }
        },
        onFinish: () => {
            ultimoEnvio.value = null;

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

        <!-- Area de Mensajes -->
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
                v-for="(mensaje, indiceMensaje) in conversacion.mensajes"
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

                        <div v-if="mensaje.rol === 'usuario' && audiosDelMensaje(mensaje).length > 0" class="mb-3 space-y-2">
                            <div
                                v-for="audio in audiosDelMensaje(mensaje)"
                                :key="audio.id"
                                class="rounded-xl border border-white/30 bg-white/10 p-2"
                            >
                                <audio
                                    controls
                                    preload="metadata"
                                    :src="urlAudio(audio.id)"
                                    class="h-10 w-full"
                                />
                                <p class="mt-1 truncate text-[10px] text-white/80">
                                    {{ audio.nombre_original || 'Audio adjunto' }}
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
                            <template v-if="mensaje.rol === 'usuario'">
                                {{ textoVisibleMensajeUsuario(mensaje.contenido) }}
                            </template>
                            <template v-else>
                                {{ mensaje.contenido }}
                            </template>
                        </template>

                        <div v-if="mensaje.rol === 'asistente' && audiosDelMensaje(mensaje).length > 0" class="mt-3 space-y-2">
                            <div
                                v-for="audio in audiosDelMensaje(mensaje)"
                                :key="audio.id"
                                class="rounded-xl border border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700/50 dark:bg-zinc-800/50"
                            >
                                <audio
                                    controls
                                    preload="metadata"
                                    :src="urlAudio(audio.id)"
                                    class="h-10 w-full"
                                />
                            </div>
                        </div>

                        <div v-if="mensaje.rol === 'asistente' && mensajeAsistentePuedeGenerarTts(mensaje)" class="mt-2">
                            <button
                                type="button"
                                :disabled="ttsMensajeProcesando(mensaje.id)"
                                @click="generarAudioAsistente(mensaje)"
                                class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-3 py-1.5 text-[11px] font-medium text-zinc-600 shadow-sm transition-colors hover:bg-zinc-50 dark:border-zinc-700/60 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700/80 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <span v-if="ttsMensajeProcesando(mensaje.id)" class="h-3 w-3 animate-spin rounded-full border border-current border-t-transparent" />
                                <Volume2 v-else class="h-3.5 w-3.5" />
                                <span>{{ ttsMensajeProcesando(mensaje.id) ? 'Generando audio...' : 'Escuchar respuesta' }}</span>
                            </button>

                            <p
                                v-if="ttsErrorMensaje(mensaje.id)"
                                class="mt-1.5 text-[11px] text-red-500 dark:text-red-400"
                            >
                                {{ ttsErrorMensaje(mensaje.id) }}
                            </p>
                        </div>

                        <div
                            v-if="mensaje.rol === 'asistente' && textoEstadoIA(mensaje, indiceMensaje)"
                            class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[10px] font-medium"
                            :class="
                                mensaje.estado_ia === 'error'
                                    ? 'bg-red-100 text-red-700 dark:bg-red-950/40 dark:text-red-300'
                                    : 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-300'
                            "
                        >
                            <span
                                v-if="mensaje.estado_ia === 'procesando'"
                                class="h-2.5 w-2.5 animate-spin rounded-full border border-current border-t-transparent"
                            />
                            <AlertTriangle v-else class="h-3 w-3" />
                            <span>{{ textoEstadoIA(mensaje, indiceMensaje) }}</span>
                        </div>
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
                                <strong>Cultivo:</strong> {{ mensaje.resultado_analisis.cultivo_detectado }}
                            </span>
                            <span v-if="mensaje.resultado_analisis.problema_detectado" class="text-gray-700 dark:text-zinc-300">
                                <strong>Problema:</strong> {{ mensaje.resultado_analisis.problema_detectado }}
                            </span>
                            <span v-if="mensaje.resultado_analisis.nivel_gravedad" :class="colorGravedad(mensaje.resultado_analisis.nivel_gravedad)">
                                <strong>Gravedad:</strong> {{ etiquetaGravedad(mensaje.resultado_analisis.nivel_gravedad) }}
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

        <div class="border-t border-sidebar-border/70 bg-white px-4 pt-3 dark:border-sidebar-border dark:bg-zinc-900">
            <div class="mx-auto max-w-4xl">
                <AnuncioPatrocinado
                    :titulo="anuncioChat.titulo"
                    :descripcion="anuncioChat.descripcion"
                    :accion-texto="anuncioChat.accionTexto"
                    :ubicacion="anuncioChat.ubicacion"
                />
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

                <div
                    v-if="audioEstado !== 'inactivo'"
                    class="mb-2 rounded-lg border px-3 py-2 text-xs"
                    :class="clasesEstadoAudio"
                >
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-medium">{{ tituloEstadoAudio }}</p>
                        <p v-if="audioGrabando" class="font-semibold tabular-nums">
                            {{ duracionGrabacionFormateada }} / {{ duracionMaximaAudioFormateada }}
                        </p>
                    </div>

                    <p v-if="mensajeAudio" class="mt-1">{{ mensajeAudio }}</p>

                    <div v-if="audioListo && audioTemporal" class="mt-2 space-y-2">
                        <audio
                            controls
                            preload="metadata"
                            :src="audioTemporal.url"
                            class="h-10 w-full rounded-md"
                        />
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-gray-600 dark:text-zinc-300">
                            <p class="truncate">
                                {{ audioTemporal.file.name }}
                                <span v-if="tamanoAudioFormateado">· {{ tamanoAudioFormateado }}</span>
                            </p>
                            <button
                                type="button"
                                @click="eliminarGrabacion"
                                class="inline-flex items-center gap-1 rounded-md border border-red-300 bg-white px-2 py-1 font-medium text-red-600 transition-colors hover:bg-red-50 dark:border-red-800 dark:bg-red-950/20 dark:text-red-300 dark:hover:bg-red-950/40"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                                Eliminar
                            </button>
                        </div>
                        <p class="text-[11px] text-gray-500 dark:text-zinc-400">
                            Si envías solo audio, AgroAsistente lo transcribirá. Si también escribes texto, ese texto será tu consulta principal y el audio quedará adjunto.
                        </p>
                    </div>
                </div>

                <!-- Previsualización de imágenes seleccionadas -->
                <div v-if="previsualizaciones.length > 0" class="mb-2 -mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                    <div
                        v-for="(src, i) in previsualizaciones"
                        :key="i"
                        class="relative shrink-0"
                    >
                        <img :src="src" alt="Imagen adjunta" class="h-14 w-14 rounded-lg border border-gray-300 object-cover dark:border-zinc-700" />
                        <button
                            type="button"
                            @click="quitarImagen(i)"
                            class="absolute -right-1 -top-1 flex h-6 w-6 items-center justify-center rounded-full bg-red-500 text-white shadow-sm hover:bg-red-600"
                            :aria-label="`Eliminar imagen ${i + 1}`"
                            title="Eliminar imagen"
                        >
                            <X class="h-3 w-3" />
                        </button>
                    </div>
                </div>

                <form @submit.prevent="enviarMensaje" class="relative flex min-w-0 items-center gap-2 rounded-2xl border border-gray-200 bg-gray-50/95 p-2 shadow-sm dark:border-zinc-700/80 dark:bg-zinc-900/90">
                    <template v-if="audioGrabando">
                        <button
                            type="button"
                            @click="detenerGrabacion"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-amber-500 bg-amber-50 text-amber-700 transition-colors hover:bg-amber-100 dark:border-amber-600 dark:bg-amber-950/30 dark:text-amber-300 dark:hover:bg-amber-950/40"
                            title="Detener grabación"
                            aria-label="Detener grabación"
                        >
                            <Square class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            @click="cancelarGrabacion"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-red-500 bg-red-50 text-red-600 transition-colors hover:bg-red-100 dark:border-red-700 dark:bg-red-950/30 dark:text-red-300 dark:hover:bg-red-950/40"
                            title="Cancelar grabación"
                            aria-label="Cancelar grabación"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </template>
                    <button
                        v-else
                        type="button"
                        :disabled="!puedeIniciarGrabacion"
                        @click="iniciarGrabacion"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-gray-300 text-gray-500 transition-colors hover:border-green-600 hover:text-green-600 disabled:opacity-40 dark:border-zinc-700 dark:text-zinc-400"
                        :title="audioEstado === 'solicitando_permiso' ? 'Solicitando permiso de micrófono...' : 'Grabar audio'"
                        aria-label="Grabar audio"
                    >
                        <Mic
                            class="h-5 w-5"
                            :class="audioEstado === 'solicitando_permiso' ? 'animate-pulse text-green-600 dark:text-green-400' : ''"
                        />
                    </button>
                    <div class="relative">
                        <button
                            ref="botonAdjuntosRef"
                            type="button"
                            :disabled="accionesAdjuntosDeshabilitadas"
                            @click="alternarMenuAdjuntos"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-gray-300 text-gray-500 transition-colors hover:border-green-600 hover:text-green-600 disabled:opacity-40 dark:border-zinc-700 dark:text-zinc-400"
                            title="Adjuntar"
                            aria-label="Abrir opciones de adjuntos"
                            aria-haspopup="menu"
                            :aria-expanded="menuAdjuntosAbierto ? 'true' : 'false'"
                        >
                            <Plus class="h-5 w-5" />
                        </button>

                        <div
                            v-if="menuAdjuntosAbierto"
                            ref="menuAdjuntosRef"
                            class="absolute bottom-full left-0 z-20 mb-2 w-48 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                            role="menu"
                            aria-label="Opciones de adjuntos"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                @click="abrirSelectorGaleria"
                                role="menuitem"
                                aria-label="Subir imagen"
                                title="Subir imagen"
                            >
                                <Paperclip class="h-4 w-4" />
                                <span>Subir imagen</span>
                            </button>
                            <button
                                type="button"
                                class="mt-1 flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                @click="abrirSelectorCamara"
                                role="menuitem"
                                aria-label="Tomar foto"
                                title="Tomar foto"
                            >
                                <Camera class="h-4 w-4" />
                                <span>Tomar foto</span>
                            </button>
                        </div>
                    </div>

                    <input
                        ref="fileInputRef"
                        type="file"
                        accept="image/jpeg,image/jpg,image/png,image/webp"
                        multiple
                        class="hidden"
                        @change="seleccionarImagenes"
                    />

                    <input
                        ref="cameraInputRef"
                        type="file"
                        accept="image/*"
                        capture="environment"
                        class="hidden"
                        @change="seleccionarImagenes"
                    />

                    <input
                        v-model="form.contenido"
                        type="text"
                        :placeholder="
                            seleccionGuiadaCompleta && etiquetaSeleccionGuiada
                                ? `Ej: En ${etiquetaSeleccionGuiada.toLowerCase()} veo hojas con manchas...`
                                : 'Escribe tu mensaje o adjunta una imagen o audio...'
                        "
                        maxlength="5000"
                        enterkeyhint="send"
                        aria-label="Mensaje para AgroAsistente GT"
                        class="min-w-0 flex-1 bg-transparent px-2 py-2 text-sm text-gray-900 placeholder:text-gray-500 focus:outline-none dark:text-zinc-100 dark:placeholder:text-zinc-400"
                        :disabled="form.processing || audioEstado === 'solicitando_permiso'"
                        autofocus
                    />
                    <button
                        type="submit"
                        :disabled="
                            !montado ||
                            form.processing ||
                            audioGrabando ||
                            audioEstado === 'solicitando_permiso' ||
                            (form.contenido.trim() === '' && form.imagenes.length === 0 && !tieneAudioListo)
                        "
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-green-600 text-white transition-colors hover:bg-green-700 disabled:opacity-50"
                        aria-label="Enviar mensaje"
                        title="Enviar mensaje"
                    >
                        <Send class="h-5 w-5" />
                    </button>
                </form>
                <p v-if="mensajeErrorEnvio" class="mt-2 text-center text-xs text-red-600 dark:text-red-400">
                    {{ mensajeErrorEnvio }}
                </p>
                <p class="mt-1 text-center text-[9px] leading-tight text-gray-400/90 dark:text-zinc-500">
                    AgroAsistente GT puede cometer errores. Verifica información importante antes de aplicar una acción.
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
