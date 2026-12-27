# SPEC: Perfiles, variantes manuales y endurecimiento de Media

- **Estado:** Completada
- **Sustituida parcialmente por:** `docs/specs/SPEC-media-create-variants.md`
- **Perfil:** feature
- **Origen de la planificación:** Paso 10 del roadmap de contenido, decisiones de `SPEC-media-foundation` y revisión CodeRabbit de `MED-01` del 30 de noviembre de 2026.
- **Spec relacionada:** `docs/specs/SPEC-media-foundation.md`, `docs/specs/SPEC-pages-backoffice.md`, `docs/specs/SPEC-admin-audit-foundation.md`

## 1. Objetivo o problema

Entregar `MED-02`: perfiles de uso `content` y `opengraph`, variantes manuales del
perfil de contenido, representación pública `<picture>` con `srcset` y una base
CSS global, y gestión de archivos por perfil y variante en el backoffice. No hay
procesamiento de imágenes: cada variante la sube el operador ya redimensionada.

El incremento incluye el endurecimiento de las rutas de escritura de `MED-01`
—paginación del listado, lease del lock, contrato transaccional, compensación de
escrituras parciales, fixtures de imagen y comprobación de `fileinfo`— porque
`MED-02` multiplica las filas de `media_files` y reutiliza exactamente las rutas
de reemplazo y borrado afectadas por los hallazgos.

## 2. Contexto y evidencia

- `SPEC-media-foundation` está completada e integrada en `main` mediante el PR
  #64. Crea `media`, `media_translations` y `media_files`, con unicidad
  `(media_id, profile, variant_key, format)` y claves deterministas
  `{publicId}/{profile}/{variantKey}.{format}`.
- `MED-01` crea una única ranura `content/default/{format}`. `MediaProfile` solo
  declara `content` y `MediaVariant` solo `default`; la tabla admite más filas
  sin migración.
- `docs/context/SDD_Inicial.md`, sección 3.3, exige diferenciar perfiles de uso:
  imagen de contenido responsive frente a imagen OpenGraph estática.
- `docs/architecture/content-delivery-roadmap.md` sitúa en el paso 10 los
  perfiles y las variantes manuales, sin procesamiento automático ni rutas o HTML
  editables.
- No hay GD ni Imagick en local ni en CI; las variantes se generan fuera del CMS
  y se suben manualmente.
- Las variantes se identifican por el ancho real del archivo subido, no por
  anchos fijados desde el diseño. El CMS registra ese ancho y lo usa como
  descriptor de `srcset`; una imagen sin redimensionar produce una variante de su
  tamaño real, que es un error de operación y no un estado que el CMS deba
  corregir.
- La representación pública es siempre `<picture>`; no se plantea una variante
  basada solo en `<img srcset>`. Los estilos son globales, sin clases propias de
  Media, con `figure` reservado para cuando exista `figcaption`.
- La revisión CodeRabbit de `MED-01` detectó:
  - listado sin paginar en `MediaController::index` (`MediaController.php:32`) y
    generación de URL para toda la biblioteca;
  - lease de 10 segundos en `MediaManager::replace` y `MediaManager::delete`
    (`MediaManager.php:111`, `:194`) sin renovación durante la operación;
  - contrato transaccional no impuesto: un llamador anidado podría perder el
    archivo con el rollback de la transacción externa;
  - ausencia de prueba de escritura parcial real; la compensación existe en
    `MediaManager.php:131-148`;
  - fixtures PNG que solo reescriben `IHDR` (`tests/Support/MediaFixtures.php:19`)
    y conservan datos de 1×1;
  - comprobación de `fileinfo` documentada solo para CLI
    (`docs/getting-started/installation.md:21`).
- El backoffice no usa componentes Blade `<x-...>`; las vistas públicas viven en
  `Templates/Base/Resources/views/public/` y los estilos globales en
  `resources/css/public.css`, con Tailwind 4 y las vistas de paginación ya
  registradas como `@source`.
- `MediaManager::delete` ya borra traducciones y archivos antes de la fila
  `media` (`MediaManager.php:207-209`), coherente con `restrictOnDelete`; el test
  `MediaFoundationTest.php:485` cubre el caso con traducción y archivo. El
  hallazgo sobre el orden de borrado no se reproduce.

