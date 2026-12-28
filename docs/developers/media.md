# Media

## Estado

`Modules/Media` implementa la fundación `MED-01`, el incremento `MED-02` y el
alta de Media con fuentes de art direction por breakpoint (`MED-03`): entidades
reutilizables, metadatos localizados, validación de archivos, disco público,
autorización, auditoría y una URL de entrega estable servida por el servidor web.
Añade los perfiles `content` y `opengraph`, fuentes `default`, `none` y los
breakpoints de la metodología CSS, prioridad automática por breakpoint,
renderizado público `<picture>` y gestión de fuentes y archivos desde el
backoffice. El alta
`/admin/media/new` admite el archivo original y bloques `sources[]` opcionales
del perfil `content` en una operación atómica. No incluye procesamiento de
imágenes, redimensionado, SVG, AVIF, medios privados, CDN, rich-text ni
PageBuilder.

## Dominio y esquema

El módulo crea cuatro tablas:

- `media`: identidad y `public_id` ULID único de 26 caracteres en minúsculas.
- `media_translations`: `alt` y `title` editoriales por idioma, con único
  `(media_id, language_id)`.
- `media_sources`: fuentes por perfil con `media_id`, `profile`, `key`
  (`default`, `none` o breakpoint), `priority` y únicos
  `(media_id, profile, key)` y `(media_id, profile, priority)`.
- `media_files`: metadatos del archivo con `source_id`, `format`, `mime_type`,
  `width`, `height`, `size`, `storage_disk`, `storage_key`, `checksum`,
  `version`, `original_name` e `is_original`, con único `(source_id, format)`.

La migración `2026_12_27_000000_reset_media_sources.php` sustituye el esquema
anterior de Media por este esquema limpio: elimina las filas existentes de Media
sin backfill desde las antiguas variantes por ancho y conserva
`admin_audit_events`. Su `down` restaura el esquema anterior vacío; no recupera
datos. En un despliegue existente es obligatorio eliminar los archivos antiguos de
todos los discos de Media configurados (no solo de `storage/app/public/media`):
tras desaparecer las filas pueden seguir siendo públicamente accesibles sin
referencias. En la validación local se limpia `storage/app/public/media`.

Los enums viven en `Modules/Media/app/Enums`:

- `MediaProfile`: `content` y `opengraph`.
- `MediaSourceKey`: `default`, los breakpoints `sm`, `m`, `t`, `nm`, `nt`,
  `d1`, `d2`, `d3`, `xl`, y `none`. Expone `mediaQuery()`, `defaultPriority()`,
  `isDefault()`, `isNone()` e `isBreakpoint()`.
- `MediaFormat`: `jpg`, `png`, `webp` y `gif`, con MIME y extensiones derivados
  del contenido real.

Los modelos exponen `Media::localized($locale)`, que devuelve `alt` y `title` con
fallback por campo al idioma predeterminado de frontend. Una Media decorativa
devuelve siempre `alt` vacío de forma explícita. `MediaSource` agrupa los
archivos de una fuente y `Media::files()` los resuelve mediante
`hasManyThrough` sobre las fuentes.

### Breakpoints y prioridades

Las media queries literales en `px` coinciden con la metodología CSS v1.0.2; no
se usa `@custom-media` porque el proyecto no garantiza PostCSS:

| Clave | Media query | Prioridad por defecto |
| :--- | :--- | ---: |
| `sm` | `(max-width: 320px)` | 10 |
| `m` | `(max-width: 767.98px)` | 20 |
| `t` | `(min-width: 768px) and (max-width: 1024.98px)` | 30 |
| `nm` | `(min-width: 768px)` | 90 |
| `nt` | `(min-width: 1025px)` | 80 |
| `d1` | `(min-width: 1025px) and (max-width: 1279.98px)` | 40 |
| `d2` | `(min-width: 1280px) and (max-width: 1619.98px)` | 50 |
| `d3` | `(min-width: 1620px)` | 70 |
| `xl` | `(min-width: 1920px)` | 60 |
| `none` | sin `media` | 100 |

