# ADR-0007: Contrato de embeds tipados y presentación de Media

- **Fecha:** 2026-12-27 23:48 UTC
- **Última actualización:** 2026-12-27 23:48 UTC
- **Estado:** Propuesto
- **Autores:** Responsable del proyecto y OpenCode (asistencia de redacción)
- **Reemplaza a:** No aplica
- **Reemplazado por:** No aplica

## Ámbito e impacto transversal

Componentes afectados: Pages, Media, TinyMCE, CMS Templates (Base) y renderizado
público.

Restricción transversal: el contenido editorial solo puede almacenar marcadores
tipados con referencias opacas y campos declarados por el content type. Los
módulos confiables registran tipos de embed y resolutores en código; los
templates poseen el marcado visible. Ningún dato editable selecciona vistas
Blade, clases, rutas, scripts ni HTML ejecutable. Media sigue siendo un módulo
reutilizable e independiente de Pages; Pages actúa como consumidor y adaptador
del primer embed real.

Fuera de alcance: PageBuilder, persistencia JSON de bloques, SEO/OpenGraph,
Sitemap, manifiestos externos de embeds de terceros, variantes de presentación
adicionales, procesamiento de imágenes y bloqueo de borrado de Media
referenciada.

## Contexto

`SPEC-pages-backoffice` definió un contrato genérico de embeds con marcador
`<cms-embed data-type data-ref data-variant>` y dejó su materialización como ADR
para cuando lo consumiera Media. La implementación actual ya tiene el registro,
el parser, el resolver y el renderer, pero:

- `EmbedType::resolve()` no recibe el locale, por lo que un tipo basado en Media
  no puede resolver `alt` y `title` con el fallback localizado;
- no existe un tipo `media.image` ni una vista Base distinta del placeholder;
- no se implementó el manifiesto declarativo validado por hash mencionado en la
  Spec histórica;
- el borrado de Media no está bloqueado, por lo que una referencia puede quedar
  huérfana y debe degradarse de forma segura.

Media ya expone un identificador público estable (`public_id`), metadatos
traducibles y `MediaRenderData` con las fuentes de art direction y el `<picture>`
público. El siguiente incremento necesita un contrato claro para usarlo en
rich-text y en campos tipados de Page sin convertir el contenido en HTML
ejecutable ni acoplar Media a Pages.

## Restricciones

- **Técnicas:** Laravel/Eloquent, Blade, TinyMCE existente y JavaScript sin
  dependencias nuevas; la matriz SQLite/MySQL/MariaDB debe seguir pasando; no se
  requiere migración de esquema para los campos tipados.
- **Funcionales:** Media no depende de Pages; el contenido no selecciona vistas
  ni código; las referencias usan `public_id`; una Media eliminada degrada al
  placeholder; el `<picture>` Base ya ocupa el ancho del contenedor con
  `object-fit: cover`.
- **Temporales:** este incremento es la entrada del orden acordado en el roadmap
  antes de PageBuilder y SEO.
- **Económicas:** no aplican; no se añaden servicios ni dependencias de pago.
- **Equipo:** el mantenimiento corresponde a los módulos Pages, Media y al
  template Base; los tipos se registran desde código confiable y no desde
  configuraciones administrativas.

## Decisión

1. **Contrato genérico en Pages.** `EmbedType` sigue siendo la interfaz de
   registro en Pages, ahora con resolución dependiente de locale y locale
   predeterminado. Los tipos se registran por código confiable con metadatos
   declarativos de identificador, variantes, variante por defecto y capacidad de
   resolución. No se introduce un manifiesto JSON validado por hash en este
   incremento: esa validación queda diferida hasta que existan paquetes externos
   de embeds; la Spec histórica se interpreta con esta precisión registrada por
   el ADR.
2. **Adaptador `media.image` en Pages.** Pages registra el tipo `media.image`
   como adaptador de lectura de Media y usa `Media`/`MediaRenderData` para
   devolver un payload tipado con `public_id`, `alt`, `title`, `sources` y
   `fallback`. Media no conoce Pages. La referencia es el `public_id` ULID y el
   payload se resuelve en el locale del render con fallback al idioma
   predeterminado de frontend. Si la Media no existe o fue eliminada se devuelve
   un embed degradado.
3. **Variante inicial única `default`.** `media.image` declara solo `default`.
   El mecanismo de variantes se conserva y se prueba con un proveedor de prueba
   con varias variantes y con el fallback a `default` ante variantes
   desconocidas. No se añade `wide`: el `<picture>` Base ya ocupa el ancho del
   contenedor con `object-fit: cover`; futuras variantes deberán representar un
   cambio real de presentación.
4. **Presentación.** Se mantiene `public.embed.default` como punto de extensión
   del template. La vista Base despacha el tipo validado `media.image` a su
   parcial de imagen y conserva el placeholder para tipos desconocidos o
   degradados. El marcador no almacena HTML renderizado ni rutas Blade. El
   contenido de `rich-text` conserva el HTML sanitizado ordinario y representa
   las imágenes únicamente mediante `<cms-embed>` validado.
5. **Campos tipados.** Los content types declaran campos `text`, `rich-text` y
   `media`; se almacenan en `page_translation_contents` por clave y sin
   migración. `rich-text` declara `hero.media` opcional + `body.content`;
   `system.static` declara `heading`, `message` e `image` con fallback al catálogo
   Base, sin perder su condición de tipo no seleccionable. Las referencias
   `media` usan el mismo `public_id` y la misma degradación segura que los
   embeds.