**Cierre:** la validación funcional del usuario no detectó defectos y los gates
quedaron en verde (suite, matriz SQLite/MySQL/MariaDB, Pint, JavaScript, build y
audits). El incremento se cierra en la rama `quality/media-hardening` el 27 de
diciembre de 2026, con pruebas de Media, JS y la suite completa en verde.

## 3. Alcance

### 3.1 Endurecimiento

- Paginar el listado de Media y generar URLs solo para los archivos de la página
  actual.
- Renovar el lease del lock durante reemplazo y borrado, con TTL configurable, y
  detectar escritores cuyo lease expiró mediante comparación de versión.
- Rechazar `create`, `replace` y `delete` cuando ya existe una transacción
  activa, porque el rollback externo no puede deshacer el efecto en disco.
- Cubrir con prueba la escritura parcial seguida de excepción y la restauración
  del contenido anterior.
- Generar fixtures PNG con datos de píxel válidos para las dimensiones pedidas y
  separar las mutaciones de cabecera usadas en casos inválidos.
- Documentar la comprobación de `fileinfo` en el SAPI que sirve el backoffice.

### 3.2 Perfiles y variantes

- Añadir el perfil `opengraph` y variantes manuales del perfil `content`,
  identificadas por el ancho real de cada archivo.
- Permitir varios formatos dentro de una misma variante, con dimensiones
  idénticas entre formatos.
- Gestionar alta, reemplazo y baja de archivos por perfil y variante desde la
  edición de Media.
- Mantener la creación actual: una Media nueva nace con `content/default` y los
  metadatos de todos los idiomas instalados.

### 3.3 Representación pública

- Resolver los datos de imagen por perfil, variante y formato desde el disco.
- Renderizar `<picture>` con `srcset`/`sizes`, `<source>` por formato de
  compatibilidad y `<img>` de respaldo.
- Ofrecer los datos de OpenGraph sin acoplarlos a SEO ni a `og_media_id`.
- Añadir estilos globales mobile-first para `picture`, `img`, `figure` y
  `figcaption` en `resources/css/public.css`.

### Fuera de alcance

- Redimensionado, recodificado, recorte, eliminación de EXIF o generación
  automática de variantes.
- AVIF, SVG, animaciones, iconos o un módulo de iconos.
- CDN, almacenamiento remoto, URLs firmadas, purga de caché o medios privados.
- Integración con `cms-embed`, rich-text, PageBuilder o Sitemap.
- `og_media_id`, slug SEO, datos estructurados y sitemap de imágenes.
- Carpetas, etiquetas, búsqueda, subida masiva o biblioteca avanzada.
- Roles granulares; el acceso sigue limitado al superadministrador.
- Comprobación de referencias al borrar; se implementará con el primer consumidor.
- Edición del contenido editorial de una Page desde Media.

### Alcance diferido

- `og_media_id` y el consumo real de OpenGraph por el incremento SEO, cuando
  exista la columna y su contrato de metadatos.
- El uso de `<figure>` con `<figcaption>` desde templates o PageBuilder. Este
  incremento solo entrega sus estilos base y la regla de que `figure` se estiliza
  cuando contiene `figcaption`.
- La validación multi-proceso del lock en un despliegue real; queda como
  comprobación de staging con un store de caché compartido.
- La limpieza durable de archivos huérfanos y la verificación de integridad
  referencial, que dependen del consumidor y del almacenamiento remoto.

## 4. *Clash check*

- **SDD inicial:** cumple la diferenciación por perfil de uso y mantiene
  `alt`/`title` como metadatos de la entidad, no por variante.
- **ADR-0001:** sin Vue, SPA ni Inertia nuevos. `<picture>` se renderiza en Blade
  desde datos validados.
- **ADR-0002:** las etiquetas de la nueva UI viven en el catálogo Base `en`; los
  textos `alt`/`title` siguen siendo contenido editorial y no claves de catálogo.
- **ADR-0003:** no hay migración ni cambio de motor; las consultas nuevas son
  compatibles con SQLite, MySQL y MariaDB.
- **ADR-0004 y ADR-0006:** se mantienen las presentaciones de sistema
  existentes; no se permite que datos editoriales seleccionen Blade.
- **SPEC-media-foundation:** amplía perfiles y variantes sin romper las filas
  `content/default` existentes ni la URL pública. La semántica de reemplazo se
  generaliza por ranura y se documenta.
- **SPEC-pages-backoffice:** el contrato de embeds y su ADR siguen diferidos; no
  se introduce una referencia editorial a Media.
