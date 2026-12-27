# SPEC: Fundación de Media

- **Estado:** Completada
- **Sustituida parcialmente por:** `docs/specs/SPEC-media-create-variants.md`
- **Perfil:** feature
- **Origen de la planificación:** Conversación de planificación posterior al PR #61 y roadmap de contenido que sitúa Media antes de PageBuilder.
- **Spec relacionada:** `docs/specs/SPEC-pages-backoffice.md`, `docs/specs/SPEC-admin-audit-foundation.md`, `docs/specs/SPEC-pages-foundation.md`

## 1. Objetivo o problema

Crear la fundación de Media como dominio reutilizable, con almacenamiento,
metadatos localizados, validación, autorización, auditoría, ciclo de vida,
referencia estable y un backoffice mínimo. El incremento debe dejar preparado el
camino para variantes responsive/OpenGraph y PageBuilder sin implementarlos
todavía.

El CMS solo distribuye `en` y no dispone de GD ni Imagick. Media no procesará
imágenes: almacenará los archivos validados que suba el operador y expondrá una
URL de entrega estable.

## 2. Contexto y evidencia

- `docs/context/SDD_Inicial.md` marca Media como MUST: assets reutilizables con
  metadatos traducibles (`alt`, `title`) y perfiles de uso.
- `docs/architecture/content-delivery-roadmap.md` sitúa la fundación de Media
  antes de las variantes manuales y de PageBuilder.
- `docs/specs/SPEC-pages-backoffice.md` define el contrato de embeds y difiere su
  ADR hasta que lo consuma Media.
- `docs/specs/SPEC-admin-audit-foundation.md` no cubre mutaciones de Media; la
  auditoría durable existente debe extenderse.
- `docs/specs/SPEC-pages-foundation.md` prevé `og_media_id` en un incremento SEO
  posterior.
- No hay módulo `Modules/Media`.
- No hay GD ni Imagick en local ni en la matriz de CI.
- La entrega será un disco público servido por el servidor web; no habrá una
  ruta PHP `/media` ni una colisión nueva con el catch-all de Pages.
- El backoffice de sistema se renderiza mediante presentaciones de Base, no
  mediante vistas propias del módulo.
- El repositorio no declara `browserslist`; la base `picture`/`figure:has()` se
  implementará cuando exista un consumidor visual, en MED-02.

## 3. Alcance

- Crear `Modules/Media` con configuración, migraciones, modelos, servicios,
  rutas y provider.
- Implementar `Media`, `MediaTranslation` y `MediaFile` con un modelo preparado
  para perfiles y variantes.
- Añadir `MediaProfile` (`content`), `MediaVariant` (`default`) y `MediaFormat`
  (`jpg`, `png`, `webp`, `gif`).
- Almacenar un archivo original validado en un disco público configurable.
- Generar una URL pública estable por ranura desde el disco, sin controlador PHP:
  `/storage/media/{mediaPublicId}/{profile}/{variantKey}.{format}`.
- Implementar metadatos `alt` y `title` por idioma, con fallback por campo al
  idioma predeterminado de frontend.
- Implementar `is_decorative` y la regla `alt=""` explícita.
- Implementar validación de MIME real, extensión derivada, tamaño, dimensiones,
  píxeles, nombre y checksum.
- Implementar autorización de superadministrador, CSRF y auditoría durable.
- Implementar backoffice mínimo en Base: listado con “Create media”, alta con
  todos los idiomas instalados, edición de metadatos, reemplazo y borrado.
- Añadir las presentaciones de sistema, claves de UI, navegación y validaciones
  de manifiesto necesarias.
- Servir la URL desde el disco público mediante `storage:link`, sin ruta PHP ni
  reserva de slug en Pages.
- Documentar operación, contrato de desarrollo, instalación y roadmap.

### Fuera de alcance

- Variantes responsive, formatos de compatibilidad y perfil `opengraph`.
- Renderizado de `picture`/`figure`, `srcset`, `sizes` y la base CSS global.
- Integración con `cms-embed`, rich-text o PageBuilder.
- `og_media_id`, sitemap de imágenes, slug SEO y datos estructurados.
- Procesamiento de imágenes, redimensionado, re-codificado, eliminación de EXIF
  o generación automática de derivados.
