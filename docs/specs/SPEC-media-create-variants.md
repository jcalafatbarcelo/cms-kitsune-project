# SPEC: Alta de Media con fuentes de art direction y prioridad de formatos

- **Estado:** Completada
- **Perfil:** feature
- **Origen de la planificación:** Planificación de los siguientes incrementos recogida en `docs/architecture/content-delivery-roadmap.md`, feedback de validación de MED-02/MED-03 (27 de diciembre de 2026) y metodología CSS v1.0.2.
- **Spec relacionada:** `docs/specs/SPEC-media-foundation.md`, `docs/specs/SPEC-media-profiles-and-variants.md`

## 1. Objetivo o problema

Reconducir el alta de Media para que `/admin/media/new` trabaje con **fuentes de
art direction por breakpoint** en lugar de variantes por ancho: imagen `default`
obligatoria, bloques de fuente opcionales asociados a un breakpoint de la
metodología CSS (o a `none`, sin breakpoint), prioridad automática por breakpoint
y un archivo por bloque de fuente. El formato real se deriva del MIME y, dentro de una misma
fuente, WebP se renderiza antes que JPG/PNG/GIF.

La aproximación anterior por `w{width}` no permitía asignar una media query a un
source ni controlar qué imagen se usa para cada formato y breakpoint, y asumía
un `sizes="100vw"` sin relación con el art direction. Este incremento sustituye
esa semántica en el perfil `content` y deja el alta preparada para el futuro
consumidor de embeds/PageBuilder.

## 2. Contexto y evidencia

- `MED-01` y `MED-02` están completados e integrados en `main` (`c5ef6b4`).
  `MediaManager` implementa alta de `content/default`, `addFile` por perfil y
  variante `w{width}`, reemplazo, borrado, auditoría y límites.
- `MED-03` estaba aprobada con alta conjunta de `file` + `variants[]`, pero se
  reconduce antes de cerrarse porque el modelo de variantes por ancho no cubre
  art direction.
- `MediaRenderData` agrupa actualmente todos los archivos `content` por formato
  en un único `srcset` y no emite `media` en los `<source>`.
- La metodología CSS v1.0.2 define los breakpoints `sm`, `m`, `t`, `nm`, `nt`,
  `d1`, `d2`, `d3` y `xl`; el proyecto no tiene PostCSS con `@custom-media`, por
  lo que las media queries se usan con valores literales en `px`.
- No existen todavía consumidores de Media (embeds, PageBuilder o SEO), por lo
  que se puede reiniciar el esquema y los datos de Media sin romper referencias.
- La tabla `admin_audit_events` conserva el historial; no tiene claves foráneas
  hacia Media.

## 3. Alcance

- Sustituir la semántica de variantes de `content` por fuentes de art direction
  agrupadas por breakpoint (`sm`, `m`, `t`, `nm`, `nt`, `d1`, `d2`, `d3`, `xl`)
  y una fuente especial `none` sin breakpoint.
- Mantener `default` como archivo original único, fallback del `<img>`, sin
  `media`, con cualquier formato válido permitido (no se fuerza JPG).
- Alta `/admin/media/new`:
  - `file` original obligatorio para `default`;
  - bloques `sources[]` opcionales, cada uno con breakpoint (o `none`) y
    **un archivo**; la prioridad se deriva automáticamente del breakpoint;
  - botón **Add variant** que duplica un bloque de fuente con ids/nombres
    únicos y permite añadir otro breakpoint o repetir uno para otro formato.
- Permitir varias fuentes para el mismo breakpoint cuando tengan formatos
  distintos (por ejemplo WebP y JPG); rechazar repetir breakpoint + formato.
- Formato derivado del MIME real; dentro de una fuente, orden fijo de formatos
  `webp`, `jpg`, `png`, `gif`.
- Prioridad por fuente: la asigna automáticamente el servidor según el
  breakpoint, es única por Media y no se edita desde la UI; `none` se renderiza
  siempre después de las fuentes con `media`.
- Render público `<picture>` con `<source media="..." type="..." srcset="url">`
  por archivo, fuentes con breakpoint ordenadas por prioridad, luego fuentes
  `none`, y por último el `<img>` de `default`.
- Edición: gestionar fuentes y archivos por fuente (crear/eliminar fuentes no
  `default`, cambiar breakpoint —con prioridad recalculada automáticamente—,
  añadir/reemplazar/eliminar archivos).
