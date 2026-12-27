# Media

## Estado

`Modules/Media` implementa la fundación `MED-01` y el incremento `MED-02`:
entidades reutilizables, metadatos localizados, validación de archivos, disco
público, autorización, auditoría y una URL de entrega estable servida por el
servidor web. Añade los perfiles `content` y `opengraph`, variantes manuales por
ancho real, formatos de compatibilidad por ranura, renderizado público
`<picture>` y gestión de archivos por perfil desde el backoffice. No incluye
procesamiento de imágenes, redimensionado, SVG, AVIF, medios privados, CDN,
rich-text ni PageBuilder.

## Dominio

El módulo crea tres tablas:

- `media`: identidad y `public_id` ULID único de 26 caracteres en minúsculas.
- `media_translations`: `alt` y `title` editoriales por idioma, con único
  `(media_id, language_id)`.
- `media_files`: metadatos del archivo por ranura, con único
  `(media_id, profile, variant_key, format)`.

`MED-01` crea una ranura `content/default/{format}` por Media y `MED-02`
generaliza las ranuras sin migración: `content` con `default` o `w{width}` y
`opengraph` con `default`. Los enums `MediaProfile`, `MediaVariant` y
`MediaFormat` validan los valores. `MediaFormat` admite `jpg`, `png`, `webp` y
`gif`, y deriva el MIME y la extensión desde el contenido real.

Los enums viven en `Modules/Media/app/Enums`; los modelos exponen
`Media::localized($locale)`, que devuelve `alt` y `title` con fallback por campo
al idioma predeterminado de frontend. Una Media decorativa devuelve siempre
`alt` vacío de forma explícita.

## Almacenamiento

El disco público `media` se define en `config/filesystems.php`:

- raíz `storage_path('app/public/media')`;
- `url` basada en `APP_URL` + `/storage/media`;
- visibilidad pública;
- `storage:link` requerido para exponer `public/storage`;
- nombre configurable con `MEDIA_DISK` (por defecto `media`).

`Modules/Media/config/media.php` define el disco, los límites y los formatos
admitidos. Cada disco debe declarar su propia `url`; no hay URL de respaldo
global. `media_files.storage_disk` registra el disco efectivo de cada archivo: `MEDIA_DISK` solo selecciona el disco de las escrituras
nuevas. La generación de URL y el borrado resuelven el disco desde la fila. Las
claves de almacenamiento son deterministas:

```text
{publicId}/{profile}/{variantKey}.{format}
```

El nombre original se conserva solo como metadato saneado. Nunca se usa el
nombre ni la ruta enviados por el usuario para construir la clave. El archivo se
sirve desde el disco público; no hay controlador PHP de imagen ni ruta `/media`.

## Entrega pública

`MediaUrlGenerator` genera la URL desde el disco registrado:

```text
/storage/media/{mediaPublicId}/{profile}/{variantKey}.{format}?v={version}
```

La ruta completa depende de la `url` del disco (`APP_URL + /storage/media` por
defecto). La URL no se almacena en la entidad; se calcula desde `storage_disk`,
`storage_key` y `version`. Si el disco registrado no está configurado o no expone
una URL pública, `MediaUrlGenerator` lanza una excepción controlada en lugar de
inventar una ruta. El servidor web o CDN sirve el archivo; Laravel no añade
cabeceras de imagen ni mantiene una ruta PHP de entrega. El despliegue debe
configurar `Content-Type`, caché, `X-Content-Type-Options: nosniff` y respuesta
`404` para archivos inexistentes.

Reemplazar un archivo conserva `public_id`, perfil y variante. Con el mismo
formato mantiene clave, ruta y URL, y cambia `checksum`, `version` y
`updated_at`. Con otro formato permitido genera una clave y URL nuevas, actualiza
`format` y elimina el archivo anterior tras el éxito. En ambos casos incrementa
`version` e invalida caché con `?v`. El reemplazo usa siempre el disco registrado;
si `MEDIA_DISK` cambia, conserva host y ruta del disco original. Antes de escribir
se valida la capacidad. La escritura usa staging: los bytes nuevos se publican
en la clave definitiva solo cuando la fila bloqueada conserva la versión y la
clave leídas al inicio. Si falla la escritura, la base de datos o la auditoría,
se restaura el contenido anterior únicamente si la ranura sigue apuntando a esa
versión; si la Media o la ranura desaparecieron, no se recrean archivos. La ruta
heredada `admin.media.replace` opera sobre `content/default` y, si hay varios
formatos en esa ranura, elige de forma estable la fila de menor `id`, que es el
archivo original.

