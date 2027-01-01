---
name: language-pack-authoring
description: "Mantener repositorios independientes de packs de idioma de CMS Kitsune como artefactos de datos: leer el manifiesto v3, traducir y actualizar catálogos Core y Base sin inventar claves, versionar el pack y validarlo contra el tag exacto del CMS compatible obtenido de GitHub. No modifica el código del CMS, no instala dependencias del pack ni ejecuta archivos del pack; no usar para implementar esta capacidad dentro del CMS ni para instalación dinámica desde el backoffice. Usar cuando el usuario pida crear, traducir, actualizar o validar un repositorio o directorio de pack de idioma independiente para CMS Kitsune, o regenerar o actualizar sus catálogos y manifiesto v3; exigir la resolución del tag compatible del CMS en GitHub y la validación verde con las herramientas de ese tag, y detenerse ante fallo de red o tag inexistente; no usar para modificar el CMS, Specs, ADR ni para tareas de localización dentro del repositorio principal."
---

# language-pack-authoring

## Objetivo

Crear o mantener un repositorio o directorio de pack de idioma independiente de
CMS Kitsune como artefacto de datos: leer o generar su `manifest.json` v3,
actualizar las traducciones de Core y Base sin inventar claves y validarlo con
las herramientas del tag exacto del CMS compatible declarado en `requires.cms`.

Esta skill trabaja sobre el repositorio del pack, no sobre el repositorio del
CMS. No instala el pack en el CMS, no ejecuta archivos del pack, no añade código
ejecutable y no modifica Specs, ADR ni código de CMS Kitsune.

## Fuentes de verdad y contrato

- Contrato canónico: `docs/developers/language-packs.md` del tag compatible del
  CMS (y, en este repositorio, de `docs/developers/language-packs.md`).
- Inventario de claves: `Modules/Core/Resources/lang/en.json` y
  `Templates/Base/Resources/lang/en.json` del tag exacto del CMS.
- Manifiesto del pack: `manifest.json` en la raíz del repositorio del pack, con
  `schema_version: 3`, `version` SemVer `X.Y.Z` y `requires.cms` como serie
  `X.Y`.
- Catálogos del pack: `catalogs/core/<locale>.json` y
  `catalogs/base/<locale>.json`, completos respecto al `en.json` del tag.
- Repositorio oficial del CMS:
  `https://github.com/jcalafatbarcelo/cms-kitsune-project.git`.

## Flujo autónomo

1. Confirmar que la tarea es crear, mantener o validar un pack independiente. Si
   la petición pide modificar el CMS, implementar instalación dinámica o tocar
   Specs/ADR, detenerse y rechazarla. Distinguir dos modos:
   - **Creación:** no existe todavía `manifest.json` en el destino; recoger del
     usuario el locale, la serie `requires.cms` objetivo y los metadatos
     obligatorios (`url_prefix`, `name`, `native_name`; `text_direction` por
     defecto `ltr`). Si falta alguno, detenerse y pedirlo.
   - **Mantenimiento o validación:** exigir un `manifest.json` existente en la
     raíz del pack; si falta, detenerse.
2. En mantenimiento o validación, leer `manifest.json` completo y validar
   localmente las claves exactas del contrato v3; extraer `locale`, `version` y
   `requires.cms`. Si el manifiesto no es válido o `requires.cms` no tiene
   formato `X.Y`, detenerse sin continuar. En creación, usar la serie `X.Y`
   recogida del usuario como `requires.cms`.
3. Resolver en GitHub el tag exacto del CMS compatible con la serie
   `requires.cms`:

   ```shell
   git ls-remote --tags https://github.com/jcalafatbarcelo/cms-kitsune-project.git "refs/tags/v<X.Y>.*"
   ```

   Filtrar únicamente tags SemVer `vX.Y.Z` de esa serie (descartar referencias
   `^{}`), ordenar por versión y seleccionar el último. Si falla la red, no hay
   ningún tag de la serie o el resultado es ambiguo, detenerse y comunicar el
   error exacto; no usar `main`, una rama local ni otro release como sustituto.
4. Descargar o clonar el tag exacto resuelto en un directorio temporal fuera del
   repositorio del pack, sin modificar el checkout del pack para mezclar
   versiones. Verificar que el checkout corresponde al tag seleccionado.
