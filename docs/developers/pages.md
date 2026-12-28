# Pages

## Estado

Pages proporciona rutas públicas jerárquicas mediante la presentación
`public.page.standard`. El CMS Template efectivo aporta el Blade o lo hereda de
`Templates/Base`. Pages introduce el primer tipo de contenido editorial
`rich-text`, su contenido persistido y su gestión desde el backoffice.

## Identidad interna

Cada Page tiene un `name` interno obligatorio, no traducible y distinto del
`title` y el `slug` de sus traducciones. Se recorta antes de persistirse, admite
hasta 150 caracteres Unicode y no acepta caracteres de control ni
`!?:.,<>=()[]{}/+*|@#~$%&\ºª€`. El servidor calcula `name_key` con NFC y
minúsculas Unicode; el índice único de esa columna impide nombres equivalentes
que solo difieran por mayúsculas o composición Unicode.

El nombre no forma parte de las URLs, la navegación pública ni el HTML público.
No se puede renombrar en este incremento.

## Tipos de contenido

Cada Page tiene un `content_type` inmutable y compartido por todas sus
traducciones. Los tipos proceden de módulos instalados que los registran durante
el arranque; no son una lista administrativa persistida. El tipo inicial
editorial es `rich-text`, cuyo editor de backoffice es TinyMCE y cuya clave
editorial es `body.content`. El tipo de sistema `system.static` no es
seleccionable y se reserva para la Page inicial "Under construction", sin editor.

Un identificador de tipo desconocido, duplicado o con un proveedor inválido
produce un error controlado; el contenido no se reinterpreta ni se elige un tipo
alternativo.

### Campos tipados

Un `ContentType` declara sus campos con `fields(): list<ContentField>`. Cada
`ContentField` tiene una clave jerárquica, un tipo (`text`, `rich-text` o
`media`), la obligatoriedad y la clave de etiqueta del `UI catalog` para el
backoffice. El tipo `rich-text` declara `hero.media` (`media`, opcional) y
`body.content` (`rich-text`); el tipo de sistema `system.static` declara
`heading` y `message` (`text`, obligatorios) e `image` (`media`, opcional). La
clave `contentKey()` sigue devolviendo la clave editorial principal
(`body.content` para `rich-text`, `null` para `system.static`) por compatibilidad
con `PageManager::setContent()` y las pruebas existentes.

## Contenido editorial

Cada `PageTranslation` guarda cero o más contenidos identificados por clave. La
clave usa segmentos ASCII en minúscula separados por puntos (por ejemplo
`body.content`), sin `::`, sin segmentos vacíos y con un máximo de 255
caracteres. Los valores se validan por el tipo del campo y se sanitizan en el
servidor antes de persistirse; el HTML original no se conserva. El límite de
aplicación para un campo `rich-text` es 4 MiB y para un campo `text` 64 KiB
medidos en bytes.

`PageManager::saveFields($pageId, $locale, $slug, $title, $values)` valida y
persiste el título, el slug y los campos enviados de forma atómica. Una clave no
declarada, un valor no válido o una auditoría fallida revierte toda la
traducción sin cambios parciales. Un campo `text` rechaza HTML y controles
Unicode; un campo `rich-text` normaliza los marcadores `cms-embed`, los revalida
y sanitiza con el editor del tipo; un campo `media` exige un `public_id` ULID
existente. Los campos opcionales vacíos eliminan la fila. La auditoría registra
la clave afectada sin el HTML completo. `fieldValue($pageId, $locale, $key)`
devuelve el valor crudo almacenado (o `null`) sin el fallback `base`/`key`.

La entrada Vite `resources/js/admin/page-edit.js` coordina la selección de una
traducción y el ciclo de TinyMCE. Solo crea editores en el panel activo; antes de
ocultar un panel sincroniza y destruye sus instancias. El módulo de TinyMCE se
carga dinámicamente desde `resources/js/admin/tinymce.js`, por lo que no forma
parte de la presentación pública.

El coordinador serializa los cambios de idioma y descarta inicializaciones
asíncronas obsoletas, para que ningún editor permanezca en un panel inactivo.
La cobertura runtime se ejecuta con `npm run test:js` y simula el DOM y TinyMCE
sin dependencias adicionales. Sigue pendiente la comprobación manual en un
navegador real del foco, el teclado y la búsqueda nativa.

El fallback de contenido reutiliza el modo global de `UI catalogs`: en modo
`base`, una clave ausente o vacía resuelve el idioma predeterminado de frontend y
después la clave literal; en modo `key`, solo la clave literal. El idioma de
fallback sigue dinámicamente el predeterminado de frontend.

## Embeds de Media

Pages registra el tipo de embed `media.image` como adaptador de lectura de Media.
La referencia es el `public_id` ULID estable; el payload tipado contiene
`public_id`, `alt`, `title`, `sources` y `fallback` resueltos con `MediaRenderData`
en el locale del render y el idioma predeterminado de frontend como fallback.
Media no depende de Pages: `MediaImageResolver` (en Pages) es el único punto que
consulta `Media`/`MediaRenderData`. Si la Media no existe o fue eliminada, el
embed se resuelve como degradado y la vista Base muestra el placeholder.

`EmbedType::resolve()` recibe ahora la referencia, el locale y el locale
predeterminado; `EmbedResolver` y `EmbedHtmlRenderer` los propagan desde el render
público. El registro sigue siendo por código confiable con metadatos
declarativos (`identifier()`, `variants()`, `defaultVariant()` y `resolve()`), sin
manifiestos JSON por hash. `media.image` declara una única variante `default`; una
variante desconocida cae a la variante por defecto y la presentación por defecto
ocupa el ancho del contenedor con `object-fit: cover`.

