# ADR-0008: Packs de idioma como artefactos de datos independientes

- **Fecha:** 2026-12-30 09:30 UTC
- **Última actualización:** 2027-01-01 22:57 UTC
- **Estado:** Aceptado
- **Autores:** Responsable del proyecto y OpenCode (asistencia de redacción)
- **Reemplaza a:** No aplica
- **Reemplazado por:** No aplica

## Ámbito e impacto transversal

Componentes afectados: Core, Localization, Language, CMS Templates (Base),
comandos Artisan, documentación de desarrollo y repositorios independientes de
idiomas.

Restricción transversal: un pack de idioma es un conjunto de datos versionado de
forma independiente que se valida e instala manualmente desde Artisan sobre las
rutas convencionales de Core y Base. El CMS no descarga, ejecuta ni instala
código desde el pack; las operaciones sobre packs quedan limitadas a validar,
generar, instalar y actualizar catálogos y metadatos declarados.

Fuera de alcance: instalación dinámica desde el backoffice, descarga remota,
subida web, marketplace, ejecución de código del pack, firma criptográfica,
catálogos de templates distintos de Base y traducción del pack `es_ES`.

## Contexto

Core ya permite instalar manualmente un idioma con un manifiesto JSON local
`schema_version: 2` y un catálogo Core, y dispone de validación estricta de
catálogos, overrides y fallback configurable. Sin embargo, el manifiesto v2 no
expresa la versión del pack ni la compatibilidad con la versión del producto, no
transporta catálogos del template Base y no ofrece herramientas para validar un
directorio de pack, generarlo desde los `en.json` vigentes o sustituir sus
catálogos de forma atómica.

La demo del TFM necesita un idioma `es_ES` completo y reproducible antes de
PageBuilder. Copiar archivos a mano no garantiza completitud respecto de `en`,
puede dejar el backoffice en un estado parcial y no permite detectar si un pack
sigue siendo compatible con la serie actual de `VERSION`. La instalación web de
paquetes sigue fuera del MVP y del TFM y no debe abrirse como efecto colateral de
esta necesidad.

## Restricciones

- Técnicas: Laravel, Eloquent, Artisan local y JSON UTF-8; sin dependencias
  Composer o npm nuevas, sin librería SemVer adicional y sin migraciones de
  esquema. La compatibilidad se contrasta con `CmsVersion::current()`.
- Funcionales: `en` sigue siendo el único catálogo distribuido por el producto y
  el inventario canónico de claves. Los packs transportan datos completos para
  Core y Base; no crean claves ni formatos de traducción distintos.
- Temporales: la instalación manual local se entregó antes de PageBuilder; el
  repositorio `kitsune-language-es_ES` y su CI real se crearon tras el release
  `0.2.0`, con el pack alineado a la serie `0.2`.
- Económicas: no se añade infraestructura externa, servicio de descarga ni
  almacén de paquetes. El coste operativo es ejecutar Artisan con acceso de
  escritura a los directorios de catálogos.
- Equipo: el operador necesita acceso Artisan y permisos de despliegue; los
  autores de packs trabajan sobre datos y documentación sin modificar el código
  del CMS.

## Decisión

1. Modelar un pack de idioma como un directorio de datos independiente con
   `manifest.json` en la raíz (`schema_version: 3`) y los catálogos
   `catalogs/core/<locale>.json` y `catalogs/base/<locale>.json`. El pack solo
   admite una allowlist restrictiva de extensiones y nombres de datos,
   documentación y CI, rechaza bits de ejecución POSIX y no contiene archivos
   PHP, scripts ni ejecutables; el manifiesto no puede declarar rutas de
   catálogo arbitrarias. El locale base `en` está reservado y se rechaza en la
   validación, el scaffold, la instalación y la actualización de packs para no
   sobrescribir nunca los `en.json` canónicos de Core y Base.
2. Declarar en el manifiesto los metadatos del idioma, una `version` SemVer del
   pack en formato `X.Y.Z` alineada a la serie del CMS (`MAJOR.MINOR` igual a
   `requires.cms`, con parche `Z` para correcciones dentro de la serie) y
   `requires.cms` como serie `X.Y`. El validador comprueba que la serie coincide
   con `major.minor` de `CmsVersion::current()` y que `version` comparte esa
   serie. La compatibilidad solo controla las operaciones de pack y no se
   persiste en `languages`, no desinstala ni invalida idiomas ya instalados y no
   exige cambios de esquema.
3. Mantener la instalación exclusivamente manual y local mediante los comandos
   no interactivos `cms:language:pack:validate`, `cms:language:pack:scaffold`,
   `cms:language:pack:install` y `cms:language:pack:update`. La instalación y la
   actualización usan staging, renombrado y copias de seguridad para restaurar
   catálogos y registro ante fallo, coordinadas con un lock de fichero entre
   procesos: exclusivo durante captura, sustitución de ambos catálogos, registro
   y rollback, y compartido durante toda petición HTTP síncrona del pipeline de
   backoffice o frontend público para no observar estados mezclados de Core y
   Base. La garantía no cubre respuestas diferidas o streaming ni renderizados de
   excepciones fuera del pipeline; esas respuestas deben envolver su render en
   `LanguagePackLock::shared()` o ampliar el middleware, sin añadir streaming. No
   se añade superficie web, descarga ni instalación dinámica; el alcance dinámico
   `LOC-08` permanece fuera del MVP.