`default` no tiene prioridad (`null`). Las fuentes distintas de `default` usan
una prioridad entera positiva única por Media y perfil, asignada automáticamente
por el servidor desde `MediaSourceKey::defaultPriority()`. Cualquier `priority`
enviada por el cliente se ignora. Cada fuente puede tener una o más filas de
archivo, una por formato; no se admite repetir formato en la misma fuente. Dos
bloques del alta con el mismo breakpoint se agrupan en una única fuente y
comparten automáticamente su prioridad; sus formatos no pueden colisionar.
`default` solo admite un archivo y `opengraph` solo admite su fuente `default`
con un archivo.

## Almacenamiento

El disco público `media` se define en `config/filesystems.php`:

- raíz `storage_path('app/public/media')`;
- `url` basada en `APP_URL` + `/storage/media`;
- visibilidad pública;
- `storage:link` requerido para exponer `public/storage`;
- nombre configurable con `MEDIA_DISK` (por defecto `media`).

`Modules/Media/config/media.php` define el disco, los límites y los formatos
admitidos. Cada disco debe declarar su propia `url`; no hay URL de respaldo
global. `media_files.storage_disk` registra el disco efectivo de cada archivo:
`MEDIA_DISK` solo selecciona el disco de las escrituras nuevas. La generación de
URL y el borrado resuelven el disco desde la fila. Las claves de almacenamiento
son deterministas:

```text
{publicId}/{profile}/{sourceKey}.{format}
```

`sourceKey` es siempre una clave validada de `MediaSourceKey`. El nombre original
se conserva solo como metadato saneado y nunca se usa para construir la clave. El
archivo se sirve desde el disco público; no hay controlador PHP de imagen ni ruta
`/media`.

Al cambiar el breakpoint de una fuente desde la edición, `MediaManager` copia
sus archivos a las nuevas claves deterministas dentro de la transacción y
actualiza `media_files.storage_key` y la fuente; las claves originales se
conservan intactas hasta el commit y solo entonces se eliminan con limpieza
guardada por lease. Si falla la transacción, la auditoría o una copia, se limpian
únicamente las copias de destino con el lease renovado y las claves originales
registradas en base de datos siguen siendo legibles.

## Entrega pública

`MediaUrlGenerator` genera la URL desde el disco registrado:

```text
/storage/media/{mediaPublicId}/{profile}/{sourceKey}.{format}?v={version}
```

La ruta completa depende de la `url` del disco (`APP_URL + /storage/media` por
defecto). La URL no se almacena en la entidad; se calcula desde `storage_disk`,
`storage_key` y `version`. Si el disco registrado no está configurado o no expone
una URL pública, `MediaUrlGenerator` lanza una excepción controlada en lugar de
inventar una ruta. El servidor web o CDN sirve el archivo; Laravel no añade
cabeceras de imagen ni mantiene una ruta PHP de entrega. El despliegue debe
configurar `Content-Type`, caché, `X-Content-Type-Options: nosniff` y respuesta
`404` para archivos inexistentes.

Reemplazar un archivo conserva `public_id`, perfil y fuente. Con el mismo formato
mantiene clave, ruta y URL, y cambia `checksum`, `version` y `updated_at`. Con
otro formato permitido genera una clave y URL nuevas dentro de la misma fuente,
actualiza `format` y elimina el archivo anterior tras el éxito, siempre que el
formato destino no esté ocupado en la fuente. En ambos casos incrementa `version`
e invalida caché con `?v`. El reemplazo usa siempre el disco registrado; si
`MEDIA_DISK` cambia, conserva host y ruta del disco original. Antes de escribir se
valida la capacidad. La escritura usa staging: los bytes nuevos se publican en la
clave definitiva solo cuando la fila bloqueada conserva la versión, la clave y la
fuente leídas al inicio. Si falla la escritura, la base de datos o la auditoría,
se restaura el contenido anterior únicamente si la ranura sigue apuntando a esa
versión; si la Media o el archivo desaparecieron, no se recrean archivos. La ruta
heredada `admin.media.replace` opera sobre el archivo `content/default`.

