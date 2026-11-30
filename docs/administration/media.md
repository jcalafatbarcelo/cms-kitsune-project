# Gestión de Media

## Acceso

El acceso está limitado al superadministrador. Todas las rutas de gestión viven
bajo `/admin/media`, requieren sesión administrativa y las mutaciones exigen
CSRF. La entrega pública usa la ruta directa del disco público
`/storage/media/{mediaPublicId}/{profile}/{variantKey}.{format}?v={version}`, no
requiere sesión y se describe en [Media](../developers/media.md).

## Listado y creación

`/admin/media` muestra las Medias con miniatura, nombre original, formato,
dimensiones, tamaño y enlace de edición; no incluye el formulario de subida. La
miniatura usa `alt` vacío cuando la Media es decorativa. El botón **Create
media** abre `/admin/media/new`.

En `/admin/media/new` se selecciona el archivo, se marca si es decorativa y se
introducen `alt` y `title` para **todos** los idiomas instalados. El `alt` del
idioma predeterminado es obligatorio salvo que la imagen sea decorativa; en ese
caso todos los `alt` deben quedar vacíos. No es necesario crear con un idioma y
editar después para completar el resto.

Con hasta seis idiomas instalados, los metadatos por idioma se organizan en
pestañas accesibles con teclado (flechas, Inicio y Fin). Con siete o más se
muestra un selector de idioma con búsqueda. Los paneles ocultos siguen formando
parte del formulario y se envían al guardar.

Se rechazan archivos de más de 3 MiB, con dimensiones fuera de 1×1 a
5.000×5.000, con más de 25 MP, con MIME y extensión incoherentes o que no sean
una imagen interpretable. SVG, HTML y ejecutables no están permitidos. Un archivo
sin extensión se acepta si su MIME real es válido; el formato y la extensión de
almacenamiento se derivan del MIME.

Los archivos se guardan en el disco público configurado con `MEDIA_DISK` (por
defecto `media`), cuya raíz es `storage/app/public/media` y se expone mediante
`php artisan storage:link`. Cambiar `MEDIA_DISK` solo afecta a las subidas nuevas:
cada Media registra el disco de su archivo y `MediaUrlGenerator` resuelve la URL
desde ese disco. Mantener los discos anteriores configurados mientras existan
archivos antiguos. La entrega la realiza el servidor web o CDN; no hay un
controlador PHP que añada cabeceras de imagen.

## Reemplazo y borrado

**Reemplazar archivo** cambia el contenido. Si conserva el formato, mantiene la
misma ruta y URL base; si cambia a otro formato admitido, genera una nueva clave
y una URL nueva. En ambos casos incrementa `version` y `MediaUrlGenerator` añade
`?v={version}` para invalidar caché; actualiza formato, dimensiones, tamaño y
checksum. El archivo anterior se elimina tras el éxito cuando el formato cambia.
Si falla la escritura, la base de datos o la auditoría, se conserva el archivo y
los metadatos anteriores.

El borrado es físico: elimina las filas de la Media, sus traducciones y sus
metadatos, y solicita el borrado del archivo del disco. El evento de auditoría se
conserva. La pantalla exige marcar una casilla de confirmación antes de habilitar
el envío; el servidor rechaza el borrado sin ella. `MED-01` no bloquea el borrado
por referencias porque todavía no existen consumidores.

Si uno o más archivos no se pueden eliminar del disco, las filas se eliminan
igual que la Media y el backoffice muestra un aviso de advertencia. La aplicación
registra el fallo sin exponer la clave de almacenamiento; el operador debe revisar
el disco y limpiar los archivos restantes manualmente. El borrado es mejor
esfuerzo y puede dejar un huérfano.

## Edición

En `/admin/media/{id}/edit` se muestra el archivo actual y se editan `alt` y
`title` por cada idioma instalado. Cada idioma incluye una previsualización de
solo lectura con la imagen, el `alt` y `title` efectivos tras fallback y una
indicación cuando el valor procede del idioma predeterminado de frontend. En una
imagen decorativa el `alt` efectivo es `""` y se marca como decorativa. Si un idioma no tiene `title`, se usa el del
idioma predeterminado de frontend; el fallback es independiente para `alt` y
`title`.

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
- tamaño superior a 3 MiB;
- dimensiones no admitidas;
- texto alternativo obligatorio en el idioma predeterminado;
- texto alternativo no permitido en una imagen decorativa;
- error genérico para fallos desconocidos.

Un fallo de validación, base de datos o auditoría en creación revierte la
mutación y compensa el archivo recién escrito. En reemplazo se valida la
capacidad antes de escribir y se conserva una copia del contenido anterior; si
falla la escritura, la base de datos o la auditoría, se restaura el contenido y
se mantienen versión, checksum, tamaño y dimensiones. Si no había archivo
anterior, se elimina el nuevo. El borrado puede dejar un archivo huérfano si el
disco falla después de eliminar las filas; en ese caso el backoffice muestra un
aviso y el operador debe limpiarlo manualmente.