## Validación de archivos

Antes de persistir se comprueba:

- MIME real mediante `finfo`, no la extensión enviada;
- extensión del nombre coherente con el MIME real cuando está presente; un
  archivo sin extensión se acepta y se almacena con la extensión derivada;
- imagen interpretable mediante `getimagesize` y MIME coincidente;
- tamaño máximo de 3 MiB por archivo;
- tamaño total de 10 MiB y 10 archivos por Media, comprobados en creación y
  reemplazo; el incremento previsto de alta con variantes podrá enviar hasta 10
  archivos y 10 MiB en una sola petición, por lo que PHP y el proxy deberán
  aceptar `post_max_size >= 12M`, `max_file_uploads >= 10` y
  `client_max_body_size >= 12m`;
- dimensiones entre 1×1 y 5.000×5.000, con un máximo de 25 MP;
- checksum SHA-256 calculado antes de escribir en base de datos;
- nombre original saneado y limitado a 255 caracteres; se eliminan controles,
  formatos peligrosos y rellenos invisibles, conservando ZWJ y selectores de
  variación.

Se rechazan SVG, HTML, ejecutables, archivos no interpretables, MIME o extensión
incoherentes y límites excedidos. La imagen no se decodifica, recodifica ni se
eliminan sus metadatos EXIF; es un riesgo aceptado y documentado en la Spec.

## Metadatos y accesibilidad

`alt` y `title` son contenido editorial, no claves de UI catalog. Si la Media no
es decorativa, la traducción del idioma predeterminado de frontend debe tener
`alt` no vacío. Un `alt` formado solo por espacios, separadores, formatos
invisibles o rellenos Default_Ignorable se considera vacío. Si es decorativa,
todas las traducciones deben tener `alt` vacío y la representación devuelve
`alt=""`. El fallback es por campo:
un `title` ausente usa el del idioma predeterminado aunque exista `alt`
localizado.

Los valores rechazan HTML, controles C0/C1, controles de formato Unicode
peligrosos (bidi, aislamientos, separadores de línea, BOM, guion suave, tags y
otros invisibles), UTF-8 inválido y longitudes superiores a 255. La política
evita texto invisible o suplantación visual; se conservan ZWJ (U+200D) y los
selectores de variación (U+FE00–FE0F y U+E0100–E01EF). No se crean traducciones
automáticas ni stubs.

## Perfiles y variantes

`MediaProfile` declara los perfiles `content` y `opengraph`. En `content`, el
archivo original vive en `default` y cada archivo adicional se identifica por el
ancho real de píxel del archivo validado con la clave `w{width}`; no existe un
catálogo cerrado de anchos ni un ancho objetivo que el archivo deba cumplir. Si
el ancho coincide con `default`, el archivo se registra como formato de
compatibilidad de la misma ranura. `opengraph` solo admite `default` y es
opcional.

La clave de ranura sigue siendo `(media_id, profile, variant_key, format)` y no
requiere migración. Todos los formatos de una variante comparten ancho y alto.
Añadir un ancho y formato ya ocupados se rechaza con la clave
`slot-occupied`; un reemplazo conserva perfil y variante, admite otro formato,
mantiene la clave con el mismo formato y elimina el archivo anterior tras el
éxito con otro formato. `content/default` no se puede eliminar. Los límites de 10
archivos y 10 MiB cuentan todos los perfiles y variantes y se validan antes de
escribir.

## Representación pública

`MediaRenderData` resuelve los datos sin que la vista consulte modelos ni
`Storage`:

- `content($media, $locale, $defaultLocale)` devuelve `alt`, `title`, un
  `<source>` por formato disponible y el formato de respaldo con `src`, `srcset`,
  `width` y `height`. El respaldo se elige solo entre los formatos presentes en
  `content/default`, en orden `jpg`, `png`, `gif`, `webp`; un formato que solo
  existe en variantes menores se emite como `<source>`. Sin archivos de
  `content` devuelve `null`.
- `openGraph($media)` devuelve `url`, `type`, `width`, `height` y `alt` del perfil
  `opengraph`, o `null`.