- **SPEC-admin-audit-foundation:** se añaden operaciones de archivo sin cambiar
  la inmutabilidad ni el esquema de auditoría.
- **Roadmap de contenido:** corresponde al paso 10; no adelanta PageBuilder ni
  Sitemap, y no cambia el paso 11.
- **Metodología CSS:** los estilos nuevos usan selectores globales de Base o
  clases con namespace `c-`, enfoque mobile-first, sin `!important` y con
  contraste WCAG AA; se carga la skill antes de tocar `public.css`.
- **Seguridad de dependencias:** no se añaden dependencias Composer ni npm. Los
  fixtures usan `zlib`, extensión estándar de PHP, sin GD ni Imagick.
- **Slug `media`:** sigue siendo un slug raíz válido de Pages; no se registra una
  ruta pública `/media` ni se modifica el catch-all.

## 5. Requisitos y bloques técnicos aplicables

### 5.1 Endurecimiento

**H-01 Paginación del listado.**

- `MediaController::index` pagina con
  `config('media.pagination.per_page')` (25 por defecto), orden `id` descendente
  y `withQueryString()`.
- La consulta carga traducciones, idiomas y archivos solo de la página actual.
- `MediaUrlGenerator` se invoca solo para los archivos devueltos por la página.
- La vista muestra `$media->links()` cuando hay más de una página y conserva el
  estado vacío actual.
- El parámetro `languages` deja de pasarse al listado si la vista no lo usa.

**H-02 Lease del lock y detección de escritor obsoleto.**

- `config('media.locks.ttl')` (60 segundos por defecto) define el lease y
  `config('media.locks.wait')` (5 segundos) la espera de adquisición. El TTL
  efectivo nunca es inferior a 2 segundos, aunque la configuración sea menor,
  para que la ventana de renovación por segundo no enmascare un lease vencido.
- El lock cubre escritura en disco, transacción, compensación y limpieza. Antes
  de cada fase se renueva con `refresh()` cuando ha transcurrido al menos un
  segundo desde la última renovación efectiva. Dentro del mismo segundo el lease
  sigue vigente y los stores con precisión de segundos no registran cambio, por
  lo que omitir esa renovación evita un falso negativo. Fuera de esa ventana, un
  `refresh()` falso significa lease perdido y la operación aborta sin sobrescribir
  ni restaurar datos ajenos.
- No se habilita `PDO::MYSQL_ATTR_FOUND_ROWS` ni una conexión dedicada: la regla
  de granularidad se resuelve en el dominio y es válida para los stores
  `database`, `file` y Redis.
- Antes de confirmar la mutación se comparan la versión y la clave leídas al
  inicio con las filas bloqueadas dentro de la transacción. Una diferencia
  significa que otro escritor confirmó: se aborta, se elimina solo la clave
  nueva no compartida y nunca se restaura sobre la ranura actual.
- Los bytes nuevos se escriben primero en una clave de staging privada de la
  operación y solo se publican en la clave definitiva después de la comprobación
  de versión, dentro de la transacción que bloquea la fila. Un escritor cuyo
  lease expiró durante una escritura lenta no publica, no restaura y no elimina
  bytes de otro escritor: únicamente limpia su propia clave de staging.
- La garantía es de publicación, no de exclusividad absoluta: otro proceso puede
  adquirir un lease caducado, pero no puede publicar sobre una versión que ya
  cambió. Un fallo entre la publicación y el commit puede dejar bytes nuevos con
  metadatos anteriores; se compensa y sigue siendo un riesgo aceptado, como en
  `MED-01`.
- El borrado verifica que la Media y sus archivos no cambiaron desde la lectura
  inicial; si cambiaron, aborta sin eliminar filas ni archivos.
- La limpieza posterior al commit (borrado del archivo anterior tras un cambio de
  formato o de los archivos de una Media eliminada) es best-effort y nunca
  convierte una mutación ya confirmada en un error para el usuario. Si el lease
  ya no se posee, se omite el borrado para no eliminar bytes de un escritor más
  reciente, se registra un aviso sin claves y, cuando la operación lo permita, el
  backoffice muestra un aviso de limpieza pendiente.
- La clave del lock pasa a `media:mutate:{mediaId}` y se actualizan las pruebas.

**H-03 Contrato transaccional.**

- `create`, `replace` y `delete` lanzan una `MediaOperationException` con clave
  `nested-transaction` si `DB::transactionLevel() > 0`.