- Reinicio de datos de Media: nueva migración que deja el esquema limpio y
  elimina las filas existentes de Media; no hay migración de datos desde
  `variant_key`.
- Mantener perfiles, `opengraph`, límites actuales (10 archivos, 10 MiB por
  Media, 3 MiB por archivo), auditoría, autorización y CSRF.

### Fuera de alcance

- Redimensionado, recorte o generación automática de imágenes.
- Cadenas `srcset` con varios anchos por fuente o resolución múltiple; cada
  source renderiza una imagen.
- AVIF, SVG y procesamiento de imágenes.
- Breakpoints personalizados (`c-*`); se difieren.
- `sizes` complejos o layout responsive avanzado por consumidor.
- OpenGraph en el alta y asociación `og_media_id` en Page.
- Bloqueo de borrado por referencias o enlaces a consumidores.
- PageBuilder, embeds, Sitemap y SEO.
- Alta conjunta con idiomas por archivo: `alt` y `title` siguen siendo por
  Media.

### Alcance diferido

- Breakpoints personalizados: se retoman cuando exista una operativa sencilla
  de definición/validación de rangos y pruebas de solapamientos.
- Resolución múltiple (`srcset` con varios anchos) por fuente: se retoma si un
  consumidor necesita art direction y densidad de resolución a la vez.
- OpenGraph y asociación SEO: se retoman en el bloque SEO posterior a
  PageBuilder.
- Bloqueo de borrado de Media referenciada y enlaces a consumidores: mejora
  futura cuando exista el primer consumidor.
- Edición masiva de metadatos por lote y limpieza durable de huérfanos.

## 4. *Clash check*

- **SDD inicial:** Media sigue siendo entidad reutilizable con metadatos
  traducibles y perfiles de uso; se añade art direction en `content` sin cambiar
  el modelo de entidad.
- **ADR-0001:** sin Vue, SPA ni Inertia; alta en Blade y JavaScript progresivo
  existente.
- **ADR-0002:** las etiquetas nuevas viven en el catálogo Base `en`; `alt` y
  `title` siguen siendo contenido editorial.
- **ADR-0003:** hay migración destructiva del esquema de Media; se usará
  Eloquent y SQLite/MySQL/MariaDB sin cambio de motor.
- **ADR-0004 y ADR-0006:** se mantiene la presentación
  `system.admin.media.new` de Base y no se permite que datos editoriales
  seleccionen Blade.
- **SPEC-media-foundation y SPEC-media-profiles-and-variants:** MED-02 queda
  parcialmente sustituida en variantes y render público de `content`; se
  conservan entidad, metadatos, almacenamiento, auditoría, límites y perfil
  `opengraph`. Este incremento declara explícitamente el reemplazo.
- **SPEC-pages-backoffice:** no se toca el contrato de embeds ni el contenido de
  Page.
- **Roadmap de contenido:** el paso 10 sigue completado para MED-02; este
  incremento actualiza la descripción de MED-03 sin adelantar PageBuilder ni
  SEO.
- **Metodología CSS v1.0.2:** los breakpoints y valores literales en `px`
  coinciden con la tabla vigente; no se usa `@custom-media` porque no hay
  PostCSS garantizado.
- **Seguridad de dependencias:** no se añaden dependencias Composer ni npm.

## 5. Requisitos y bloques técnicos aplicables

### 5.1 Dominio y breakpoints

- Fuente `default`: obligatoria, clave reservada `default`, sin `media`, con el
  archivo original único. No se elimina; se reemplaza. Actúa como `<img>` de
  respaldo. Cualquier formato permitido (`jpg`, `png`, `webp`, `gif`) es válido;
  la UI puede recomendar JPG pero no lo exige.
- Fuentes adicionales de `content`:
  - clave de breakpoint en `sm`, `m`, `t`, `nm`, `nt`, `d1`, `d2`, `d3`, `xl`,
    con la media query literal de la metodología v1.0.2;
  - clave especial `none`, sin `media`, para alternativas de formato;
  - `priority` entera positiva, única por Media entre fuentes no `default`,
    asignada automáticamente por el servidor: `sm=10`, `m=20`, `t=30`,
    `d1=40`, `d2=50`, `xl=60`, `d3=70`, `nt=80`, `nm=90`, `none=100`; no se
    acepta una prioridad enviada por el cliente;
  - cada fuente puede tener una o más filas de archivo, una por formato; no se
    admite repetir formato en la misma fuente;
  - `default` solo admite un archivo; `opengraph` solo admite su fuente
    `default` con un archivo.