## Validación de archivos

Antes de persistir se comprueba:

- MIME real mediante `finfo`, no la extensión enviada;
- extensión del nombre coherente con el MIME real cuando está presente; un
  archivo sin extensión se acepta y se almacena con la extensión derivada;
- imagen interpretable mediante `getimagesize` y MIME coincidente;
- límite por defecto configurable de 3 MiB por archivo
  (`config('media.limits.file_bytes')`);
- límites por defecto configurables de 10 MiB y 10 archivos por Media
  (`config('media.limits.total_bytes')` y `config('media.limits.files')`),
  comprobados en creación, adición y reemplazo antes de escribir; el alta puede
  enviar el original y los bloques `sources[]` en una sola petición. PHP y el
  proxy deben dimensionarse para la configuración activa:
  `upload_max_filesize >= file_bytes`, `post_max_size` y `client_max_body_size`
  >= `total_bytes` activo más margen multipart, y `max_file_uploads >= files + 1`
  (recomendado 20). Con los valores por defecto (3 MiB, 10 MiB y 10 archivos)
  equivalen a `upload_max_filesize >= 3M`, `post_max_size >= 12M`,
  `max_file_uploads >= 11` y `client_max_body_size >= 12m`;
- dimensiones entre 1×1 y 5.000×5.000, con un máximo de 25 MP;
- checksum SHA-256 calculado antes de escribir en base de datos;
- nombre original saneado y limitado a 255 caracteres; se eliminan controles,
  formatos peligrosos y rellenos invisibles, conservando ZWJ y selectores de
  variación.

Se rechazan SVG, HTML, ejecutables, archivos no interpretables, MIME o extensión
incoherentes, breakpoints fuera del catálogo, formatos repetidos en una fuente y
límites excedidos. No se valida que el ancho o ratio de una fuente coincida con
un diseño concreto: el operador controla el archivo. La imagen no se decodifica,
recodifica ni se eliminan sus metadatos EXIF; es un riesgo aceptado y documentado
en la Spec.

## Metadatos y accesibilidad

`alt` y `title` son contenido editorial, no claves de UI catalog. Si la Media no
es decorativa, la traducción del idioma predeterminado de frontend debe tener
`alt` no vacío. Un `alt` formado solo por espacios, separadores, formatos
invisibles o rellenos Default_Ignorable se considera vacío. Si es decorativa,
todas las traducciones deben tener `alt` vacío y la representación devuelve
`alt=""`. El fallback es por campo: un `title` ausente usa el del idioma
predeterminado aunque exista `alt` localizado.

Los valores rechazan HTML, controles C0/C1, controles de formato Unicode
peligrosos (bidi, aislamientos, separadores de línea, BOM, guion suave, tags y
otros invisibles), UTF-8 inválido y longitudes superiores a 255. La política evita
texto invisible o suplantación visual; se conservan ZWJ (U+200D) y los selectores
de variación (U+FE00–FE0F y U+E0100–E01EF). No se crean traducciones automáticas
ni stubs.

## Perfiles, fuentes y alta

`MediaProfile` declara los perfiles `content` y `opengraph`. En `content`, la
fuente `default` contiene el archivo original único y actúa como respaldo del
`<img>` sin `media`; admite cualquier formato permitido. Las fuentes adicionales
usan un breakpoint de `MediaSourceKey` o `none` (sin media query) y reciben
automáticamente su prioridad positiva única. `opengraph` solo admite su fuente
`default` con un archivo y es opcional.