4. Reutilizar `UiCatalogRepository` para validar claves exactas, placeholders,
   pluralización, tamaños y UTF-8, y conservar el contrato `schema_version: 2`
   de `cms:language:install`. `cms:language:validate` valida además los catálogos
   localizados de templates registrados que estén presentes.
5. Tratar un catálogo localizado de template ausente, incompleto o inválido como
   ausente en `TemplateUiCatalogs`, con aviso deduplicado por instancia sin
   valores traducidos, y aplicar el fallback documentado. Los fallos
   estructurales del template o de su catálogo `en` mantienen la respuesta `503`.
6. Distribuir el contrato, los comandos, la estructura del repositorio
   independiente, el workflow de CI del pack y un bootstrap mínimo de `AGENTS.md`
   en `docs/developers/language-packs.md`, y documentar el flujo de autoría en la
   skill `language-pack-authoring`.

## Criterios de decisión

1. Evitar ejecución de código y superficie de ataque en artefactos de idioma.
2. Permitir distribución independiente y versionado explícito sin acoplar el pack
   a la base de datos ni al ciclo de vida del backoffice.
3. Garantizar completitud de claves y rollback ante fallos de escritura o
   registro.
4. Reutilizar las reglas de validación y fallback ya existentes en Core.
5. Mantener compatibilidad con el manifiesto v2 y con instalaciones existentes.
6. Diferir el lifecycle dinámico hasta que existan autorización, auditoría y
   distribución reales.

## Consecuencias positivas

- Un pack es un artefacto de datos auditable, versionado y validable en CI sin
  añadir código ejecutable al CMS.
- La compatibilidad con la serie del producto es explícita y detectable antes de
  instalar o actualizar, mientras un idioma ya instalado no se invalida por un
  nuevo release del CMS.
- La instalación y la actualización atómica evitan registros huérfanos y catálogos
  nuevos sin idioma o parcialmente sustituidos.
- Un catálogo localizado de template defectuoso degrada al fallback configurado
  en lugar de tumbar el backoffice o el frontend público con un `503`.
- `cms:language:validate` detecta catálogos de templates presentes incompletos o
  inválidos y señala al propietario para actualizar el pack.
- El repositorio independiente del pack puede evolucionar con parches de
  traducción, validación o metadatos dentro de la serie alineada con el CMS sin
  publicar releases del CMS; un cambio de serie del CMS exige alinear el pack y
  validarlo contra el nuevo tag.

## Consecuencias negativas

- La instalación manual exige acceso Artisan y permisos de escritura sobre
  `Modules/Core/Resources/lang` y `Templates/Base/Resources/lang`; se acepta como
  modelo de despliegue local y no se abre una alternativa web.
- Un pack puede quedar desactualizado respecto a un release futuro del CMS; se
  mitiga con `requires.cms`, la validación contra el tag compatible y el workflow
  de CI del repositorio del pack.
- La actualización exige que los metadatos del manifiesto coincidan con el
  registro persistido, de modo que un cambio manual de metadatos en el pack debe
  reflejarse de forma coherente; se documenta como error accionable.
- El repositorio independiente del pack evoluciona por separado y debe mantener
  la alineación `X.Y` con la serie del CMS y validar sus cambios contra el tag
  compatible en cada actualización.

## Alternativas consideradas

### Packs dinámicos con descarga e instalación desde el backoffice

Descripción: ampliar el CMS para descargar, verificar e instalar packs desde la
interfaz web o desde un marketplace remoto.

Ventajas: el operador no necesitaría acceso Artisan ni copiar archivos al
servidor.

Desventajas: exige autorización web, auditoría durable, control de integridad,
gestión de ciclo de vida, límites de red y una superficie de ataque mucho mayor
antes de tener distribución real.

Motivo de descarte: `LOC-08` sigue fuera del MVP/TFM y la necesidad inmediata es
un artefacto de datos gobernado con instalación manual local.

### Ampliar el manifiesto schema_version 2 con versión y catálogos de templates

Descripción: añadir `version`, `requires` y `catalogs.base` al manifiesto v2
manteniendo un único comando `cms:language:install`.

Ventajas: un solo formato y un solo comando para todas las instalaciones.

Desventajas: rompe el contrato v2 existente, obliga a mezclar instalación de
idioma con gestión de catálogos de templates y dificulta distinguir validación de
pack, instalación y actualización.

Motivo de descarte: la Spec exige mantener v2 sin cambios y separar el contrato
de pack con comandos propios.

### Copiar catálogos manualmente y validar solo con `cms:language:validate`

Descripción: seguir copiando `es_ES.json` a mano en Core y Base, sin manifiesto
de pack ni herramientas de scaffolding o actualización.

Ventajas: no requiere código nuevo ni documentación de autoría.

Desventajas: no hay versión ni compatibilidad del pack, la validación de Base es
tardía o incompleta, las copias pueden quedar parciales y la reproducibilidad en
CI depende de pasos manuales.

Motivo de descarte: no resuelve el problema de reproducibilidad, completitud y
rollback que motiva este incremento.

## Revisión futura

Condición observable: cuando se proponga habilitar instalación dinámica desde el
backoffice o cuando un nuevo release del CMS cambie claves que afecten al pack
`kitsune-language-es_ES` (publicado como `v0.2.0`) o a nuevos packs.

Evidencia a evaluar: resultado real del workflow de validación del pack contra el
tag compatible, incidencias de actualización por cambios de claves en `en`,
necesidad de catálogos de templates adicionales y requisitos de auditoría,
autorización e integridad de `LOC-08`.
