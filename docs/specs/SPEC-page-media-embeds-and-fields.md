# SPEC: Embeds de imagen de Media y campos tipados de Page

- **Estado:** Completada
- **Perfil:** feature
- **Origen de la planificación:** Orden acordado en `docs/architecture/content-delivery-roadmap.md` y decisiones de planificación del 27 de diciembre de 2026.
- **Spec relacionada:** `docs/specs/SPEC-pages-backoffice.md`, `docs/specs/SPEC-media-foundation.md`, `docs/specs/SPEC-media-profiles-and-variants.md`, `docs/specs/SPEC-media-create-variants.md`
- **ADR relacionado:** `docs/adr/ADR-0007-contrato-de-embeds-tipados.md`

## 1. Objetivo o problema

Entregar la primera integración real de Media con Page: un embed `media.image`
insertable en contenido `rich-text` y campos tipados declarados por content type
(`text`, `rich-text` y `media`) editables de forma uniforme en el backoffice.

Hasta ahora Pages tiene el contrato genérico de embeds (`cms-embed`), un
placeholder Base y un tipo `rich-text` con un único contenido `body.content`.
`system.static` no es editable y no existe forma de seleccionar una Media para
mostrarla fuera de un fragmento HTML. Este incremento convierte Media en el
primer consumidor real del contrato de embeds y permite portada + texto con
`hero.media` + `body.content`, sin adelantar PageBuilder ni SEO.

## 2. Contexto y evidencia

- `EmbedType`, `EmbedTypeRegistry`, `EmbedMarkerParser`, `EmbedResolver` y
  `EmbedHtmlRenderer` ya existen en `Modules/Pages`; el marcador
  `<cms-embed data-type data-ref data-variant>` se valida y se sustituye en el
  render. `ResolvedEmbed` contiene tipo, variante, payload y estado degradado.
- `EmbedType::resolve(string $reference)` no recibe locale, por lo que un tipo
  basado en Media no puede resolver `alt`/`title` con fallback localizado.
- Base solo tiene `public/embed/default.blade.php` como placeholder y la
  presentación `public.embed.default`; no existe vista `media.image`.
- `ContentType` solo declara `editor()`, `contentKey()` y `policy()`; no hay
  campos declarativos ni formulario uniforme. `rich-text` usa `body.content` y
  `system.static` no es editable.
- `Media` expone `public_id` ULID estable, `MediaRenderData::content()` y la
  representación `<picture>` con fuentes de art direction, prioridades y formatos
  `webp`/`jpg`/`png`/`gif`.
- La representación Base de `<picture>` ocupa el ancho del contenedor padre y la
  imagen lo cubre con `object-fit: cover`; por tanto, el comportamiento por
  defecto ya es ancho completo del contenedor.
- `docs/specs/SPEC-pages-backoffice.md` dejó el contrato de embeds sin ADR hasta
  que lo consumiera Media; su redacción menciona un manifiesto validado por hash
  que el código actual no implementa.
- No hay consumidores de Media todavía; el borrado de Media referenciada no se
  bloquea y una referencia ausente debe degradarse al placeholder.

## 3. Alcance

- Ampliar el contrato de embeds y fijarlo mediante `ADR-0007`:
  - registro por código confiable de tipos con metadatos declarativos;
  - resolución con locale y locale predeterminado;
  - tipo `media.image` con referencia `Media.public_id`, payload tipado y
    degradación segura;
  - variante inicial única `default`; el mecanismo de variantes queda preparado
    y probado sin exponer variantes ficticias.
- Integrar `media.image` en `rich-text` mediante un botón/acción de TinyMCE y un
  selector de Media reutilizable.
- Incorporar la vista Base de `media.image` y el render público de embeds con
  degradación al placeholder.
- Declarar campos por content type (`text`, `rich-text`, `media`) y renderizar
  un formulario uniforme en el backoffice:
  - `rich-text`: `hero.media` (`media`, opcional) + `body.content` (`rich-text`);
  - `system.static`: `heading` (`text`), `message` (`text`) e `image` (`media`,
    opcional), con fallback al catálogo Base para `heading`/`message`.
- Mantener `system.static` no seleccionable al crear Pages.
- Resolver los campos tipados en el render público y conservar los fallbacks de
  contenido `base`/`key` y la compatibilidad con `body.content`.
- Reutilizar el selector de Media en el formulario de Page y en TinyMCE mediante
  una ruta administrativa protegida de opciones de Media.