- La comprobación se ejecuta antes de cualquier efecto en disco o base de datos.
- `updateMetadata` no se ve afectado porque no escribe archivos.
- La clave de error se traduce en Base `en` y se documenta en la guía de
  desarrollo.

**H-04 Compensación de escritura parcial.**

- Una prueba sustituye el disco por un doble que escribe bytes parciales en la
  clave destino y lanza una excepción.
- La operación debe restaurar el contenido anterior y conservar la fila con su
  versión, checksum y dimensiones previas.
- Si no existía contenido anterior, la clave parcial se elimina.

**H-05 Fixtures de imagen.**

- `MediaFixtures::png($width, $height)` genera un PNG válido con línea de filtro
  y datos RGB comprimidos con `gzcompress`, CRC recalculados y dimensiones
  reales.
- Las pruebas que necesitan dimensiones imposibles, cero o fuera de límite usan
  un helper separado `pngWithHeader($width, $height)` que muta solo la cabecera.
- Las pruebas de subida válida dejan de usar imágenes con datos incoherentes.
- Los casos de 5.000×5.000 o mayores usan el helper de cabecera para no generar
  archivos de decenas de megabytes.

**H-06 Documentación operativa.**

- `docs/getting-started/installation.md` indica comprobar `fileinfo` en el SAPI
  que sirve el backoffice, no solo en CLI, y explica que una configuración CLI
  correcta no garantiza PHP-FPM o el módulo del servidor web.
- `docs/developers/media.md` actualiza concurrencia, TTL configurable, contrato
  transaccional y semántica de reemplazo por ranura.

### 5.2 Perfiles, variantes y datos

- `MediaProfile`: `content` y `opengraph`.
- En `content`, cada archivo adicional se identifica por su ancho real de píxel.
  La clave se deriva del ancho como `w{width}` (por ejemplo `w640`), sin catálogo
  cerrado de anchos ni relación con los breakpoints de diseño.
- `default` sigue siendo el archivo original y el respaldo del perfil `content`.
  Si un archivo nuevo tiene el mismo ancho que `default`, se trata como formato
  de compatibilidad de `default`, no como variante nueva.
- `MediaVariant` conserva `default` como caso conocido; las claves `w{width}` se
  derivan y validan contra el ancho real del archivo, nunca desde un valor oculto
  del formulario.
- No se modifica el esquema de `media_files`: la unicidad
  `(media_id, profile, variant_key, format)` sigue siendo la clave de ranura.
- Reglas:
  - el perfil `content` exige al menos un archivo en `default`;
  - `default` no se puede eliminar, solo reemplazar; el resto de variantes de
    `content` puede quedar vacío;
  - `opengraph` admite solo `default`, es opcional y puede eliminarse;
  - el ancho de la variante se lee del archivo validado; no existe un ancho
    objetivo que el archivo deba cumplir;
  - todos los formatos de una misma variante comparten ancho y alto;
  - añadir un archivo cuyo ancho y formato ya existen en una ranura se rechaza
    con un error que remite a la acción Reemplazar;
  - una imagen sin redimensionar crea una variante de su ancho real; el CMS no
    la corrige ni la descarta, porque es un error de operación;
  - los formatos siguen siendo `jpg`, `png`, `webp` y `gif`;
  - los límites de 20 archivos y 30 MiB por Media cuentan todos los perfiles y
    variantes y se comprueban antes de escribir;
  - un reemplazo conserva la identidad de la ranura (perfil y variante); en
    `default` puede cambiar ancho y alto, mientras que una variante `w{width}`
    exige el mismo ancho; el formato puede cambiar; con el mismo formato mantiene
    clave y URL, con otro formato genera la clave nueva y elimina la anterior
    tras el éxito; en ambos casos incrementa `version`;
  - añadir un formato de compatibilidad crea una fila nueva con `version = 1`.
- La URL pública mantiene el patrón
  `{publicId}/{profile}/{variant}.{format}?v={version}` y se resuelve siempre
  desde `storage_disk` y `storage_key`.
- Las filas existentes `content/default` siguen siendo válidas; no hay backfill.
- Los metadatos `alt`/`title` y la marca decorativa siguen siendo por Media, no
  por variante ni perfil.

### 5.3 API de representación pública