`MediaManager::create($upload, $isDecorative, $translations, $sourceBlocks = [])`
crea la Media con el archivo original y bloques opcionales
`['breakpoint' => ..., 'file' => UploadedFile]`. El servidor deriva el formato
del MIME real, ignora formato, perfil, prioridad y claves no permitidas, asigna
la prioridad desde el breakpoint y valida breakpoint, agrupación y colisiones
antes de escribir:

- `invalid-breakpoint`: breakpoint fuera del catálogo o `default` en `sources`;
- `slot-occupied`: formato ya presente en la fuente;
- `invalid-sources` / `invalid-file` / `dimensions` / `too-large` /
  `limit-exceeded`: estructura, archivo, dimensiones, límite por archivo o
  límite agregado. La ayuda de subida y estos mensajes de límite se renderizan
  con los valores activos de `config('media.limits')` (`files`, `total_bytes` y
  `file_bytes`).

La creación es atómica: un archivo inválido, un límite excedido o una colisión
no crea filas, archivos ni auditoría. Los archivos se escriben fuera de la
transacción y, si falla la escritura, la base de datos o la auditoría, se
revierten las filas y se intenta eliminar best-effort lo ya escrito. Si esa
limpieza falla se registra un aviso sin claves y puede quedar un huérfano como
riesgo aceptado. El alta registra un único evento `media.create` que incluye
todas las fuentes y archivos y no emite `media.file.add`.

### Edición de fuentes y archivos

- `addFile($mediaId, $profile, $upload, $breakpoint = null, $priority = null)`
  añade un archivo a la fuente existente o crea la fuente si no existe. En
  `content` exige un breakpoint o `none`; `default` no admite un segundo archivo.
  En `opengraph` solo admite `default` y un único archivo. Ignora cualquier
  prioridad recibida: conserva la de la fuente existente o usa
  `defaultPriority()` de la clave nueva.
- `updateSource($mediaId, $sourceId, $breakpoint, $priority = null)` actualiza el
  breakpoint de una fuente no `default`, recalcula su prioridad con
  `defaultPriority()` del nuevo breakpoint, copia sus archivos a las nuevas
  claves dentro de la transacción y elimina las originales tras el commit con
  limpieza guardada por lease; rechaza breakpoints ya ocupados
  (`source-occupied`). Cualquier prioridad recibida se ignora. Si falla la
  transacción, la auditoría o una copia, se limpian solo las copias de destino
  con el lease renovado; si se pierde el lease o falla una limpieza se marca
  `cleanupPending` y no se borra nada más. Si `cleanupPending()` queda activo tras
  `updateSource`, el backoffice usa un aviso (`source-updated-with-warning`) en
  lugar del mensaje de éxito normal.
- `deleteSource($mediaId, $sourceId)` elimina una fuente no `default` con sus
  archivos y registra `media.source.delete`.
- `replaceFile()` / `replace()` conservan la fuente y admiten otro formato;
  `deleteFile()` rechaza `content/default` con `default-required`.
- Al borrar el último archivo de una fuente no `default` de `content`, o de la
  fuente `default` de `opengraph`, la fuente vacía se elimina. La fuente
  `content/default` nunca se elimina ni cambia de fuente: solo se reemplaza su
  archivo original. La fuente `opengraph/default` puede volver a crearse
  añadiendo un archivo con `addFile()`.

## Representación pública

`MediaRenderData` resuelve los datos sin que la vista consulte modelos ni
`Storage`:

- `content($media, $locale, $defaultLocale)` devuelve `alt`, `title`, `sources`
  y `fallback`. `sources` ordena primero las fuentes con breakpoint por
  `priority` ascendente, después la fuente `none` (sin `media`), y dentro de cada
  fuente los formatos `webp`, `jpg`, `png`, `gif`. Cada entrada tiene `key`,
  `media` (nullable), `format`, `type` MIME y `srcset` con una única URL.
  `fallback` contiene `src`, `width` y `height` del archivo `default`. Sin
  archivo `default` de `content` devuelve `null`.
