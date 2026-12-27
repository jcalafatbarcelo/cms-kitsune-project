# Auditoría administrativa

## Alcance disponible

El historial de `/admin/audit` conserva de forma durable las mutaciones de
Pages y Navigation realizadas mediante sus comandos Artisan o el backoffice, y
las mutaciones de Media realizadas únicamente desde el backoffice. Media no
expone comandos Artisan de mutación en este incremento. Solo el único
superadministrador puede consultar el historial. La pantalla es de solo lectura:
no hay edición, borrado, exportación ni API de eventos.

Cada evento registra la operación, entidad e identificador, instante, actor
histórico, origen y los campos auditables antes y después del cambio. La
retención no tiene caducidad automática en esta versión.

Las acciones de la lista de archivos de Media registran `media.file.add`,
`media.file.replace` y `media.file.delete`; la actualización y eliminación de
fuentes registran `media.source.update` y `media.source.delete`. La ruta heredada
de reemplazo de `content/default` conserva la operación `media.replace`.

## Actor y privacidad

Una operación desde el backoffice se atribuye al superadministrador con
`user:<id>`. Una operación Artisan usa `console` y una operación sin actor
humano usa `system`. La auditoría conserva el identificador y esa etiqueta,
pero no el nombre ni el email del usuario. No existe clave foránea hacia
`users`, por lo que eliminar un usuario no altera los eventos históricos.

No se registran direcciones IP, cabeceras, contraseñas, hashes, tokens ni
contenido editorial innecesario.

## Consultar el historial

Iniciar sesión como superadministrador y abrir `/admin/audit`. La pantalla
comparte la navegación superior y los componentes visuales del backoffice; sus
filtros y la tabla se adaptan a móvil dentro de un contenedor desplazable. Se
puede filtrar por operación, entidad y rango temporal. La paginación se limita a
100 eventos por página.

Los datos mostrados proceden de una lista permitida: identificadores, nombre
interno, jerarquía, idioma, slug, título, publicación, posición, etiqueta,
referencia a Page y, para Media, `media_id`, `public_id`, `profile`,
`source_key`, `priority`, `mime_type`, marca de decorativa, `alt`, `title`,
formato, dimensiones, tamaño, checksum, versión, marca `is_original` y nombre
original saneado. No se incluyen
binarios, `storage_key`, rutas internas del disco ni credenciales. No se debe usar
esta pantalla como mecanismo para investigar datos no incluidos en ese contrato.

## Garantías operativas

La mutación de dominio y su evento se escriben en la misma transacción. Si no
se puede registrar el evento, la mutación se revierte. La tabla
`admin_audit_events` es insert-only: triggers de SQLite, MySQL y MariaDB
rechazan `UPDATE` y `DELETE`, incluso fuera de la aplicación. En producción, el
usuario de ejecución no debe disponer de permisos DDL que le permitan alterar o
eliminar esos triggers.

Aplicar las migraciones antes de ejecutar comandos de Pages o Navigation, o de
gestionar Media desde el backoffice, en un despliegue existente:

```shell
php artisan migrate --force
```

Tras desplegar el cambio de Base, sincronizar el manifiesto para registrar las
presentaciones cerradas, incluidas `system.admin.audit`, `system.admin.media` y
`system.admin.media.edit`:

```shell
php artisan cms:template:sync
```

La cobertura de idiomas, overrides, intentos denegados y futuras mutaciones web
requiere Specs posteriores.
