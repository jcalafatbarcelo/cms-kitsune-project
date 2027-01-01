# SPEC: Packs de idioma independientes con instalación manual

- **Estado:** Completada
- **Perfil:** feature
- **Origen de la planificación:** Decisiones de planificación del 29 de diciembre de 2026 para preparar el idioma `es_ES` del TFM antes de PageBuilder.
- **Spec relacionada:** `docs/specs/SPEC-static-language-foundation.md`, `docs/specs/SPEC-english-only-ui-catalogs.md`, `docs/specs/SPEC-public-localized-routes.md`, `docs/specs/SPEC-backoffice-footer-version.md`
- **ADR relacionado:** `docs/adr/ADR-0008-packs-de-idioma-artefactos-de-datos.md` (a crear en este incremento)

## 1. Objetivo o problema

Definir y soportar packs de idioma como artefactos de datos independientes,
versionados en su propio repositorio e instalables de forma manual mediante
Artisan, sin descarga ni instalación desde el backoffice.

El producto solo distribuye `en`. Para la demo del TFM se necesita `es_ES`
completo y, antes de PageBuilder, una forma fiable de validar, instalar y
actualizar los catálogos de interfaz de un idioma externo sin copiar archivos a
mano ni dejar el backoffice en un estado parcial. El manifiesto de idioma actual
(`schema_version: 2`) solo declara el catálogo Core, no expresa versión ni
compatibilidad del pack y `cms:language:validate` no valida catálogos de
templates. El pack debe quedar completo como artefacto; el CMS solo aporta las
herramientas manuales para instalarlo.

## 2. Contexto y evidencia

- `LanguageManager::install()` acepta un manifiesto JSON local con
  `schema_version: 2` y claves exactas; `catalogs` debe ser
  `{"core": true}`. Resuelve el catálogo Core en
  `Modules/Core/Resources/lang/<locale>.json` y no instala catálogos de
  templates.
- `cms:language:install`, `cms:language:validate`, `cms:language:list`,
  `cms:language:activate`, `cms:language:disable`, `cms:language:set-default` y
  `cms:language:set-url-general` son los comandos manuales vigentes.
- `UiCatalogRepository` valida archivos regulares dentro del directorio
  permitido, JSON UTF-8, límites de 2 MiB y 10.000 claves, claves, valores,
  placeholders y pluralización. `TemplateUiCatalogs` resuelve los catálogos de
  templates en `Templates/<Directorio>/Resources/lang/<locale>.json`.
- `UiCatalogResolver` de Core captura `CatalogValidationException` y aplica el
  fallback `base`/`key` con aviso deduplicado. En cambio, `TemplateUiCatalogs`
  no captura la excepción cuando un catálogo localizado de template existe pero
  está incompleto o inválido: la excepción alcanza
  `AdminPresentation`/`PublicPageResolver` y produce un `503`. Un catálogo
  localizado ausente sí permite el fallback a `en` o a la clave literal; los
  fallos estructurales de manifiesto/hash/Blade o de `en` también producen `503`.
- `docs/developers/ui-catalogs.md` y `.gitignore` confirman que solo `en.json`
  se versiona en el repo principal; los catálogos localizados de Core y Base son
  artefactos de despliegue ignorados por Git.
- `TemplateManifestValidator` valida las claves `en` obligatorias de Base, pero
  no existe un comando de validación de un pack externo ni un scaffold para
  crear uno desde los `en.json` vigentes.
- `CmsVersion` lee `VERSION` en la raíz, que identifica la versión del producto;
  el manifiesto de un pack debe declarar su propia versión y compatibilidad con
  esa versión del producto.
- `docs/architecture/localization-roadmap.md` deja `LOC-08` (paquetes dinámicos
  de idioma) fuera del MVP/TFM. Este incremento no habilita instalación web,
  descarga ni lifecycle online; solo define el artefacto y la instalación manual
  local desde un repositorio independiente.
