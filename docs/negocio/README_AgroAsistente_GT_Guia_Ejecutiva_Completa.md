# AgroAsistente GT — Guía Ejecutiva para Costos, Financiamiento, Ventas, Marketing y Viabilidad

> Documento de apoyo para el README real del proyecto, análisis de negocio, presentación de propuesta y trabajo con agentes IA.  
> Esta versión resume el proyecto desde una perspectiva ejecutiva, comercial, financiera y técnica, conservando los datos tecnológicos que impactan costos, presupuesto, escalabilidad y sostenibilidad.

---

## 1. Resumen general del proyecto

**AgroAsistente GT** es una plataforma web responsiva, orientada principalmente a dispositivos móviles, diseñada para apoyar al sector agrícola de Guatemala mediante inteligencia artificial.

El producto busca ofrecer orientación agrícola rápida y accesible a través de un chat donde el usuario puede:

- Escribir consultas sobre sus cultivos.
- Enviar fotografías para recibir una primera orientación visual.
- Grabar audios dentro del chat.
- Recibir respuestas prácticas, breves y enfocadas en el contexto agrícola.
- Usar una interfaz simple, pensada para usuarios no técnicos.

El proyecto se encuentra en etapa de **MVP funcional**, con una base tecnológica ya implementada y lista para continuar evolucionando hacia funciones de accesibilidad, monetización y operación.

---

## 2. Propósito del proyecto

El propósito de AgroAsistente GT es reducir la barrera de acceso a orientación agrícola básica mediante una herramienta digital sencilla, económica y disponible desde el celular.

El problema principal que atiende es que muchos agricultores, pequeños productores o emprendedores agrícolas no siempre tienen acceso inmediato a asesoría técnica cuando detectan problemas en sus cultivos.

AgroAsistente GT no pretende reemplazar a un agrónomo o asesor humano, sino funcionar como una primera capa de orientación, clasificación y apoyo.

---

## 3. Público objetivo

El público objetivo inicial se concentra en Guatemala, con especial interés en la **Región Oriente / Nororiente del país**, donde existe actividad agrícola relevante y oportunidad para validar el prototipo en un contexto cercano y realista.

### Usuarios principales

- Agricultores individuales.
- Pequeños productores.
- Emprendedores agrícolas.
- Cooperativas.
- Agroservicios.
- Técnicos agrícolas.
- Estudiantes del área agrícola.
- Asociaciones de productores.
- Empresas proveedoras de insumos agrícolas.

### Usuarios secundarios

- Instituciones de apoyo al agro.
- Municipalidades o programas de desarrollo rural.
- Empresas interesadas en publicidad agrícola.
- Organizaciones que atienden comunidades rurales.

---

## 4. Región objetivo inicial

El mercado inicial previsto es **Guatemala**, con enfoque operativo en la región oriental/nororiental.

Esta región es estratégica porque permite validar el prototipo en un entorno agrícola real, cercano y con cultivos de interés comercial y alimentario.

### Enfoque geográfico inicial

- Guatemala como país objetivo.
- Región Oriente / Nororiente como área piloto.
- Posible expansión posterior a otras regiones agrícolas del país.

### Razón estratégica

Iniciar con una región definida ayuda a:

- Reducir el alcance del MVP.
- Validar necesidades reales.
- Ajustar lenguaje y cultivos.
- Medir aceptación.
- Identificar aliados locales.
- Controlar costos iniciales.
- Preparar una expansión gradual.

---

## 5. Catálogo agrícola inicial

Para mantener control técnico, financiero y de calidad, el prototipo no intenta cubrir todos los cultivos de Guatemala desde el inicio.

### Cultivos soportados actualmente

- Café
- Melón
- Sandía
- Maíz
- Frijol

### Variantes consideradas

- Maíz blanco
- Maíz amarillo
- Frijol negro

### Importancia del catálogo limitado

Este enfoque permite:

- Reducir errores de la IA.
- Controlar mejor las respuestas.
- Evitar prometer cobertura agrícola demasiado amplia.
- Facilitar pruebas.
- Medir qué cultivos generan más consultas.
- Preparar expansión futura con base en datos reales.

### Regla actual del sistema

Si el usuario consulta o envía una imagen de un cultivo fuera del catálogo, el sistema debe responder que el cultivo aún no está soportado y no debe mostrar diagnóstico técnico ni tarjeta estructurada.

---

## 6. Propuesta de valor

AgroAsistente GT ofrece una propuesta de valor basada en accesibilidad, rapidez y enfoque local.

### Valor para el agricultor

