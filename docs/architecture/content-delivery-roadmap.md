# Roadmap de contenido, templates y navegación

## Propósito y estado

Este documento conserva el orden previsto para entregar contenido editorial,
Media, CMS Templates, localización pública, navegación y PageBuilder sin mezclar
sus fronteras. Está dirigido a contributors del core que reanuden el trabajo tras
completar un incremento.

> [!IMPORTANT]
> Este roadmap no aprueba comportamiento ni presenta capacidades como
> disponibles. Cada fila requiere su propia Spec concreta y aprobada antes de
> implementarse. El estado real se verifica siempre contra código, pruebas, Git,
> Specs y ADR vigentes.

Fuentes relacionadas:

- [SDD inicial](../context/SDD_Inicial.md): visión, `Page`/`PageTranslation`,
  Media con metadatos traducibles, publicación en cascada y menús independientes.
- [ADR-0001](../adr/ADR-0001-blade-vue-bajo-demanda.md): Blade como renderizado
  esencial y Vue bajo demanda.
- [ADR-0002](../adr/ADR-0002-ui-catalogs-json-modulares.md): textos estáticos
  de interfaz y propiedad de UI catalogs.
- [ADR-0004](../adr/ADR-0004-arquitectura-de-cms-templates.md): CMS Templates
  globales, Base, presentaciones y ciclo de vida.
- [Roadmap de localización](localization-roadmap.md): incrementos `LOC-*` y sus
  dependencias.

## Secuencia principal

| Orden | Incremento | Estado | Entrada | Resultado verificable |
| :--- | :--- | :--- | :--- | :--- |
| 1 | Fundación de CMS Templates | Completado | ADR-0004 aceptado | Base, manifiesto, ciclo de vida local y predeterminado gestionados por Core |
| 2 | Fundación de Pages | Completado | Fundación de CMS Templates completada | `Page`/`PageTranslation`, jerarquía, publicación en cascada y primera página Base renderizada en Blade |
| 3 | Rutas públicas localizadas | Completado | Pages especificado y registro de idiomas estable | Locale de petición, URL canónica, resolución a traducción y redirecciones |
| 4 | Fundación de Navigation | Completado | Pages y rutas públicas localizadas completadas | Menús independientes, ítems traducibles y visibilidad según disponibilidad pública |
| 5 | Backoffice mínimo | Completado | Contrato de presentaciones estable | Acceso de superadministrador por sesión, shell Blade y base segura para los flujos editoriales posteriores |
| 6 | Auditoría administrativa durable | Completado | Backoffice mínimo completado y primer flujo mutable planificado | Eventos inmutables y transaccionales de Pages, Menus y publicación, consultables por el superadministrador |
| 7 | Backoffice de Pages | Completado | Auditoría durable y fundación de Pages | Gestión web de páginas, traducciones, jerarquía, publicación, tipos de contenido y contenido editorial |
| 8 | Backoffice de Menus | Completado | Auditoría durable y fundación de Navigation | Gestión web de menús e ítems con referencia a Pages, selección de home por ítem y aislamiento por idioma |
| 9 | Fundación de Media | Completado | Backoffice de Pages y Menus, auditoría durable y contrato de embeds disponible | `Media` reutilizable con almacenamiento, metadatos localizados, validación, ciclo de vida, auditoría y referencia estable |
| 10 | Perfiles y fuentes de art direction de Media | Completado | Fundación de Media completada | Perfiles de uso `content`/`opengraph`, fuentes de art direction por breakpoint con prioridad automática y `none`, y OpenGraph, subidas manualmente, sin procesamiento automático ni rutas o HTML editables |
| 11 | Fundación de PageBuilder | Previsto | Fundación de Media completada; perfiles y fuentes de art direction de Media completados; Backoffice de Pages y Menus y contrato de presentación estables | Bloques declarativos, valores por instancia y locale, validación y renderizado Blade desde el backoffice |
| 12 | Sitemap transversal | Previsto | Pages publicados, Media estable y PageBuilder con referencias de imágenes | Sitemap de URLs e imágenes alimentado por proveedores, con caché e invalidación |
| 13 | Extensiones de CMS Templates | Previsto | PageBuilder o una necesidad de presentación comprobable | UI catalogs propios, configuración, assets, presentaciones y bloques aportados por templates |
| 14 | Tematización de vistas de sistema | Previsto | Módulo funcional y contrato de cada vista disponibles | Apariencia intercambiable de login, recuperación o backoffice sin alterar sus rutas, autorización o lógica |

El primer paso está implementado mediante `SPEC-template-foundation` y su matriz
SQLite, MySQL y MariaDB está verificada. La finalización no autoriza
automáticamente el paso 2: requiere su propia Spec concreta y aprobación
explícita.

`SPEC-pages-foundation` está completada. La primera presentación estática
resuelve las claves semánticas de UI a través del propietario del template
efectivo, sin persistir prefijos como `base::` en Pages.

