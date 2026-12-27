# Gestión de Media

## Acceso

El acceso está limitado al superadministrador. Todas las rutas de gestión viven
bajo `/admin/media`, requieren sesión administrativa y las mutaciones exigen
CSRF. La entrega pública usa la ruta directa del disco público
`/storage/media/{mediaPublicId}/{profile}/{sourceKey}.{format}?v={version}`, no
requiere sesión y se describe en [Media](../developers/media.md).

## Listado y creación

`/admin/media` muestra las Medias con miniatura del archivo original, nombre
original, formato, dimensiones, tamaño y enlace de edición; no incluye el
formulario de subida. La miniatura usa `alt` vacío cuando la Media es decorativa.
El listado se pagina de 25 en 25, con orden de creación descendente, y conserva
los parámetros de la consulta en los enlaces de paginación. El botón **Create
media** abre `/admin/media/new`.

En `/admin/media/new` se organiza el alta en paneles: archivo original (`file`,
obligatorio y de un único archivo para la fuente `default`), fuentes de
contenido (`sources[]`, opcional) y **Language**. OpenGraph no tiene zona en el
alta y se añade desde la edición. Los archivos comparten el `alt` y `title` por
idioma y la marca decorativa de la Media: se marca si es decorativa y se
introducen `alt` y `title` para **todos** los idiomas instalados. El `alt` del
idioma predeterminado es obligatorio salvo que la imagen sea decorativa; en ese
caso todos los `alt` deben quedar vacíos. No es necesario crear con un idioma y
editar después para completar el resto.

Con hasta seis idiomas instalados, los metadatos por idioma se organizan en
pestañas accesibles con teclado (flechas, Inicio y Fin). Con siete o más se
muestra un selector de idioma con búsqueda. Los paneles ocultos siguen formando
parte del formulario y se envían al guardar.

Se rechazan archivos que superen el límite por defecto configurable de 3 MiB
(`config('media.limits.file_bytes')`), con dimensiones fuera de 1×1 a
5.000×5.000, con más de 25 MP, con MIME y extensión incoherentes o que no sean
una imagen interpretable. SVG, HTML y ejecutables no están permitidos. Un archivo
sin extensión se acepta si su MIME real es válido; el formato y la extensión de
almacenamiento se derivan del MIME.

Los archivos se guardan en el disco público configurado con `MEDIA_DISK` (por
defecto `media`), cuya raíz es `storage/app/public/media` y se expone mediante
`php artisan storage:link`. Cambiar `MEDIA_DISK` solo afecta a las subidas nuevas:
cada archivo registra el disco con el que se guardó y `MediaUrlGenerator` resuelve
la URL desde ese disco. Mantener los discos anteriores configurados mientras
existan archivos antiguos. La entrega la realiza el servidor web o CDN; no hay un
controlador PHP que añada cabeceras de imagen.

## Fuentes de art direction, prioridad automática y archivos

El perfil `content` contiene una fuente `default` obligatoria con un único
archivo original (el `<img>` de respaldo, sin `media`) y fuentes adicionales
opcionales asociadas a un breakpoint de la metodología CSS (`sm`, `m`, `t`, `nm`,
`nt`, `d1`, `d2`, `d3` o `xl`) o a la fuente especial `none`, sin media query:

| Breakpoint | Media query | Prioridad automática |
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

Cada bloque de fuente del alta contiene **un archivo**. La prioridad entera
positiva y única por Media se asigna automáticamente en el servidor a partir del
breakpoint (`sm=10`, `m=20`, `t=30`, `d1=40`, `d2=50`, `xl=60`, `d3=70`,
`nt=80`, `nm=90`, `none=100`) y no se edita en la interfaz; cualquier prioridad
enviada por el cliente se ignora. Repetir un breakpoint con otro formato agrupa
ambos archivos en la misma fuente y comparte automáticamente su prioridad; no se
admite repetir formato en la misma fuente.