- Obtener orientación rápida desde el celular.
- Consultar dudas agrícolas sin lenguaje complicado.
- Enviar imágenes cuando no sabe explicar el problema.
- Usar audio como alternativa futura a escribir.
- Recibir respuestas prácticas y breves.

### Valor para cooperativas o agroservicios

- Organizar consultas frecuentes de productores.
- Detectar problemas comunes por cultivo.
- Generar información útil para acompañamiento técnico.
- Promocionar productos o servicios agrícolas de forma segmentada.

### Valor para instituciones

- Apoyar procesos de transformación digital rural.
- Crear herramientas de bajo costo para asistencia inicial.
- Medir necesidades agrícolas frecuentes.
- Ampliar cobertura de apoyo técnico.

---

## 7. Tecnología principal del proyecto

AgroAsistente GT usa una arquitectura moderna, pero realista para un MVP desarrollado por un equipo pequeño.

### Tecnologías base

- **Laravel 13** para backend, seguridad, lógica de negocio y control del sistema.
- **Vue 3** para la interfaz del usuario.
- **Inertia.js** para conectar Laravel y Vue dentro del mismo proyecto.
- **Vite** para compilación y desarrollo frontend.
- **Tailwind CSS** para diseño responsivo.
- **PostgreSQL** como base de datos.
- **Google Gemini** como proveedor principal de inteligencia artificial.
- **Storage privado** para almacenar imágenes y audios de usuarios.

### Enfoque arquitectónico

El sistema se construye como un **monolito modular**.

Esto significa que backend y frontend están en un solo proyecto, pero organizados por módulos. Para la etapa MVP, este enfoque es conveniente porque:

- Reduce costos de infraestructura.
- Reduce complejidad técnica.
- Facilita despliegue.
- Facilita mantenimiento.
- Permite avanzar más rápido.
- Es adecuado para un solo desarrollador o equipo pequeño.
- Permite crecer posteriormente si el producto valida mercado.

---

## 8. Modelos de inteligencia artificial utilizados y planeados

La inteligencia artificial es uno de los componentes principales del proyecto, por lo que sus modelos deben incluirse en cualquier análisis de presupuesto, costos y viabilidad.

### Modelo principal actual

```text
gemini-3.1-flash-lite-preview
```

### Uso actual y esperado

Este modelo se usa o se contempla para:

- Respuestas de chat.
- Orientación agrícola.
- Análisis de imágenes.
- Entrada multimodal.
- Futuro procesamiento de audio de entrada.
- Transcripción o interpretación inicial de audio, según compatibilidad y pruebas.

### Modelo planeado para voz / TTS

```text
gemini-3.1-flash-tts-preview
```

### Uso esperado

Este modelo se contempla para:

- Convertir respuestas del asistente en audio.
- Permitir que el usuario escuche la respuesta.
- Mejorar accesibilidad para usuarios que no leen con facilidad.
- Crear una experiencia conversacional más cercana.

### Importancia presupuestaria

Estos modelos impactan directamente en costos porque el consumo puede variar según:

- Número de mensajes.
- Tamaño de prompts.
- Cantidad de imágenes.
- Duración de audios.
- Generación de audio de salida.
- Cantidad de usuarios activos.
- Límites gratuitos o de pago del proveedor.

---

## 9. Funcionalidades actuales del MVP

El prototipo ya cuenta con una base funcional relevante.

### Funcionalidades implementadas

- Registro e inicio de sesión.
- Chat agrícola con historial.
- Creación de conversaciones.
- Envío de mensajes.
- Respuestas generadas por Gemini.
- Análisis de imágenes de cultivos.
- Fallback para cultivos no soportados.
- Flujo guiado por cultivo.
- Grabación de audio en el chat.
- Previsualización de audio.
- Envío y reproducción de audio.
- Almacenamiento privado de imágenes y audios.
- Rutas protegidas para acceder a archivos.
- Diseño orientado a dispositivos móviles.

### Estado actual del audio

Actualmente el sistema permite:

```text
grabar audio → enviar audio → guardar audio → reproducir audio
```

Todavía está pendiente:

```text
audio del usuario → transcripción → respuesta IA → audio de respuesta
```

---

## 10. Funcionalidades futuras relevantes para negocio

### Corto plazo

- Transcripción de audio a texto.
- Uso del audio como entrada para la IA.
- Mostrar la foto enviada dentro del chat.
- Estado de carga o typing mientras responde la IA.
- Mejoras de experiencia móvil.

### Mediano plazo

- Conversión de respuestas a audio.
- Reproducción de audio generado por el asistente.
- Métricas de consumo por usuario.
- Límites por plan.
- Panel administrativo básico.
- Gestión de usuarios y actividad.

