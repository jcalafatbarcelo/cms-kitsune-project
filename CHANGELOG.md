# Registro de cambios

Todos los cambios notables de este proyecto se documentarán en este archivo.

El formato está basado en [Keep a Changelog 1.1.0](https://keepachangelog.com/es-ES/1.1.0/).

## [Sin publicar]

### Modificado

- Packs de idioma alineados a la serie `X.Y` del CMS: `version` del manifiesto
  comparte `MAJOR.MINOR` con `requires.cms` (parche `Z` para correcciones dentro
  de la serie), `cms:language:pack:scaffold` genera `X.Y.0` a partir de `VERSION`
  y el validador rechaza manifiestos desalineados.

## [0.2.0] - 2026-12-31

### Añadido

- Packs de idioma manuales locales con manifiesto `schema_version: 3`
  (`docs/developers/language-packs.md`, ADR-0008): `version` SemVer del pack,
  `requires.cms` compatible con la serie de `CmsVersion::current()` y catálogos
  completos `catalogs/core/<locale>.json` y `catalogs/base/<locale>.json`
  validados contra los `en.json` vigentes de Core y Base con `UiCatalogRepository`
  y sin archivos ejecutables, enlaces simbólicos ni rutas fuera de raíz. Añade
  los comandos Artisan no interactivos `cms:language:pack:validate`,
  `cms:language:pack:scaffold`, `cms:language:pack:install` y
  `cms:language:pack:update` con despliegue atómico y rollback; amplía
  `cms:language:validate` para validar catálogos localizados de templates
  registrados presentes; iguala `TemplateUiCatalogs` al fallback de Core para
  catálogos localizados de templates ausentes, incompletos o inválidos con aviso
  deduplicado y mantiene el `503` ante fallos estructurales o de `en`; y crea la
  skill `language-pack-authoring` con su flujo de resolución del tag compatible
  del CMS en GitHub. Mantiene sin cambios el manifiesto `schema_version: 2` y
  `cms:language:install`.

### Seguridad

- Actualizado `ws` de `8.23.1` a `8.23.4` en `package-lock.json`, corrigiendo
  `GHSA-rx28-c24h-x234`, `GHSA-w7p6-25gg-jppr`, `GHSA-8862-65x6-997w` y
  `GHSA-25qv-j4h4-x525` y restableciendo `npm security audit`.

## [0.1.0] - 2026-12-29

### Añadido

- Política de versionado SemVer en fase `0.x` documentada en
  `docs/architecture/versioning.md`, con `VERSION` como versión de runtime del
  producto y primer release `v0.1.0`.

- Footer compartido en las vistas autenticadas del backoffice con copy y
  etiqueta localizables (`base::admin.footer.copy` y
  `base::admin.footer.version`), versión del producto leída en runtime desde
  `VERSION` (`0.1.0`) mediante `CmsVersion` con fallback `unknown`, y bloque
  `.c-adminfooter` responsive en `admin.css`.

- Contrato de embeds tipados y campos de Page (ADR-0007): registro por código
  confiable de tipos de embed con metadatos declarativos y resolución con locale
  y locale predeterminado (`EmbedType::resolve()`). Pages registra el embed
  `media.image` como adaptador de lectura de Media sobre `MediaRenderData`, con
  referencia `public_id` ULID, payload tipado (`public_id`, `alt`, `title`,
  `sources`, `fallback`), variante única `default` y degradación al placeholder
  cuando la Media no existe o fue eliminada. La vista Base `public.embed.default`
  despacha el tipo validado a su parcial `public.embed.media-image`, que reutiliza
  la representación `<picture>` de Media (`public.media.picture-image`); TinyMCE
  conserva `cms-embed` y añade un botón de inserción que genera el marcador
  `<cms-embed data-type="media.image" data-ref data-variant="default">` mediante
  el selector reutilizable.

- Campos tipados por content type (`text`, `rich-text`, `media`) declarados con
  `ContentField` y validados/persistidos por `PageManager::saveFields()` de forma
  atómica en `page_translation_contents` sin migración de esquema. `rich-text`
  declara `hero.media` (opcional) y `body.content`; `system.static` declara
  `heading`, `message` e `image` (opcional) con fallback al catálogo Base y sin
  ser seleccionable al crear Pages. La edición de Page renderiza un formulario
  uniforme y el render público entrega un mapa tipado de campos resueltos con
  `$content` compatible. Las referencias `media` deben existir al guardar y una
  Media eliminada degrada al placeholder.

- Selector de Media reutilizable (parcial Blade
  `cms-template-base::system.admin._media-field` y
  `resources/js/admin/media-selector.js`) alimentado por la ruta administrativa
  `GET /admin/media/options`, protegida por superadministrador y de solo lectura,
  que expone opciones de perfil `content` (`public_id`, nombre, dimensiones,
  miniatura y metadatos) sin claves internas de almacenamiento. Lo reutilizan el
  campo `media` y TinyMCE, con búsqueda accesible y degradación a un input sin
  JavaScript.

- El alta de Media (`/admin/media/new`) usa fuentes de art direction por
  breakpoint de la metodología CSS (`sm`, `m`, `t`, `nm`, `nt`, `d1`, `d2`, `d3`,
  `xl`) y `none` sin breakpoint, además del archivo original `default`
  obligatorio y único. Los bloques opcionales `sources[]` llevan breakpoint y un
  archivo, sin campo de prioridad; **Add variant** duplica bloques con ids y
  nombres únicos y los añadidos se pueden eliminar. El servidor deriva el formato
  del MIME real y la prioridad automática del breakpoint (`sm=10`, `m=20`,
  `t=30`, `d1=40`, `d2=50`, `xl=60`, `d3=70`, `nt=80`, `nm=90`, `none=100`),
  ignora cualquier prioridad enviada por el cliente, agrupa bloques del mismo
  breakpoint, y rechaza colisiones (`slot-occupied`), dimensiones y límites por
  defecto configurables de 10 archivos y 10 MiB por Media (3 MiB por archivo)
  antes de escribir, creando la
  Media de forma atómica con compensación best-effort y un único evento
  `media.create`. La edición gestiona fuentes no `default`, breakpoint —con
  prioridad recalculada automáticamente— y archivos por fuente, con confirmación
  y auditoría `media.source.update` / `media.source.delete`; `opengraph` mantiene
  su fuente `default` con un archivo. El render público `<picture>` ordena las
  fuentes con `media` por prioridad automática, después `none` y el `<img>` de
  `default`, con formatos `webp`, `jpg`, `png` y `gif` dentro de cada fuente y
  `srcset` de una sola URL. Una migración
  destructiva reinicia el esquema de Media (`media_sources` y `media_files` con
  `source_id`, `is_original` y clave `{publicId}/{profile}/{sourceKey}.{format}`)
  sin backfill y conserva `admin_audit_events`.

- `MED-02` amplía Media con los perfiles `content` y `opengraph`, alta,
  reemplazo y baja de archivos por fuente en la edición y auditoría
  `media.file.add`, `media.file.replace` y `media.file.delete`. Incluye
  `MediaRenderData`, el parcial público `public/media/picture.blade.php` con
  `<picture>` y estilos globales mobile-first en `public.css`. La edición y el
  alta se organizan en paneles; las tarjetas de archivo pliegan Reemplazar y
  Quitar y las zonas de subida admiten arrastrar y soltar. Endurece el listado
  con paginación de 25, el lease configurable del lock
  `media:mutate:{mediaId}` con detección de escritor obsoleto, staging y
  publicación con rename en el disco local, compensación acotada a la versión
  esperada, limpieza posterior best-effort, contrato transaccional para las
  mutaciones de archivo y fixtures PNG válidos.

- Identidad interna obligatoria para Pages mediante `name` y `name_key`, con
  unicidad Unicode portable, selectores administrativos por nombre y una capa
  visual accesible y responsive para Pages, Menus y el panel. Incluye una navbar
  superior fija con estado activo, la normalización de los bloques CSS según
  `metodologia-css`, mensajes flash de éxito, aviso y error que devuelven a la
  lista del mismo tipo tras guardar, e insignias para Pages despublicadas, home
  y destinos no públicos. El detalle de Menu incorpora tres pestañas, árbol
  depth-first, candidatos de padre legibles y selectores de huecos de inserción;
  los locales home de Pages se presentan como insignias independientes.

- Selector accesible de traducciones de Pages, con pestañas hasta cinco idiomas
  y selector nativo filtrable a partir de seis; TinyMCE bajo demanda por
  traducción activa, estado publicado localizado por traducción y encabezados de
  idioma visibles solo como fallback sin JavaScript. Separadas las entradas Vite
  `admin.css` y `public.css`, con módulos administrativos aislados, y aplicada la
  capa administrativa al login.

- Skill `metodologia-css` y flujo obligatorio para aplicar BEM + OOCSS,
  responsive mobile-first y WCAG AA al crear o revisar estilos y marcado con
  clases.
- Protección del acceso administrativo frente a fuerza bruta: cinco fallos de
  autenticación por minuto por email normalizado e IP efectiva, con exclusión
  mutua mediante locks de caché y rechazo de CIDR universales en proxies.
- Comando `admin:verify-login-rate-limit-lock` y preflight operativo de dos
  procesos para comprobar los locks compartidos antes de abrir el backoffice.
- Fundación de monolito modular con `nwidart/laravel-modules` 13, incluyendo
  descubrimiento Laravel y autoload preparado para módulos futuros.
- ADR-0001 aceptado para la arquitectura prevista: Blade como base y Vue
  compartido bajo demanda, con separación de assets públicos y del editor.
- Roadmap de calidad, seguridad y observabilidad con criterios y fases para
  evaluar CI, Husky, cabeceras HTTP, Sentry y Zod.
- Skill `spec-maintainer` con planificación previa, perfiles `feature` y
  `maintenance`, plantilla canónica, revisión semántica y validación estructural
  de Specs.
- Estrategia de Documentation as Code y skill `documentation-maintainer` para
  crear, organizar y validar la documentación canónica del producto.
- Flujo combinado SDD y TDD, criterios de diseño sostenible y política de
  gestión de secretos previa al inicio del desarrollo de aplicación.
- Skill `adr-generator` para guiar la creación, revisión y validación
  estructural de ADR con plantilla canónica interna.
- Skill `skill-creator` para generar, validar y registrar de forma determinista nuevas skills de proyecto.
- Índice derivado `skills/INDEX.md` para descubrir skills sin cargar instrucciones
  no relacionadas con la tarea.
- Pruebas automatizadas del registro atómico de skills, validación de frontmatter,
  duplicados y límites de ruta.
- Integración del servidor MCP de Laravel Boost para OpenCode y Codex, restringida
  a herramientas de solo lectura de contexto y documentación.
- Flujo de continuidad de sesión con guía y plantilla en `docs/context/` y notas
  locales excluidas de Git en `docs/context/sessions/`.
- Auditoría diaria de dependencias Composer y npm en GitHub Actions, con PHP 8.5,
  Node 24 LTS, política estricta de advisories y mantenimiento mediante
  Dependabot.
- Generación automatizada del SBOM SPDX 2.3 desde el Dependency Graph, con
  validación de Composer y npm y conservación durante 90 días en GitHub Actions.
- Dependency Review para impedir que los Pull Requests introduzcan dependencias
  con vulnerabilidades conocidas de cualquier severidad y scope.
- Quality gate de integración continua con formato Pint, suite de Pest,
  compilación de assets con Vite y validación de workflows mediante `actionlint`
  con versión fijada y verificada por checksum.
- ADR-0002 aceptado para representar los textos estáticos mediante `UI catalogs`
  JSON modulares, con claves estables, propietario y fallback configurable.
- Roadmap de localización para secuenciar la fundación estática, overrides,
  negociación HTTP y evolución futura.
- Primera Spec aprobada, limitada a la fundación de idiomas estáticos de Core,
  sus `UI catalogs`, fallback y administración manual mediante Artisan.
- Iniciativa planificada de auditoría administrativa durable antes de incorporar
  las primeras pantallas mutables del backoffice.
- ADR-0003 aceptado para limitar la persistencia a SQLite moderno en desarrollo
  y a las series LTS MySQL 8.4 y MariaDB 11.4 en producción.
- Módulo Core con registro persistente de idiomas, inglés base, predeterminados
  globales, `UI catalogs` JSON validados y fallback configurable.
- Comandos Artisan para instalar, validar, listar, activar, desactivar y cambiar
  los idiomas predeterminados sin depender de un backoffice.
- Guías de instalación, administración de idiomas y desarrollo de `UI catalogs`.
- Fundación de CMS Templates: Base integrado, manifiestos JSON validados,
  sincronización local, invariantes persistentes y comandos Artisan para su
  ciclo de vida.
- Fundación de Pages: home inglesa preinstalada, traducciones por idioma,
  publicación en cascada, selección de template, UI catalogs de templates y
  operación inicial mediante Artisan.
- Rutas públicas localizadas: prefijos URL, alias de familia, idioma general,
  rutas jerárquicas de Pages, negociación inicial por navegador y sesión de
  Laravel sin cookie persistente.
- Fundación de Navigation: menús e ítems localizados con árbol visual,
  operaciones Artisan atómicas, componente Blade explícito y filtrado de
  destinos según la disponibilidad pública de Pages.
- Contrato `PublicPageUrlResolver` de Pages para ofrecer URLs canónicas
  localizadas a Navigation sin acoplarlo a las traducciones o rutas HTTP.
- Resolución de presentaciones de CMS Templates: claves cerradas, fallback desde
  Base, comprobación del hash de manifiesto y menú público tematizable.
- Backoffice mínimo con un único superadministrador: comando Artisan
  interactivo, tabla singleton `administration_access` con triggers de
  integridad, autenticación por sesión, panel Blade y presentaciones de sistema
  `system.auth.login` y `system.admin.dashboard` en Base.
- Política HTTPS global: redirección `308` de `GET`/`HEAD` a HTTPS y rechazo
  `400` de los métodos con cuerpo fuera de `local` y `testing`, con cookies de
  sesión `Secure`, `HttpOnly` y `SameSite=Lax` y proxies explícitos mediante
  `TRUSTED_PROXIES`.
- Guías de operación del primer superadministrador, despliegue seguro y acceso al
  backoffice.
- Modo de diagnóstico de errores 5XX mediante `CMS_ERROR_DETAILS`, con vista
  propia sin secretos ni argumentos de traza, aviso persistente en el panel y
  guard que lo ignora en producción registrando una advertencia como máximo una
  vez por hora.
- Auditoría administrativa durable e inmutable para las mutaciones de Pages y
  Navigation, con actor histórico minimizado, origen cerrado, consulta Blade
  autorizada y presentación `system.admin.audit` de Base.
- Backoffice de Pages y Menus con pantallas Blade protegidas para el
  superadministrador y protección CSRF: crear, editar y organizar Pages y sus
  traducciones, gestionar menús e ítems, publicar, despublicar, mover y borrar.
- Selección de home por ítem de menú mediante la tabla `menu_item_homes`: una
  única home por idioma en todo el sistema, marcada y retirada desde Navigation
  con confirmación explícita y bloqueos de despublicación, borrado y ancestros.
- Eliminación de la auto-publicación de la primera traducción y del modelo
  `page_language_homes`; la única Page publicada por instalación es
  "Under construction", sembrada mediante un menú y un ítem de home.
- Tipos de contenido por Page (`content_type` inmutable) registrados desde
  módulos instalados, con el tipo editorial `rich-text` y el tipo de sistema
  `system.static` no seleccionable.
- Contenido editorial persistido en `page_translation_contents`, con clave
  jerárquica, unicidad por traducción y clave, columna `longtext`, límite de
  4 MiB y fallback de contenido por clave según el modo global y el idioma
  predeterminado de frontend.
- Sanitización determinista de HTML en servidor con `symfony/html-sanitizer`,
  módulo TinyMCE separado del tipo y del módulo RichText, degradación a
  `textarea` sin sanitizador y bloqueo del guardado sin sanitizador servidor.
- Contrato de elementos insertables (embeds) con marcador tipado `cms-embed`,
  manifiesto declarativo, resolver de dominio y degradación controlada.
- Assets del editor TinyMCE compilados con Vite y cargados únicamente en las
  pantallas de edición del backoffice; la web pública no los descarga.
- Overrides de `UI catalogs` persistidos por locale y clave, con validación contra
  el `en` del propietario, resolución previa al catálogo localizado en Core y CMS
  Templates, interruptor global versionado, caché invalidada tras commit,
  snapshots de actor y comandos Artisan de alta, baja, listado, validación y
  conmutación.
- Guía de administración de overrides y actualización del contrato de desarrollo
  de `UI catalogs`.
- Fundación de Media: módulo `Modules/Media` con `Media`, `MediaTranslation` y
  `MediaFile`, disco público servido mediante `storage:link` y URL estable
  desde el disco con `?v={version}`, sin ruta PHP `/media`. Incluye validación de
  MIME real, tamaño, dimensiones, checksum y nombre; metadatos `alt`/`title` por
  idioma con fallback por campo; marca decorativa; reemplazo con conservación o
  cambio de formato; borrado con auditoría durable; y backoffice de
  superadministrador con listado, alta multiidioma y edición con previsualización
  por idioma, idiomas en pestañas hasta seis o selector filtrable a partir de
  siete.

### Modificado

- Revisión CodeRabbit de Media: breakpoints con límites superiores continuos
  (`767.98px`, `1024.98px`, `1279.98px` y `1619.98px`) en metodología y render;
  ayuda de subida y errores de límites dinámicos desde `config('media.limits')`;
  **Remove variant** limpia el último bloque de fuente como plantilla vacía;
  `updateSource` con copia transaccional a las nuevas claves, conservación de las
  originales hasta el commit y limpieza posterior guardada por lease; y
  documentación de limpieza obligatoria de todos los discos de Media
  tras la migración destructiva.
- Reordenado el roadmap de contenido para situar la fundación y las variantes
  manuales de Media antes de PageBuilder, con la auditoría, el contrato de embeds
  y la referencia estable como dependencias.
- Ampliado el contrato interno de URLs públicas de Pages con `forPages()` para
  resolver destinos únicos de Navigation por lote sin alterar sus URLs canónicas
  ni su disponibilidad.
- Movidas las skills canónicas a `.agents/skills/` y regenerado su índice derivado;
  actualizadas las referencias operativas de `AGENTS.md` y la documentación.
- Renombrado el proyecto en `composer.json` (`kitsune/cms`) y `package.json`
  (`kitsune-cms`), sustituyendo la identidad del esqueleto de Laravel.
- Consolidado `context/` en `docs/context/` y actualizadas las referencias
  operativas de `AGENTS.md`, `README.md`, el ADR-0001 y las skills.
- Eliminada la plantilla SPEC obsoleta `context/plantilla_SPEC.md`, sin
  referencias y superada por la plantilla canónica de `spec-maintainer`.
- Desactivadas en Boost las guidelines, las skills y la integración con Laravel
  Cloud, y retirado el hook automático `boost:update` de Composer para controlar
  las actualizaciones.
- Alineados el SDD, el README y el roadmap con la integración Blade/Vue y con
  JSON como alternativa inicial, no definitiva, de persistencia del PageBuilder.
- Diferenciado el alcance de una Spec abierta de los ajustes internos permitidos
  durante su implementación y definido un flujo proporcional para bugs y
  regresiones sin rebajar las garantías funcionales.
- Incorporado el impacto documental a la plantilla de Specs y a la verificación
  final de las implementaciones funcionales.
- Reforzada la estrategia de pruebas con trazabilidad por criterio, cobertura
  proporcional al riesgo y justificación de niveles no aplicables.
- Movida la plantilla ADR canónica a `.agents/skills/adr-generator/templates/` y
  conservado `docs/plantilla_ADR.md` solo como referencia documental.
- Aclarado que la agnosticidad de `skill-creator` se refiere al agente ejecutor y no obliga a que las skills generadas sean genéricas; estas deben orientarse al contexto del proyecto.
- Documentada la estructura estándar de cada skill, diferenciando los archivos base de los directorios opcionales de scripts, referencias y recursos.
- Simplificado `AGENTS.md` para delegar en `skill-creator` la estructura y las condiciones de creación, evitando mantener reglas duplicadas.
- Definida la gobernanza SDD sobre fuentes de verdad, aprobaciones de `/build`,
  calidad, ADR, changelog e idioma.
- Establecida para agentes y mantenedores la revisión obligatoria de
  compatibilidad, tests, build y procedencia de Actions antes de integrar
  actualizaciones de dependencias.
- Adaptada `skill-creator` para regenerar el índice desde los `SKILL.md`
  existentes sin modificar `AGENTS.md`.
- Activado el ruleset `Protect main`, que exige Pull Request, resolución de
  conversaciones y los checks de auditoría y Dependency Review antes de fusionar.
- Reforzada la Spec de fundación de idiomas con una matriz CI multi-motor que
  verifica versiones y demuestra en SQLite, MySQL y MariaDB el rechazo de un
  segundo registro de `language_settings`.
- Ampliado el quality gate con una matriz de integración fijada para SQLite,
  MySQL 8.4.11 y MariaDB 11.4.13.
- Elevado el requisito mínimo del CMS a PHP 8.4 para alinear la configuración
  TLS de MySQL y MariaDB con la API `Pdo\Mysql` utilizada.
- Ampliado el contrato cerrado de presentaciones con las claves de sistema y
  excluido el prefijo `/admin` de la ruta pública catch-all de Pages.
- Simplificada la matriz CI para repetir los directorios `tests/Feature/Admin` y
  `tests/Feature/Diagnostics` además de la prueba de instalación de idiomas en
  los tres motores.
- Documentada la re-sincronización `php artisan cms:template:sync` como paso
  obligatorio tras modificar el manifiesto de un template desplegado.
- Cambiada la licencia del CMS de MIT a `GPL-2.0-or-later` (GNU GPL v2 o
  posterior) en `LICENSE`, `composer.json`, los `composer.json` de los módulos y
  `package.json`, para permitir distribuir TinyMCE 8 sin licencia comercial.

- Ampliada la resolución de `UI catalogs` con una capa de overrides previa al
  catálogo localizado, modos `base` y `key` sin cambios y fallback seguro cuando
  faltan las tablas, falla la caché o falla el almacén.
- Documentada la operación de overrides en administración, desarrollo, roadmap de
  localización y guía de instalación.

### Fijado

- Corregido el selector de Media: al elegir una opción se aplica al campo
  correspondiente en lugar de cerrarse sin guardar; la petición de opciones envía
  credenciales de mismo origen y el diálogo tolera payloads inválidos.
- Añadida la previsualización visual de los embeds `media.image` en TinyMCE con
  miniatura, nombre de la Media y placeholder degradado, manteniendo el marcador
  `<cms-embed>` como único HTML almacenado.
- Corregida la ruta pública de Pages para descifrar la cookie de sesión antes de
  iniciar sesión, evitando que visitar una página pública sobrescriba la sesión
  administrativa.

- Endurecida la capa de overrides: invalidación por cambios en el `en` del
  propietario aunque la caché esté caliente, reutilización acotada de snapshots,
  tratamiento de caché malformada como miss, reserva del identificador `core`
  para templates, rechazo de mutaciones web realizadas por usuarios que no sean
  el superadministrador —incluida la autorización previa a la validación y los
  cambios no-op del interruptor—, rechazo de controles Unicode y bidi peligrosos,
  y limpieza de claves malformadas mediante `remove` sin relajar `set`.
- Corregidas las rutas de descubrimiento, enlaces internos, nombres Unicode y
  ejemplos de animación, media queries y cascada de `metodologia-css`; retiradas
  guías heredadas y referencias ajenas al CMS.
- Restaurada la redirección temporal al idioma predeterminado, preservada la ruta
  de salud de Laravel y reforzada la activación de prefijos cortos junto a
  variantes regionales generales.
- El detalle de errores de diagnóstico reconoce `production` sin distinguir
  mayúsculas y minúsculas.
- Las peticiones `api/*` conservan la respuesta JSON configurada aunque el modo
  diagnóstico esté activo.
- El login del backoffice iguala el trabajo de verificación de contraseña para
  cuentas existentes y desconocidas, de modo que el tiempo de respuesta no revela
  si un email está registrado.
- Precisado que un `TRUSTED_PROXIES` inválido responde `500` en la primera
  petición y no durante el arranque.
- Las pruebas del backoffice usan un catálogo `es_ES` temporal en lugar de
  distribuir el catálogo con Base.
- Actualizado `league/commonmark` a `2.10.2` para corregir los advisories
  `GHSA-97jj-33gv-5xf9` y `GHSA-3q6v-r5mr-hxv8`.

### Seguridad

- Actualizados `egulias/email-validator` a `4.0.7` y `league/commonmark` a
  `2.12.0`, corrigiendo los advisories `PKSA-q5t3-8g8c-p7t9`,
  `PKSA-vkg8-98zx-4wms` y `PKSA-xfng-ksst-nh51` y restableciendo
  `Composer security audit`.
- Actualizado `laravel/framework` a `v13.44.1` para corregir
  `CVE-2026-142610`, relacionado con el agotamiento de recursos en la validación
  numérica.
- Actualizado `laravel/framework` a `v13.40.0`, primera versión corregida de
  `CVE-2026-128083` (`PKSA-yxbx-3c9s-cjt9`) en `Illuminate\Concurrency`.
- Actualizados seis componentes Symfony a sus versiones de seguridad `8.1.10` y
  `8.1.11`, corrigiendo los advisories detectados y restableciendo los gates de
  Composer y la regresión HTTP portable del backoffice.
- Actualizados `symfony/html-sanitizer`, `symfony/http-foundation`,
  `symfony/http-kernel`, `symfony/mailer` y `symfony/routing` a `8.1.12`,
  corrigiendo los advisories `PKSA-8dv1-1nwm-344v`, `PKSA-k1tg-4k6j-w4xf`,
  `PKSA-vqxj-j8fm-1q3k`, `PKSA-9r8k-3vgs-8f3v`, `PKSA-pbtx-4qgh-mmkh` y
  `PKSA-2vy6-qchn-f13r`, y restableciendo `Composer security audit`.
- Actualizados `laravel/framework` a `13.48.0`, `nwidart/laravel-modules` a
  `13.6.1`, `laravel/boost` a `2.11.1`, `laravel/pint` a `1.33.0`,
  `pestphp/pest` a `5.4.0`, `league/commonmark` a `2.11.5`, `nesbot/carbon` a
  `3.17.0`, `vlucas/phpdotenv` a `5.8.1` y los componentes Symfony afectados a
  `8.2.2`, corrigiendo los advisories publicados en diciembre de 2026 y
  restableciendo `Composer security audit`.
- Actualizados `tinymce` a `8.11.1`, con parches de seguridad XSS,
  `concurrently` a `10.1.0` y `vite` a `8.4.1`; `actions/setup-node` a `v7.2.0` y
  `shivammathur/setup-php` a `2.41.0`.

### Eliminado

- Catálogos `es_ES` distribuidos con Core y Base; el producto solo incluye `en` y
  las pruebas usan fixtures temporales. Un paquete de idioma debe aportar el
  catálogo Core del locale.
- Skills genéricas instaladas por Boost que no aportaban una ventaja neta frente
  a `AGENTS.md`, la documentación consultable por MCP y las skills propias.
- Configuración generada para Claude Code (`.claude/`, `.mcp.json`), no utilizada
  por el proyecto.

Fecha de última modificación: 2026-12-31 18:21 UTC
