# SPEC: Alta de Media con variantes y formatos

- **Estado:** Borrador
- **Perfil:** feature
- **Origen de la planificación:** Planificación de los siguientes incrementos recogida en `docs/architecture/content-delivery-roadmap.md` y feedback de validación de MED-02 (27 de diciembre de 2026).
- **Spec relacionada:** `docs/specs/SPEC-media-foundation.md`, `docs/specs/SPEC-media-profiles-and-variants.md`

## 1. Objetivo o problema

Completar el alta de Media para que `/admin/media/new` permita crear una Media con
su archivo original `content/default` y variantes y formatos de compatibilidad
del perfil `content`, en una sola operación y con las mismas reglas de validación
que la edición.

Hoy el alta solo sube `content/default`; las variantes y formatos de
compatibilidad solo pueden añadirse después desde la edición con **Add file**.
OpenGraph queda fuera de este incremento: se añade desde la edición como en
MED-02 y su uso SEO se retoma en el bloque de SEO. Esto obliga a subir la Media, volver a editarla y repetir el proceso por
cada archivo que ya se tenía preparado.

## 2. Contexto y evidencia

- `SPEC-media-foundation` y `SPEC-media-profiles-and-variants` están completadas.
  `MediaManager` ya implementa:
  - alta de `content/default` con metadatos de todos los idiomas;
  - `addFile` para añadir archivos por perfil y variante desde la edición;
  - variantes `w{width}` derivadas del ancho real y formatos de compatibilidad
    sobre `default`;
  - reglas de dimensiones compartidas, `slot-occupied`, `default-required`,
    límites de 20 archivos y 30 MiB por Media;
  - auditoría `media.create` y `media.file.add`.
- La tabla `media_files` ya admite todas las filas necesarias; no hace falta
  migración ni cambio de esquema.
- `Templates/Base/Resources/views/system/admin/media/new.blade.php` tiene un
  único campo `file` para el original.
- `resources/js/admin/media-upload.js` admite un único archivo por zona y rechaza
  arrastres múltiples; el alta no tiene zona para variantes ni OpenGraph.
- `PageController`/`MediaController::store` validan el archivo único y delegan en
  `MediaManager::create()`.
- La documentación de administración actual indica que OpenGraph y las variantes
  adicionales se añaden desde la edición.
- El feedback de validación del usuario pidió poder incluir las variantes «al
  momento» si ya se disponen de ellas.

## 3. Alcance

- Ampliar el formulario `/admin/media/new` para aceptar, en una sola petición:
  - `file`: archivo original obligatorio para `content/default`;
  - `variants[]`: archivos opcionales, varios, para variantes y formatos de
    compatibilidad del perfil `content`.
- Mantener el alta actual de metadatos (`alt` y `title` por idioma instalado) y
  la marca decorativa; los archivos comparten esos metadatos.
- Aplicar en el alta las reglas ya existentes de derivación de variante, formato,
  dimensiones, duplicados y límites, de forma atómica.
- Adaptar el componente de arrastrar y soltar para admitir varios archivos en la
  zona de variantes, manteniendo el rechazo de múltiples archivos en la zona de
  archivo único.
- Mantener sin cambios el listado, la edición, `Add file`, la URL pública, los
  perfiles y el esquema de datos.

### Fuera de alcance

- Redimensionado, recorte o generación automática de variantes.
- AVIF, SVG y procesamiento de imágenes.
- Cambios en la edición de Media o en el flujo `Add file`.
- Bloqueo de borrado por referencias o consumidores de Media.
- Alta de archivos OpenGraph (perfil SEO) y asociación `og_media_id` en Page.
- Cambios en Page, PageBuilder, Sitemap o SEO.
- Subida conjunta con idiomas por archivo: los metadatos siguen siendo por Media.

### Alcance diferido

- Alta de OpenGraph y asociación SEO: se retoman en el bloque SEO posterior a
  PageBuilder; mientras tanto OpenGraph se añade desde la edición como en MED-02.
- Crear una Media desde un archivo ZIP o una biblioteca externa.
- Edición masiva de metadatos por lote.
- Bloqueo de borrado de Media referenciada con enlaces a consumidores: se
  abordará con el primer consumidor (embed/Page) en su incremento.