### Largo plazo

- Sistema de anuncios.
- Patrocinios agrícolas.
- Planes de pago.
- Reportes para cooperativas o empresas.
- Soporte humano por tickets.
- Expansión del catálogo agrícola.
- Expansión geográfica.

---

## 11. Costos principales del proyecto

Los costos del proyecto pueden dividirse en costos tecnológicos, costos operativos y costos de crecimiento.

### 11.1 Costos tecnológicos

#### Hosting

El proyecto necesitará un servidor o servicio de hosting para ejecutar Laravel, Vue/Inertia y servir la aplicación.

Opciones posibles:

- VPS económico.
- Laravel Cloud.
- Servidor administrado.
- Infraestructura cloud.

Factores que afectan el costo:

- Cantidad de usuarios.
- Tráfico mensual.
- Necesidad de backups.
- Capacidad de procesamiento.
- Escalabilidad requerida.

#### Base de datos

Actualmente el proyecto usa PostgreSQL.

Costos posibles:

- Base de datos local en el mismo servidor durante MVP.
- Base de datos administrada en etapa productiva.
- Backups automáticos.
- Mayor almacenamiento conforme crezcan conversaciones, usuarios y archivos.

#### Almacenamiento

El sistema guarda archivos privados como:

- Imágenes de cultivos.
- Audios grabados por usuarios.
- Futuros audios generados por TTS.

Este punto es clave para presupuesto porque el almacenamiento crecerá con el uso.

Opciones futuras:

- Storage local para MVP.
- Amazon S3.
- Cloudflare R2.
- DigitalOcean Spaces.
- Backblaze B2.

Factores de costo:

- Tamaño promedio de imagen.
- Tamaño promedio de audio.
- Tiempo de retención de archivos.
- Cantidad de usuarios activos.
- Descargas o reproducciones.
- Backups.

#### Inteligencia artificial

El uso de Gemini puede generar costos variables según:

- Mensajes de texto.
- Análisis de imágenes.
- Entrada de audio.
- Transcripción.
- Generación de audio con TTS.
- Cantidad de usuarios.
- Frecuencia de uso.

Este es probablemente uno de los costos variables más importantes del proyecto.

#### Dominio y SSL

Costos esperados:

- Compra de dominio.
- Renovación anual.
- Certificado SSL, posiblemente gratuito con Let's Encrypt.
- Configuración de seguridad web.

---

## 12. Costos variables por tipo de función

### Chat de texto

Costo asociado a:

- Prompts enviados a Gemini.
- Respuestas generadas.
- Historial contextual.
- Cantidad de mensajes por usuario.

### Análisis de imágenes

Costo asociado a:

- Procesamiento de imagen.
- Tamaño de imagen.
- Cantidad de imágenes por mensaje.
- Respuesta estructurada de IA.

### Audio de entrada

Costo asociado a:

- Grabación enviada.
- Tamaño/duración del audio.
- Transcripción o análisis del audio.
- Procesamiento multimodal.

### Audio de salida / TTS

Costo asociado a:

- Longitud de la respuesta.
- Generación de voz.
- Almacenamiento del audio generado.
- Reproducción posterior.

### Almacenamiento

Costo asociado a:

- Cantidad de imágenes.
- Cantidad de audios.
- Tiempo de retención.
- Backups.
- Transferencia de datos.

---

## 13. Métricas necesarias para estimar costos

Para preparar una propuesta financiera realista, se deben medir estas variables desde temprano:

### Uso de usuarios

- Usuarios registrados.
- Usuarios activos mensuales.
- Conversaciones por usuario.
- Mensajes por conversación.
- Consultas por cultivo.
- Usuarios que usan imágenes.
- Usuarios que usan audio.

### Uso de IA

- Mensajes enviados al modelo.
- Respuestas generadas.
- Cantidad de imágenes analizadas.
- Cantidad de audios procesados.
- Errores de rate limit.
- Tiempo promedio de respuesta.
- Consumo estimado por usuario.

### Uso de almacenamiento

- Imágenes guardadas por mes.
- Audios guardados por mes.
- Tamaño promedio por imagen.
- Tamaño promedio por audio.
- Espacio total usado.
- Crecimiento mensual.

### Indicadores de negocio

- Costo por usuario activo.
- Costo por conversación.
- Costo por análisis de imagen.
- Costo por minuto de audio.
- Costo por usuario gratuito.
- Margen estimado por usuario de pago.

---

## 14. Financiamiento del proyecto