- La skill `language-pack-authoring` y la guía para autores no existen todavía;
  el índice de skills es `.agents/skills/INDEX.md`.

## 3. Alcance

- Definir el **pack de idioma como directorio de datos** con:
  - `manifest.json` en la raíz con `schema_version: 3`, metadatos del idioma,
    `version` SemVer propio del pack, `requires.cms` de compatibilidad con la
    serie de versión del producto y `catalogs` con `core` y `base`;
  - `catalogs/core/<locale>.json` y `catalogs/base/<locale>.json`, completos
    respecto de los `en.json` vigentes de Core y Base.
- Añadir comandos Artisan manuales y no interactivos:
  - `cms:language:pack:validate {path}`: valida un directorio de pack sin
    escribir archivos ni modificar la base de datos;
  - `cms:language:pack:scaffold {locale} {directory}` con opciones de metadatos:
    crea un pack inicial desde los `en.json` vigentes de Core y Base para
    traducir valores;
  - `cms:language:pack:install {path}`: valida e instala un idioma nuevo de
    forma atómica, desplegando sus catálogos Core y Base y registrando el
    idioma inactivo;
  - `cms:language:pack:update {path}`: valida y sustituye atómicamente los
    catálogos de un idioma ya instalado sin cambiar su registro, estado ni
    defaults.
- Mantener sin cambios el contrato `schema_version: 2` de
  `cms:language:install {manifest}` para instalaciones manuales existentes.
- Ampliar `cms:language:validate {locale?}` para validar también los catálogos
  localizados de templates registrados que estén presentes, sin exigir que un
  idioma o template tenga catálogo localizado para seguir siendo válido.
- Hacer que `TemplateUiCatalogs` trate un catálogo localizado de template
  ausente, incompleto o inválido como ausente y aplique el fallback configurado
  (`en` en modo `base` o clave literal en modo `key`) en lugar de responder
  `503`; los fallos estructurales del template y de su catálogo `en` mantienen el
  `503`.
- Crear la documentación `docs/developers/language-packs.md` con contrato,
  estructura del repo independiente, comandos, actualización y workflow de CI;
  actualizar `docs/administration/languages.md`, `docs/developers/ui-catalogs.md`,
  `docs/architecture/localization-roadmap.md`, `docs/architecture/versioning.md`
  y `README.md`.
- Crear la skill `language-pack-authoring` mediante `skill-creator` y regenerar
  `.agents/skills/INDEX.md`; su flujo debe resolver el tag del CMS compatible en
  GitHub, obtener de ese tag el scaffold/validador y la documentación canónica y
  no dar el trabajo por válido sin la validación verde de ese tag.
- Registrar la decisión de arquitectura en el ADR-0008 mediante `adr-generator`.
- Añadir pruebas automatizadas proporcionales y actualizar `CHANGELOG.md` en una
  nueva sección `Sin publicar`.

### Fuera de alcance

- Instalación dinámica desde el backoffice, descarga remota, subida web,
  marketplace o ejecución de código del pack (`LOC-08`).
- Instalación de catálogos de templates distintos de Base, de módulos con
  catálogos propios o de contenido editorial.
- Traducción del pack `es_ES` y creación del repositorio independiente
  `kitsune-language-es_ES`: realizadas tras liberar `v0.2.0`; el pack está
  publicado como `v0.2.0`, alineado a la serie `0.2` del CMS.
- Nuevas tablas, columnas, migraciones o cambios en tablas de idiomas.
- Cambios en el manifiesto `schema_version: 2`, en rutas públicas, en
  presentaciones o en `composer.json`/`package.json`.
- Cambiar el `503` producido por manifiesto/hash/Blade inválidos, por una
  presentación no resoluble o por un catálogo `en` inválido.
- Dependencias Composer/npm nuevas.

### Alcance diferido

- Repositorio `kitsune-language-es_ES`, su `README.md`, `AGENTS.md` mínimo y su
  workflow de CI real: completado tras el release `0.2.0` como pack `v0.2.0`
  alineado a la serie `0.2` del CMS y validado contra su tag.