- Actualizar pruebas, documentación de Pages/Media/TinyMCE, roadmap y
  `CHANGELOG.md`.

### Fuera de alcance

- PageBuilder, bloques declarativos, persistencia JSON y su editor.
- SEO/OpenGraph, `og_media_id`, metaetiquetas y Sitemap.
- Variantes de embed adicionales (`contained`, `full-bleed`, etc.) y diseños
  visuales nuevos.
- Bloqueo de borrado de Media referenciada o enlaces a consumidores.
- Manifiestos JSON de embeds validados por hash y paquetes externos de embeds.
- Procesamiento de imágenes, CDN/S3, AVIF/SVG u otros formatos.
- Nuevos roles, permisos o cambios en la autenticación del backoffice.
- Cambios en el contrato de presentaciones de sistema o en la arquitectura de
  plantillas.

### Alcance diferido

- Manifiestos declarativos externos validados por hash cuando existan módulos o
  paquetes de terceros que registren embeds.
- Variantes de presentación adicionales cuando el diseño o un template concreto
  las necesite.
- Bloqueo de borrado de Media referenciada y enlaces a páginas consumidoras.
- Presentaciones específicas por tipo de embed en el manifiesto de templates si
  la vista genérica deja de ser suficiente.

## 4. *Clash check*

- **SDD inicial:** el PageBuilder declarativo sigue previsto; este incremento solo
  entrega campos tipados y el primer embed de Media, no el editor de bloques.
- **ADR-0001:** se mantiene Blade y la mejora progresiva en JavaScript; el
  selector de Media y TinyMCE son islas existentes, sin SPA ni Inertia.
- **ADR-0002:** las etiquetas nuevas de administración viven en el catálogo Base
  `en`; `alt`, `title`, `heading`, `message` y `body.content` son contenido
  editorial, no claves de UI.
- **ADR-0003:** no hay migración de esquema; se reutiliza
  `page_translation_contents`. La matriz SQLite/MySQL/MariaDB sigue siendo
  aplicable a las pruebas de integración.
- **ADR-0004 y ADR-0006:** el template efectivo sigue siendo propietario de la
  presentación; el contenido solo guarda marcadores y referencias validadas.
- **SPEC-pages-backoffice:** se materializa el contrato de embeds diferido; el
  ADR-0007 decide sobre el manifiesto declarativo y el registro por código. La
  Spec histórica no se reescribe; el ADR deja constancia de la precisión.
- **SPEC-media-foundation / profiles / create-variants:** se consume
  `public_id`, `MediaRenderData::content()` y el `<picture>` existente; no se
  modifica el almacenamiento ni la creación de Media. El borrado sigue sin
  bloquearse y las referencias ausentes se degradan.
- **Roadmap de contenido:** corresponde al orden 1 acordado; no adelanta
  PageBuilder, SEO/OpenGraph ni Sitemap.
- **Metodología CSS v1.0.2:** cualquier clase o estilo nuevo para el embed o el
  selector se revisará con la skill antes de editarlo, en mobile-first y WCAG AA.
- **Seguridad de dependencias:** no se añaden dependencias Composer/npm; TinyMCE
  ya está integrado y el selector usa JavaScript nativo o módulos existentes.

## 5. Requisitos y bloques técnicos aplicables

### 5.1 Contrato de embeds y ADR

- El marcador sigue siendo `<cms-embed data-type="..." data-ref="..."
  data-variant="..."></cms-embed>` con gramática validada y sin HTML ejecutable.
- Los tipos se registran por código confiable con metadatos declarativos
  (identificador, variantes, variante por defecto y capacidad de resolución);
  el ADR-0007 documenta la decisión y la diferencia con el manifiesto por hash
  mencionado en `SPEC-pages-backoffice`.
- `EmbedType::resolve()` recibe la referencia, el locale y el locale
  predeterminado; `EmbedResolver`/`EmbedHtmlRenderer` propagan el locale del
  render público y usan el idioma predeterminado de frontend para el fallback de
  Media.
- `media.image` se implementa como adaptador de lectura en Pages sobre `Media` y
  `MediaRenderData`: Media no depende de Pages. La referencia es el `public_id`
  ULID; el payload tipado contiene los datos de imagen resueltos (`alt`,
  `title`, `sources`, `fallback`, `public_id`) y el render degrada a placeholder
  si el tipo no existe, la referencia no resuelve o la Media fue eliminada.