El alta muestra una zona de archivo original y bloques de fuente con un selector
de breakpoint y zona de arrastrar y soltar de un archivo, sin campo de prioridad.
**Add variant** duplica un bloque con ids y nombres únicos, limpia el archivo
seleccionado y permite añadir otro breakpoint o repetir el mismo con otro
formato. **Remove variant** elimina el bloque cuando hay más de uno y actualiza
el número visible/ordinal de los restantes (no se reenumeran los atributos
`data-source-index`, `name` ni `id`, que conservan su índice original); si solo
queda un bloque, lo limpia (archivo, nombre, error y breakpoint inicial) y lo
mantiene como plantilla vacía para **Add variant**. El
bloque inicial funciona sin JavaScript y un bloque sin archivo se ignora al
enviar. Todas las zonas mantienen etiquetas asociadas, foco visible,
`aria-live` y mensajes de error anunciados.

El formato real se deriva siempre del MIME del archivo, nunca de campos enviados
por el cliente. Un breakpoint fuera del catálogo o un formato repetido en la
misma fuente (`slot-occupied`) se rechazan antes de escribir. El servidor
tampoco acepta perfil, formato ni clave de breakpoint no permitidos.

La edición agrupa las fuentes de `content` y `opengraph` y muestra todos sus
archivos. Las fuentes distintas de `default` se pueden crear añadiendo un
archivo con un breakpoint nuevo, eliminar con confirmación explícita y actualizar
cambiando el breakpoint, que recalcula automáticamente su prioridad; al cambiar
el breakpoint se copian los archivos a las nuevas claves dentro de la transacción
y, tras el commit, se eliminan las claves originales con limpieza guardada por
lease. Si la limpieza queda pendiente (lease perdido o fallo al borrar), el
backoffice muestra un aviso de advertencia y la actualización sigue siendo válida.
Los formularios de actualizar fuente y **Add file** solo envían
breakpoint/fuente y archivo, sin campo de prioridad. Cada archivo se puede
reemplazar o eliminar. `default` no se elimina: su archivo original se reemplaza.
En el perfil `opengraph` solo existe la fuente `default` con un archivo; desde la
edición se añade, reemplaza o elimina su archivo. Al eliminar ese archivo, la
fuente `default` vacía de `opengraph` se elimina y puede volver a añadirse;
`content/default` nunca se elimina, solo se reemplaza.

En la representación pública `<picture>`, las fuentes con breakpoint se ordenan
por su prioridad automática ascendente, después se renderiza la fuente `none`
(sin `media`) y al final el `<img>` de `default`. Dentro de cada fuente los
formatos se renderizan en el orden fijo `webp`, `jpg`, `png` y `gif`.

Los límites configurados (por defecto 10 archivos y 10 MiB por Media, con 3 MiB
por archivo) cuentan todos los perfiles, fuentes y archivos, y se comprueban antes
de escribir; en el alta incluyen el archivo original y `sources[]`. La ayuda de
subida y los mensajes de límite muestran los valores activos de
`config('media.limits')` (`files`, `total_bytes` y `file_bytes`). No hay
redimensionado automático ni generación de variantes: el operador prepara cada
archivo. Las acciones de la lista de archivos
registran `media.file.add`, `media.file.replace` o `media.file.delete`; la
actualización y eliminación de fuentes registran `media.source.update` y
`media.source.delete`; la ruta heredada **Reemplazar archivo** de la Media
conserva el evento `media.replace` y reemplaza `content/default`. Si un archivo
anterior no se puede eliminar después de confirmar la operación, la pantalla
muestra un aviso de limpieza pendiente y la mutación sigue siendo válida.

## Reemplazo y borrado

**Reemplazar archivo** cambia el contenido de un archivo y conserva su fuente. Si
conserva el formato, mantiene la misma ruta y URL base; si cambia a otro formato
admitido, genera una nueva clave dentro de la misma fuente y una URL nueva,
siempre que ese formato no esté ocupado por otro archivo de la fuente. En ambos
casos incrementa `version` y `MediaUrlGenerator` añade `?v={version}` para
invalidar caché; actualiza formato, dimensiones, tamaño y checksum. El archivo
anterior se elimina tras el éxito cuando el formato cambia. Si falla la
escritura, la base de datos o la auditoría, se conserva el archivo y los
metadatos anteriores. Si el archivo anterior no se puede eliminar después de
confirmar la operación, se muestra un aviso de limpieza pendiente.