`SPEC-public-localized-routes` está completada. Las URLs canónicas derivan los
slugs y ancestros de cada traducción, sin persistir paths completos ni acoplar
Navigation a la resolución de Pages.

`SPEC-navigation-foundation` está completada. Navigation mantiene árboles
visuales localizados y Blade obtiene sus destinos exclusivamente mediante el
contrato de URL pública de Pages.

`SPEC-template-presentation-resolution-foundation` está completada. Core
resuelve las presentaciones públicas de Pages y Navigation desde el template
efectivo o Base, sin permitir que datos editables seleccionen Blades o rutas;
sus criterios de aceptación, pruebas y quality gates han sido verificados.

`SPEC-minimal-admin-panel` está completada. Core incorpora el único
superadministrador, acceso por sesión, panel Blade y política HTTPS global, sin
introducir mutaciones administrativas. El backoffice sigue siendo el prerrequisito
operativo de PageBuilder: el editor no se iniciará como una superficie aislada ni
sin un entorno administrativo protegido que pueda alojarlo. La edición de
contenido, la gestión de idiomas y cualquier otra mutación administrativa
requieren sus propias Specs y, cuando corresponda, auditoría administrativa
durable.

`SPEC-admin-audit-foundation` está completada. Habilita el historial durable de
las mutaciones de Pages, Menus y publicación como requisito previo a exponerlas
desde la web. Los backoffice de Pages y Menus se planifican después de la auditoría
y antes de PageBuilder, porque los bloques editoriales necesitan páginas y
ubicaciones navegables ya gestionables.

`SPEC-pages-backoffice` está completada. Combina el backoffice de Pages y el de
Menus, traslada la selección de home a un ítem de menú y entrega el primer tipo de
contenido editorial `rich-text` con TinyMCE, sanitización en servidor y el contrato
de elementos insertables (embeds). La home deja de autoasignarse y ninguna Page
creada por el usuario se publica automáticamente.

La fundación de Media se planificó después del backoffice editorial y antes de
PageBuilder. `SPEC-media-foundation` está completada e implementa `MED-01`: una
entidad reutilizable con disco público, metadatos localizados (`alt` y `title`),
validación de ficheros, autorización, auditoría, ciclo de vida y una URL de
entrega estable generada desde el disco, que no depende de HTML editable ni de
una ruta PHP propia. `MED-02` implementa los perfiles de uso `content` y
`opengraph`, la gestión de archivos en el backoffice y la representación pública
`<picture>`; `MED-03` sustituye el modelo de variantes por ancho por fuentes de
art direction por breakpoint (`sm`, `m`, `t`, `nm`, `nt`, `d1`, `d2`, `d3`, `xl`)
y `none`, con prioridad automática por breakpoint y una imagen por bloque de
fuente. El paso 10
queda **completado** tras la validación funcional del usuario. No hay
procesamiento automático de imágenes. La integración con embeds, el ADR de entrega remota/CDN y
la comprobación de referencias al borrar quedan diferidos al incremento que
introduzca el primer consumidor. PageBuilder consumirá ambos sin administrar
ficheros ni inventar otra estrategia de traducción.

`og_media_id` y el resto del SEO editorial se retomarán en su propio incremento,
después de que Media exponga una referencia estable para esa columna; el perfil
OpenGraph ya está disponible.

El Sitemap se planifica como módulo transversal después de PageBuilder, no como
parte de Media. Pages aporta las URLs canónicas publicadas e indexables;
PageBuilder aporta únicamente las referencias de imágenes de sus bloques, nunca
URLs de contenido; Media resuelve cada referencia a una URL pública y sus
metadatos. El módulo Sitemap compone el XML, aplica límites de sitemap, cachea e
invalida ante publicación, despublicación, cambio de contenido o reemplazo de
Media. No se indexan imágenes huérfanas ni contenido no público.

> [!NOTE]
> La entrada “Sitemap transversal” es una decisión explícita de planificación
> futura. No forma parte de `MED-01`, no añade código en este incremento y
> requerirá su propia Spec aprobada antes de implementarse.

## Planificación de los siguientes incrementos (no aprobada)

> [!NOTE]
> Esta sección recoge decisiones de planificación para los siguientes
> incrementos. No aprueba comportamiento ni sustituye sus Specs; cada incremento
> requerirá su propia Spec aprobada antes de implementarse.

Estado al 1 de enero de 2027: `MED-01`, `MED-02` y `MED-03` están completados e
integrados en `main` (`PR #73` y `PR #74`). El alta de Media con fuentes de art
direction descrita en `docs/specs/SPEC-media-create-variants.md` (Completada)
está implementada y validada funcionalmente: `/admin/media/new` admite el
archivo original `default` y bloques `sources[]` opcionales del perfil
`content`, agrupados por breakpoint o `none`, con prioridad automática por
breakpoint, formato derivado del MIME y una operación atómica con límites por
defecto configurables de 10 archivos y 10 MiB por Media. La edición gestiona
fuentes, sus breakpoints —recalculando automáticamente la prioridad— y archivos;
OpenGraph mantiene su fuente `default` y se añade desde la edición. Los embeds
tipados, los campos declarativos de Page, el footer con versión y los packs de
idioma manuales están integrados y publicados en `v0.2.0`; el pack `es_ES`
independiente está disponible como `v0.2.0`. La fundación de PageBuilder (paso
11) es el siguiente incremento previsto y requiere su propia Spec aprobada.