- `openGraph($media)` devuelve `url`, `type`, `width`, `height` y `alt` del
  archivo de la fuente `default` del perfil `opengraph`, o `null`.

`Templates/Base/Resources/views/public/media/picture.blade.php` emite `<picture>`
cuando hay archivo `default` de `content`; sin él no renderiza nada. Cada
`<source>` incluye `media` solo si la fuente tiene breakpoint, `type` y una única
URL en `srcset`; no emite `sizes` ni `srcset` en el `<img>`. El `<img>` final usa
la URL del archivo `default`, sus dimensiones y `alt`, y acepta un único array
`$options` con `loading` (`lazy` por defecto; `eager` o ausencia para omitirlo) y
`decoding` (`async` por defecto). No lee `loading`, `decoding` ni `sizes` sueltos
del template padre. Una Media decorativa emite `alt=""` y no emite `title`. Si el
disco no expone una URL se propaga la excepción controlada y no se inventa una
ruta. Los estilos son globales en `resources/css/public.css`: `picture` ocupa el
ancho del contenedor y la imagen lo cubre con `object-fit: cover`;
`figure:has(> figcaption)` usa un grid `minmax(0, 1fr) auto`. No se crean clases
propias de Media.

## Concurrencia

`replace()`, `replaceFile()`, `addFile()`, `updateSource()`, `deleteSource()`,
`deleteFile()` y `delete()` deserializan sus mutaciones con el lock de caché
`media:mutate:{mediaId}`. `create()` no usa ese lock porque la fila todavía no
existe y el `public_id` se genera en la operación.
`media.locks.ttl` configura su duración (60 segundos por defecto; el TTL efectivo
nunca es inferior a 2 segundos) y `media.locks.wait` la espera máxima para
adquirirlo (5 segundos).
Antes de cada fase, el manager renueva el lease si ha cambiado el segundo desde
la adquisición o la última renovación efectiva. Dentro del mismo segundo evita
actualizar el mismo vencimiento: al inicio de la fase quedan al menos `ttl - 1`
segundos. Si `refresh()` falla antes del commit, la operación se interrumpe. Una
fase bloqueada durante más tiempo que el lease puede perderlo antes de la
siguiente comprobación. El store de caché debe compartir locks entre todos los
procesos que sirven el backoffice (`database`, Redis o Memcached; `file` solo es
válido para un único host). La prueba multi-proceso real queda como validación
de despliegue.

El flujo de un reemplazo es:

1. Los bytes nuevos se escriben en una clave aleatoria de staging del disco
   registrado, fuera de la transacción y sin registrarse en base de datos, URL ni
   auditoría.
2. Dentro de la transacción se bloquea la fila, se compara la versión y la clave
   leídas al inicio y, solo si coinciden, se publica el staging con `move` sobre
   la clave definitiva. En un disco local `move` es un rename; un driver remoto
   futuro deberá revisar esta operación en su ADR.
3. Si la versión cambió o el lease se perdió antes de publicar, solo se limpia el
   staging y no se toca el archivo definitivo. La compensación tras un fallo de
   base de datos o auditoría restaura el contenido anterior únicamente si la
   ranura sigue apuntando a la versión y clave esperadas; si la Media o la ranura
   desaparecieron, no recrea archivos.
4. La limpieza posterior al commit —borrar el archivo anterior tras un cambio de
   formato o los archivos de una fuente o Media eliminada— es best-effort. Nunca
   convierte una mutación confirmada en error. Si el lease ya no se posee, se
   omite el borrado para no eliminar bytes de un escritor más reciente, se
   registra un aviso sin claves y el backoffice muestra un aviso de limpieza
   pendiente cuando la operación lo permite.

