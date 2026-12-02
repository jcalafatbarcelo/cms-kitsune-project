# Media

## Estado

`Modules/Media` implementa la fundación `MED-01`: entidades reutilizables,
metadatos localizados, validación de archivos, disco público, autorización,
auditoría y una URL de entrega estable servida por el servidor web. No incluye
variantes responsive, formatos de compatibilidad, el perfil OpenGraph,
renderizado `picture`, integración con rich-text o PageBuilder, procesamiento de
imágenes, SVG, AVIF, medios privados ni CDN.

## Dominio

El módulo crea tres tablas:

- `media`: identidad y `public_id` ULID único de 26 caracteres en minúsculas.
- `media_translations`: `alt` y `title` editoriales por idioma, con único
  `(media_id, language_id)`.
- `media_files`: metadatos del archivo por ranura, con único
  `(media_id, profile, variant_key, format)`.

`MED-01` crea exactamente una ranura `content/default/{format}` por Media. Los
enums `MediaProfile`, `MediaVariant` y `MediaFormat` validan los valores; la
tabla admite filas futuras sin migración. `MediaFormat` admite `jpg`, `png`,
`webp` y `gif`, y deriva el MIME y la extensión desde el contenido real.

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
se valida la capacidad y se guarda el contenido anterior. Si falla la escritura,
la base de datos o la auditoría, se conserva el archivo y los metadatos
anteriores; si no había archivo anterior, se elimina el nuevo.

## Validación de archivos

Antes de persistir se comprueba:

- MIME real mediante `finfo`, no la extensión enviada;
- extensión del nombre coherente con el MIME real cuando está presente; un
  archivo sin extensión se acepta y se almacena con la extensión derivada;
- imagen interpretable mediante `getimagesize` y MIME coincidente;
- tamaño máximo de 3 MiB por archivo;
- tamaño total de 30 MiB y 20 archivos por Media, comprobados en creación y
  reemplazo;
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

## Concurrencia

`replace()` y `delete()` se serializan con el lock `media:replace:{mediaId}` de
caché. El TTL es de 10 segundos y la espera máxima de 5 segundos. El store de
caché debe compartir locks entre todos los procesos que sirven el backoffice
(`database`, Redis o Memcached; `file` solo es válido para un único host). La
prueba multi-proceso real queda como validación de despliegue.

## Auditoría

`AdminAuditLogger` incorpora las operaciones `media.create`, `media.update`,
`media.replace` y `media.delete`, y el tipo de entidad `media`. Los estados
auditados incluyen identidad, decorativa, traducciones y metadatos del archivo,
pero nunca binarios, rutas internas, `storage_key` ni credenciales. La auditoría
se escribe en la misma transacción que la mutación; un fallo revierte la
mutación de base de datos. La creación compensa el archivo recién escrito. El
reemplazo guarda el contenido anterior antes de escribir y lo restaura si falla
la escritura, la base de datos o la auditoría; si no había archivo anterior,
elimina el nuevo. La restauración es una compensación local y puede fallar si el
disco deja de estar disponible.

Las escrituras de archivos se realizan fuera del callback reintentable de
`DB::transaction`, de modo que un reintento por concurrencia no duplica archivos.
La eliminación de archivos devuelve un resultado: un fallo se registra sin
exponer la clave y el borrado de una Media informa al backoffice mediante un
aviso. `MED-01` no comprueba referencias porque todavía no existen consumidores.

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
hay textareas de contenido. El borrado exige una casilla de confirmación validada también
en el servidor. Los errores de dominio se traducen a claves estables de Base `en`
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
verifican en los quality gates del proyecto. La validación automática de navegador
no forma parte de `MED-01`.