AgroAsistente GT puede financiarse desde varias vías, dependiendo de la etapa.

### 14.1 Financiamiento inicial

Opciones:

- Recursos propios.
- Apoyo universitario.
- Concursos de innovación.
- Incubadoras.
- Fondos de emprendimiento.
- Programas de transformación digital.
- Apoyo de instituciones agrícolas.

### 14.2 Alianzas estratégicas

Posibles aliados:

- Cooperativas agrícolas.
- Agroservicios.
- Proveedores de fertilizantes.
- Proveedores de semillas.
- Proveedores de agroquímicos.
- Instituciones de desarrollo rural.
- Municipalidades.
- Asociaciones de productores.

### 14.3 Monetización futura

Posibles fuentes:

- Plan gratuito con límites.
- Plan Pro.
- Plan empresarial.
- Publicidad agrícola.
- Patrocinios.
- Reportes para organizaciones.
- Servicios de soporte o asesoría.
- Licenciamiento para cooperativas.

---

## 15. Modelo de ventas potencial

### 15.1 Plan gratuito

Objetivo:

- Atraer usuarios.
- Validar mercado.
- Generar adopción.
- Obtener métricas de uso.

Posibles límites:

- Consultas mensuales limitadas.
- Imágenes limitadas.
- Audios limitados.
- Historial limitado.
- Anuncios visibles.

### 15.2 Plan Pro

Dirigido a:

- Productores más activos.
- Emprendedores agrícolas.
- Usuarios que consultan frecuentemente.

Beneficios posibles:

- Más consultas.
- Más imágenes.
- Más audios.
- Sin anuncios.
- Historial extendido.
- Prioridad en futuras funciones.

### 15.3 Plan empresarial

Dirigido a:

- Cooperativas.
- Agroservicios.
- Empresas agrícolas.
- Asociaciones de productores.

Beneficios posibles:

- Varios usuarios.
- Mayor volumen de consultas.
- Reportes.
- Soporte prioritario.
- Personalización.
- Métricas por cultivo o región.

### 15.4 Publicidad y patrocinios

Ingresos posibles mediante:

- Anuncios en el plan gratuito.
- Campañas por cultivo.
- Promociones de agroservicios.
- Productos patrocinados.
- Recomendaciones patrocinadas claramente identificadas.
- Alianzas comerciales con proveedores agrícolas.

---

## 16. Marketing del proyecto

### Mensaje principal sugerido

**AgroAsistente GT ayuda al agricultor guatemalteco a recibir orientación rápida sobre sus cultivos usando texto, imágenes y próximamente audio, desde una plataforma sencilla y accesible.**

### Posicionamiento

AgroAsistente GT puede posicionarse como:

- Una herramienta de apoyo agrícola.
- Un asistente digital para el campo.
- Una solución de IA aplicada al agro guatemalteco.
- Una plataforma accesible para pequeños productores.
- Un puente entre tecnología y agricultura local.

### Diferenciadores

- Enfoque agrícola, no IA genérica.
- Diseño mobile-first.
- Uso de imágenes.
- Uso futuro de voz.
- Catálogo agrícola controlado.
- Enfoque inicial en Guatemala.
- Potencial de impacto social.
- Posibilidad de monetización local con agroservicios.

### Canales de promoción posibles

- Redes sociales.
- Ferias agrícolas.
- Cooperativas.
- Agroservicios locales.
- Grupos de productores.
- Instituciones educativas.
- Programas municipales.
- Asociaciones de agricultores.
- Demostraciones presenciales.

---

## 17. Riesgos técnicos y financieros

### Riesgos técnicos

- Dependencia de Gemini.
- Límites de uso del proveedor de IA.
- Cambios futuros en precios de IA.
- Precisión limitada en diagnósticos.
- Costos crecientes por imágenes y audios.
- Necesidad de almacenamiento escalable.
- Complejidad futura al implementar TTS.
- Necesidad de mantener seguridad en archivos privados.
- Posible desalineación del catálogo si se mantiene en varias capas.

### Riesgos financieros

- Usuarios gratuitos pueden generar más costo que ingreso.
- El uso de imágenes y audio puede elevar costos.
- La publicidad puede no ser suficiente al inicio.
- Los planes pagados deben justificar valor real.
- El proyecto puede requerir inversión antes de generar ingresos.
- Sin métricas de consumo, es difícil definir precios sostenibles.

### Riesgos comerciales

- El usuario puede desconfiar de respuestas generadas por IA.
- Puede requerirse educación del mercado.
- La conectividad rural puede limitar uso de imágenes y audio.
- La adopción depende de facilidad de uso.
- El sistema no debe prometer diagnóstico definitivo.
- El catálogo limitado puede percibirse como insuficiente si no se comunica bien.