- Un servicio de dominio, `MediaRenderData`, resuelve los datos de una Media sin
  que la vista consulte modelos ni `Storage`:
  - `content(Media $media, string $locale, ?string $defaultLocale): ?array`
    devuelve `alt`, `title`, los formatos disponibles con `type` y `srcset` por
    ancho, y el formato de respaldo con `src`, `srcset`, `width` y `height`;
  - `openGraph(Media $media): ?array` devuelve `url`, `type`, `width`, `height`
    y `alt` del perfil `opengraph`, o `null`.
- El formato de respaldo se elige en este orden entre los formatos presentes en
  `content/default`: `jpg`, `png`, `gif`, `webp`. Un formato que solo existe en
  variantes sin `default` se emite como `<source>`, pero nunca se usa como
  `<img>` de respaldo. Así el archivo original sigue siendo el respaldo y no se
  obliga a subir el tamaño completo en todos los formatos.
- Los formatos restantes se emiten como `<source>` en orden `webp`, `jpg`,
  `png`, `gif`.
- Si no hay archivos de `content`, `content()` devuelve `null` y no se renderiza
  nada.
- Si el disco no expone una URL, se propaga la excepción controlada existente y
  la vista pública no inventa una ruta.

### 5.4 Representación Blade y CSS

- `Templates/Base/Resources/views/public/media/picture.blade.php` recibe la Media,
  el locale y un único array `$options` con `sizes` (por defecto `100vw`),
  `loading` (por defecto `lazy`, `eager` o ausente) y `decoding` (por defecto
  `async`). No lee variables sueltas del template padre.
- Emite siempre `<picture>` cuando hay archivos de `content`; sin ellos no
  renderiza nada. Incluye un `<source type="...">` por formato no respaldado y
  un `<img>` final con `src`, `srcset`, `sizes`, `width`, `height`, `alt` y
  `title` cuando exista.
- `alt` procede de `Media::localizedDetails()`; una Media decorativa emite
  `alt=""` y no emite `title`.
- `width` y `height` del `<img>` proceden del archivo `default` del formato de
  respaldo para evitar saltos de layout.
- Los estilos viven en `resources/css/public.css` y son globales, mobile-first y
  sin clases propias de Media: no se crean `c-media`, `t-media` ni
  `has-picture` para la base visual.
- El contenedor padre define el ancho y, cuando corresponda, el alto disponible.
  `picture` ocupa ese espacio y la imagen lo cubre con `object-fit: cover`, sin
  deformarse ni generar scroll interno.
- Punto de partida acordado:

```css
picture {
    width: 100%;
    display: flex;
    overflow: hidden;
    height: 100%;
    justify-content: center;
    flex-direction: column;
}

picture img {
    min-width: 100%;
    width: 100%;
    min-height: 100%;
    height: 100%;
    flex-shrink: 0;
    object-fit: cover;
}
```

- La implementación puede simplificar estas reglas siempre que conserve el
  comportamiento: ancho del contenedor, cobertura del espacio disponible,
  proporción sin deformación, sin scroll interno y sin `!important`. Si se
  simplifica, la prueba de componente o la validación CSS debe cubrir el
  resultado.
- No se aplica `overflow: hidden` a `figure` por defecto; el recorte pertenece a
  `picture`.
- `figure` sin `figcaption` no recibe estilos de composición: las reglas de
  leyenda se limitan a `figure:has(> figcaption)`, que usa un grid
  `minmax(0, 1fr) auto` con el pie en la columna `auto`.
- `figcaption` usa tipografía y color de apoyo con contraste WCAG AA.
- Sin estilos que dependan de JavaScript.
- La base de navegadores es Chrome/Edge 105+, Safari/iOS 15.4+ y Firefox 121+;
  la degradación sin `:has()` en navegadores anteriores es aceptable y no
  oculta la imagen.

### 5.5 Backoffice

- `system.admin.media.edit` muestra una sección de archivos con una fila por
  `(profile, variant, format)`: perfil, variante, formato, dimensiones, tamaño,
  miniatura y acciones Reemplazar y Quitar.
- Un formulario "Add file" permite elegir el perfil y subir un archivo. En
  `content` no se elige variante: el servidor deriva la clave `w{width}` del
  ancho real y reutiliza `default` si coincide con su ancho. En `opengraph` la
  única variante es `default`.
- El servidor deriva el formato del MIME real y valida las dimensiones cruzadas
  de la misma variante. Un ancho y formato ya ocupados remiten a Reemplazar.
- Reemplazar conserva perfil y variante y admite otro formato; Quitar exige
  confirmación explícita y respeta las reglas de `default`.
