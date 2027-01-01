# Versionado y releases

## Objetivo y alcance

Este documento define cómo se versiona CMS Kitsune durante la fase `0.x` y cómo
se prepara un release. Está dirigido a contributors del core y responsables de
mantenimiento. El tag anotado de Git y `CHANGELOG.md` son la fuente de verdad del
release; `VERSION` identifica la versión de runtime del producto, que el footer
del backoffice muestra y que `CmsVersion` expone para contrastar la compatibilidad
de los packs de idioma (`requires.cms`).

## Esquema de versiones

Mientras el MVP del TFM permanezca abierto se aplica SemVer en fase `0.x`:

- `0.y.0`: incremento funcional relevante.
- `0.y.z`: correcciones compatibles y parches de seguridad.
- `1.0.0`: solo cuando el MVP del TFM esté cerrado, incluidos PageBuilder,
  SEO/OpenGraph y el alcance final que se acuerde.

En `0.x` los cambios incompatibles se reservan a `0.y.0` y se documentan de
forma expresa en `CHANGELOG.md`; `0.y.z` no introduce cambios incompatibles. No se
crean tags retroactivos para el historial anterior: el primer release versionado
es `v0.1.0`.

## Unidades de versionado

La versión del producto cubre todo lo que se distribuye y despliega junto al CMS
en el repositorio principal. No cada módulo o carpeta recibe una versión propia.

| Unidad | Versión aplicable | Fuente | Notas |
| --- | --- | --- | --- |
| Producto CMS | `VERSION` en la raíz | Tag `vX.Y.Z` y `CHANGELOG.md` | Incluye app, `Modules/*` y `Templates/Base` distribuidos juntos |
| Módulo | Hereda la versión del producto | `Modules/<Nombre>/module.json` si se distribuye por separado | No existe todavía versión independiente por módulo |
| Plantilla | Hereda la versión del producto | `template.json` si se distribuye por separado | `schema_version` del manifiesto no es la versión del producto |
| Pack de idioma | Alineada a la serie `X.Y` del producto | `manifest.json` (`schema_version: 3`) con `version` y `requires.cms` | `version` es SemVer `X.Y.Z` y su `MAJOR.MINOR` coincide con `requires.cms`; el parche `Z` cubre correcciones dentro de la serie; `requires.cms` se contrasta con `VERSION` en los comandos `cms:language:pack:*` |
| Catálogos localizados | No versionados en el repo principal | Artefactos de despliegue o packs | El producto solo distribuye `en` |
| Contenido editorial | No usa la versión del producto | Base de datos y PageBuilder | No forma parte de un `UI catalog` |

### Por qué `VERSION` en la raíz

El backoffice necesita mostrar la versión del producto en runtime y los comandos
de packs de idioma necesitan conocer la serie compatible del producto. `VERSION`
aporta ambos valores sin depender de Git en el artefacto desplegado, sin exigir
una variable de entorno que pueda divergir del código y sin parsear `CHANGELOG.md`
en cada petición. `CmsVersion` lo lee en cada render para el footer y en
`cms:language:pack:validate`, `cms:language:pack:install` y
`cms:language:pack:update` para comprobar `requires.cms`; sustituir el archivo en
un despliegue se refleja sin limpiar cachés de aplicación.

- Formato: SemVer `X.Y.Z` sin prefijo `v`, sin pre-release ni build metadata en
  esta fase.
- Se actualiza en el mismo cambio que convierte `CHANGELOG.md` en la versión que
  se va a etiquetar.
- Si el archivo falta o no cumple el formato, `CmsVersion::current()` devuelve
  `unknown`: el backoffice muestra `unknown` sin interrumpir la aplicación y los
  comandos de pack rechazan la operación con un mensaje accionable sin instalar
  ni actualizar catálogos. Un release no debe publicarse con ese estado.

### Por qué no hay `version` en `composer.json` ni `package.json`

- `composer.json` es la declaración de dependencias de un proyecto Laravel, no un
  paquete publicado en Packagist. Composer obtiene la versión del tag de VCS y
  declarar `version` duplica el tag; además puede provocar un aviso que hace
  fallar `composer validate --strict`, ejecutado en CI y en `Dependency security`.