Un fallo de proceso entre la publicación y el commit puede dejar bytes nuevos con
los metadatos anteriores; es un riesgo aceptado, como en `MED-01`.

`create()`, `replace()`, `replaceFile()`, `addFile()`, `updateSource()`,
`deleteSource()`, `deleteFile()` y `delete()` requieren que no exista una
transacción externa. Si `DB::transactionLevel()` es positivo, lanzan
`MediaOperationException` con clave `nested-transaction` antes de cambiar filas o
archivos. El rollback externo no podría deshacer una escritura en disco.
`updateMetadata()` puede ejecutarse dentro de otra transacción.

## Auditoría

`AdminAuditLogger` incorpora las operaciones `media.create`, `media.update`,
`media.replace`, `media.delete`, `media.file.add`, `media.file.replace`,
`media.file.delete`, `media.source.update` y `media.source.delete`, y el tipo de
entidad `media`. Los estados auditados por archivo incluyen perfil, `source_key`,
prioridad de la fuente, formato, MIME, dimensiones, tamaño, checksum, versión,
nombre original y marca `is_original`, pero nunca binarios, rutas internas,
`storage_key`, discos ni credenciales. La auditoría se escribe en la misma
transacción que la mutación; un fallo revierte la mutación de base de datos. La
creación compensa todos los archivos escritos; si la limpieza best-effort falla
se registra un aviso sin claves y puede quedar un huérfano. El reemplazo conserva
el contenido anterior solo cuando el formato no cambia y lo restaura si falla la
base de datos o la auditoría y la ranura mantiene la versión esperada; con otro
formato elimina la clave nueva no publicada. La restauración del reemplazo y la
copia con limpieza de claves al cambiar un breakpoint son compensaciones locales
y pueden fallar si el disco deja de estar disponible; en `updateSource` las
claves originales no se modifican hasta el commit y su eliminación posterior es
best-effort con control de lease.

El staging se escribe fuera de la transacción para no duplicar bytes en un
reintento. La publicación y el registro de la fila se ejecutan dentro de la
transacción con la fila bloqueada y sin reintentos automáticos; la compensación y
la limpieza son posteriores y best-effort. La eliminación de archivos devuelve un
resultado: un fallo se registra sin exponer la clave y el backoffice informa con
un aviso de limpieza pendiente. Este incremento no comprueba referencias porque
todavía no existen consumidores.

Mejora futura anotada: cuando exista un consumidor real (embeds o campos de Page),
bloquear el borrado de una Media referenciada y mostrar en el backoffice enlaces
a las páginas o bloques que la usan, abiertos en pestaña nueva para poder liberar
la referencia. Hasta entonces, una referencia a una Media inexistente se resuelve
con el placeholder del embed.

## Backoffice

Las pantallas usan `system.admin.media`, `system.admin.media.new` y
`system.admin.media.edit`, y viven bajo `/admin/media`. Requieren el
superadministrador y CSRF. El listado enlaza **Create media**; el alta recoge
archivo original, bloques de fuente opcionales (`sources[]`), decorativa y
metadatos de todos los idiomas instalados; la edición permite gestionar fuentes y
archivos, guardar metadatos por idioma, previsualizar el `alt`/`title` efectivos
con su fallback, reemplazar el archivo y borrar la Media. El reemplazo admite otro
formato permitido y avisa de que la URL cambia. Las pantallas de alta y edición
reutilizan `resources/js/admin/page-edit.js`: pestañas de idioma hasta seis
idiomas y selector con búsqueda a partir de siete, sin cargar TinyMCE porque no
hay textareas de contenido. La edición y el alta se organizan en paneles. La
edición agrupa las fuentes (`c-adminsource`) con tarjetas de archivo y acciones
plegadas; **Add file** permite elegir perfil, breakpoint o `default` para
OpenGraph y un archivo, sin campo de prioridad. Las zonas de subida aceptan
arrastrar y soltar mediante `resources/js/admin/media-upload.js` y rechazan más
de un archivo. En el alta, **Add variant** clona un bloque de fuente con ids y
nombres únicos (`sources[n][...]`), limpia el archivo y mantiene el breakpoint;
el bloque inicial funciona sin JavaScript y la prioridad se deriva en el
servidor. El borrado de archivos y fuentes exige
casilla de confirmación validada también en el servidor. Los errores de dominio
se traducen a claves estables de Base `en` y los fallos desconocidos muestran un
mensaje genérico.