- Variantes de `media.image`: solo `default` en este incremento. El mecanismo de
  variantes se prueba con un proveedor de prueba con varias variantes y con el
  fallback a `default` para variantes desconocidas; no se expone una variante
  ficticia en producción ni se añade `wide`, porque el `<picture>` Base ya ocupa
  el ancho del contenedor con `object-fit: cover`.
- Presentación: se mantiene `public.embed.default` como punto de extensión del
  template; la vista Base despacha el tipo validado `media.image` a su parcial
  de imagen y conserva el placeholder para tipos desconocidos o degradados. El
  contenido no selecciona vistas Blade.

### 5.2 Render de `media.image` y TinyMCE

- La vista Base de `media.image` reutiliza la misma representación `<picture>`
  de Media (fuentes de art direction, orden de formatos y fallback) y no duplica
  reglas de URLs ni de prioridad.
- TinyMCE incorpora una acción de inserción de Media que abre el selector
  reutilizable y genera el marcador con `data-type="media.image"`,
  `data-ref="{public_id}"` y `data-variant="default"`.
- TinyMCE y su esquema de edición conservan `cms-embed` y sus atributos; la
  política de sanitización de `rich-text` sigue admitiendo solo esos atributos y
  el servidor vuelve a validar el marcador al guardar.
- El HTML almacenado no contiene `<picture>`, URLs de imagen ni datos de
  presentación; el render se realiza en el punto de render público.

### 5.3 Campos tipados y almacenamiento

- `ContentType` declara una lista de campos con clave, tipo (`text`, `rich-text`
  o `media`), obligatoriedad/opcionalidad y metadatos de validación/UI. Se
  conserva compatibilidad con las operaciones existentes sobre `body.content`.
- Almacenamiento reutilizando `page_translation_contents`:
  - `text`: texto plano validado (sin HTML);
  - `rich-text`: HTML sanitizado por el editor del tipo y política existente;
  - `media`: `Media.public_id` validado;
  - una fila por `(page_translation_id, key)`; no hay migración de esquema.
- Campos:
  - `rich-text`: `hero.media` (`media`, opcional) y `body.content`
    (`rich-text`, editor TinyMCE);
  - `system.static`: `heading` (`text`), `message` (`text`) e `image` (`media`,
    opcional).
- `system.static` sigue siendo un tipo de sistema no seleccionable al crear
  Pages; su edición permite guardar sus campos y, si faltan, `heading`/`message`
  usan las claves Base `page.home.under-construction.heading` y
  `page.home.under-construction.message`, mientras `image` no muestra imagen.
- Una referencia `media` debe existir al guardar; si la Media se elimina
  después, el render degrada al placeholder del embed. No se bloquea el borrado.
- Validación en servidor de claves declaradas, tipos, longitudes, controles
  Unicode, HTML sanitizado y referencias; las claves desconocidas o valores
  inválidos se rechazan sin persistir cambios parciales.
- Guardado atómico por traducción; los eventos de auditoría existentes registran
  las claves afectadas sin guardar el HTML completo ni secretos.

### 5.4 Backoffice uniforme y selector de Media reutilizable

- La edición de Page renderiza los campos del content type en el panel de cada
  traducción: input/textarea para `text`, `textarea` con TinyMCE para
  `rich-text` y selector de Media para `media`.
- Se mantiene el coordinador de traducciones y TinyMCE existente; varios
  textareas `rich-text` por panel siguen serializando inicialización/cierre.
- Selector de Media reutilizable:
  - componente/parcial Blade y módulo JavaScript reutilizables, sin dependencias
    nuevas;
  - alimentado por una ruta administrativa de solo lectura protegida por
    superadministrador que devuelve opciones de Media de perfil `content`
    (`public_id`, nombre, dimensiones, URL de miniatura y metadatos accesibles),
    sin claves internas de almacenamiento ni datos privados;
  - usado tanto por el campo `media` como por el diálogo de inserción de
    TinyMCE, con búsqueda/filtro accesible y degradación sin JavaScript cuando
    sea posible.
- El campo `media` muestra la Media seleccionada, permite sustituirla o
  vaciarla si es opcional y conserva el valor ante errores de validación.
- Los errores muestran mensajes localizados en Base `en` y conservan el estado
  del formulario.

### 5.5 Render público de campos

- `PublicPageResolver` obtiene los campos declarados de la traducción y entrega
  al template un mapa tipado de valores resueltos, manteniendo `$content` para
  `body.content` como compatibilidad con templates existentes.