`Templates/Base/Resources/views/public/media/picture.blade.php` emite `<picture>`
cuando hay archivos de `content`; sin ellos no renderiza nada. Incluye `srcset`
por ancho y un único array `$options` con `sizes` (`100vw` por defecto),
`loading` (`lazy` por defecto; `eager` o ausente) y `decoding` (`async` por
defecto), además de `width`/`height` del archivo `default` de respaldo para
evitar saltos de layout. No lee `loading`, `sizes` ni `decoding` sueltos del
template padre. Una Media decorativa emite `alt=""` y no emite `title`. Si el
disco no expone una URL se propaga la excepción controlada y no se inventa una
ruta. Los estilos son globales en `resources/css/public.css`: `picture` ocupa el
ancho del contenedor y la imagen lo cubre con `object-fit: cover`;
`figure:has(> figcaption)` usa un grid `minmax(0, 1fr) auto`. No se crean clases
propias de Media.

## Concurrencia

`replace()`, `replaceFile()`, `addFile()`, `deleteFile()` y `delete()`
deserializan sus mutaciones con el lock de caché `media:mutate:{mediaId}`.
`create()` no usa ese lock porque la fila todavía no existe y el `public_id` se
genera en la operación.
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
   formato o los archivos de una Media eliminada— es best-effort. Nunca convierte
   una mutación confirmada en error. Si el lease ya no se posee, se omite el
   borrado para no eliminar bytes de un escritor más reciente, se registra un
   aviso sin claves y el backoffice muestra un aviso de limpieza pendiente cuando
   la operación lo permite.

Un fallo de proceso entre la publicación y el commit puede dejar bytes nuevos con
los metadatos anteriores; es un riesgo aceptado, como en `MED-01`.

`create()`, `replace()`, `replaceFile()`, `addFile()`, `deleteFile()` y
`delete()` requieren que no exista una transacción externa. Si
`DB::transactionLevel()` es positivo, lanzan `MediaOperationException` con clave
`nested-transaction` antes de cambiar filas o archivos. El rollback externo no
podría deshacer una escritura en disco. `updateMetadata()` puede ejecutarse
dentro de otra transacción.

## Auditoría

`AdminAuditLogger` incorpora las operaciones `media.create`, `media.update`,
`media.replace`, `media.delete`, `media.file.add`, `media.file.replace` y
`media.file.delete`, y el tipo de entidad `media`. Los estados auditados por
archivo incluyen perfil, variante, formato, MIME, dimensiones, tamaño, checksum,
versión y nombre original, pero nunca binarios, rutas internas, `storage_key`,
discos ni credenciales. La auditoría
se escribe en la misma transacción que la mutación; un fallo revierte la
mutación de base de datos. La creación compensa el archivo recién escrito. El
reemplazo conserva el contenido anterior solo cuando el formato no cambia y lo
restaura si falla la base de datos o la auditoría y la ranura mantiene la versión
esperada; con otro formato elimina la clave nueva no publicada. La restauración
es una compensación local y puede fallar si el disco deja de estar disponible.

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
archivo, decorativa y metadatos de todos los idiomas instalados; la edición
permite guardar metadatos por idioma, previsualizar el `alt`/`title` efectivos con
su fallback, reemplazar el archivo y borrar la Media. El reemplazo admite otro
formato permitido y avisa de que la URL cambia. Las pantallas de alta y edición
reutilizan `resources/js/admin/page-edit.js`: pestañas de idioma hasta seis
idiomas y selector con búsqueda a partir de siete, sin cargar TinyMCE porque no
hay textareas de contenido. La edición y el alta se organizan en paneles. La
edición gestiona los archivos por ranura con tarjetas y acciones plegadas; las
zonas de subida aceptan arrastrar y soltar mediante
`resources/js/admin/media-upload.js`. El alta actual solo sube `content/default`;
las variantes y el perfil `opengraph` se añaden desde la edición. El borrado exige
una casilla de confirmación validada también en el servidor. Los errores de dominio se traducen a claves estables de Base `en`
y los fallos desconocidos muestran un mensaje genérico.

## Instalación y operación

```shell
composer dump-autoload
php artisan migrate
php artisan storage:link
php artisan cms:template:sync
```

El usuario del servidor web necesita escritura en `storage/app/public/media` y la
extensión PHP `fileinfo`. `storage:link` debe existir para que `public/storage`
sirva el disco. Configure el servidor web para no permitir directory listing y
para aplicar tipos MIME, caché y `X-Content-Type-Options: nosniff`. Para cambiar
el disco en un despliegue existente, defina `MEDIA_DISK` antes de subir nuevas
Medias y mantenga el disco anterior configurado mientras existan archivos
antiguos: cada fila conserva su `storage_disk` y `MediaUrlGenerator` resuelve su
URL desde él. GCS/CDN futuro podrá reutilizar `storage_disk` y
`MediaUrlGenerator`; no se implementa en este incremento.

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