- Versionado independiente de módulos o templates y packs para templates
  adicionales; se retomarán cuando exista distribución separada de esos
  artefactos.
- Firma criptográfica, atestación o SBOM específico del pack; se evaluará
  cuando exista distribución pública y un caso de uso de integridad demostrable.

## 4. *Clash check*

- **SDD inicial:** el CMS sigue siendo modular y multiidioma; se refuerza la
  gestión de idiomas con un artefacto de datos independiente sin añadir
  instalación dinámica ni tocar PageBuilder.
- **ADR-0002:** los `UI catalogs` siguen siendo JSON clave-valor con propietario
  `core`/template y validación contractual; el pack solo transporta catálogos
  completos y su manifiesto no crea un formato de traducción distinto.
- **`SPEC-static-language-foundation` y `SPEC-english-only-ui-catalogs`:** se
  mantiene `en` como único catálogo distribuido, el manifiesto v2 y sus comandos
  existentes; se añade un manifiesto v3 y comandos `pack:*` separados.
- **`SPEC-public-localized-routes`:** `locale`, `url_prefix`,
  `is_url_general` y las reglas de familia se conservan sin cambios; el pack
  aporta los mismos campos que el manifiesto v2.
- **`SPEC-backoffice-footer-version`:** `VERSION` y `CmsVersion` son la fuente
  de compatibilidad del producto; el pack declara su propia `version` y
  `requires.cms` sin introducir `version` en manifiestos de dependencias.
- **`SPEC-template-presentation-resolution-foundation`:** se conserva el `503`
  para manifiesto/hash/Blade inválidos, presentación no resoluble o `en` inválido;
  un catálogo localizado de template ausente, incompleto o inválido se trata como
  ausente para aplicar el fallback ya documentado en `docs/developers/ui-catalogs.md`.
- **`docs/architecture/localization-roadmap.md`:** `LOC-08` dinámico sigue fuera
  del MVP/TFM; este incremento documenta la distribución manual local como paso
  previo y no cambia el estado de `LOC-08`.
- **`docs/architecture/versioning.md`:** encaja con la fila de packs de idioma;
  se actualiza para reflejar el manifiesto v3 y la compatibilidad explícita.
- **Seguridad de dependencias:** sin dependencias nuevas; se reutiliza la
  validación existente de catálogos y `CmsVersion` para compatibilidad.
- Sin conflictos con Specs o ADR vigentes.

## 5. Requisitos y bloques técnicos aplicables

### 5.1 Manifiesto de pack (`schema_version: 3`)

El manifiesto es `manifest.json` en la raíz del directorio del pack y contiene
exactamente estas claves:

```json
{
    "schema_version": 3,
    "locale": "es_ES",
    "url_prefix": "es-es",
    "is_url_general": false,
    "name": "Spanish (Spain)",
    "native_name": "Español (España)",
    "text_direction": "ltr",
    "version": "0.2.0",
    "requires": {
        "cms": "0.2"
    },
    "catalogs": {
        "core": true,
        "base": true
    }
}
```

- `schema_version` debe ser exactamente `3`; cualquier otra versión o clave
  desconocida se rechaza.
- `locale`, `url_prefix`, `is_url_general`, `name`, `native_name` y
  `text_direction` aplican las mismas reglas que el manifiesto v2:
  `locale` canónico CMS, `url_prefix` `xx` o `xx-xx`, nombres no vacíos de hasta
  100 caracteres sin controles, dirección `ltr` o `rtl`.
- `locale` no puede ser `en`: el idioma base y sus catálogos `en.json` son
  reservados del producto y ninguna operación de pack puede validar, crear,
  instalar ni actualizar un pack con locale `en`.