- `rich-text`:
  - `hero.media` se resuelve con `MediaRenderData::content()` para el locale y
    el idioma predeterminado; si el campo opcional no tiene valor guardado no
    se renderiza nada, y solo si una referencia guardada deja de resolverse se
    degrada al placeholder;
  - `body.content` conserva la sanitización, el fallback `base`/`key` y el
    render de embeds existente.
- `system.static`:
  - renderiza `heading`, `message` e `image` con la presentación Base;
  - `heading` y `message` usan el catálogo Base cuando no hay contenido;
  - `image` no muestra imagen si no hay valor guardado y usa el mismo
    placeholder si una referencia guardada deja de resolverse.
- `public.page.standard` distingue el content type mediante los campos/valores
  tipados resueltos sin consultar modelos en la vista ni parsear Blade.
- No se introduce API pública nueva ni cambios en rutas públicas.

### 5.6 Documentación y compatibilidad

- Actualizar `docs/administration/pages-and-menus.md`, `docs/developers/pages.md`,
  `docs/developers/media.md`, `docs/developers/cms-templates.md`,
  `docs/architecture/content-delivery-roadmap.md` y `CHANGELOG.md` cuando el
  incremento esté cerrado.
- Mantener la compatibilidad de `PageManager::setContent()` y
  `body.content` para pruebas y contenido existente.
- No se requiere migración de datos; las Pages existentes conservan sus filas y
  los campos nuevos son opcionales.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- Autorización de superadministrador y CSRF en todas las mutaciones; ruta de
  opciones de Media protegida y de solo lectura.
- Validación y sanitización en servidor de todos los campos, marcadores,
  referencias `public_id` y contenido HTML; nunca se confía en la configuración
  del editor ni en datos del cliente.
- El contenido y los marcadores no pueden seleccionar Blade, clases, rutas,
  scripts, imports ni vistas; no se ejecuta HTML almacenado sin sanitizar.
- Degradación segura y accesible ante Media inexistente, tipo desconocido o
  payload no resuelto, sin exponer claves internas ni trazas.
- Auditoría transaccional de las mutaciones y conservación del estado del
  formulario ante errores.
- Accesibilidad WCAG AA del formulario, diálogo de selector y TinyMCE; respeto
  de la metodología CSS v1.0.2 en cualquier cambio de estilos.
- Pruebas enfocadas, suite completa, JS, Pint, build, audits y matriz
  SQLite/MySQL/MariaDB cuando aplique.

### Riesgos aceptados

- Las referencias a Media eliminada no bloquean el borrado y degradan al
  placeholder; los enlaces a páginas consumidoras quedan diferidos.
- La variante única `default` no cubre aún diseños de embed alternativos; el
  mecanismo queda preparado para añadirlos sin cambiar el marcador.
- La lista de opciones de Media puede requerir paginación o búsqueda avanzada
  cuando crezca la biblioteca; el selector debe mantener filtrado accesible.
- Los manifiestos de embeds de terceros y su validación por hash quedan
  diferidos al no existir paquetes externos en este incremento.

### Deuda técnica

- Presentaciones específicas por tipo de embed y manifiestos externos.
- Variantes de presentación adicionales y bloqueo de borrado con enlaces a
  consumidores.
- PageBuilder y persistencia JSON de bloques siguen en su propio incremento.

## 7. Criterios de aceptación

- **CA-01:** El ADR-0007 fija el contrato de embeds: registro por código
  confiable con metadatos declarativos, resolución con locale, referencia
  `public_id`, vista Base y degradación segura; la Spec y el ADR son coherentes
  entre sí y con las Specs relacionadas.
- **CA-02:** Existe el tipo `media.image` registrado en Pages como adaptador de
  Media; resuelve una Media por `public_id`, devuelve payload tipado con
  localización y degrada a placeholder si no existe o fue eliminada.
- **CA-03:** TinyMCE permite insertar `media.image` mediante el selector
  reutilizable y representa la imagen solo con el marcador `<cms-embed>`
  validado, mientras conserva el resto del contenido `rich-text` sanitizado; el
  render público sustituye el marcador por la vista Base reutilizando el
  `<picture>` de Media.
- **CA-04:** El mecanismo de variantes se prueba con un `EmbedType` de prueba y
  con el fallback de variante desconocida a `default`; `media.image` solo expone
  `default` en producción y el comportamiento por defecto ocupa el ancho del
  contenedor con `object-fit: cover`.