- `package.json` es privado (`private: true`), no se publica y no tiene un
  consumidor que lea su `version`. Añadirla crearía otra fuente que podría
  desincronizarse.
- Tampoco se crean archivos `VERSION` por módulo, plantilla o pack de idioma. Un
  módulo o plantilla que se distribuya de forma independiente llevará su versión
  y compatibilidad en su manifiesto (`module.json` o `template.json`) mediante su
  propia Spec y, si procede, ADR. Los packs de idioma usan su `manifest.json`
  (`schema_version: 3`), con `version` SemVer `X.Y.Z` alineada a la serie del CMS
  (`MAJOR.MINOR` igual a `requires.cms`) y parche `Z` para correcciones de
  traducción, validación o metadatos dentro de la misma serie; `requires.cms`
  declara la serie `X.Y` compatible con `VERSION` y su `schema_version` sigue
  siendo la versión del contrato del manifiesto, no la del pack. El validador y
  los comandos `cms:language:pack:validate`, `pack:install` y `pack:update`
  contrastan `requires.cms` con `CmsVersion::current()` y exigen la alineación
  `MAJOR.MINOR` de `version`, sin persistirla en `languages` ni usar una librería
  SemVer adicional.
- No se versiona Core como excepción: `VERSION` identifica la distribución
  completa. Si Core llegara a distribuirse como paquete independiente, recibiría
  su versión en su manifiesto como cualquier otro módulo.

## Preparación de un release

Un release se crea exclusivamente desde `main` ya integrada y con los checks
requeridos en verde (CI y controles de `Dependency security`).

1. Integrar en `main` todos los cambios del release mediante PR con los checks
   requeridos en verde.
2. Actualizar `VERSION` al número `X.Y.Z` del release.
3. En `CHANGELOG.md`, sustituir la sección `Sin publicar` por
   `## [X.Y.Z] - YYYY-MM-DD`, con la fecha del release, y actualizar `Fecha de
   última modificación`.
4. Crear `docs/changelog/vX.Y.Z.md` como resumen del hito en releases `0.y.0`,
   `1.0.0` y refactors críticos; para parches `0.y.z` basta con `CHANGELOG.md`
   salvo que exista un motivo para documento propio. El resumen enlaza a
   `CHANGELOG.md` y no lo duplica.
5. Integrar el cambio de release en `main` con los checks en verde.
6. Comprobar que la fecha del release en `CHANGELOG.md` coincide con la fecha en
   que se va a crear el tag; si no coincide, actualizar los metadatos del release
   mediante un PR antes de continuar. Crear el tag anotado `vX.Y.Z` sobre el commit
   de `main` que contiene la versión y el changelog actualizados, y publicarlo solo
   tras verificarlo. Los tags son inmutables: un error se corrige con un nuevo
   `0.y.z`.
7. Opcionalmente, publicar una GitHub Release usando como notas el resumen de
   `docs/changelog/vX.Y.Z.md` cuando exista; en parches `0.y.z` sin resumen, usar
   la sección correspondiente de `CHANGELOG.md` como notas.
8. Tras el release, el siguiente cambio abre de nuevo la sección `Sin publicar`
   en `CHANGELOG.md`.

La fecha del release es la fecha del tag, no la del PR. No se etiqueta una rama
sin integrar y no se mueven tags publicados.

## Seguridad y parches

Los advisories que afecten a dependencias bloqueadas se corrigen mediante el flujo
de [seguridad de dependencias](dependency-security.md). Cuando la corrección se
integra y se publica a usuarios, se registra en la sección `Seguridad` de
`CHANGELOG.md` y se incluye en el siguiente parche `0.y.z` compatible. Una alerta
por sí sola no crea un release; el release existe cuando el cambio está integrado
en `main` y etiquetado.

## Referencias

- [Registro de cambios](../../CHANGELOG.md)
- [Resumen de la versión 0.2.0](../changelog/v0.2.0.md)
- [Resumen de la versión 0.1.0](../changelog/v0.1.0.md)
- [Pack de idioma de referencia es_ES](https://github.com/jcalafatbarcelo/kitsune-language-es_ES)
- [Guía de instalación](../getting-started/installation.md)