- La creación no cambia: sube `content/default` con metadatos de todos los
  idiomas. OpenGraph y variantes adicionales se añaden desde la edición.
- La sección de idiomas, la previsualización por idioma y las pestañas o selector
  de idioma se mantienen.
- Se añaden claves de catálogo Base `en` para secciones, perfiles, variantes,
  acciones y errores, y `TemplateManifestValidator` las exige en
  `system.admin.media` y `system.admin.media.edit`.
- Todas las rutas siguen bajo `/admin/media` con `RequireSuperAdmin` y CSRF.

### 5.6 Auditoría y seguridad

- La auditoría incorpora `media.file.add`, `media.file.replace` y
  `media.file.delete`, con estados anterior y posterior por archivo; conserva
  `media.create`, `media.update`, `media.replace` y `media.delete` para el
  historial existente.
- Los estados auditados no incluyen binarios, `storage_key`, discos ni
  credenciales.
- El filtro de auditoría acepta las nuevas operaciones y el tipo `media`.
- El servidor valida perfil, variante, ancho, dimensiones, MIME, extensión,
  tamaño y capacidad; no confía en valores ocultos del formulario.
- No se aceptan rutas, nombres de almacenamiento, URLs ni HTML enviados por el
  usuario.

### 5.7 Entrega y compatibilidad

- No hay migración de base de datos; las filas y claves de `MED-01` siguen
  siendo válidas.
- El cambio es compatible con `MED-01` en rutas, presentaciones y auditoría
  histórica.
- El despliegue no requiere pasos nuevos además de `cms:template:sync` por los
  cambios de catálogo y de presentaciones, y `storage:link` sigue siendo
  obligatorio.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- Autorización de superadministrador y CSRF en todas las mutaciones.
- Validación de MIME real, extensión, dimensiones, ancho de variante, capacidad
  y metadatos antes de escribir.
- Ninguna ruta de almacenamiento se deriva de datos del usuario.
- Lock con lease renovado y detección de escritor obsoleto en reemplazo y
  borrado; una operación abortada no sobrescribe datos confirmados por otro
  proceso.
- Efectos en disco compensados o rechazados cuando la transacción de base de
  datos falla; las operaciones no se ejecutan dentro de una transacción externa.
- Auditoría transaccional de cada mutación, sin secretos ni rutas internas.
- Accesibilidad: `alt` obligatorio salvo decorativa, `alt=""` explícito,
  dimensiones declaradas en `<img>` y contraste WCAG AA en los estilos nuevos.
- Cobertura proporcional por criterio, con pruebas enfocadas antes de la suite y
  matriz SQLite/MySQL/MariaDB.

### Riesgos aceptados

- No hay procesamiento de imágenes: una variante puede no corresponder al ancho
  de presentación deseado; una imagen sin redimensionar crea una variante de su
  tamaño real y el operador debe corregirla fuera del CMS.
- Las dimensiones cruzadas de una variante se validan, pero no la calidad ni el
  encuadre de cada versión.
- No se eliminan metadatos EXIF del archivo subido.
- La restauración de un reemplazo depende de que el disco siga disponible; si
  falla, se registra y queda un aviso operativo.
- La validación multi-proceso del lock corresponde al despliegue con un store
  compartido.

### Deuda técnica

- AVIF, CDN y entrega remota: incremento con ADR propio.
- Consumo de OpenGraph y `og_media_id`: incremento SEO.
- Integración con embeds, PageBuilder y Sitemap: incrementos posteriores.
- Limpieza durable de huérfanos y bloqueo de borrado por referencias: primer
  consumidor y almacenamiento remoto.
- Los estilos de `figure`/`figcaption` se entregan sin consumidor; su uso real
  se valida en el primer template o bloque que los utilice.

## 7. Criterios de aceptación

- **CA-01:** El listado pagina de 25 en 25, `?page=2` devuelve solo la segunda
  página, las URLs se generan solo para sus archivos y los enlaces de paginación
  conservan la query cuando exista.
- **CA-02:** Reemplazo y borrado renuevan el lease cuando corresponde (al menos
  un segundo desde la renovación previa); con un lease perdido o una versión
  distinta confirmada por otro escritor, la operación no publica, no restaura y
  no elimina bytes ajenos: limpia su staging y aborta; una secuencia válida
  dentro del mismo segundo no aborta; si el lease se pierde después del commit,
  la limpieza se omite, se registra y la mutación confirmada no se presenta como
  error.