- SVG; se tratará en un módulo futuro de iconos/SVG.
- AVIF, edición/recorte, medios privados, URLs firmadas, CDN y purga de caché.
- Carpetas, etiquetas, subida masiva o biblioteca avanzada.
- Roles granulares; el acceso sigue limitado al superadministrador.
- Almacenamiento remoto S3; solo se prepara la abstracción de disco.

### Alcance diferido

- MED-02: perfiles y variantes manuales, formatos de compatibilidad, `opengraph`,
  renderizado `picture`, CSS global de `picture`/`figure:has()` y gestión de
  variantes en backoffice.
- ADR de entrega remota/CDN, embeds y referencias, antes de la integración con
  contenido y de sustituir el disco público local.
- MED-02 o posterior: registro de consumidores y bloqueo de borrado cuando una
  Media esté referenciada.
- Incremento SEO: `og_media_id`, slug descriptivo si aporta ventaja neta,
  sitemap de imágenes y datos estructurados.
- PB-01: PageBuilder y su campo de referencia a Media.
- El paso “Sitemap transversal” del roadmap es planificación futura y no forma
  parte de MED-01 ni de esta Spec.

## 4. *Clash check*

- **SDD inicial:** Media es MUST y el patrón Entity-Translation se mantiene. La
  metadata localizada vive en `MediaTranslation`; no se mezcla con `Page`.
- **ADR-0001:** no introduce Vue, SPA ni Inertia. El backoffice sigue en Blade y
  no se carga un editor visual.
- **ADR-0002:** `alt` y `title` son contenido editorial, no claves de UI catalog.
  No se añaden textos de Media al catálogo como si fueran interfaz.
- **ADR-0004 y ADR-0006:** las pantallas de sistema usan presentaciones de Base;
  la nueva presentación no permite que datos editoriales seleccionen Blade.
- **SPEC-pages-backoffice:** no se implementa el embed de Media en este
  incremento; el contrato de embeds y su ADR siguen diferidos. No hay conflicto.
- **SPEC-admin-audit-foundation:** se amplían operaciones y tipos de entidad de
  la auditoría existente sin cambiar su inmutabilidad ni su esquema.
- **SPEC-pages-foundation:** `og_media_id` sigue fuera de alcance y se retomará
  cuando exista el perfil OpenGraph.
- **SPEC-ui-catalog-overrides y SPEC-english-only-ui-catalogs:** las claves de
  interfaz nuevas viven en Base `en`; la metadata de Media no se convierte en UI
  catalog ni se distribuye `es_ES`.
- **Roadmap:** este incremento corresponde al paso 9; no adelanta el paso 10 ni
  PageBuilder.
- **Seguridad de dependencias:** no se añaden dependencias Composer ni npm; no se
  requieren GD/Imagick.

## 5. Requisitos y bloques técnicos aplicables

### Módulo y registro

- Crear `Modules/Media` con `module.json`, `composer.json`, provider y prioridad
  posterior a Pages.
- Añadir `Media` a `modules_statuses.json`.
- El provider debe fusionar `config/media.php`, cargar migraciones y las rutas de
  backoffice, y no registrar comandos ni una ruta pública de entrega.
- `composer dump-autoload` debe incorporar el nuevo módulo sin modificar
  `composer.json` ni el lockfile.

### Dominio y datos

`media`:

- `id` interno.
- `public_id` ULID único, en minúsculas, longitud 26.
- `is_decorative` booleano, por defecto `false`.
- `created_at`, `updated_at`.

`media_translations`:

- `media_id` con FK `restrictOnDelete`.
- `language_id` con FK `restrictOnDelete`.
- `alt` nullable, máximo 255 caracteres.
- `title` nullable, máximo 255 caracteres.
- Único `(media_id, language_id)`.
- No se crean stubs automáticos; las traducciones se crean o actualizan desde el
  backoffice.

`media_files`:

- `media_id` con FK `cascadeOnDelete`.
- `profile` string validado por `MediaProfile`.
- `variant_key` string validado por `MediaVariant`.
- `format` string validado por `MediaFormat`.
- `mime_type` string.
- `width`, `height` enteros positivos.
- `size` entero positivo en bytes.
- `storage_disk`, `storage_key`.
- `storage_key` determinista y relativo al disco:
  `{publicId}/{profile}/{variantKey}.{format}`. No lleva sufijo aleatorio, para
  que la ruta pública no cambie al reemplazar.