- `version` es la versión SemVer del pack en formato `X.Y.Z` sin prefijo `v`,
  sin ceros a la izquierda y sin pre-release/build metadata, igual que el formato
  aceptado para `VERSION`. Su `MAJOR.MINOR` debe coincidir con `requires.cms`: el
  pack se alinea a la serie del CMS y usa el parche `Z` para correcciones de
  traducción, validación o metadatos dentro de la misma serie. El validador
  rechaza cualquier desalineación.
- `requires` es un objeto con exactamente la clave `cms`; su valor es la serie
  `X.Y` de versiones del producto con las que el pack es compatible. El
  validador comprueba que la serie coincide con `major.minor` de
  `CmsVersion::current()`. Si `VERSION` falta o no es válido, se rechaza la
  operación con un mensaje accionable. La compatibilidad no usa rangos
  arbitrarios ni una librería SemVer adicional.
- `requires.cms` solo controla las operaciones sobre el pack (`pack:validate`,
  `pack:install` y `pack:update`). No se persiste en `languages` ni desinstala,
  desactiva o invalida un idioma ya instalado: sus catálogos permanecen hasta que
  un `pack:update` compatible los sustituya. Si el nuevo release del CMS añade
  claves y los catálogos instalados quedan incompletos, el render degrada al
  fallback `base`/`key` sin `503` y `cms:language:validate` lo detecta hasta
  actualizar el pack.
- `catalogs` debe declarar exactamente `core: true` y `base: true`; ambos
  catálogos son obligatorios para que el pack sea instalable en una instalación
  con el template Base.

### 5.2 Estructura y validación del directorio de pack

```text
<pack>/
├── manifest.json
└── catalogs/
    ├── core/<locale>.json
    └── base/<locale>.json
```

- El directorio del pack debe ser un directorio real y accesible; el manifiesto
  y los catálogos deben ser archivos regulares dentro del pack, sin enlaces
  simbólicos ni rutas que escapen del directorio raíz del pack.
- El manifiesto no supera 64 KiB y los catálogos no superan 2 MiB ni 10.000
  claves. Se rechazan JSON inválido, UTF-8 inválido, objetos planos incorrectos,
  claves inválidas o ajenas y valores no string.
- Cada catálogo se valida contra el `en.json` vigente de su propietario (Core en
  `Modules/Core/Resources/lang/en.json`; Base en el directorio registrado del
  template Base) usando las mismas reglas de claves exactas, placeholders,
  pluralización y límites de `UiCatalogRepository`. Las claves ausentes o
  sobrantes, placeholders incompatibles y valores inválidos producen errores
  accionables con propietario y clave.
- Los packs son datos: no se admiten archivos PHP, scripts, ejecutables ni
  rutas aportadas por el manifiesto fuera de las convenciones de
  `catalogs/core/<locale>.json` y `catalogs/base/<locale>.json`.

### 5.3 Comandos Artisan manuales

Todos los comandos son no interactivos, devuelven `0` en éxito y distinto de
`0` con mensaje accionable en errores de validación, compatibilidad, estado o
escritura.

- `cms:language:pack:validate {path}`: valida manifiesto, compatibilidad,
  estructura y catálogos del directorio. No escribe archivos ni modifica la base
  de datos. Debe funcionar sobre un pack no instalado.
- `cms:language:pack:scaffold {locale} {directory}` con opciones
  `--url-prefix=`, `--name=`, `--native-name=` obligatorias y
  `--text-direction=ltr` opcional:
  - crea `directorio` si no existe o falla si existe con contenido; nunca
    sobrescribe ni enlaza archivos existentes;
  - escribe `manifest.json` con `schema_version: 3`, `version` igual a la serie
    `X.Y` derivada de `major.minor` de `CmsVersion::current()` seguida de `.0`,
    `requires.cms` con esa misma serie, `is_url_general: false` y `catalogs` Core
    y Base;
  - copia los `en.json` vigentes de Core y Base al pack con el locale indicado,
    conservando todas las claves y valores para que el autor traduzca los
    valores sin inventar claves;
  - valida el resultado antes de terminar; si falla, no deja un pack parcial.
