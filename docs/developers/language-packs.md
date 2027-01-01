# Packs de idioma

## Disponibilidad y alcance

El CMS dispone de un contrato de pack de idioma independiente (`schema_version: 3`)
y de comandos Artisan manuales para validarlo, generarlo, instalarlo y
actualizarlo en local. El producto sigue distribuyendo solo `en`; los catálogos
localizados de Core y del template Base son artefactos de despliegue ignorados
por Git.

La instalación es exclusivamente local y manual: requiere acceso Artisan y
permisos de escritura sobre `Modules/Core/Resources/lang` y
`Templates/Base/Resources/lang`. No existe descarga remota, subida web,
instalación desde el backoffice ni ejecución de código del pack; ese lifecycle
dinámico es `LOC-08` y permanece fuera del MVP/TFM.

El repositorio independiente de referencia es
[`kitsune-language-es_ES`](https://github.com/jcalafatbarcelo/kitsune-language-es_ES),
con versión `v0.2.0` alineada a la serie `0.2` del CMS (`requires.cms: "0.2"`),
catálogos completos de Core y Base y workflow de validación activo. Este
documento define el contrato y el flujo que siguen el pack de referencia y
cualquier pack independiente.

La decisión arquitectónica está registrada en el
[ADR-0008](../adr/ADR-0008-packs-de-idioma-artefactos-de-datos.md).

## Contrato del pack

Un pack es un directorio de datos con esta estructura:

```text
<pack>/
├── manifest.json
└── catalogs/
    ├── core/<locale>.json
    └── base/<locale>.json
```

- `manifest.json` es el manifiesto del pack; no supera 64 KiB.
- `catalogs/core/<locale>.json` es el catálogo completo de Core para el locale.
- `catalogs/base/<locale>.json` es el catálogo completo del template Base para el
  locale.
- Cada catálogo no supera 2 MiB ni 10.000 claves y replica exactamente las claves
  del `en.json` vigente de su propietario. Debe respetar las mismas reglas de
  claves, valores, placeholders y pluralización que
  [los UI catalogs](ui-catalogs.md).
- El pack no admite archivos PHP, scripts ni ejecutables, enlaces simbólicos ni
  rutas que escapen de su directorio raíz. Solo se permiten extensiones de datos,
  documentación y CI (`json`, `md`, `markdown`, `yml`, `yaml`, `txt`) y nombres
  sin extensión acotados (`LICENSE`, `LICENCE`, `COPYING`, `NOTICE`, `AUTHORS`,
  `CONTRIBUTORS`, `CODEOWNERS`, `.gitignore`, `.gitattributes`); también se
  rechazan bits de ejecución POSIX. El manifiesto no puede declarar rutas de
  catálogo arbitrarias.

### Manifiesto `schema_version: 3`

El manifiesto contiene exactamente estas claves:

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

Reglas:

- `schema_version` es exactamente `3`; cualquier otra versión o clave
  desconocida se rechaza.
- `locale`, `url_prefix`, `is_url_general`, `name`, `native_name` y
  `text_direction` aplican las mismas reglas que el manifiesto v2: locale
  canónico CMS, `url_prefix` `xx` o `xx-xx`, nombres no vacíos de hasta 100
  caracteres sin controles y dirección `ltr` o `rtl`. El locale base `en` está
  reservado y se rechaza en `pack:validate`, `pack:scaffold`, `pack:install` y
  `pack:update`; un pack nunca puede sustituir los `en.json` canónicos de Core o
  Base.
- `version` es la versión SemVer del pack en formato `X.Y.Z`, sin prefijo `v`,
  sin ceros a la izquierda y sin pre-release ni build metadata, igual que el
  formato de [`VERSION`](../architecture/versioning.md). Su `MAJOR.MINOR` debe
  coincidir con `requires.cms`: el pack se alinea a la serie del CMS (`0.2.x` del
  CMS con `0.2.z` del pack) y usa el parche `Z` para correcciones de traducción,
  validación o metadatos dentro de la misma serie.
- `requires.cms` es la serie `X.Y` de versiones del CMS con las que el pack es
  compatible. El validador exige que coincida con `major.minor` de
  `CmsVersion::current()` leído desde `VERSION` y que `version` comparta esa misma
  serie; si `VERSION` falta o no es válido, la operación se rechaza con un mensaje
  accionable. No se admiten rangos arbitrarios ni una librería SemVer adicional.
- `catalogs` declara obligatoriamente `core: true` y `base: true`.

`requires.cms` solo controla `cms:language:pack:validate`,
`cms:language:pack:install` y `cms:language:pack:update`. No se persiste en
`languages` ni invalida, desinstala o desactiva un idioma ya instalado. Si un
release futuro del CMS añade claves y los catálogos instalados quedan
incompletos, el render degrada al fallback `base`/`key` sin `503` y
`cms:language:validate` lo detecta hasta que se actualice el pack.

El manifiesto v2 (`schema_version: 2`) y `cms:language:install {manifest}` se
mantienen sin cambios para instalaciones manuales existentes. Los packs v3 usan
los comandos `cms:language:pack:*`.

## Comandos Artisan

Todos los comandos son no interactivos, devuelven `0` en éxito y un código
distinto de `0` con mensaje accionable en errores de validación, compatibilidad,
estado o escritura.

### Validar un pack

```shell
php artisan cms:language:pack:validate /ruta/segura/al/pack
```

Valida manifiesto, compatibilidad con `VERSION`, estructura, archivos, límites y
catálogos contra los `en.json` vigentes de Core y Base. No escribe archivos ni
modifica la base de datos y funciona sobre un pack no instalado. La resolución
del `en.json` de Base usa el directorio del template Base registrado, por lo que
la base de datos debe tener las migraciones aplicadas; el comando no altera su
contenido.

### Generar un pack inicial

```shell
php artisan cms:language:pack:scaffold es_ES /ruta/segura/es_ES-pack \
  --url-prefix=es-es \
  --name="Spanish (Spain)" \
  --native-name="Español (España)"
```

`--url-prefix=`, `--name=` y `--native-name=` son obligatorias;
`--text-direction=ltr` es opcional y admite `ltr` o `rtl`.

El comando:

- crea el directorio si no existe y falla si existe con contenido, si es un
  archivo o si es un enlace simbólico; un directorio existente vacío es válido;
- escribe `manifest.json` con `schema_version: 3`, `version` igual a la serie
  `X.Y` derivada de `VERSION` seguida de `.0`, `requires.cms` con esa misma serie,
  `is_url_general: false` y catálogos Core y Base;
- copia los `en.json` vigentes de Core y Base con el locale indicado para que el
  autor traduzca los valores sin inventar claves;
- valida el resultado antes de moverlo al destino; si falla, no deja un pack
  parcial ni sobrescribe archivos existentes.

### Instalar un pack

```shell
php artisan cms:language:pack:install /ruta/segura/es_ES-pack
php artisan cms:language:validate es_ES
```

La instalación valida el pack y rechaza el locale si ya está instalado o si su
`url_prefix` está ocupado. Despliega `catalogs/core/<locale>.json` en
`Modules/Core/Resources/lang/<locale>.json` y `catalogs/base/<locale>.json` en
`Templates/Base/Resources/lang/<locale>.json`, registra el idioma como inactivo
con los metadatos del manifiesto y emite `LanguageInstalled`, igual que la
instalación manual v2.

Si falla la validación, no cambia archivos ni base de datos. Si falla una
escritura o el registro, restaura los catálogos previos y no deja el idioma
registrado sin catálogos ni catálogos nuevos sin registro. Tras instalarlo,
actívelo y configure predeterminados según
[Administración de idiomas](../administration/languages.md).

### Actualizar un pack

```shell
php artisan cms:language:pack:update /ruta/segura/es_ES-pack
php artisan cms:language:validate es_ES
```

La actualización exige que el locale del manifiesto ya esté instalado y que los
metadatos (`locale`, `url_prefix`, `is_url_general`, `name`, `native_name` y
`text_direction`) coincidan con el registro existente. Si difieren, se rechaza
sin escribir indicando qué campos no coinciden.

Si todo es válido, sustituye atómicamente los catálogos Core y Base en las rutas
convencionales conservando el registro, el estado activo/inactivo, los
predeterminados y la marca de URL general. Ante fallo de validación o de
sustitución restaura los catálogos anteriores y no deja archivos parciales. La
actualización no emite `LanguageInstalled`.

Las operaciones de instalación y actualización, desde la captura previa hasta
completar la escritura, la transacción/commit y el rollback, y las peticiones HTTP
del backoffice y del frontend público mantienen un lock de fichero entre procesos
compartido/exclusivo (`flock`): escritura exclusiva para packs y lectura
compartida durante toda la petición. Así un lector nunca observa Core nuevo con
Base viejo ni etiquetas mezcladas durante una sustitución, y cualquier fallo
libera el lock en `finally`.

El middleware global cubre respuestas síncronas de backoffice y frontend público,
pero no mantiene el lock hasta después de devolver una respuesta diferida o
`StreamedResponse` ni durante renderizados de excepciones fuera del pipeline. No
existen respuestas streaming actuales que lean catálogos; cualquier respuesta
diferida futura que los lea durante su render debe envolver ese render en el
lock compartido (`LanguagePackLock::shared()`) o ampliar el middleware para
cubrir su ciclo de vida.

## Estructura del repositorio independiente

El pack se versiona en su propio repositorio, por ejemplo
`kitsune-language-es_ES`. El directorio que se pasa a los comandos es la raíz del
repositorio con `manifest.json` y `catalogs/`; los archivos auxiliares de
documentación y CI no forman parte del contrato de datos:

```text
kitsune-language-es_ES/
├── manifest.json
├── catalogs/
│   ├── core/es_ES.json
│   └── base/es_ES.json
├── .github/workflows/validate.yml
├── AGENTS.md
├── README.md
└── LICENSE
```

- El repositorio contiene datos, documentación y configuración de CI; no debe
  incluir archivos PHP, scripts ni ejecutables. El validador rechaza esas
  extensiones y cualquier archivo fuera de la allowlist dentro del pack,
  incluidos los metadatos `.git`; para validar un checkout local debe usarse una
  exportación sin `.git` (del working tree, o `git archive` si no hay cambios sin
  commit) o un directorio limpio.
- Los catálogos deben mantenerse completos respecto al `en.json` del tag
  compatible del CMS, que es el inventario canónico de claves: conservar las
  traducciones de claves sin cambios, añadir las claves nuevas definidas por ese
  tag y eliminar las que ese tag ya no define, sin inventar claves fuera de él.
- Cada cambio de traducciones o metadatos debe validarse contra el tag exacto del
  CMS compatible antes de publicarse. Un cambio de claves en el CMS exige
  actualizar el pack y su `requires.cms` cuando cambie la serie compatible.

### Workflow de CI del pack

El repositorio `kitsune-language-es_ES` incluye este workflow en
`.github/workflows/validate.yml`; se reproduce aquí como contrato para cualquier
pack independiente. El checkout del pack se aísla en el subdirectorio `pack` y
el del CMS en `cms`, de modo que el validador solo recorre el subdirectorio del
pack y nunca inspecciona el código o las dependencias del CMS. Resuelve el tag
del CMS compatible con `requires.cms`, usa el validador de ese tag exacto y no
considera válido el pack si la resolución del tag o la validación fallan:

```yaml
name: Validate language pack

on:
  push:
  pull_request:

permissions:
  contents: read

jobs:
  validate:
    runs-on: ubuntu-latest
    steps:
      - name: Checkout pack
        uses: actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1
        with:
          path: pack

      - name: Export pack data without Git metadata
        run: rm -rf pack/.git

      - name: Resolve compatible CMS tag
        id: cms-tag
        run: |
          series=$(jq -r '.requires.cms' pack/manifest.json)
          test -n "$series"
          tag=$(git ls-remote --tags https://github.com/jcalafatbarcelo/cms-kitsune-project.git "refs/tags/v${series}.*" \
            | sed 's#.*refs/tags/##' | grep -Ev '\^\{\}$' | sort -V | tail -n1)
          test -n "$tag"
          echo "tag=$tag" >> "$GITHUB_OUTPUT"

      - name: Checkout compatible CMS
        uses: actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1
        with:
          repository: jcalafatbarcelo/cms-kitsune-project
          ref: ${{ steps.cms-tag.outputs.tag }}
          path: cms

      - name: Setup PHP
        uses: shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a # 2.41.0
        with:
          php-version: "8.5"
          tools: composer:v2

      - name: Install CMS dependencies
        working-directory: cms
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Prepare CMS database
        working-directory: cms
        run: |
          cp .env.example .env
          touch database/database.sqlite
          php artisan key:generate --ansi
          php artisan migrate --force --ansi

      - name: Validate pack with compatible CMS tag
        working-directory: cms
        run: php artisan cms:language:pack:validate "$GITHUB_WORKSPACE/pack"
```

### Bootstrap mínimo de `AGENTS.md`

El repositorio del pack deberá incluir un `AGENTS.md` mínimo con este contenido
adaptado a su locale, sin duplicar las reglas del CMS:

```markdown
# AGENTS.md - Pack de idioma <locale>

## Alcance

Este repositorio contiene el pack de idioma `<locale>` para CMS Kitsune: manifiesto
`schema_version: 3` y catálogos completos de Core y Base. No contiene código de
aplicación ni scripts ejecutables.

## Fuentes de verdad

- `manifest.json` y `catalogs/core/<locale>.json`, `catalogs/base/<locale>.json`.
- Contrato canónico: `docs/developers/language-packs.md` del CMS compatible
  indicado en `requires.cms`.
- `en.json` del tag compatible del CMS como inventario de claves.

## Reglas

- Usar el `en.json` del tag compatible como inventario canónico: conservar
  traducciones de claves sin cambios, añadir claves nuevas del tag y eliminar
  las que el tag ya no define; no inventar claves fuera de él.
- Mantener placeholders y pluralización compatibles con `en`.
- Mantener `version` alineada con `requires.cms`: mismo `MAJOR.MINOR` que la serie
  del CMS y subida del parche `Z` para correcciones dentro de la serie; cambiar
  `requires.cms` solo al pasar a una nueva serie del CMS.
- No añadir archivos PHP, scripts, ejecutables, enlaces simbólicos ni metadatos
  `.git`.
- Validar una exportación sin `.git` con el scaffold/validador y la documentación
  del tag exacto del CMS compatible; no finalizar sin validación verde.
- Si falla la red o no existe el tag compatible, detenerse y comunicarlo.
```

## Flujo de autoría

1. Leer `manifest.json` y el `en.json` del CMS compatible con `requires.cms`.
2. Obtener el tag exacto del CMS compatible y usar su `cms:language:pack:validate`,
   `cms:language:pack:scaffold` y documentación canónica; no mezclar versiones.
3. Sincronizar el inventario de claves con el `en.json` del tag: conservar las
   traducciones de claves sin cambios, traducir las claves nuevas definidas por
   ese tag y eliminar las que ya no define; mantener placeholders, pluralización,
   `version` alineada con `requires.cms` y metadatos coherentes.
4. Exportar el pack sin `.git` y ejecutar la validación contra ese mismo tag. Si
   falla, corregir y repetir; no cerrar el trabajo sin validación verde.

La skill `language-pack-authoring` del catálogo de skills del proyecto concreta
este flujo autónomo, incluida la resolución del tag en GitHub y el requisito de
detenerse ante fallo de red o tag inexistente.