5. Preparar ese checkout temporal del CMS para ejecutar Artisan: instalar sus
   dependencias Composer, crear una base SQLite temporal si hace falta y aplicar
   las migraciones para que el template Base esté registrado. No usar el
   `VERSION`, los catálogos ni los comandos de otra versión del CMS.
6. Leer de ese mismo tag `docs/developers/language-packs.md` y los `en.json` de
   Core y Base. Para **creación**, usar el scaffold del tag en un destino ausente
   o vacío:

   ```shell
   php <cms-tag>/artisan cms:language:pack:scaffold <locale> <pack-directory> \
     --url-prefix=<prefix> --name="<name>" --native-name="<native-name>"
   ```

   Después leer el `manifest.json` generado y comprobar `schema_version`,
   `version` alineada con `requires.cms` (`X.Y.0` para la serie del tag),
   `requires.cms`, `locale` y metadatos; corregir solo si el scaffold no refleja
   los datos solicitados.
7. En **mantenimiento**, usar los `en.json` del tag seleccionado como inventario
   canónico de claves: conservar las traducciones de las claves que no cambian,
   añadir las claves nuevas que defina ese tag y eliminar las que ese tag ya no
   define. Sigue prohibido inventar claves fuera de ese inventario. Mantener
   placeholders, pluralización y límites de `UiCatalogRepository`.
8. Mantener `version` alineada con `requires.cms`: mismo `MAJOR.MINOR` que la
   serie del CMS y subida del parche `Z` cuando cambien los catálogos o metadatos
   dentro de esa serie. Cambiar `requires.cms` y `MAJOR.MINOR` de `version`
   únicamente si el usuario pide apuntar a otra serie; después de cambiarlos,
   repetir desde el paso 3 la resolución del tag, el checkout/descarga y la
   preparación del CMS de la nueva serie, actualizar los catálogos contra los
   `en.json` de ese nuevo tag y solo entonces validar con sus herramientas. Los
   metadatos `locale`, `url_prefix`, `is_url_general`, `name`, `native_name` y
   `text_direction` deben ser coherentes con el manifiesto y el contrato.
9. Validar una exportación de datos del pack sin metadatos `.git`, usando el
   validador del mismo tag exacto. Exporta el working tree excluyendo `.git`
   (por ejemplo, `rsync -a --exclude='.git' ./ <export-dir>/` o
   `tar --exclude=.git -cf - . | tar -xf - -C <export-dir>`); `git archive HEAD`
   solo es válido si todos los cambios están commiteados y con cambios sin
   commit debe exportarse el working tree:

   ```shell
   php <cms-tag>/artisan cms:language:pack:validate <export-dir>
   ```

   El validador rechaza `.git` y cualquier archivo fuera de la allowlist de
   datos, documentación y CI. La validación usa la base de datos migrada del
   checkout temporal para registrar Base. Si falla por claves, placeholders,
   pluralización, formato, compatibilidad, tamaño o archivos no permitidos,
   corregir y repetir hasta obtener validación verde del mismo tag. No finalizar
   el trabajo sin esa validación verde ni declarar éxito si solo se ejecutó el
   validador de otro tag.
10. Comprobar que el resultado solo contiene datos, documentación y configuración
    permitida del pack, sin secretos, archivos PHP, scripts, ejecutables,
    enlaces simbólicos ni metadatos `.git`. Eliminar el checkout temporal si ya
    no se necesita.

## Límites

- No modificar el repositorio del CMS ni sus Specs, ADR o pruebas desde esta
  skill.
- No instalar el pack en un CMS de producción ni en el repositorio principal
  como parte de la autoría.
- No añadir archivos PHP, scripts, ejecutables, enlaces simbólicos ni
  dependencias ejecutables al pack.
- No inventar claves ni alterar placeholders/pluralización para hacer pasar la
  validación; el inventario canónico es el `en.json` del tag compatible.
- No hacer commit ni push salvo petición expresa del usuario.
- Corregir los fallos de validación dentro del alcance y repetir la validación
  hasta obtener verde; detenerse con el error exacto cuando el fallo no se pueda
  corregir dentro del alcance o ante fallo de red, tag inexistente o manifiesto
  inválido. No declarar el trabajo terminado mientras la validación siga
  fallando.