---

## 18. Recomendaciones estratégicas

### Producto

- Mantener el MVP enfocado.
- No ampliar el catálogo demasiado pronto.
- Validar primero los cultivos actuales.
- Priorizar experiencia móvil.
- Agregar audio de forma gradual.
- Mantener respuestas simples y prácticas.
- Incluir advertencias sobre límites de la IA.

### Costos

- Medir consumo desde el inicio.
- Definir límites por usuario.
- Separar costos de texto, imagen y audio.
- Establecer política de retención de archivos.
- Evitar uso ilimitado en el plan gratuito.
- Evaluar costos reales antes de activar TTS a gran escala.

### Financiamiento

- Presentar el proyecto como innovación agrícola con impacto social.
- Buscar aliados estratégicos antes de escalar.
- Preparar escenarios de costos mensuales.
- Diseñar propuesta para cooperativas y agroservicios.
- Usar el MVP como demostración funcional.

### Marketing

- Evitar mensajes demasiado técnicos.
- Mostrar casos de uso reales.
- Comunicar beneficios concretos.
- Resaltar accesibilidad por imagen y voz.
- Enfatizar enfoque local en Guatemala.
- Posicionar el producto como apoyo, no sustituto de expertos.

---

## 19. Roadmap sugerido desde visión ejecutiva

### Fase 1 — MVP funcional

Objetivo: demostrar que el usuario puede consultar y recibir ayuda útil.

Incluye:

- Chat agrícola.
- Respuestas con IA.
- Análisis de imágenes.
- Catálogo limitado.
- Grabación y reproducción de audio.
- Validación con usuarios reales.

### Fase 2 — Accesibilidad

Objetivo: facilitar el uso a personas con baja alfabetización o poca experiencia digital.

Incluye:

- Transcripción de audio.
- Uso de audio como entrada para la IA.
- Respuesta en texto basada en audio.
- Posterior generación de audio de respuesta.

### Fase 3 — Medición y control de costos

Objetivo: entender cuánto cuesta operar el producto.

Incluye:

- Métricas de uso.
- Consumo de IA.
- Uso de almacenamiento.
- Costos por usuario.
- Límites por plan.
- Retención de archivos.

### Fase 4 — Monetización

Objetivo: validar ingresos.

Incluye:

- Plan gratuito limitado.
- Plan Pro.
- Publicidad agrícola.
- Patrocinios.
- Alianzas con agroservicios.

### Fase 5 — Escalabilidad

Objetivo: preparar el producto para más usuarios y regiones.

Incluye:

- Panel administrativo.
- Storage escalable.
- Monitoreo.
- Backups.
- Expansión de cultivos.
- Soporte humano o tickets.

---

## 20. Indicadores clave de viabilidad

### Indicadores de adopción

- Usuarios registrados.
- Usuarios activos mensuales.
- Conversaciones por usuario.
- Retención de usuarios.
- Uso por cultivo.

### Indicadores de valor

- Consultas resueltas.
- Imágenes analizadas.
- Audios enviados.
- Usuarios que regresan.
- Satisfacción del usuario.
- Casos donde se requiere asesor humano.

### Indicadores financieros

- Costo promedio por usuario.
- Costo promedio por conversación.
- Costo por análisis de imagen.
- Costo por procesamiento de audio.
- Ingreso promedio por usuario.
- Margen estimado por plan.

### Indicadores comerciales

- Interés de agroservicios.
- Interés de cooperativas.
- Usuarios dispuestos a pagar.
- Campañas publicitarias posibles.
- Cultivos con mayor demanda.
- Regiones con mayor uso.

---

## 21. Conclusión general

AgroAsistente GT es un proyecto técnicamente viable y comercialmente prometedor si mantiene un crecimiento controlado. Su arquitectura actual permite construir un MVP sólido sin necesidad de infraestructura excesivamente costosa, y su enfoque mobile-first se adapta bien al contexto agrícola guatemalteco.

El mayor valor del proyecto está en combinar inteligencia artificial, imágenes y audio para ofrecer orientación agrícola accesible. Desde una perspectiva de negocio, puede evolucionar hacia un modelo sostenible mediante planes pagados, alianzas con cooperativas, patrocinios agrícolas, anuncios controlados y servicios empresariales.

La recomendación principal es continuar validando el MVP con usuarios reales, medir costos desde temprano, mantener límites claros de uso y preparar una estrategia de monetización gradual antes de escalar el producto.