## Criterios de decisión

1. Seguridad: impedir ejecución de HTML, Blade, rutas o código desde contenido
   editable; validación en servidor como autoridad.
2. Bajo acoplamiento: Media permanece independiente de Pages y reutilizable por
   otros consumidores.
3. Reutilización: un único contrato de referencia y renderizado de Media sirve
   para embeds y campos tipados.
4. Simplicidad evolutiva: preservar el contrato genérico existente y añadir
   capacidad sin introducir un sistema de manifiestos externos prematuro.
5. Compatibilidad: conservar `body.content`, el placeholder Base y las pruebas de
   Pages/Media existentes.

## Consecuencias positivas

- Media queda integrada en Pages con referencias estables y localizadas sin
  duplicar la lógica de `<picture>` ni de URLs.
- El contenido sigue siendo portable y seguro: solo guarda referencias y campos
  tipados, no HTML de presentación ni rutas de plantilla.
- El mecanismo de variantes y la presentación Base quedan preparados para
  evolucionar sin cambiar el marcador ni el esquema de datos.
- `system.static` y `rich-text` pueden editarse de forma uniforme desde el
  backoffice y la portada + texto se resuelve con `hero.media` +
  `body.content`.

## Consecuencias negativas

- `EmbedType::resolve()` cambia de firma para incluir locale y locale
  predeterminado; las implementaciones y pruebas existentes deben adaptarse.
- El registro por código confiable no permite todavía embeds aportados por
  paquetes externos; los manifiestos por hash quedan diferidos.
- La variante única `default` limita inicialmente las opciones visuales; nuevas
  variantes requerirán contrato, vista Base y pruebas adicionales.
- Una Media eliminada deja un placeholder degradado en lugar de impedir el
  borrado; la detección de referencias consumidoras queda pendiente.

## Alternativas consideradas

### Alternativa A: insertar HTML `<img>` o `<picture>` directamente en rich-text

Descripción: permitir que TinyMCE pegue el HTML renderizado de la imagen en el
contenido.

Ventajas: implementación aparentemente inmediata y sin contrato de embeds.

Desventajas: el HTML almacenado contiene URLs y presentación; el contenido puede
manipularse fuera del editor, duplica la lógica de `<picture>` y dificulta la
degradación y la evolución de Media.

Motivo de descarte: contradice el contrato de embeds, la sanitización y la
propiedad del template sobre el marcado.

### Alternativa B: mover el contrato de embeds a Core para que Media registre el tipo

Descripción: extraer el registro y el marcador a Core para evitar que Pages
conozca Media.

Ventajas: Media podría registrar su tipo sin depender de Pages.

Desventajas: amplía el alcance arquitectónico, obliga a mover contratos
existentes y añade una capa común antes de que exista un segundo consumidor
independiente.

Motivo de descarte: Pages es el consumidor editorial y puede actuar como
adaptador de lectura de Media manteniendo Media independiente; el contrato
genérico ya vive en Pages.

### Alternativa C: manifiesto JSON de embeds validado por hash en este incremento

Descripción: materializar el manifiesto declarativo mencionado en
`SPEC-pages-backoffice` y validarlo por hash al registrar cada tipo.

Ventajas: mayor formalización para tipos aportados por paquetes externos.

Desventajas: complejidad prematura sin paquetes externos, necesidad de definir
ubicación, hash y distribución de manifiestos, y duplicación con el registro de
código confiable actual.

Motivo de descarte: se difiere hasta que existan embeds de terceros; el ADR deja
constancia de la precisión sobre la Spec histórica.

### Alternativa D: crear una presentación específica `public.embed.media.image`

Descripción: añadir una nueva clave de presentación al enum y al manifiesto de
templates para cada tipo de embed.

Ventajas: un template podría implementar o sobrescribir selectivamente cada tipo
de embed.

Desventajas: amplía el enum y el manifiesto por cada tipo, y no es necesario
mientras Base resuelva un único punto de extensión genérico.

Motivo de descarte: se mantiene `public.embed.default` y se despacha por tipo
validado dentro de Base; si aparece la necesidad de sobrescritura selectiva se
podrá añadir una presentación específica más adelante.

### Alternativa E: variantes `default` y `wide`

Descripción: exponer dos variantes de presentación iniciales para `media.image`.

Ventajas: permitiría probar el selector de variante en producción.

Desventajas: el CSS Base actual hace que `picture` ocupe el 100 % del
contenedor con `object-fit: cover`; `wide` sería redundante o exigiría un
contenedor de página que todavía no existe.

Motivo de descarte: se expone solo `default`; el mecanismo de variantes se prueba
con un tipo de prueba y se reserva una segunda variante para cuando exista una
necesidad visual real.

## Revisión futura

Fecha de revisión o condición observable: al implementar el primer embed de un
módulo externo, cuando existan variantes de presentación adicionales o cuando
PageBuilder consuma referencias a Media.

Evidencia a evaluar: aparición de tipos de embed fuera de código confiable,
necesidad de sobrescritura por tipo en templates, nuevas variantes de diseño y
necesidad de detección de referencias antes de borrar Media.