- Cualquier cambio de esquema para almacenar más metadatos por archivo.

## 4. *Clash check*

- **SDD inicial:** Media sigue siendo entidad reutilizable con metadatos
  traducibles y perfiles de uso; no cambia el modelo de entidad.
- **ADR-0001:** sin Vue, SPA ni Inertia; el alta sigue en Blade y
  `media-upload.js` es JavaScript progresivo existente.
- **ADR-0002:** las etiquetas nuevas del formulario viven en el catálogo Base
  `en`; `alt` y `title` siguen siendo contenido editorial.
- **ADR-0003:** sin migración ni cambio de motor; las operaciones usan las tablas
  existentes.
- **ADR-0004 y ADR-0006:** se mantiene la presentación `system.admin.media.new`
  de Base y no se permite que datos editoriales seleccionen Blade.
- **SPEC-media-foundation y SPEC-media-profiles-and-variants:** se reutilizan
  sus reglas y su contrato de almacenamiento; no se modifican URLs, perfiles,
  variantes ni límites.
- **SPEC-pages-backoffice:** no se toca el contrato de embeds ni el contenido de
  Page.
- **Roadmap de contenido:** este incremento cierra el pendiente de alta con
  variantes; no adelanta PageBuilder ni SEO.
- **Metodología CSS:** si se añaden estilos para las nuevas zonas o listas de
  archivos, se carga y aplica la skill antes de editar CSS o marcado.
- **Seguridad de dependencias:** no se añaden dependencias Composer ni npm.

## 5. Requisitos y bloques técnicos aplicables

### 5.1 Formulario de alta

- `/admin/media/new` mantiene el panel de archivo original con un único `file`
  obligatorio.
- Se añade una zona opcional:
  - **Content variants**: `variants[]`, acepta varios archivos.
- Las dos zonas arrastran y sueltan:
  - `file` rechaza más de un archivo con el aviso existente de archivo único;
  - `variants[]` acepta varios archivos y muestra sus nombres;
  - todas mantienen el selector de archivos como alternativa accesible.
- Los campos de idioma (`alt`/`title` por idioma) y la marca decorativa se
  mantienen; con hasta seis idiomas siguen en pestañas y a partir de siete en
  selector con búsqueda.
- La presentación `system.admin.media.new` conserva el superadministrador y
  CSRF; se añaden las claves de UI necesarias en Base `en` y se exigen en
  `TemplateManifestValidator`.

### 5.2 Reglas de archivos

- Todos los archivos se validan antes de escribir en disco o crear filas:
  MIME real, extensión, tamaño, dimensiones, píxeles, nombre saneado, checksum y
  límites de archivo.
- **Variantes de contenido** (`variants[]`):
  - el formato real deriva del MIME;
  - si el ancho coincide con el del `content/default` original, el archivo se
    trata como formato de compatibilidad de `default`;
  - si el ancho es distinto, la clave de variante es `w{width}` derivada del
    ancho real;
  - todos los formatos de una misma variante deben compartir ancho y alto;
  - un ancho y formato ya ocupados, incluido `content/default` original, se
    rechazan con `slot-occupied`;
  - dos variantes de distinto ancho no pueden compartir ancho, y una variante no
    puede colisionar en ancho con `default`;
  - `w{width}` no puede superar los límites de ancho del validador;
  - no se acepta del cliente ninguna clave de variante ni perfil.
- **Límites agregados:** el número total de archivos
  (`1 + variants`) no supera `media.limits.files` (20) y la suma de
  tamaños no supera `media.limits.total_bytes` (30 MiB). Se comprueba antes de
  escribir.
- **Atomicidad:**
  - si un archivo falla validación, límites o colisiones, no se crea ninguna
    fila (`media`, `media_translations`, `media_files`), no queda ningún archivo
    en disco y no se registra auditoría;
  - si falla una escritura en disco, se eliminan los archivos ya escritos y no
    se crean filas;
  - si falla la transacción de base de datos o la auditoría, se eliminan los
    archivos escritos y se revierten las filas.
- La clave de almacenamiento de cada archivo sigue siendo determinista:
  `{publicId}/{profile}/{variant}.{format}`; la URL pública no cambia.