- El servidor deriva el formato real del MIME; no acepta formato, perfil ni
  clave de breakpoint no permitidos. Un breakpoint del cliente fuera del
  catálogo se rechaza.
- Dos bloques del alta con el mismo breakpoint se agrupan en una única fuente y
  comparten automáticamente su prioridad; sus formatos no pueden colisionar.

### 5.2 Datos y migración

- El esquema limpio mantiene `media` y `media_translations` y crea
  `media_sources`:
  - `media_id`, `profile`, `key` (`default`, `none` o breakpoint), `priority`;
  - único `(media_id, profile, key)` y prioridad única por Media/profile;
  - `media_files` referencia `source_id`, con formato, MIME, dimensiones,
    tamaño, disco, clave, checksum, versión, nombre original y marca de archivo
    original; único `(source_id, format)`.
- La clave de almacenamiento sigue siendo determinista:
  `{publicId}/{profile}/{sourceKey}.{format}`. No se construye con datos del
  usuario sin validar.
- **Reinicio autorizado:** la migración elimina las tablas/datos actuales de
  Media y las recrea con el esquema nuevo; no hay backfill desde `default` ni
  `w{width}`. Los archivos físicos de `storage/app/public/media` se limpian en
  la validación local. Los eventos de `admin_audit_events` se conservan.
- `down` restaura el esquema anterior vacío; no se promete recuperación de datos.
- Se actualizan `Media`, `MediaFile`, `MediaManager`, `MediaRenderData`,
  `MediaStorage`, `MediaUrlGenerator` y controladores afectados.

### 5.3 Alta, edición y API administrativa

- `/admin/media/new` envía `file` y `sources[]`; cada bloque aporta breakpoint y
  un archivo; la prioridad se deriva automáticamente. La UI:
  - mantiene default como archivo único;
  - ofrece un bloque de variante por fuente con selector de breakpoint
    (incluido `none`) y zona de arrastrar/soltar de un archivo, sin campo de
    prioridad;
  - incluye **Add variant** para duplicar el bloque con ids/nombres únicos,
    limpiar el archivo y permitir añadir otro breakpoint o el mismo con otro
    formato;
  - permite eliminar o limpiar bloques de fuente, incluido el primero; si solo
    queda uno se limpia y permanece como plantilla vacía para **Add variant**;
  - conserva accesibilidad, etiquetas asociadas, foco visible, `aria-live` y
    funcionamiento sin JavaScript para el bloque inicial.
- Edición:
  - muestra las fuentes y sus archivos agrupados;
  - permite crear/eliminar fuentes no `default`, cambiar breakpoint de una
    fuente —recalculando su prioridad automáticamente—, añadir archivos con otro
    formato a una fuente existente y reemplazar/eliminar archivos;
  - `default` no se puede eliminar y su archivo original se reemplaza;
  - acciones con confirmación explícita donde ya existía.
- Validaciones y errores localizados en Base `en`: breakpoint inválido,
  `slot-occupied` por breakpoint+formato, dimensiones, límites, archivo
  inválido, `default-required` y errores de compensación existentes. Cualquier
  `priority` enviada por el cliente se ignora. Los mensajes de límites (ayuda de
  subida y error agregado) muestran los valores activos de
  `config('media.limits')`, no cifras fijas.
- Atomicidad del alta: si falla un archivo, límite, colisión, escritura,
  transacción o auditoría, no se crean filas ni auditoría y se intenta limpiar
  best-effort lo escrito. Un único `media.create` audita el conjunto; el estado
  por archivo incluye fuente/breakpoint y formato, sin binarios ni claves. En
  `updateSource`, los archivos se copian a las claves nuevas dentro de la
  transacción y las claves originales se conservan hasta el commit; tras el
  commit se eliminan las originales con limpieza guardada por lease. Si hay
  rollback, o falla la renovación del lease o la limpieza, las claves
  registradas en base de datos siguen siendo legibles y se marca limpieza
  pendiente cuando corresponda.
- Rutas existentes de reemplazo/borrado se adaptan a fuentes; `Add file`
  permite elegir breakpoint/fuente en `content` y solo `default` en `opengraph`.