- `cms:language:pack:install {path}`:
  - valida el pack; rechaza si el locale ya está instalado o si `url_prefix`
    está ocupado;
  - despliega `catalogs/core/<locale>.json` en
    `Modules/Core/Resources/lang/<locale>.json` y
    `catalogs/base/<locale>.json` en
    `Templates/Base/Resources/lang/<locale>.json`;
  - registra el idioma como inactivo con los metadatos del manifiesto y emite
    `LanguageInstalled`, igual que la instalación manual v2;
  - si falla la validación, no cambia archivos ni base de datos; si falla una
    escritura o el registro, restaura los catálogos previos y no deja el idioma
    registrado sin catálogos ni catálogos nuevos sin registro.
- `cms:language:pack:update {path}`:
  - exige que el locale del manifiesto esté ya instalado y que los metadatos
    del idioma (`locale`, `url_prefix`, `is_url_general`, `name`, `native_name`,
    `text_direction`) coincidan con el registro existente; si difieren, se
    rechaza sin escribir y se indica qué metadatos no coinciden;
  - valida y sustituye atómicamente los catálogos Core y Base del pack en las
    rutas convencionales, conservando el registro, el estado activo/inactivo,
    los predeterminados y la marca de URL general;
  - si falla la validación o la sustitución, restaura los catálogos anteriores
    y no deja archivos parciales.
- `cms:language:install {manifest}` con `schema_version: 2` sigue aceptando su
  formato y comportamiento actuales; `cms:language:validate` sigue validando
  Core para todos los idiomas instalados y, además, valida los catálogos
  localizados de templates registrados que existan para el locale (un catálogo
  de template ausente sigue siendo válido; uno presente incompleto o inválido
  hace fallar el comando y se informa del propietario).

### 5.4 Degradación de catálogos localizados de templates

- La ausencia del archivo localizado de un template ya devuelve ausencia de línea
  y permite el fallback documentado. Este incremento iguala el tratamiento de un
  catálogo localizado **presente pero inválido o incompleto**: se trata como
  ausente, sin propagar `CatalogValidationException` al render. En ambos casos
  (ausente, incompleto o inválido) se registra el aviso deduplicado descrito
  abajo.
- Orden efectivo para una clave de template, por propietario (primero el
  template efectivo y después el de presentación):
  override válido del locale -> catálogo localizado del propietario -> `en` del
  propietario en modo `base` y cuando el locale no sea `en` -> siguiente
  propietario -> clave literal en modo `key`. Un catálogo localizado inválido se
  salta como si no existiera ese archivo.
- `TemplateUiCatalogs` registra un aviso deduplicado por instancia con
  propietario, locale y motivo acotado; no registra valores traducidos ni
  contenido completo del catálogo.
- Se mantiene el `503` cuando falla la configuración estructural del template o
  su catálogo `en`: manifiesto ausente/inválido, hash no coincidente, presentación
  no resoluble, Blade inválido, `en.json` inválido o clave obligatoria ausente en
  `en`. El fallback solo cubre catálogos localizados (`locale !== 'en'`).
- `cms:language:validate` sigue fallando si un catálogo de template presente está
  incompleto o inválido; la herramienta informa del problema para actualizar el
  pack, mientras el render degrada sin `503`.

### 5.5 Datos, API, módulos y seguridad

- **Datos/E-R:** no aplica; no hay tablas, columnas, migraciones, backfill ni
  rollback de esquema. Se reutilizan `languages` y `language_settings`.
- **API/HTTP:** no aplica; no se añaden rutas HTTP, endpoints, permisos ni
  controladores web. La superficie nueva es exclusivamente Artisan local.
- **Módulos Laravel:** la lógica de manifests y packs vive en `Modules/Core`
  junto a `Language` y `Localization`; los comandos se registran en Core. No se
  añade un módulo nuevo ni dependencias entre módulos.
- **PageBuilder JSON:** no aplica; no hay schema, campos traducibles ni
  renderizado PageBuilder.