- `checksum` SHA-256 de 64 caracteres.
- `version` entero positivo; se incrementa al reemplazar.
- `original_name` nullable, solo metadato saneado.
- `created_at`, `updated_at`.
- Único `(media_id, profile, variant_key, format)`.
- Índice por `media_id`.

MED-01 crea exactamente una fila `content/default/{format}` por Media. La tabla y
los enums admiten futuras filas sin migración.

### Almacenamiento y entrega

- Añadir un disco `media` público en `config/filesystems.php`, con raíz
  `storage_path('app/public/media')`, `url` basada en `APP_URL` y
  `storage:link` requerido.
- `config/media.php` define `MEDIA_DISK` (por defecto `media`), límites y
  formatos. Cada disco debe declarar su propia `url`; no hay URL de respaldo
  global.
- `MediaStorage` usa el disco registrado en cada archivo y escribe claves
  deterministas relativas al disco:
  `{publicId}/{profile}/{variantKey}.{format}`.
- El nombre original y la ruta del usuario nunca se usan como ruta de
  almacenamiento.
- `MediaUrlGenerator` genera la URL desde el disco:
  `Storage::disk($file->storage_disk)->url($file->storage_key)` y añade
  `?v={version}` para invalidar caché. El contenido no almacena URLs. Si el disco
  no está configurado o no declara `url`, falla de forma controlada; no inventa
  una URL.
- Reemplazar un archivo con el mismo formato escribe la misma clave y conserva
  la URL de ruta. Si cambia el formato, escribe la clave de la nueva extensión,
  actualiza `format` y la URL cambia; el contenido no almacena URLs. En ambos
  casos incrementa `version`, actualiza `checksum`, tamaño, dimensiones y
  `updated_at`, y conserva el archivo anterior si la operación falla. El archivo
  anterior se elimina tras el éxito.
- La entrega la realiza el servidor web o CDN; no hay controlador PHP de imagen
  ni cabeceras de entrega generadas por Laravel. La configuración de caché,
  `nosniff` y tipos MIME forma parte del despliegue.
- Un archivo inexistente lo resuelve el servidor web como `404`. La aplicación no
  expone rutas internas ni credenciales.
- No se permite directory listing; el disco solo contiene archivos validados.

### Rutas

- Las rutas de backoffice viven bajo `/admin/media`, con `RequireSuperAdmin` y
  CSRF.
- No se registra una ruta pública `/media` y no se modifica el catch-all de
  Pages ni se reserva `media` como slug raíz.

### Validación de archivos

- Formatos admitidos: `image/jpeg`, `image/png`, `image/webp` e `image/gif`.
- MIME real con `finfo`/`getMimeType`; la extensión se deriva del MIME, no del
  nombre.
- `getimagesize` debe devolver dimensiones válidas.
- Tamaño máximo: 3 MiB por archivo.
- Tamaño total por Media: 30 MiB.
- Máximo de archivos por Media: 20.
- Dimensión máxima: 5.000×5.000; máximo 25 MP; mínimo 1×1.
- Rechazo de SVG, HTML, archivos ejecutables, MIME/extensión incoherentes,
  imágenes no interpretables y límites excedidos.
- `original_name` se sanea y no se usa para la ruta.
- `checksum` SHA-256 se calcula antes de persistir.
- No se decodifica ni re-codifica la imagen; no se eliminan EXIF. Es un riesgo
  aceptado y documentado.

### Metadatos y accesibilidad

- `alt` y `title` son editoriales, por idioma, y no UI catalogs.
- Si `is_decorative` es `false`, la traducción del idioma predeterminado de
  frontend debe tener `alt` no vacío al crear o actualizar.
- Si `is_decorative` es `true`, `alt` debe estar vacío en todas las
  traducciones.
- El fallback es por campo: si falta `alt` o `title` en un idioma, se usa el del
  idioma predeterminado de frontend.
- La representación de una imagen decorativa declara `alt=""` explícitamente.
- `alt` y `title` rechazan HTML, controles peligrosos y longitud superior a 255.
- `title` no se usa como `figcaption` ni como caption editorial.
- No se crean traducciones automáticas ni se inventa contenido.

### Backoffice y auditoría

- Pantallas `system.admin.media`, `system.admin.media.new` y
  `system.admin.media.edit` en Base.
- `system.admin.media` es un listado con miniatura, nombre original, formato,
  dimensiones, tamaño y acciones. No incluye el formulario de subida inline;
  ofrece un enlace “Create media”.
