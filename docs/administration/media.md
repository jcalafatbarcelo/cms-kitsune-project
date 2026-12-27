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
miniatura usa `alt` vacío cuando la Media es decorativa. El listado se pagina de
25 en 25, con orden de creación descendente, y conserva los parámetros de la
consulta en los enlaces de paginación. El botón **Create media** abre
`/admin/media/new`.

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

## Perfiles, variantes y archivos

La edición organiza el contenido en paneles. **Files** muestra una tarjeta por
`(profile, variant, format)` con miniatura, nombre, perfil, variante y su ancho
(`w400 · 400 px`), formato, dimensiones y tamaño; las acciones **Reemplazar** y
**Quitar** están plegadas para no abrir el selector de archivos por accidente.
El perfil `content` contiene el archivo original en `default` y variantes
manuales cuya clave es `w{width}`, derivada del ancho real del archivo subido. El
perfil `opengraph` solo admite `default`.

**Add file** permite elegir únicamente el perfil. En `content` el servidor lee el
ancho real y reutiliza `default` si coincide con el original; en `opengraph` la
variante es siempre `default`. El formato se deriva del MIME real. Todos los
formatos de una misma variante deben compartir ancho y alto y un ancho y formato
ya ocupados remiten a **Reemplazar**. Un valor de variante enviado por el
formulario se ignora.

Las zonas de subida aceptan **arrastrar y soltar** un único archivo además del
selector de archivos, tanto al crear una Media como al añadir o reemplazar un
archivo. Si se arrastran varios, se rechazan con un aviso y no se selecciona
ninguno. El nombre del archivo seleccionado se muestra antes de enviar el
formulario.

`content/default` no se puede quitar, solo reemplazar, y una Media no puede
quedarse sin él. El resto de variantes de `content` y el perfil `opengraph` son
opcionales y se eliminan con confirmación explícita. **Reemplazar** conserva
perfil y variante, admite otro formato y, si el formato cambia, elimina el
archivo anterior tras el éxito.

Los límites de 20 archivos y 30 MiB por Media cuentan todos los perfiles y
variantes y se comprueban antes de escribir. No hay redimensionado automático:
una imagen sin redimensionar crea una variante de su ancho real y el operador
debe corregirla fuera del CMS. Cada mutación de archivo de las rutas nuevas se
registra como `media.file.add`, `media.file.replace` o `media.file.delete` en la
auditoría. La ruta heredada **Reemplazar archivo** de la Media conserva el evento
`media.replace` y reemplaza `content/default`; las acciones de la lista de
archivos usan `media.file.*`. Si el archivo anterior no se puede eliminar después
de confirmar la operación, la pantalla muestra un aviso de limpieza pendiente y
la mutación sigue siendo válida.

## Reemplazo y borrado

**Reemplazar archivo** cambia el contenido. Si conserva el formato, mantiene la
misma ruta y URL base; si cambia a otro formato admitido, genera una nueva clave
y una URL nueva. En ambos casos incrementa `version` y `MediaUrlGenerator` añade
`?v={version}` para invalidar caché; actualiza formato, dimensiones, tamaño y
checksum. El archivo anterior se elimina tras el éxito cuando el formato cambia.
Si falla la escritura, la base de datos o la auditoría, se conserva el archivo y
los metadatos anteriores. Si el archivo anterior no se puede eliminar después de
confirmar la operación, se muestra un aviso de limpieza pendiente.

El borrado es físico: elimina las filas de la Media, sus traducciones y sus
metadatos, y solicita el borrado del archivo del disco. El evento de auditoría se
conserva. La pantalla exige marcar una casilla de confirmación antes de habilitar
el envío; el servidor rechaza el borrado sin ella. `MED-02` no bloquea el borrado
por referencias porque todavía no existen consumidores. Una referencia a una
Media eliminada se degrada al placeholder del embed. El bloqueo de borrado con
enlaces a los consumidores queda anotado como mejora futura.

Si uno o más archivos no se pueden eliminar del disco, las filas se eliminan
igual que la Media y el backoffice muestra un aviso de advertencia. La aplicación
registra el fallo sin exponer la clave de almacenamiento; el operador debe revisar
el disco y limpiar los archivos restantes manualmente. El borrado es mejor
esfuerzo y puede dejar un huérfano.

## Edición

En `/admin/media/{id}/edit` se muestran los archivos como tarjetas, una por
combinación de perfil, variante y formato, y se editan `alt` y `title`
por cada idioma instalado. Cada idioma incluye una previsualización de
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
- ranura ocupada: el ancho y formato ya existen, use **Reemplazar**;
- `content/default` solo se puede reemplazar, no quitar;
- bloqueo perdido o archivo modificado por otro proceso: recargue y reintente;
- error genérico para fallos desconocidos.

Un fallo de validación, base de datos o auditoría en creación revierte la
mutación y compensa el archivo recién escrito. En reemplazo se valida la
capacidad antes de escribir y se conserva una copia del contenido anterior; si
falla la escritura, la base de datos o la auditoría, se restaura el contenido y
se mantienen versión, checksum, tamaño y dimensiones. Si no había archivo
anterior, se elimina el nuevo. El borrado puede dejar un archivo huérfano si el
disco falla después de eliminar las filas; en ese caso el backoffice muestra un
aviso y el operador debe limpiarlo manualmente.