- **Vue 3:** no aplica; no hay interfaz de cliente.
- **Seguridad:** los packs son datos sin ejecución; se rechazan enlaces
  simbólicos, rutas fuera de raíz, tamaños excesivos, JSON malformado y
  contenido inválido antes de escribir. No se aceptan rutas de catálogo
  arbitrarias desde el manifiesto. Las escrituras usan staging/renombrado y
  copias de seguridad para restaurar ante fallo. Sin secretos, permisos nuevos
  ni descarga de red desde el CMS.
- **Compatibilidad:** los idiomas instalados previamente con manifiesto v2 y sin
  catálogos de templates siguen siendo válidos; los catálogos Core y Base
  instalados por el pack están ignorados por Git y se despliegan en las rutas
  convencionales existentes.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- Pruebas unitarias/integración del manifiesto v3: claves exactas, schema
  desconocido, metadatos inválidos, `version` SemVer inválida, `requires.cms`
  mal formado, incompatible o con `VERSION` `unknown`, `catalogs` incompleto y
  claves desconocidas.
- Pruebas de seguridad de pack: archivo faltante, enlace simbólico, ruta fuera
  de raíz, manifiesto o catálogo demasiado grande, JSON inválido y catálogo
  incompleto/sobrante con error accionable.
- Pruebas de `cms:language:pack:validate` sobre pack válido, incompleto e
  incompatible, comprobando que no modifica archivos ni base de datos.
- Pruebas de `cms:language:pack:scaffold`: pack generado válido para Core y
  Base, metadatos y `requires` correctos, rechazo de directorio existente con
  contenido o enlace y ausencia de sobrescrituras.
- Pruebas de `cms:language:pack:install`: idioma nuevo inactivo, catálogos
  copiados y evento emitido; rechazo de locale duplicado y `url_prefix`
  ocupado; fallo de validación sin cambios; restauración ante fallo de
  escritura/registro cuando sea simulable.
- Pruebas de `cms:language:pack:update`: catálogos sustituidos conservando
  estado activo, defaults y URL general; rechazo de locale no instalado,
  metadatos divergentes y pack incompatible sin modificar el idioma ni sus
  catálogos existentes; restauración de catálogos previos ante fallo.
- Pruebas de regresión del manifiesto v2 y de `cms:language:install` actuales,
  y de `cms:language:validate` con catálogo de template presente completo,
  presente incompleto y ausente.
- Pruebas de fallback de `TemplateUiCatalogs` y HTTP: catálogo Base localizado
  ausente, incompleto e inválido responden `200` mostrando `en` en modo `base` y
  la clave literal en modo `key`, con aviso deduplicado; overrides válidos siguen
  aplicándose antes; manifiesto/hash/Blade o `en` inválidos mantienen `503`; el
  frontend público también degrada sin `503`.
- Pruebas de la validación de manifiesto Base con las claves del footer ya
  existentes siguen en verde; suite afectada, `composer lint` y build frontend
  sin regresiones.
- Documentación y skill: `skill-creator` valida la skill y regenera el índice;
  `docs/developers/language-packs.md` contiene el contrato, ejemplo de
  manifiesto v3, estructura del repo, comandos, workflow de CI y bootstrap de
  `AGENTS.md`; `docs/architecture/localization-roadmap.md` aclara que el pack
  manual local no es `LOC-08` dinámico. Revisión semántica de enlaces relativos
  y del diff.

### Riesgos aceptados

- La instalación manual requiere acceso Artisan y permisos de escritura del
  operador sobre `Modules/Core/Resources/lang` y
  `Templates/Base/Resources/lang`; es el modelo de despliegue local acordado y
  no se abre superficie web.
- Un pack puede quedar desactualizado respecto a un release futuro del CMS; el
  validador y el `requires.cms` lo detectan al actualizar o validar contra el
  nuevo tag, y el workflow de CI del repo del pack debe ejecutar esa validación.