### 5.4 Render público

- `MediaRenderData::content()` devuelve `alt`, `title`, `sources` y `fallback`.
- Orden de `sources`:
  1. fuentes con breakpoint por `priority` ascendente;
  2. fuentes `none` (sin `media`) al final;
  3. dentro de cada fuente, formatos `webp`, `jpg`, `png`, `gif`.
- Cada archivo emite un `<source>` con `media` si tiene breakpoint, `type` MIME
  y una única URL en `srcset`; las fuentes `none` omiten `media`.
- El `<img>` final usa la URL del archivo `default`, sus dimensiones y `alt`;
  `title` solo si no es decorativa. Se conservan `loading` y `decoding`.
- `openGraph()` sigue devolviendo el perfil `opengraph` sin cambios.
- No se usa JS de cliente ni rutas PHP de imagen; las URLs siguen sirviéndose
  desde el disco público.

### 5.5 Entrega, compatibilidad y documentación

- Actualizar `docs/administration/media.md`, `docs/developers/media.md`,
  `docs/developers/frontend-styling.md`, `docs/architecture/content-delivery-roadmap.md`,
  `docs/getting-started/installation.md` y `docs/administration/secure-deployment.md`
  solo donde cambie el contrato operativo; actualizar `CHANGELOG.md`.
- Mantener las exigencias de PHP/proxy ya documentadas para el alta con hasta
  10 archivos y 10 MiB (`upload_max_filesize >= 3M`, `post_max_size >= 12M`,
  `max_file_uploads >= 11` recomendado 20, `client_max_body_size >= 12m`).
- `php artisan cms:template:sync` sigue siendo necesario tras cambios de
  catálogo/presentación.
- Documentar que, tras la migración destructiva en un despliegue existente, hay
  que eliminar los archivos antiguos de todos los discos de Media configurados
  (no solo en local), porque pueden seguir siendo públicamente accesibles aunque
  hayan desaparecido sus filas.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- Superadministrador y CSRF en todas las mutaciones; validación en servidor de
  archivos, breakpoints, formatos, dimensiones, límites y asignación automática
  de prioridad.
- Ninguna clave de almacenamiento ni ruta se construye con datos sin validar;
  sin CSS libre ni breakpoints fuera del catálogo.
- Atomicidad, compensación best-effort y auditoría de la creación y mutaciones
  por fuente.
- Accesibilidad WCAG AA del formulario, zonas de arrastre y controles de
  variantes, con foco visible y mensajes anunciados.
- Pruebas enfocadas, suite afectada, JS, Pint, build, audits y matriz
  SQLite/MySQL/MariaDB cuando aplique; el constructor debe respetar la
  metodología CSS v1.0.2 en cualquier cambio de estilos o marcado.

### Riesgos aceptados

- Si falla la limpieza best-effort tras un fallo de creación pueden quedar
  archivos huérfanos; se registra sin exponer claves.
- No se valida que el ancho/ratio de una fuente coincida con un diseño
  concreto; el operador controla el archivo subido.
- El reinicio de datos de Media elimina las Medias existentes; está autorizado
  porque no hay consumidores y el entorno es de desarrollo.
- `default` puede subirse en WebP u otro formato; la compatibilidad con
  navegadores antiguos queda bajo responsabilidad del operador.

### Deuda técnica

- Breakpoints personalizados (`c-*`) diferidos.
- Resolución múltiple por fuente (`srcset` multiancho) diferida.
- Limpieza durable de huérfanos y bloqueo de borrado referenciado diferidos al
  consumidor/almacenamiento remoto.
- `admin.css` mantiene un breakpoint de 900 px ajeno a la metodología; se
  revisará en un cambio de estilos separado.

## 7. Criterios de aceptación

- **CA-01:** `/admin/media/new` muestra default obligatorio y bloques de fuente
  opcionales con breakpoint (`sm`, `m`, `t`, `nm`, `nt`, `d1`, `d2`, `d3`, `xl`
  o `none`) y archivo, sin campo de prioridad; **Add variant** duplica bloques
  con ids/nombres únicos y los errores conservan metadatos/intención.
- **CA-02:** Un alta con default y fuentes para breakpoints distintos, incluida
  una fuente `none` y dos formatos en un mismo breakpoint, crea las filas y
  archivos esperados, con un único `media.create` y sin claves internas.