Orden acordado:

1. **Embed de imagen en rich-text y campos tipados de Page — Completado.**
   Materializado mediante `SPEC-page-media-embeds-and-fields` (Completada),
   `ADR-0007` (Aceptado), integrado en `main` mediante la PR #76 y publicado en
   `v0.2.0`.
   - Tipo de embed `media.image` (nombre semántico; el render actual es
     `<picture>`), con variantes de diseño, `EmbedType` registrado, vista Base
     del embed, selector de Media en TinyMCE y ADR de embeds por ser Media el
     primer consumidor. `cms-embed` es genérico para cualquier tipo de elemento,
     no solo Media.
   - Campos declarativos por content type (`text`, `rich-text`, `media`),
     formulario uniforme en backoffice y selector de Media reutilizable.
   - `system.static` editable de forma natural con campos `heading`, `message`
     e `image` y fallback al catálogo Base, sin perder su condición de tipo de
     sistema no seleccionable al crear Pages. Portada + texto se resolvería con
     `hero.media` + `body.content`.
   - Una Media inexistente o eliminada se degrada al placeholder del embed. Por
     ahora no se bloquea el borrado de Media referenciada; mejora futura
     anotada: registrar referencias y mostrar enlaces a las páginas o bloques
     consumidores en pestaña nueva.
2. **Fundación de PageBuilder** (paso 11) — siguiente incremento previsto.
3. **Bloque SEO/OpenGraph** después de PageBuilder: `og_media_id`, selector
   limitado a Media con perfil `opengraph`, metaetiquetas y
   `MediaRenderData::openGraph()`.

`SPEC-page-media-embeds-and-fields` (Completada) y `ADR-0007` (Aceptado)
materializan el orden 1: el embed `media.image` como adaptador de lectura de
Media, los campos tipados `text`/`rich-text`/`media` por content type, el
selector de Media reutilizable (campo y TinyMCE) y el render público de campos
con fallback Base y degradación al placeholder. La implementación está integrada
en `main` y publicada en `v0.2.0`; la fundación de PageBuilder (orden 2) y el
bloque SEO/OpenGraph (orden 3) siguen previstos y requieren sus propias Specs.

## Dependencias de localización

La secuencia principal no sustituye `LOC-02` a `LOC-08` ni altera sus estados.
Los hitos que deben coordinarse son:

- La fundación de Pages consume el registro de idiomas disponible desde LOC-01,
  pero no introduce todavía selección HTTP, prefijos ni contenido accesible en
  varios locales.
- Las rutas públicas localizadas reúnen el flujo HTTP previsto en LOC-05 y la
  parte de URL, locale y canonicidad de LOC-06. La precedencia implementada es
  URL explícita, sesión válida, negociación inicial del navegador y, por último,
  el predeterminado de frontend; véase
  [SPEC-public-localized-routes](../specs/SPEC-public-localized-routes.md).
- Navigation necesita la disponibilidad pública localizada para no ofrecer
  destinos sin traducción publicable; su integración con los items de menú de
  LOC-06 se concretará en su propia Spec.
- LOC-02 (overrides) está implementado con gestión por Artisan en esta fase y
  resolución en Core y CMS Templates. LOC-03 es obligatorio antes de exponer
  mutaciones de idiomas u overrides en el backoffice mediante LOC-04.
- Media debe estar estable antes de PageBuilder: este consume una referencia
  tipada y un perfil de representación, pero no administra ficheros ni metadatos
  localizados. El contrato de embeds se fija con Media y no convierte las
  referencias editoriales en rutas o HTML ejecutable.
- PageBuilder corresponde a LOC-07 para sus valores traducibles; sus bloques no
  son CMS Templates ni UI catalogs.
- Sitemap depende de Pages publicados, Media estable y PageBuilder con
  referencias de imágenes. No genera URLs de contenido ni indexa Media huérfana;
  la decisión se retomará en su propia Spec después de PB-01.

## Cómo reanudar tras cada incremento

1. Confirmar que la Spec anterior está `Completada` con criterios, pruebas,
   documentación y quality gate cerrados.
2. Consultar esta tabla y el roadmap de localización, seleccionando solo un
   incremento cuya entrada esté satisfecha.
3. Leer los ADR, Specs y código afectados; realizar un clash check contra el
   estado real.
4. Crear o actualizar la siguiente Spec, mantenerla en `Borrador` o `Propuesta`
   hasta recibir aprobación explícita y no implementar comportamiento antes de
   esa aprobación.
5. Actualizar este roadmap y el de localización solo en el cambio que altere un
   estado real, sin inferir disponibilidad de un incremento futuro.