- El repo `kitsune-language-es_ES` está publicado como `v0.2.0` con CI activa;
  mantener la alineación `X.Y` con el CMS y revalidar sus cambios contra el tag
  compatible sigue siendo responsabilidad del flujo de autoría del pack.

### Deuda técnica

- No aplica. La reutilización de `UiCatalogRepository` y `CmsVersion` evita
  duplicar reglas de catálogo o compatibilidad; no se introduce una librería
  SemVer nueva para la serie `X.Y` de compatibilidad del pack.

## 7. Criterios de aceptación

- **CA-01:** existe un contrato documentado de pack `schema_version: 3` con
  `manifest.json` en raíz y catálogos `catalogs/core/<locale>.json` y
  `catalogs/base/<locale>.json`; el manifiesto declara versión SemVer del pack,
  `requires.cms` como serie `X.Y` y `catalogs` Core y Base obligatorios.
- **CA-02:** la validación rechaza manifiestos con schema o claves incorrectas,
  metadatos inválidos, `locale` `en` reservado, versión inválida, `version`
  desalineada con `requires.cms` o `requires.cms` incompatible con
  `CmsVersion::current()`; acepta un manifiesto v3 válido y compatible.
- **CA-03:** la validación rechaza packs con archivos faltantes, enlaces
  simbólicos, rutas fuera de la raíz, tamaños excesivos o catálogos incompletos,
  sobrantes o con placeholders/pluralización incompatibles, con errores que
  identifican propietario y clave.
- **CA-04:** `cms:language:pack:validate {path}` devuelve éxito con un pack
  válido y fallo accionable con uno inválido, sin modificar archivos ni base de
  datos.
- **CA-05:** `cms:language:pack:scaffold` crea un pack válido con catálogos Core
  y Base copiados de los `en.json` vigentes, `version` igual a la serie `X.Y` del
  `VERSION` actual seguida de `.0`, `requires.cms` acorde a esa serie y metadatos
  suministrados; no sobrescribe un directorio con contenido ni deja restos ante
  fallo.
- **CA-06:** `cms:language:pack:install` valida e instala un locale nuevo como
  inactivo, despliega ambos catálogos y emite `LanguageInstalled`; rechaza
  duplicados y conflictos sin cambios; un fallo deja archivos y registro en el
  estado previo.
- **CA-07:** `cms:language:pack:update` sustituye atómicamente los catálogos de
  un idioma instalado conservando su registro, estado, defaults y URL general;
  rechaza locale no instalado o metadatos divergentes y restaura los catálogos
  anteriores ante fallo.
- **CA-08:** `cms:language:install` y el manifiesto `schema_version: 2` mantienen
  su comportamiento actual; `cms:language:validate` valida Core y los catálogos
  localizados de templates presentes, aceptando su ausencia y fallando si están
  incompletos o inválidos.
- **CA-09:** en el render de backoffice y público, un catálogo localizado de
  template ausente, incompleto o inválido se comporta como ausente: responde
  correctamente y muestra `en` en modo `base` o la clave literal en modo `key`,
  con aviso deduplicado y sin `503`; manifiesto/hash/Blade o `en` inválidos
  mantienen `503`; overrides válidos conservan su precedencia.
- **CA-10:** existen `docs/developers/language-packs.md`, actualizaciones de
  `docs/administration/languages.md`, `docs/developers/ui-catalogs.md`,
  `docs/architecture/localization-roadmap.md`, `docs/architecture/versioning.md`
  y `README.md`; el ADR-0008 registra la decisión y la entrada correspondiente
  de `CHANGELOG.md` está en la sección `Sin publicar`.
- **CA-11:** la skill `language-pack-authoring` existe, pasa las validaciones de
  `skill-creator`, está indexada en `.agents/skills/INDEX.md` y describe el
  flujo autónomo de resolver el tag compatible del CMS en GitHub, obtener de ese
  tag el scaffold/validador y no finalizar sin validación verde.