El marcador `<cms-embed data-type="media.image" data-ref="..." data-variant="default"></cms-embed>`
es el único HTML almacenado para una imagen; no se guardan URLs, `<picture>` ni
datos de presentación. La vista Base `public.embed.default` despacha el tipo
validado a su parcial `public.embed.media-image`, que reutiliza la representación
`<picture>` de Media (`public.media.picture-image`) sin duplicar URLs ni
prioridades. En el editor TinyMCE el marcador se presenta como una tarjeta con
miniatura y nombre de la Media mediante `content_style` y las opciones cargadas
del selector; no modifica el marcador almacenado.

## Render público de campos

`PublicPageResolver` entrega a la presentación `public.page.standard` un mapa
tipado `$fields` con los valores resueltos de cada campo declarado y mantiene
`$content` como la clave editorial principal renderizada (`body.content`), por
compatibilidad con templates existentes. Un campo `text` es el valor crudo
(escapado en la vista); un campo `rich-text` es el HTML sanitizado con sus embeds
ya sustituidos; un campo `media` es un `ResolvedEmbed` o `null` cuando no hay
valor. Un campo `media` sin valor no renderiza nada; una referencia guardada a una
Media eliminada se degrada al placeholder. `system.static` usa `heading`,
`message` e `image` con fallback al catálogo Base para `heading`/`message`, y
`rich-text` renderiza `hero.media` opcional y `body.content`. La vista distingue
el tipo por el valor de `$content`/`$fields`, sin consultar modelos ni parsear
Blade.

## Home y publicación

Cada idioma tiene como máximo una única home en todo el sistema. La instalación
crea la home inglesa "Under construction" publicada y la asocia a un ítem de un
menú sembrado (`home`). El resto de Pages se crean como borradores: ninguna Page
creada por el usuario se publica automáticamente. La home se marca y retira desde
un ítem de menú; véase [Navigation](navigation.md).

Al crear una Page se generan stubs de traducción para todos los idiomas
instalados. Una traducción sin `title` o `slug` válidos queda incompleta y no es
publicable. Al instalar un idioma nuevo se crean stubs para las Pages existentes.

## Operación por Artisan

```shell
php artisan cms:page:create "About page" en about "About"
php artisan cms:page:create "Página de inicio" es_ES inicio "Inicio" --type=rich-text
php artisan cms:page:translate 2 es_ES acerca "Acerca de"
php artisan cms:page:publish 2 en
php artisan cms:page:unpublish 2 en
```

Los slugs son obligatorios, únicos por idioma y usan minúsculas ASCII, números y
guiones simples. Un slug de Page raíz no puede tener formato `xx` ni `xx-xx`,
reservado para los prefijos de idioma; un slug hijo sí puede usar esos formatos.
Sin `--template`, `cms:page:create` hereda el template
predeterminado; `--template=<identifier>` selecciona un template activo que
declare `public.page.standard` o pueda heredarlo de Base. El `--type` por defecto
es `rich-text`.

El borrado de una Page es físico y atómico: elimina la Page, sus traducciones y
sus contenidos. Se rechaza si la Page tiene descendientes, está marcada como home
o es referenciada por un ítem de menú. No existe borrado de una traducción
individual; la Page es la unidad de borrado.

## UI de templates

La presentación estándar usa las claves semánticas
`page.home.under-construction.heading` y
`page.home.under-construction.message`. El runtime consulta primero el UI catalog
del template efectivo y después el del template que aporta el Blade. Una Page no
guarda el propietario del catálogo ni rutas Blade. Un template sin catálogo
propio hereda los textos de Base; si aporta claves propias, las declara en su
catálogo `en`.

## Rutas públicas localizadas

El idioma predeterminado de frontend no lleva prefijo: `/` resuelve su home y
`/parent/child` resuelve una cadena exacta de slugs y ancestros. Un idioma
secundario activo usa su alias corto de familia, por ejemplo `/es/` y
`/es/padre/hija`. Una variante no general mantiene el prefijo regional, como
`/es-mx/padre/hija`.

La variante regional de la única variante activa o de la variante general
redirige con `302` al alias corto. Si el alias o un prefijo regional resuelve el
idioma predeterminado, redirige con `302` a la URL equivalente sin prefijo. No
hay fallback de contenido: una traducción ausente, una jerarquía incorrecta o un
ancestro no publicable responde `404`.

En `/`, la selección usa locale activo de sesión, después `Accept-Language` y,
por último, el predeterminado de frontend. Las URLs explícitas y las rutas sin
prefijo distintas de `/` actualizan la sesión según su idioma representado. Las
redirecciones de negociación, sesión y alias de idioma incluyen
`Cache-Control: private, no-store`; las normalizaciones sintácticas de barra
final usan `301`.

Las rutas públicas aplican `EncryptCookies` y `AddQueuedCookiesToResponse` antes
de `StartSession` para leer y escribir la cookie de sesión cifrada sin
sobrescribir la sesión administrativa cuando se visita una página pública en el
mismo navegador. La negociación acepta solo idiomas base ISO 639-1 de dos letras
y regiones alfabéticas opcionales de dos letras, e ignora preferencias con
`q=0` y etiquetas fuera de ese contrato. No se crea una cookie persistente.
