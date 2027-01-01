# Administración de idiomas

## Alcance disponible

Core permite instalar manualmente idiomas ya desplegados, validarlos, activarlos,
desactivarlos y cambiar los predeterminados globales mediante Artisan. En esta
fase no existe interfaz de backoffice, descarga remota, subida ni instalación
dinámica de paquetes.

Artisan es la vía técnica de bootstrap, automatización y recuperación; no es la
experiencia administrativa final. La gestión ordinaria de idiomas y overrides se
incorporará al backoffice en LOC-04.

`en` se instala con las migraciones y nunca se desinstala. Debe existir
exactamente un idioma predeterminado para frontend y otro para backoffice; pueden
ser el mismo idioma o distintos, pero ambos deben estar instalados y activos.
Siempre debe quedar al menos un idioma activo, y un idioma predeterminado no
puede desactivarse.

## Consultar y validar

```shell
php artisan cms:language:list
php artisan cms:language:validate
php artisan cms:language:validate es_ES
```

La validación sin argumento comprueba todos los idiomas instalados. La salida
muestra el locale y el SHA-256 de los bytes validados, pero no imprime el
contenido completo del `UI catalog`. Además de Core, valida los catálogos
localizados de templates registrados que estén presentes para el locale: la
ausencia de un catálogo de template sigue siendo válida, pero uno presente
incompleto o inválido hace fallar el comando e informa del propietario.

## Instalar manualmente

1. Crear el `UI catalog` completo en
   `Modules/Core/Resources/lang/<locale>.json`. El CMS solo distribuye `en`; los
   catálogos de otros idiomas son artefactos de despliegue y no se versionan.
2. Ejecutar `php artisan cms:language:validate en` para confirmar que el catálogo
   base sigue siendo válido.
3. Crear un manifiesto local como el siguiente:

```json
{
    "schema_version": 2,
    "locale": "es_ES",
    "url_prefix": "es-es",
    "is_url_general": false,
  "name": "Spanish (Spain)",
  "native_name": "Español (España)",
  "text_direction": "ltr",
  "catalogs": {
    "core": true
  }
}
```

4. Instalarlo y validarlo:

```shell
php artisan cms:language:install /ruta/segura/es_ES-manifest.json
php artisan cms:language:validate es_ES
```

El template Base tampoco distribuye catálogos localizados en el producto. Su
interfaz usa `en` o los overrides aplicables hasta que un pack o despliegue
aporte un catálogo para el locale.

El idioma queda inactivo. `url_prefix` usa `xx` o `xx-xx`, es único incluso para
idiomas inactivos y no puede cambiarse después de la instalación. Repetir la instalación falla sin modificar datos. El
manifiesto debe ser un archivo regular JSON de hasta 64 KiB y no puede ser un
enlace simbólico. El directorio de `UI catalogs` y los manifiestos preparados
para instalar deben admitir escritura solo de administradores de despliegue; no
se deben validar mientras otro proceso los sustituye.

## Instalar y actualizar packs de idioma

Para instalar un idioma con catálogos completos de Core y Base se recomienda usar
un pack manual con manifiesto `schema_version: 3`:

```shell
php artisan cms:language:pack:validate /ruta/segura/es_ES-pack
php artisan cms:language:pack:install /ruta/segura/es_ES-pack
php artisan cms:language:validate es_ES
```

El comando `pack:install` valida el pack y su compatibilidad con la serie de
`VERSION`, rechaza locales ya instalados o `url_prefix` ocupados, despliega
`Modules/Core/Resources/lang/<locale>.json` y
`Templates/Base/Resources/lang/<locale>.json`, y registra el idioma inactivo
emitiendo `LanguageInstalled`. Ante fallo restaura catálogos y registro.

Para sustituir los catálogos de un idioma ya instalado sin cambiar su estado,
predeterminados ni marca de URL general:

```shell
php artisan cms:language:pack:update /ruta/segura/es_ES-pack
php artisan cms:language:validate es_ES
```

`pack:update` exige que los metadatos del manifiesto coincidan con el registro
existente y restaura los catálogos anteriores si la sustitución falla. Para crear
un pack inicial desde los `en.json` vigentes:

```shell
php artisan cms:language:pack:scaffold es_ES /ruta/segura/es_ES-pack \
  --url-prefix=es-es --name="Spanish (Spain)" --native-name="Español (España)"
```

El contrato completo, la estructura del repositorio independiente y el workflow
de CI se documentan en [Packs de idioma](../developers/language-packs.md). El
pack de referencia `es_ES` está publicado en
[`kitsune-language-es_ES`](https://github.com/jcalafatbarcelo/kitsune-language-es_ES)
como `v0.2.0`, alineado a la serie `0.2` del CMS. El manifiesto
`schema_version: 2` y `cms:language:install` siguen disponibles sin cambios para
instalaciones manuales existentes.

## Activar y cambiar predeterminados

```shell
php artisan cms:language:activate es_ES
php artisan cms:language:set-url-general es_ES
php artisan cms:language:set-default frontend es_ES
php artisan cms:language:set-default backoffice es_ES
```

Cada contexto conserva exactamente un predeterminado. Solo un idioma instalado y
activo puede convertirse en predeterminado, sustituyendo el anterior de ese
contexto. `context` admite exactamente `frontend` o `backoffice`; ambos contextos
pueden apuntar al mismo idioma o a idiomas distintos.

Antes de activar una segunda variante de una familia, marque una variante activa
como general. Por ejemplo, para `es-es` y `es-mx`, ejecute
`cms:language:set-url-general es_ES` antes de activar la segunda variante. El
alias corto `/es/` resuelve la única variante activa o la marcada como general;
la variante regional equivalente redirige temporalmente a ese alias.

## Desactivar

```shell
php artisan cms:language:disable en
```

La operación se rechaza si el idioma ya está inactivo, es predeterminado en
algún contexto o dejaría el sistema sin idiomas activos. `en` puede quedar
inactivo después de mover ambos predeterminados, pero continúa siendo el
`UI catalog` base para el modo `base`.

## Diagnóstico

Los comandos exitosos terminan con código `0`; una entrada inválida, un catálogo
incompatible o una transición prohibida terminan con un código distinto de `0`
y un mensaje accionable.

Una clave ausente o un catálogo alterado no interrumpe por sí solo el renderizado:
el resolver usa `en` en modo `base` o devuelve la clave en modo `key`. En los
templates, un catálogo localizado ausente, incompleto o inválido se trata como
ausente y registra un aviso deduplicado por instancia con propietario, locale y
motivo acotado, sin valores traducidos. Un fallo estructural del template o de su
catálogo `en` mantiene la respuesta `503`. El log diagnóstico se deduplica e
incluye clave, locale y propietario cuando aplica, pero no valores traducidos,
replacements, sesiones ni datos personales.

No corregir una validación editando datos de `languages` o `language_settings`
directamente. Restaurar un `UI catalog` completo, volver a validarlo y utilizar
los comandos de Core para modificar el estado.