- **CA-12:** no se añaden dependencias Composer/npm, migraciones, rutas HTTP ni
  cambios en `composer.json`/`package.json`; el conjunto de pruebas enfocadas,
  la suite afectada, `composer lint` y el build frontend quedan en verde.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Manifiesto de pack ambiguo o incompleto | Unitaria/integración | Parser/validador v3 acepta contrato exacto y rechaza variantes | `docs/developers/language-packs.md` y ADR-0008 |
| CA-02 | Incompatibilidad con el producto o versión inválida | Unitaria/integración | Casos compatibles, incompatibles, `VERSION` `unknown` y SemVer inválida | `docs/architecture/versioning.md` |
| CA-03 | Pack malicioso, incompleto o con rutas inseguras | Integración/seguridad | Matriz de archivos, enlaces, límites, claves y placeholders rechazados | `docs/developers/language-packs.md` |
| CA-04 | Validación con efectos laterales | Artisan/feature | Comando verde y rojo, snapshot de archivos/BD sin cambios | `docs/administration/languages.md` |
| CA-05 | Scaffold que sobrescribe o genera pack incompleto | Integración/Artisan | Pack generado validado; directorio existente rechazado | `docs/developers/language-packs.md` |
| CA-06 | Instalación parcial o registro huérfano | Integración/Artisan | Idioma inactivo, archivos, evento y rollback ante fallo | `docs/administration/languages.md` |
| CA-07 | Actualización destructiva o pérdida de estado | Integración/Artisan | Catálogos nuevos, metadatos intactos, rollback probado | `docs/developers/language-packs.md` |
| CA-08 | Regresión de instalación v2 o validación de templates | Regresión/feature | Suite de idiomas y templates existente y nueva en verde | `docs/administration/languages.md` y `docs/developers/ui-catalogs.md` |
| CA-09 | Pack desactualizado o catálogo localizado inválido tumba el render con `503` | Unit/integración/HTTP | Fallback a `en` o clave en modos `base`/`key`, aviso deduplicado y `503` conservado para fallos estructurales | `docs/developers/ui-catalogs.md` |
| CA-10 | Documentación desactualizada o decisión sin ADR | Revisión documental/ADR | Archivos actualizados, enlaces válidos y ADR validado | `docs/`, `README.md`, `CHANGELOG.md` |
| CA-11 | Skill sin contrato o que no fija versión del CMS | Validación `skill-creator`/revisión | Skill e índice generados y flujo de tag documentado | `.agents/skills/INDEX.md` |
| CA-12 | Regresión técnica o dependencia añadida | Suite/calidad | Suite, Pint, build y diff de manifiestos sin cambios | No aplica: sin cambio funcional fuera de la Spec |

## 9. Plan de implementación

1. Crear el ADR-0008 con `adr-generator` y documentar el contrato de pack y el
   repositorio independiente en `docs/developers/language-packs.md`.
2. Definir los datos/validadores compartidos del manifiesto v3 y la estructura
   del pack con pruebas unitarias en rojo y verdes; implementar
   `cms:language:pack:validate` y verificar ausencia de efectos laterales.
3. Implementar `cms:language:pack:scaffold` y sus pruebas de generación y
   seguridad de destino.
4. Implementar la instalación/actualización atómica de catálogos y registro
   (`pack:install`, `pack:update`) con pruebas de éxito, rechazo y rollback;
   ampliar `cms:language:validate` para catálogos de templates presentes.
5. Igualar `TemplateUiCatalogs` al fallback de Core para catálogos localizados
   de template ausentes, incompletos o inválidos, manteniendo `503` para fallos
   estructurales y de `en`; añadir pruebas unitarias, HTTP de backoffice y
   frontend público.
6. Crear la skill `language-pack-authoring` con `skill-creator`, regenerar el
   índice y actualizar roadmap, administración, versión, README y `CHANGELOG`.
7. Ejecutar pruebas enfocadas y suite afectada, `composer lint`, build frontend
   y revisar el diff completo.

## 10. Decisiones abiertas

- No aplica.
