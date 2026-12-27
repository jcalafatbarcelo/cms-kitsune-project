# Instalación

## Requisitos

CMS Kitsune requiere PHP 8.4 o posterior, Composer 2, Node.js 24 LTS y npm. La
persistencia soportada es:

| Entorno | Motor soportado |
| :--- | :--- |
| Desarrollo y pruebas | SQLite 3.45.0 o posterior |
| Producción | MySQL 8.4 LTS o MariaDB 11.4 LTS, con un patch mantenido |

SQLite no está soportado como persistencia de producción. Las versiones legacy
y las ramas Innovation o rolling quedan fuera del contrato definido por el
[ADR-0003](../adr/ADR-0003-baseline-moderna-de-bases-de-datos.md).

PHP debe disponer de `fileinfo` para validar el MIME real de los archivos de
Media y de `pdo_sqlite` para SQLite o `pdo_mysql` para MySQL y MariaDB.
Comprobar `fileinfo` antes de desplegar. Este comando comprueba solo la CLI:

```shell
php -r "exit(extension_loaded('fileinfo') ? 0 : 1);"
```

Compruebe también `extension_loaded('fileinfo')` en el SAPI web que ejecuta el
backoffice, mediante un diagnóstico restringido del servidor. PHP-FPM y el
módulo PHP del servidor web pueden cargar un `php.ini` diferente al de la CLI.

## Instalación de desarrollo

Desde la raíz del repositorio:

```shell
composer run setup
composer run dev
```

El setup instala dependencias, crea `.env` desde la plantilla si no existe,
genera `APP_KEY`, ejecuta las migraciones y compila los assets. La migración de
Core crea `languages` y el singleton `language_settings`, instala `en` como
idioma activo y lo asigna como base y predeterminado de frontend y backoffice.
Esos son dos predeterminados obligatorios, uno por contexto, que pueden apuntar
al mismo idioma o a idiomas distintos. El paquete solo distribuye el catálogo
`en`; para instalar otro idioma hay que aportar su catálogo Core.

La migración de Media crea `media`, `media_translations`, `media_sources` y
`media_files`. La migración de reinicio de Media deja el esquema limpio y elimina
los datos previos de Media sin backfill; conserva `admin_audit_events`. En local,
después de migrar, se limpian los archivos de `storage/app/public/media`. El
servidor necesita permiso de escritura en `storage/app/public/media`. El disco
público se selecciona con `MEDIA_DISK` y por defecto es `media`; su raíz es
`storage/app/public/media` y se expone con `php artisan storage:link`. La URL
pública se genera desde el disco y su base es `APP_URL + /storage/media`. Véase
[Media](../developers/media.md) y [Gestión de Media](../administration/media.md).

Las subidas de Media tienen por defecto límites configurables de 3 MiB por
archivo (`file_bytes`), 10 archivos (`files`) y 10 MiB por Media (`total_bytes`)
mediante `config('media.limits')`. El alta con fuentes de art direction puede
enviar el archivo original y los bloques `sources[]` completos en una sola
petición, por lo que el servidor y el proxy deben dimensionarse para la
configuración activa: `upload_max_filesize >= file_bytes`, `post_max_size` (y
`client_max_body_size` si hay proxy) >= `total_bytes` más margen multipart, y
`max_file_uploads >= files + 1` (recomendado 20). Con los valores por defecto
equivale a `upload_max_filesize >= 3M`, `post_max_size >= 12M`,
`max_file_uploads >= 11` (recomendado 20) y `client_max_body_size >= 12m`. Los
detalles operativos están en
[Despliegue seguro](../administration/secure-deployment.md#almacenamiento-de-media).

Comprobar el resultado con:

```shell
php artisan cms:language:list
php artisan cms:language:validate en
```

## Configuración de producción

Configurar fuera de Git una conexión `mysql` o `mariadb` con credenciales del
entorno. Los nombres necesarios están documentados en `.env.example`; no se
deben versionar valores reales.

El modo de fallback de textos estáticos se controla mediante:

```dotenv
CMS_UI_CATALOG_FALLBACK_MODE=base
```

Valores admitidos:

| Valor | Comportamiento |
| :--- | :--- |
| `base` | Consulta el locale solicitado, después `en` y finalmente devuelve la clave. Recomendado en producción. |
| `key` | Consulta únicamente el locale solicitado y después devuelve la clave. Recomendado en desarrollo y pruebas. |

Un valor desconocido impide arrancar silenciosamente con otra política. La
configuración es compatible con `php artisan config:cache`.

Antes de servir tráfico, ejecutar:

```shell
php artisan migrate --force
php artisan cms:template:sync
php artisan cms:admin:create
php artisan cms:language:validate
php artisan storage:link
php artisan config:cache
```

El usuario del servidor web necesita escritura en `storage/app/public/media` y
debe ejecutarse `php artisan storage:link`. Si `MEDIA_DISK` apunta a un disco
distinto, configure su raíz, URL y permisos, y mantenga los discos anteriores
mientras existan archivos antiguos: cada `media_files` registra el disco con el
que se guardó su archivo y `MediaUrlGenerator` resuelve su URL desde él.

`cms:admin:create` es interactivo y crea el único superadministrador del
backoffice. No admite credenciales por argumentos y solo debe ejecutarse en una
consola autorizada. Véase
[Primer superadministrador](../administration/first-superadministrator.md) y
[Despliegue seguro](../administration/secure-deployment.md) para HTTPS, cookies y
proxies de confianza.

La validación de `UI catalogs` debe repetirse en cada despliegue que cambie un
catálogo. El backoffice permite gestionar Pages, Menus y Media; PageBuilder y la
administración web de idiomas u overrides todavía no están disponibles.

En esta fase, la preparación técnica y la recuperación de overrides se realizan
por Artisan. La gestión ordinaria de idiomas y overrides se incorporará al
backoffice en LOC-04. Artisan seguirá disponible para instalación, automatización,
CI y recuperación, pero no será la vía administrativa habitual del CMS. Véase
[Administración de overrides de UI catalogs](../administration/ui-catalog-overrides.md).

## Actualizar un template desplegado

Los templates registrados guardan el hash de su `template.json`. Si se modifica
ese manifiesto, un despliegue o una actualización, hay que re-sincronizar antes
de servir tráfico:

```shell
php artisan cms:template:sync
```

Sin este paso, la resolución de presentaciones falla y el sitio responde `503`.

## Diagnóstico de errores

Para localizar errores 5XX en desarrollo o pruebas se puede activar el detalle de
excepciones, nunca en producción:

```dotenv
CMS_ERROR_DETAILS=true
```

Mientras esté activo, el panel de administración lo recuerda. Véase
[Detalle de errores de diagnóstico](../administration/diagnostic-error-details.md).