El borrado de una fuente elimina sus archivos y metadatos, y solicita el borrado
de sus archivos del disco. El borrado de una Media es físico: elimina la Media,
sus traducciones, fuentes y archivos, y solicita el borrado de todos los archivos
del disco. El evento de auditoría se conserva. La pantalla exige marcar una
casilla de confirmación antes de habilitar el envío; el servidor rechaza el
borrado sin ella. `MED-02` no bloquea el borrado por referencias porque todavía
no existen consumidores. Una referencia a una Media eliminada se degrada al
placeholder del embed. El bloqueo de borrado con enlaces a los consumidores queda
anotado como mejora futura.

Si uno o más archivos no se pueden eliminar del disco, las filas se eliminan
igual que la fuente o la Media y el backoffice muestra un aviso de advertencia.
La aplicación registra el fallo sin exponer la clave de almacenamiento; el
operador debe revisar el disco y limpiar los archivos restantes manualmente. El
borrado es mejor esfuerzo y puede dejar un huérfano.

## Edición

En `/admin/media/{id}/edit` se muestran las fuentes y sus archivos agrupados, y se
editan `alt` y `title` por cada idioma instalado. Cada idioma incluye una
previsualización de solo lectura con la imagen, el `alt` y `title` efectivos tras
fallback y una indicación cuando el valor procede del idioma predeterminado de
frontend. En una imagen decorativa el `alt` efectivo es `""` y se marca como
decorativa. Si un idioma no tiene `title`, se usa el del idioma predeterminado de
frontend; el fallback es independiente para `alt` y `title`.

Una imagen no decorativa exige `alt` en el idioma predeterminado. Al marcarla
como decorativa, el servidor vacía el `alt` de todas sus traducciones y rechaza
cualquier texto alternativo nuevo. La representación de una imagen decorativa
declara `alt=""`. Un `alt` compuesto solo por espacios, separadores o formatos
invisibles se considera vacío; no se permite como texto alternativo de una imagen
no decorativa. Esto incluye rellenos invisibles como U+3164, U+2800, U+115F,
U+1160 y U+FFA0.

`title` es un metadato descriptivo; no se usa como `figcaption` ni como caption
editorial.

`alt` y `title` rechazan HTML, controles C0/C1, controles de formato Unicode
peligrosos (por ejemplo bidi, aislamientos, separadores de línea, BOM, tags y
guion suave), UTF-8 inválido y longitudes superiores a 255 caracteres. La política
busca evitar texto invisible o suplantación visual en la interfaz y en la
representación pública; se conservan ZWJ (U+200D) y los selectores de variación.

## Mensajes de error

Los errores de dominio se muestran en el idioma del backoffice con mensajes
estables:

- tipo de archivo no permitido;
- límite por archivo o límite agregado superados, mostrando los valores activos
  de `config('media.limits')`;
- dimensiones no admitidas;
- breakpoint no válido o no permitido para el perfil;
- formato repetido en una fuente: use **Reemplazar archivo**;
- breakpoint con una fuente ya existente;
- `default` solo se puede reemplazar, no quitar ni cambiar de breakpoint;
- texto alternativo obligatorio en el idioma predeterminado;
- texto alternativo no permitido en una imagen decorativa;
- bloqueo perdido o archivo modificado por otro proceso: recargue y reintente;
- error genérico para fallos desconocidos.

Un fallo de validación, base de datos o auditoría en creación revierte la
mutación y compensa todos los archivos escritos; si la limpieza best-effort
falla se registra un aviso sin claves y puede quedar un huérfano. Los errores de
archivo del alta se asocian a `file` o al bloque `sources[]` correspondiente y
conservan los metadatos, breakpoint y textos introducidos mediante old input. Un fallo al actualizar una fuente revierte sus metadatos, conserva los
archivos originales y limpia solo las copias de destino con el lease renovado;
tras el commit elimina las claves originales con limpieza guardada por lease. En
reemplazo se valida la capacidad antes de
escribir y se conserva una copia del contenido anterior; si falla la escritura,
la base de datos o la auditoría, se restaura el contenido y se mantienen versión,
checksum, tamaño y dimensiones. Si no había archivo anterior, se elimina el
nuevo. El borrado puede dejar un archivo huérfano si el disco falla después de
eliminar las filas; en ese caso el backoffice muestra un aviso y el operador debe
limpiarlo manualmente.