- **CA-03:** `create`, `replace` y `delete` dentro de una transacción activa
  fallan con un error controlado y no crean, modifican ni eliminan filas o
  archivos.
- **CA-04:** Una escritura parcial seguida de excepción restaura el contenido
  anterior y conserva la fila, versión, checksum y dimensiones; sin contenido
  anterior, elimina la clave parcial.
- **CA-05:** Los fixtures generan PNG con datos de píxel coherentes con sus
  dimensiones y los casos inválidos usan un helper de cabecera separado, sin GD
  ni red.
- **CA-06:** La documentación exige comprobar `fileinfo` en el SAPI del
  backoffice y describe el TTL configurable y el contrato transaccional.
- **CA-07:** `MediaProfile` admite `content` y `opengraph`; en `content` la clave
  de variante se deriva del ancho real como `w{width}`, `default` se conserva
  para el archivo original y no existe un catálogo cerrado de anchos ni un ancho
  objetivo que validar.
- **CA-08:** Todos los formatos de una variante comparten ancho y alto; un
  archivo cuyo ancho y formato ya ocupan una ranura se rechaza con un error que
  remite a Reemplazar; un valor de variante enviado por el cliente se ignora.
- **CA-09:** Añadir un formato de compatibilidad a una variante existente crea
  una fila nueva con su propia URL y conserva las demás; un reemplazo que cambia
  de formato elimina el archivo anterior tras el éxito e incrementa la versión
  de la ranura.
- **CA-10:** `content` no puede quedar sin `default`; `default` no se elimina y
  solo se reemplaza; las demás variantes y el perfil `opengraph` se eliminan con
  confirmación y auditoría.
- **CA-11:** Los límites de 20 archivos y 30 MiB se aplican al conjunto de
  perfiles y variantes y rechazan antes de escribir.
- **CA-12:** La URL pública usa
  `{publicId}/{profile}/{variant}.{format}?v={version}`, se resuelve desde el
  disco registrado y no existe una ruta PHP de entrega.
- **CA-13:** La edición muestra los archivos por perfil, variante y formato con
  dimensiones, tamaño, miniatura y acciones; el alta elige solo el perfil y el
  servidor deriva la variante del ancho; reemplazo y baja funcionan con
  superadministrador y CSRF; la creación sigue creando `content/default`.
- **CA-14:** La auditoría registra `media.file.add`, `media.file.replace` y
  `media.file.delete` sin binarios ni rutas internas, y el filtro acepta las
  nuevas operaciones y el tipo `media`.
- **CA-15:** `MediaRenderData` devuelve los formatos con sus `srcset` por ancho,
  elige el formato de respaldo entre los presentes en `content/default` y
  devuelve los datos de OpenGraph; sin archivos de `content` devuelve `null`; sin
  URL de disco propaga el error controlado.
- **CA-16:** La vista pública emite `<picture>` con `<source>` por formato,
  `<img>` con `srcset`, `sizes`, `width`, `height`, `alt` y `title` cuando
  exista; una Media decorativa emite `alt=""` sin `title`; sin archivos no
  renderiza nada.
- **CA-17:** `public.css` hace que `picture` ocupe el ancho del contenedor y que
  la imagen lo cubra con `object-fit: cover`, sin deformarse ni generar scroll
  interno; aplica estilos globales mobile-first a `picture`, `img` y
  `figure:has(> figcaption)` con grid `minmax(0, 1fr) auto`, sin clases propias
  de Media, sin `overflow: hidden` en `figure` y sin `!important`, con contraste
  WCAG AA; no se añaden dependencias ni se procesan imágenes.
- **CA-18:** Pruebas enfocadas, suite completa, matriz SQLite/MySQL/MariaDB,
  Pint, pruebas JavaScript, build de Vite, audits, `actionlint` y
  `security-audit` pasan; la documentación comprometida está actualizada.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Listado costoso o página incorrecta | HTTP/integración | Dos páginas, URLs solo de la página y query preservada | `docs/administration/media.md` |