## Selector de Media reutilizable

`MediaOptionResolver` construye la forma de opción de solo lectura del selector:
`public_id`, `name` (nombre original saneado del archivo `default`, o el
`public_id`), `alt`, `title`, `width`, `height` y `url` de miniatura. Nunca expone
claves internas de almacenamiento (`storage_key`, `storage_disk`, `checksum`) ni
datos privados. La ruta administrativa `GET /admin/media/options`
(`admin.media.options`) está protegida por superadministrador, es de solo lectura
y devuelve `{"media": [...]}` con las opciones del perfil `content` en JSON.

El selector lo reutilizan el campo `media` de la edición de Page y el botón de
inserción de TinyMCE mediante el parcial Blade
`cms-template-base::system.admin._media-field` y el módulo
`resources/js/admin/media-selector.js`. Sin JavaScript, el campo conserva un
`input` oculto editable; con JavaScript, el botón **Select media** abre un diálogo
accesible con búsqueda por nombre, `public_id` y `alt` y envía la petición de
opciones con credenciales de mismo origen. La representación de un campo `media`
se resuelve en Pages con `MediaImageResolver` (véase [Pages](pages.md)); una
Media eliminada se degrada al placeholder del embed. En TinyMCE el selector
alimenta además la previsualización visual de los marcadores `media.image`.

## Instalación y operación

```shell
composer dump-autoload
php artisan migrate
php artisan storage:link
php artisan cms:template:sync
```

La migración de Media reinicia el esquema y los datos de Media; en una
actualización desde el modelo anterior no hay backfill. En local, limpiar los
archivos de `storage/app/public/media` después de migrar. El usuario del servidor
web necesita escritura en `storage/app/public/media` y la extensión PHP
`fileinfo`. `storage:link` debe existir para que `public/storage` sirva el disco.
Configure el servidor web para no permitir directory listing y para aplicar tipos
MIME, caché y `X-Content-Type-Options: nosniff`. Para cambiar el disco en un
despliegue existente, defina `MEDIA_DISK` antes de subir nuevas Medias y mantenga
el disco anterior configurado mientras existan archivos antiguos: cada fila
conserva su `storage_disk` y `MediaUrlGenerator` resuelve su URL desde él.
GCS/CDN futuro podrá reutilizar `storage_disk` y `MediaUrlGenerator`; no se
implementa en este incremento.

## Pruebas

```shell
php artisan test tests/Feature/Media tests/Unit/Media
vendor/bin/pint --test
npm run test:js
npm run build
```

La matriz SQLite/MySQL/MariaDB y la auditoría de seguridad del incremento se
verifican en los quality gates del proyecto. En SQLite las pruebas de Media
recrean el esquema en memoria, por lo que no ejercitan el orden de borrado; en
MySQL y MariaDB migran una vez y, entre pruebas, truncan las tablas mutables,
eliminan en orden de clave foránea el contenido de locales añadidos y borran las
páginas y menús que quedan sin traducciones o ítems, preservando los seeds y el
idioma `en`. La prueba del reset se omite explícitamente en SQLite y su cobertura
real corresponde a MySQL y MariaDB. En el entorno de desarrollo usado para este
incremento, el subconjunto de CI se ejecutó por debajo del límite del workflow;
el margen real en GitHub Actions se valida en CI. La validación automática de
navegador no forma parte de este incremento.