### 5.3 Dominio y auditoría

- La operación de creación de `MediaManager` acepta el original y las variantes
  opcionales de contenido, y reutiliza las reglas existentes de perfiles,
  variantes, dimensiones y capacidad sin duplicarlas.
- `MediaManager::create()` mantiene compatibilidad para llamadas existentes con
  el original único.
- La creación con variantes registra un único evento `media.create` cuyo estado
  posterior incluye todos los archivos creados; no se emiten eventos
  `media.file.add` para los archivos del alta inicial.
- Se conservan `media.create`, `media.update`, `media.replace`, `media.file.add`,
  `media.file.replace`, `media.file.delete` y `media.delete` para el resto de
  flujos.
- El estado auditado no incluye binarios, `storage_key`, discos ni credenciales.

### 5.4 Validación de la petición

- Las reglas Laravel aceptan `variants` como array opcional de archivos; cada
  archivo se valida después con el validador de Media.
- Los errores se asocian a `file` o `variants` y se muestran en la pantalla de
  alta; se conservan los valores de idioma y decorativa mediante old input.
- Un valor no array o una clave de variante/perfil enviada por el cliente se
  ignora o se rechaza sin afectar a la derivación del servidor.

### 5.5 Backoffice, Views y JavaScript

- La pantalla de alta se organiza en paneles: archivo original, variantes de
  contenido y Language; se mantiene el resto de la UX de Media y no se añade
  zona OpenGraph en el alta.
- `resources/js/admin/media-upload.js` admite zonas con varios archivos mediante
  un atributo de configuración; conserva el rechazo de múltiples archivos en la
  zona de archivo único y la limpieza del mensaje de error.
- Los nombres de todos los archivos seleccionados se muestran de forma accesible
  antes de enviar; no se permite que el formulario envíe archivos que la UI no
  muestra.
- No se añade un editor visual ni dependencias JavaScript nuevas.

### 5.6 Entrega, compatibilidad y documentación

- No hay migración de base de datos ni cambios en `composer.json` o `package.json`
  fuera de scripts de prueba si fueran necesarios.
- Las llamadas existentes a `MediaManager::create()` y las pruebas de MED-01/MED-02
  siguen siendo válidas.
- Documentación a actualizar: `docs/administration/media.md`,
  `docs/developers/media.md`, `docs/developers/frontend-styling.md` si cambia el
  patrón de subida, `docs/architecture/content-delivery-roadmap.md` y
  `CHANGELOG.md`.
- `php artisan cms:template:sync` sigue siendo necesario tras cambios de
  catálogo o presentación.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- Superadministrador y CSRF en el alta.
- Validación en servidor de todos los archivos, derivación de variantes,
  dimensiones, formatos, límites y colisiones; nunca se confía en valores de
  variante o perfil enviados por el cliente.
- Ninguna clave de almacenamiento se construye con datos del usuario.
- Atomicidad de la creación: sin filas, archivos ni auditoría parciales.
- Auditoría de la creación sin binarios, claves internas ni secretos.
- Accesibilidad del formulario y de las zonas de arrastre; foco visible, etiquetas
  asociadas y mensajes de error anunciados.
- Cobertura proporcional por criterio, con pruebas enfocadas antes de la suite y
  matriz SQLite/MySQL/MariaDB cuando aplique.

### Riesgos aceptados

- Si falla el disco después de escribir algún archivo, la limpieza se intenta de
  forma best-effort y puede quedar un huérfano; se registra sin exponer la clave.
- No se valida que una variante corresponda a un breakpoint de diseño; el ancho
  real es la única identidad de variante, como en MED-02.
- En errores de validación el navegador no conserva los archivos seleccionados;
  el usuario debe volver a seleccionarlos, mientras que los metadatos sí se
  conservan.

### Deuda técnica

- La edición masiva y el bloqueo de borrado por referencias quedan diferidos a
  sus incrementos.
- La limpieza durable de archivos huérfanos sigue diferida al consumidor y al
  almacenamiento remoto.

## 7. Criterios de aceptación

- **CA-01:** `/admin/media/new` muestra la zona de archivo original obligatoria,
  la zona opcional de variantes de contenido y los metadatos por idioma;
  mantiene pestañas hasta seis idiomas y selector con búsqueda a partir de siete.