- **CA-03:** El servidor deriva formato por MIME, valida el breakpoint y asigna
  automáticamente su prioridad; rechaza breakpoint inválido, formato repetido en
  una fuente (`slot-occupied`), dimensiones incoherentes y límites, sin dejar
  filas ni archivos parciales.
- **CA-04:** El alta es atómica ante fallos de escritura, transacción o
  auditoría; la limpieza es best-effort y un fallo de limpieza se registra sin
  exponer claves.
- **CA-05:** La migración deja el esquema nuevo limpio, sin backfill de Media y
  conserva el historial de auditoría; `storage/app/public/media` puede limpiarse
  y el sistema funciona con el esquema nuevo en SQLite/MySQL/MariaDB.
- **CA-06:** La edición permite gestionar fuentes no `default`, breakpoints y
  archivos por fuente, recalculando la prioridad al cambiar el breakpoint;
  `default` no se elimina, se reemplaza, y `opengraph` mantiene su contrato.
- **CA-07:** El render `<picture>` ordena fuentes con `media` por prioridad,
  luego `none`, luego `<img>` de `default`; dentro de cada fuente WebP precede a
  JPG/PNG/GIF y cada `<source>` lleva una única URL; `alt`/`title`/decorativa y
  `loading`/`decoding` se conservan.
- **CA-08:** Documentación, roadmap, changelog y claves de UI están actualizados
  y no describen el modelo antiguo `variants[]`/`w{width}` como vigente.
- **CA-09:** Pruebas enfocadas, suite completa, JS, Pint, build, composer/npm
  audit, actionlint si aplica, matriz SQLite/MySQL/MariaDB y `security-audit`
  pasan; las limitaciones de entorno se declaran sin marcar la Spec como
  Completada si falta una comprobación exigible.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Formulario incompleto o inaccesible | HTTP/componente + JS | Bloques, Add variant, ids únicos, 403/419 y old input | `docs/administration/media.md` |
| CA-02 | Creación incompleta o auditoría defectuosa | Integración/HTTP | Filas, archivos, URL y un `media.create` completo | `docs/developers/media.md` |
| CA-03 | Entrada manipulada o límites omitidos | Integración/HTTP | Derivación MIME, errores localizados, sin restos | `docs/administration/media.md` |
| CA-04 | Persistencia parcial o huérfano | Integración | Rollback, compensación y aviso sin claves | `docs/developers/media.md` |
| CA-05 | Migración destructiva o incompatible | Integración/matriz | Esquema limpio en SQLite/MySQL/MariaDB y auditoría conservada | `docs/developers/media.md`, roadmap |
| CA-06 | Regresión de edición o `default`/OpenGraph | Integración/HTTP | Fuentes editables, `default-required`, OpenGraph intacto | `docs/administration/media.md` |
| CA-07 | Orden incorrecto de media/formatos o caída de WebP | Componente/HTTP | HTML esperado con media, orden automático, `none`, webp antes que jpg | `docs/developers/media.md`, `frontend-styling.md` |
| CA-08 | Documentación desincronizada | Revisión/documental | Guías, roadmap y changelog sin referencias obsoletas | `CHANGELOG.md`, roadmap |
| CA-09 | Regresión transversal | Suite/matriz/build | Gates en verde y limitaciones declaradas | `CHANGELOG.md` |

## 9. Plan de implementación

1. Reescribir y validar esta Spec; confirmar branch y precondiciones de Docker.
2. Implementar el esquema nuevo, modelos, enums/config de breakpoints y migración
   destructiva con pruebas de dominio/migración.
3. Implementar `MediaManager`, almacenamiento, auditoría y render `<picture>`
   con fuentes, prioridad automática y orden de formatos; actualizar pruebas existentes.
4. Adaptar `MediaController`, vistas de alta/edición, claves Base,
   `TemplateManifestValidator` y JS de bloques/arrastre.
5. Limpiar datos locales de Media, ejecutar migraciones, `cms:template:sync` y
   validar el flujo en local.
6. Actualizar documentación y `CHANGELOG.md`; ejecutar gates, matriz, build y
   auditoría independiente.

## 10. Decisiones abiertas

No aplica. El contrato queda cerrado: una imagen por bloque de fuente, formatos
derivados del MIME, breakpoints de la metodología CSS v1.0.2, `none` como fuente
sin `media`, prioridad automática por breakpoint, default sin formato forzado y
reinicio de datos de Media.