- `system.admin.media.new` permite archivo, marca de decorativa y `alt`/`title`
  para todos los idiomas instalados, sin obligar a editar después para el resto.
- `system.admin.media.edit` permite editar `alt`/`title` por idioma, reemplazar
  el archivo y borrar; el borrado exige confirmación explícita.
- La edición incluye una previsualización por idioma: imagen actual y valores
  efectivos de `alt`/`title` tras aplicar el fallback, indicando cuándo el valor
  procede del idioma predeterminado de frontend.
- Los idiomas de alta y edición se presentan en pestañas accesibles hasta 6
  idiomas. A partir de 7 se muestra un selector de idioma con búsqueda; todos los
  paneles permanecen en el formulario y se envían aunque no estén visibles.
- El reemplazo admite cualquier formato permitido. Si cambia el formato, la URL
  pública cambia y la UI lo advierte; el contenido no almacena la URL.
- La miniatura del listado y la vista previa de edición usan
  `MediaUrlGenerator`, sin exponer rutas internas.
- Mensajes de éxito/error en claves de UI de Base; los errores de dominio se
  mapean a claves estables y los desconocidos muestran un mensaje genérico.
- Extender `AdminAuditLogger` con `media.create`, `media.update`,
  `media.replace` y `media.delete`, y el tipo de entidad `media`.
- Los estados de auditoría no incluyen binarios, rutas internas ni credenciales.
- La auditoría se escribe en la misma transacción que la mutación de base de
  datos; el fallo de auditoría revierte la mutación.
- MED-01 no tiene consumidores de referencia; el bloqueo de borrado por
  referencias se implementará en el incremento que introduzca el primer
  consumidor.
- El borrado elimina filas y archivos del disco; el evento de auditoría
  permanece.

### Presentaciones y UI catalogs

- Añadir `CmsPresentation::SystemAdminMedia`,
  `CmsPresentation::SystemAdminMediaNew` y
  `CmsPresentation::SystemAdminMediaEdit`.
- Añadir las presentaciones a `Templates/Base/template.json` y sus Blade en
  `Templates/Base/Resources/views/system/admin/media.blade.php`,
  `media/new.blade.php` y `media/edit.blade.php`.
- Añadir las claves requeridas a `TemplateManifestValidator` y a Base `en.json`.
- Añadir `admin.media.title` a las claves compartidas de administración y un
  enlace en la navegación del backoffice.
- No se añade `es_ES` ni otro catálogo localizado; Base solo distribuye `en`.
- Las vistas usan la metodología CSS y los componentes administrativos
  existentes; no se introduce un editor visual ni Vue.

Claves mínimas de UI que deben existir en Base `en` y en el validador de
manifiesto:

- Compartida: `admin.media.title`.
- `system.admin.media`: `admin.media.create`, `admin.media.empty`,
  `admin.media.file`, `admin.media.format`, `admin.media.dimensions`,
  `admin.media.size`, `admin.media.edit`, `admin.media.created`,
  `admin.media.updated`, `admin.media.replaced`, `admin.media.deleted`.
- `system.admin.media.new`: `admin.media.create`, `admin.media.upload`,
  `admin.media.upload-help`, `admin.media.language`, `admin.media.alt`,
  `admin.media.image-title`, `admin.media.decorative`,
  `admin.media.decorative-help`, `admin.media.current-language`,
  `admin.media.search-language`.
- `system.admin.media.edit`: `admin.media.edit`, `admin.media.save`,
  `admin.media.replace`, `admin.media.replace-help`,
  `admin.media.current-file`, `admin.media.delete-confirm`,
  `admin.media.language`, `admin.media.alt`, `admin.media.image-title`,
  `admin.media.decorative`, `admin.media.decorative-help`,
  `admin.media.preview`, `admin.media.effective-alt`,
  `admin.media.effective-title`, `admin.media.fallback-from`,
  `admin.media.current-language`, `admin.media.search-language`.
- Errores compartidos: `admin.media.errors.invalid-file`,
  `admin.media.errors.too-large`, `admin.media.errors.dimensions`,
  `admin.media.errors.alt-required`, `admin.media.errors.generic`,
  `admin.media.errors.url-unavailable`.

### Datos, API, PageBuilder y asincronía

- **E-R y migraciones:** las tres tablas y sus restricciones descritas arriba.
- **API pública:** no aplica; no hay ruta de imagen. La URL se genera desde el
  disco público y las rutas web son solo de backoffice.