- **CA-02:** Un alta con original, variantes de distinto ancho y formatos de
  compatibilidad sobre el ancho del original crea todas las filas, archivos y
  URLs esperadas, con un único evento `media.create` que incluye todos los
  archivos y sin claves internas.
- **CA-03:** El servidor deriva `default`/`w{width}` y el formato real de cada
  variante; ignora cualquier variante o perfil del cliente; rechaza dimensiones
  cruzadas, colisiones y `slot-occupied` con los códigos existentes.
- **CA-04:** Los límites de 20 archivos y 30 MiB se aplican al conjunto
  (`original + variants`) y se rechazan antes de escribir.
- **CA-05:** Cualquier archivo inválido, límite excedido, colisión o fallo de
  escritura/transacción/auditoría deja la base sin filas, el disco sin archivos y
  sin eventos de auditoría.
- **CA-06:** La zona de archivo único (original) rechaza arrastres múltiples; la
  zona de variantes acepta varios archivos y muestra todos los nombres; los
  errores de validación se muestran y conservan los metadatos introducidos.
- **CA-07:** Los metadatos `alt`/`title` por idioma, la marca decorativa, las
  reglas de `alt` obligatorio y el fallback se comportan igual que antes; la
  creación y la edición existentes siguen funcionando sin cambios.
- **CA-08:** Pruebas enfocadas, suite completa, matriz SQLite/MySQL/MariaDB, Pint,
  JS, build, audits y `security-audit` pasan; documentación y changelog están
  actualizados.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Formulario incompleto o inaccesible | HTTP/componente | Zonas, campos y pestañas/selector presentes; 403/419 | `docs/administration/media.md` |
| CA-02 | Creación incompleta o auditoría defectuosa | Integración/HTTP | Filas, archivos, URLs y un `media.create` completo sin claves internas | `docs/developers/media.md` |
| CA-03 | Variante o formato manipulado por el cliente | Integración/HTTP | `default`/`w{width}`, colisiones y códigos de error | `docs/developers/media.md` |
| CA-04 | Cuota excedida por el conjunto | Integración | Rechazo antes de escribir; sin filas ni archivos | `docs/administration/media.md` |
| CA-05 | Persistencia parcial o archivo huérfano | Integración | Base/disco/auditoría intactos ante fallo | `docs/developers/media.md` |
| CA-06 | Zona de arrastre incoherente o pérdida de datos | JS/HTTP | Pruebas JS de zonas simples/múltiples y errores de formulario | `docs/administration/media.md` |
| CA-07 | Regresión de metadatos o creación existente | Integración/HTTP | Pruebas MED-01/MED-02 verdes y fallback intacto | `docs/administration/media.md` |
| CA-08 | Regresión transversal | Suite/matriz/build | Gates en verde | `CHANGELOG.md`, roadmap |

## 9. Plan de implementación

Cada fase sigue `Red -> Green -> Refactor`, con pruebas enfocadas antes de la
suite afectada.

1. Extender la operación de dominio de creación y sus pruebas de dominio con
   original, variantes, formatos de compatibilidad, límites, colisiones y
   compensación (CA-02 a CA-05, CA-07).
2. Actualizar `MediaController::store` y las reglas de petición para los nuevos
   campos y errores, manteniendo autorización y CSRF (CA-01, CA-03 a CA-05).
3. Adaptar la vista `system.admin.media.new` a los paneles y zonas de archivos,
   añadir claves de UI y actualizar el manifiesto (CA-01, CA-06).
4. Extender `media-upload.js` y sus pruebas para zonas de varios archivos,
   manteniendo el rechazo de múltiples en zonas de archivo único (CA-06).
5. Actualizar documentación y `CHANGELOG.md` (CA-08).
6. Ejecutar pruebas enfocadas, suite completa, matriz SQLite/MySQL/MariaDB, Pint,
   JS, build, audits y `security-audit` (CA-08).

## 10. Decisiones abiertas

No aplica. OpenGraph queda fuera de este incremento y se retoma en el bloque SEO.
Los nombres de campos se fijan como `file` (original único) y `variants[]`
(variantes de contenido múltiples); no se añade `opengraph` al alta.