- **CA-05:** `rich-text` declara `hero.media` opcional y `body.content`;
  `system.static` declara `heading`, `message` e `image`; el formulario de
  edición renderiza ambos tipos de forma uniforme y `system.static` no es
  seleccionable al crear Pages.
- **CA-06:** Los campos `text`, `rich-text` y `media` se validan y persisten en
  `page_translation_contents` sin migración; valores inválidos, claves no
  declaradas, HTML no sanitizado o referencias inexistentes se rechazan sin
  cambios parciales y la auditoría no guarda HTML completo.
- **CA-07:** El render público de `system.static` usa `heading`, `message` e
  `image` con fallback al catálogo Base; `rich-text` renderiza `hero.media`
  opcional y `body.content` con embeds. Un campo `media` sin valor no muestra
  nada y una referencia guardada a una Media eliminada degrada al placeholder
  sin romper la página.
- **CA-08:** El selector de Media es reutilizable entre el campo de Page y
  TinyMCE, usa la ruta administrativa protegida de opciones y no expone claves
  internas ni datos privados.
- **CA-09:** Documentación, roadmap y `CHANGELOG.md` están actualizados; pruebas
  enfocadas, suite completa, JS, Pint, build, audits, matriz multi-motor y
  auditoría independiente pasan o declaran limitaciones sin marcar el incremento
  como completado.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Contrato de embeds ambiguo o contradictorio | Revisión/estructura | Spec y ADR validados; referencias cruzadas coherentes | `docs/adr/ADR-0007-contrato-de-embeds-tipados.md` |
| CA-02 | Tipo de embed ausente, no localizado o inseguro | Integración/HTTP | Resolución por `public_id`, payload localizado y degradación | `docs/developers/media.md`, `docs/developers/pages.md` |
| CA-03 | Marcador perdido, HTML ejecutable o render duplicado | Componente/HTTP + JS | Marcador guardado, `<picture>` reutilizado y salida escapada | `docs/administration/pages-and-menus.md` |
| CA-04 | Variantes ficticias o presentación incoherente | Unit/integración/componente | Variante de prueba, fallback `default` y CSS de contenedor | `docs/developers/frontend-styling.md` |
| CA-05 | Formulario no uniforme o tipo de sistema seleccionable | HTTP/componente | Campos declarados, selector por tipo y bloqueo de `system.static` | `docs/administration/pages-and-menus.md` |
| CA-06 | Persistencia parcial, XSS o referencia manipulada | Integración/HTTP | Validación servidor, transacción y auditoría sin HTML | `docs/developers/pages.md` |
| CA-07 | Regresión de home, fallback o página pública | HTTP/componente | Render de campos, fallback Base y placeholder | `docs/administration/pages-and-menus.md` |
| CA-08 | Selector no reutilizable o fuga de datos internos | HTTP/JS | Ruta protegida, componente reutilizable y opciones filtradas | `docs/administration/media.md` |
| CA-09 | Regresión transversal o documentación obsoleta | Suite/matriz/revisión | Gates en verde o limitaciones declaradas | `CHANGELOG.md`, roadmap |

## 9. Plan de implementación

1. Crear y validar el ADR-0007 y esta Spec; confirmar decisiones de revisión y
   rama.
2. Extender el contrato `EmbedType`/resolver con contexto de locale y registro
   declarativo por código; pruebas de contrato con proveedor de ejemplo.
3. Implementar el adaptador `media.image`, la vista Base del embed, la
   degradación al placeholder y la reutilización de `<picture>`.
4. Extender `ContentType` con campos declarativos (`text`, `rich-text`,
   `media`), adaptar `rich-text` y `system.static`, y conservar
   `body.content`/`PageManager::setContent()`.
5. Implementar el selector de Media reutilizable, la ruta administrativa
   protegida de opciones y el formulario uniforme de Page; integrar TinyMCE.
6. Resolver campos en `PublicPageResolver` y actualizar
   `public.page.standard` con fallback Base y degradación de Media.
7. Actualizar documentación y `CHANGELOG.md`; ejecutar pruebas, Pint, JS, build,
   audits, matriz SQLite/MySQL/MariaDB y auditoría independiente.

## 10. Decisiones abiertas

No aplica. Decisiones cerradas: `hero.media` opcional en `rich-text`;
`media.image` con variante inicial única `default`; registro de embeds por
código confiable con metadatos declarativos y ADR-0007; selector de Media
reutilizable con ruta administrativa protegida.