- **PageBuilder:** no aplica; no se añaden bloques ni schemas.
- **Vue/Blade:** no aplica Vue; las vistas de backoffice son Blade.
- **Asincronía:** no aplica; no hay colas, trabajos ni procesamiento en segundo
  plano.
- **Integraciones:** no aplica; no hay S3, CDN ni servicios externos.

## 6. Calidad, seguridad y deuda

### SDD y TDD

- **SDD:** esta Spec no duplica `docs/context/SDD_Inicial.md`; lo usa como fuente
  de visión y restricciones. El Clash check confirma que Media es MUST, que la
  metadata localizada usa Entity-Translation y que PageBuilder queda fuera. Las
  decisiones arquitectónicas que superen este incremento se registrarán en ADR.
- **TDD:** aplicar `Red -> Green -> Refactor` en dominio, persistencia,
  validación, almacenamiento, generación de URL, auditoría y backoffice. Cada
  criterio de aceptación debe tener al menos una prueba que falle por ausencia de
  comportamiento antes de implementar la solución mínima.
- **Excepciones justificadas:** cambios puramente documentales, migraciones sin
  lógica de dominio y CSS diferido. En esos casos se mantiene una comprobación
  proporcional (estructura, migración, HTTP o build) y se declara la excepción.
- **Niveles:** unitarias para validación y reglas; integración para Eloquent,
  almacenamiento, generación de URL, transacciones y auditoría; HTTP para
  backoffice; matriz SQLite/MySQL/MariaDB para persistencia. No se añade E2E de
  navegador en MED-01.
- No se consolida un estado rojo ni se reduce la cobertura de las ramas críticas
  de seguridad, autorización, validación o integridad.

### Garantías obligatorias

- Toda subida valida MIME, dimensiones, tamaño y metadatos antes de persistir.
- La creación compensa el archivo escrito si falla la base de datos o la
  auditoría. El reemplazo escribe la misma clave y conserva el archivo anterior
  si la escritura falla.
- El borrado de filas y el borrado físico son mejor esfuerzo: si el disco falla,
  se registra y se avisa al operador; puede quedar un archivo huérfano.
- La URL pública no expone rutas del sistema ni credenciales; usa el path
  controlado del disco público.
- El acceso de gestión exige superadministrador y CSRF.
- La auditoría es durable e inmutable.
- La matriz SQLite/MySQL/MariaDB pasa.
- Se ejecuta `security-audit` sobre la frontera de subida y almacenamiento.

### Riesgos aceptados

- No se eliminan EXIF ni se re-codifican imágenes; el operador debe subir
  archivos seguros y optimizados.
- La validación de imagen es de cabecera (`getimagesize`), no una decodificación
  completa; el archivo no se ejecuta y se sirve con `nosniff`.
- La URL pública y el disco son accesibles sin autenticación; no hay medios
  privados.
- La caché la controla el servidor web o CDN. La URL incluye `?v={version}` para
  invalidar; un enlace externo sin versión puede seguir sirviendo la imagen
  actual.
- El borrado no comprueba referencias porque MED-01 no tiene consumidores; se
  implementará con el primer embed o bloque de PageBuilder.
- Si falla el borrado físico, el archivo puede quedar huérfano; se registra y se
  avisa. La limpieza durable se retomará con el almacenamiento remoto/CDN.

### Deuda técnica

- Variantes responsive/OpenGraph, `picture`/`figure` y CSS global: MED-02.
- Embeds, referencias y ADR: MED-02 o incremento posterior.
- `og_media_id`, slug SEO, sitemap y datos estructurados: incremento SEO.
- PageBuilder: PB-01.
- Roles granulares y medios privados: fuera del MVP.

## 7. Criterios de aceptación

- **CA-01:** `Modules/Media` está registrado, sus migraciones crean las tres
  tablas y la suite descubre el módulo.
- **CA-02:** Una subida válida crea `Media`, `MediaTranslation`, `MediaFile`,
  archivo en el disco, `public_id`, checksum, dimensiones y auditoría.
- **CA-03:** Archivos inválidos, MIME incoherente, SVG, tamaños o dimensiones
  fuera de límite se rechazan sin filas ni archivos parciales.
- **CA-04:** `alt`/`title` se guardan por idioma con fallback por campo;
  decorativa exige `alt=""` y no decorativa exige `alt` en el idioma
  predeterminado.
