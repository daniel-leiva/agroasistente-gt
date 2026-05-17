export type AnuncioMock = {
    titulo: string;
    descripcion: string;
    accionTexto?: string;
    ubicacion?: string;
};

export const anunciosMock: Record<'dashboard' | 'conversaciones' | 'chat', AnuncioMock> = {
    dashboard: {
        titulo: 'Agroservicio local',
        descripcion:
            'Conecta con comercios agricolas de tu zona para comparar opciones de semillas certificadas y herramientas.',
        accionTexto: 'Consulta disponibilidad en tu municipio.',
        ubicacion: 'Panel principal',
    },
    conversaciones: {
        titulo: 'Asesoria agricola',
        descripcion:
            'Encuentra orientacion tecnica presencial para manejo de suelos, riego y planificacion de siembra.',
        accionTexto: 'Agenda una visita tecnica cuando la necesites.',
        ubicacion: 'Listado de conversaciones',
    },
    chat: {
        titulo: 'Fertilizantes y herramientas',
        descripcion:
            'Revisa alternativas de insumos y equipo agricola en establecimientos confiables de tu region.',
        accionTexto: 'Compara opciones antes de comprar.',
        ubicacion: 'Vista de chat',
    },
};