| CA-02 | Escritor obsoleto publica bytes ajenos | Integración | Staging limpio, versión distinta sin publicar y mismo segundo válido | `docs/developers/media.md` |
| CA-03 | Efecto en disco no reversible por rollback externo | Integración | Excepción y ausencia de filas/archivos con transacción externa | `docs/developers/media.md` |
| CA-04 | Archivo corrupto tras escritura parcial | Integración | Bytes anteriores restaurados y metadatos intactos | `docs/developers/media.md` |
| CA-05 | Fixtures no representativos | Unit | PNG válido por dimensiones y helper de cabecera | No aplica: solo pruebas |
| CA-06 | Subidas fallidas por `fileinfo` no detectado | Validación documental | Guía con comprobación en SAPI web | `docs/getting-started/installation.md` |
| CA-07 | Perfiles o variantes no soportados | Unit | Clave derivada del ancho, `default` conservado y ausencia de anchos objetivo | `docs/developers/media.md` |
| CA-08 | Variantes con dimensiones incoherentes | Integración/HTTP | Rechazos por ranura ocupada y dimensiones cruzadas | `docs/administration/media.md` |
| CA-09 | Pérdida o duplicación al añadir formatos | Integración | Filas por formato, URLs propias y limpieza tras reemplazo | `docs/developers/media.md` |
| CA-10 | Media sin archivo utilizable o borrado indebido | Integración/HTTP | Reglas de `default`, baja confirmada y auditoría | `docs/administration/media.md` |
| CA-11 | Cuota excedida con varias variantes | Integración | Rechazo antes de escribir y sin restos | `docs/administration/media.md` |
| CA-12 | URL inestable o ruta PHP innecesaria | Integración | URL por perfil/variante y ausencia de ruta `/media` | `docs/developers/media.md` |
| CA-13 | Backoffice incompleto o inseguro | HTTP | 403, 419, secciones, acciones y creación intacta | `docs/administration/media.md` |
| CA-14 | Mutación sin historial o con datos sensibles | Integración | Eventos nuevos, estados y filtros | `docs/administration/admin-audit.md` |
| CA-15 | Vista acoplada a modelos o datos erróneos | Unit/integración | Datos por formato, respaldo y casos nulos | `docs/developers/media.md` |
| CA-16 | HTML inaccesible o sin respaldo | Componente/HTTP | `<picture>`, `srcset`, `alt`, decorativa y caso vacío | `docs/developers/cms-templates.md` |
| CA-17 | Estilos inconsistentes o inaccesibles | Componente/validación CSS | Reglas en `public.css`, mobile-first y contraste | `docs/developers/media.md` |
| CA-18 | Regresión transversal | Suite/matriz/build | Todos los gates en verde | `CHANGELOG.md`, roadmaps |

## 9. Plan de implementación

Cada fase sigue `Red -> Green -> Refactor`: primero la prueba que falla por
ausencia de comportamiento, después la implementación mínima y por último el
refactor con las pruebas enfocadas en verde.

1. Paginar el listado con su vista y pruebas de página, URLs y estado vacío
   (CA-01).
2. Renovar el lease, añadir la comparación de versión y el guard transaccional
   con pruebas de aborto y de transacción externa (CA-02, CA-03).
3. Cubrir la escritura parcial y actualizar los fixtures de imagen (CA-04,
   CA-05).
4. Actualizar la documentación operativa de `fileinfo`, concurrencia y contrato
   transaccional (CA-06).
5. Extender los perfiles, la derivación de la clave por ancho y el manager con
   alta, reemplazo y baja por perfil y variante, incluida la capacidad y la
   auditoría nueva (CA-07 a CA-11, CA-14).
6. Rediseñar la edición con la tabla de archivos, alta, reemplazo y baja, y
   actualizar catálogo, manifiesto y pruebas HTTP (CA-13).
7. Implementar `MediaRenderData`, la vista `picture` y los estilos globales con
   pruebas de componente y accesibilidad (CA-12, CA-15 a CA-17).
8. Actualizar documentación, roadmaps y `CHANGELOG.md`, y ejecutar la suite,
   matriz de bases, Pint, JavaScript, build, audits y `security-audit` (CA-18).

## 10. Decisiones abiertas

No aplica. Las dos decisiones del borrador se cerraron el 2 de diciembre de 2026:

- **D1 resuelta:** la clave de variante se deriva del ancho real del archivo
  (`w{width}`); no se fijan anchos de diseño. `default` sigue representando el
  archivo original y una imagen sin redimensionar produce una variante de su
  tamaño real, asumida como error de operación.
- **D2 resuelta:** la representación pública es siempre `<picture>`, con
  `<source>` por formato de compatibilidad. No se adopta una representación
  basada solo en `<img srcset>`.