- **CA-05:** La URL pública se genera desde el disco con `?v={version}`;
  reemplazar con el mismo formato conserva la ruta y cambia la versión;
  reemplazar con otro formato genera una URL nueva; no existe ruta PHP `/media`.
- **CA-06:** El backoffice exige superadministrador y CSRF; el listado ofrece
  “Create media”, el alta permite todos los idiomas, la edición permite
  reemplazar con cambio de formato y borrar con confirmación, muestra la
  previsualización efectiva por idioma con indicación de fallback y organiza los
  idiomas en pestañas hasta 6 o selector con búsqueda a partir de 7.
- **CA-07:** La auditoría registra creación, actualización, reemplazo y borrado
  sin binarios; el filtro de auditoría acepta `media`.
- **CA-08:** Las tres presentaciones de Base (`media`, `media.new`,
  `media.edit`), claves de UI, navegación, manifiesto y sincronización del
  template pasan sus validaciones.
- **CA-09:** La entrega usa el disco público y `storage:link`; no hay ruta
  `/media` ni se reserva `media` como slug raíz de Pages.
- **CA-10:** Borrar una Media elimina sus filas y solicita el borrado del
  archivo; si el disco falla, avisa y registra; el evento de auditoría permanece.
- **CA-11:** Pruebas enfocadas, suite completa, matriz SQLite/MySQL/MariaDB,
  Pint, pruebas JavaScript, build de Vite, audits y `security-audit` pasan.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Módulo no descubierto o migraciones incompletas | Integración | Descubrimiento, migraciones y tablas en matriz | `docs/developers/media.md` |
| CA-02 | Pérdida o corrupción de la subida | Integración/HTTP | Filas, archivo, checksum y auditoría | `docs/administration/media.md` |
| CA-03 | Ejecución o persistencia de archivos no seguros | HTTP/integración | Rechazos y ausencia de restos | `docs/administration/media.md` |
| CA-04 | Metadatos incorrectos o accesibilidad deficiente | Unit/integración/HTTP | Fallback, `alt` obligatorio y `alt=""` | `docs/administration/media.md` |
| CA-05 | URL inestable, formato bloqueado o caché incorrecta | Unit/integración | URL generada, mismo formato estable, cambio de formato y versión | `docs/developers/media.md` |
| CA-06 | Acceso no autorizado, alta incompleta o mutación sin CSRF | HTTP | 403, 419, listado, alta multiidioma y reemplazo con formato | `docs/administration/media.md` |
| CA-07 | Mutación sin historial o con datos sensibles | Integración | Eventos y filtros de auditoría | `docs/administration/media.md` |
| CA-08 | Pantalla o catálogo incompletos | Integración/HTTP | Presentaciones, claves, nav y sync | `docs/developers/cms-templates.md` |
| CA-09 | Entrega no disponible o ruta PHP innecesaria | Integración/build | Disco público, `storage:link` y ausencia de ruta `/media` | `docs/getting-started/installation.md` |
| CA-10 | Borrado con restos o auditoría perdida | Integración | Filas y archivos eliminados; evento persistido | `docs/administration/media.md` |
| CA-11 | Regresión transversal | Suite/matriz/build | Todos los gates en verde | `CHANGELOG.md`, roadmap |

## 9. Plan de implementación

1. Crear el módulo, configuración, migraciones, enums, modelos y relaciones;
   escribir primero las pruebas rojas de dominio y persistencia.
2. Implementar validación, almacenamiento, manager, URL y transacciones; cubrir
   CA-02 a CA-04 y CA-10.
3. Implementar el disco público, `MediaUrlGenerator` y `storage:link`; retirar la
   ruta PHP y las modificaciones de Pages; cubrir CA-05 y CA-09.
4. Implementar las tres presentaciones (listado, alta multiidioma y edición),
   navegación, claves de UI y validaciones de manifiesto; cubrir CA-06 y CA-08.
5. Extender auditoría y sus pruebas; cubrir CA-07.
6. Documentar operación, desarrollo, instalación, roadmap y changelog.
7. Ejecutar pruebas enfocadas, suite completa, matriz de bases, Pint, JavaScript,
   build de Vite, audits y `security-audit`; cubrir CA-11.

## 10. Decisiones abiertas

No aplica: las decisiones de MED-01 están cerradas. Las variantes, los perfiles
OpenGraph, los embeds, el ADR y la integridad referencial se difieren
explícitamente a MED-02 o al incremento que los introduzca.
