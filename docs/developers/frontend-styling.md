# Convenciones de estilos frontend

## Objetivo

La creación y revisión de estilos del CMS sigue una única metodología para
mantener clases, componentes y respuestas responsive coherentes a medida que
crecen los módulos y los CMS Templates.

## Regla obligatoria

Antes de crear, modificar o revisar CSS, SCSS, estilos de componentes Vue,
atributos `class` en Blade, Vue o HTML, animaciones, variables CSS o media
queries, se debe cargar y aplicar la skill
[`metodologia-css`](../../.agents/skills/metodologia-css/SKILL.md).

La metodología detallada es la fuente de verdad para:

- nomenclatura BEM + OOCSS y namespaces;
- estructura y orden de las hojas de estilo;
- variantes, estados, contenido opcional, temas y hooks JavaScript;
- variables CSS, animaciones y breakpoints mobile-first;
- accesibilidad WCAG AA y la checklist de revisión.

## Flujo de contribución

1. Determinar si el cambio afecta a alguna superficie de estilos incluida en la
   regla obligatoria.
2. Cargar la skill desde el índice canónico
   [`.agents/skills/INDEX.md`](../../.agents/skills/INDEX.md).
3. Aplicar sus convenciones y completar su checklist antes de cerrar el cambio.
4. Mantener los cambios funcionales, los contratos de CMS Templates y la carga
   de assets dentro de la Spec aprobada que corresponda.

La skill no se aplica al contenido editorial, traducciones, menús ni catálogos de
interfaz cuando no introducen marcado, clases o estilos.

## Entradas Vite

Las presentaciones administrativas cargan `resources/css/admin.css`. Las
presentaciones públicas cargan `resources/css/public.css`; no existe una entrada
JavaScript pública mientras no haya interactividad pública. Los módulos
administrativos viven bajo `resources/js/admin/` y se cargan solo en las vistas
que los requieren.

## Zonas de subida y bloques de fuente de Media

Las pantallas administrativas de Media usan `resources/js/admin/media-upload.js`
como mejora progresiva sobre las zonas `c-admindropzone` de `admin.css`. Cada
zona declara `data-media-dropzone` y acepta un único archivo: si se arrastran
varios, muestra un aviso y no selecciona ninguno. En el alta de Media, el
contenedor `data-media-sources` agrupa bloques `data-media-source` con
breakpoint y un archivo, sin campo de prioridad; la prioridad se deriva
automáticamente en el servidor desde el breakpoint. **Add variant** clona el
último bloque con ids y nombres únicos (`sources[n][...]`), limpia el archivo y
mantiene el breakpoint seleccionado. **Remove variant** elimina el bloque cuando
hay más de uno y actualiza el número visible/ordinal de los restantes (sin
reenumerar `data-source-index`, `name` ni `id`); si solo queda uno, lo limpia
(archivo, nombre, error y breakpoint inicial) y lo conserva como plantilla vacía
para **Add variant**. **Add variant** y **Remove variant** se muestran solo cuando el
script está activo; sin JavaScript el bloque inicial no ofrece eliminación y
permite seleccionar breakpoint y archivo. En **Add file** y en la actualización
de una fuente, el formulario solo
envía breakpoint/fuente y archivo; el servidor recalcula la prioridad al cambiar
el breakpoint. El selector de perfil de **Add file** habilita solo las fuentes
válidas (`content` para breakpoints o `none`, `opengraph` solo para `default`).

Las etiquetas, avisos y errores se asocian a los inputs mediante `for`/`id` y
regiones `aria-live`/`role="alert"`. La agrupación de fuentes usa el componente
`c-adminsource` (`__list`, `__header`, `__title`, `__meta`, `__actions`) definido
en `admin.css` con variables de componente; el resto reutiliza `c-adminfieldset`,
`c-adminfilelist` y `c-admindisclosure`. No se añaden estilos para hooks `js-` ni
clases `a-` en el HTML.

## Estilos globales de Media

`resources/css/public.css` define estilos globales, sin clases propias de Media,
para las imágenes de contenido:

- El contenedor padre decide el ancho y, cuando corresponda, el alto disponible.
- `picture` ocupa ese espacio y la imagen lo cubre con `object-fit: cover` sin
  deformarse ni generar scroll interno.
- `figure` sin `figcaption` no recibe estilos de composición; las reglas de
  leyenda se limitan a `figure:has(> figcaption)` con un grid
  `minmax(0, 1fr) auto`.
- `figcaption` usa tipografía y color de apoyo con contraste WCAG AA.
- La base de navegadores es Chrome/Edge 105+, Safari/iOS 15.4+ y Firefox 121+;
  la degradación sin `:has()` es aceptable y no oculta la imagen.

El render público `<picture>` usa las media queries literales en `px` de los
breakpoints de la metodología (`sm`, `m`, `t`, `nm`, `nt`, `d1`, `d2`, `d3`,
`xl`) y una fuente `none` sin `media`; no se usa `@custom-media` porque el
proyecto no garantiza PostCSS. El parcial público se documenta en
[Media](media.md) y [CMS Templates](cms-templates.md).

## Selector de Media del backoffice

El selector reutilizable vive en `resources/js/admin/media-selector.js` y se
compone con el parcial Blade `cms-template-base::system.admin._media-field` y un
`<dialog data-media-picker>` único en la pantalla de edición de Page. Los bloques
`c-adminmediafield` (campo `media`) y `c-adminmediapicker` (diálogo) se definen en
`admin.css` con variables de componente y clases `__preview`, `__thumb`,
`__name`, `__actions`, `__header`, `__list`, `__option` y `__empty`. Siguen
mobile-first, contraste WCAG AA, foco visible y `aria`/`role` para el diálogo y
el `listbox`; el campo degrada a un `input` oculto editable sin JavaScript y el
diálogo no se muestra si no existe. Los hooks JavaScript (`data-media-field`,
`data-media-picker`, `data-media-option`) no se estilan con clases `js-`.
La previsualización de los marcadores `media.image` dentro de TinyMCE se
estiliza con `content_style` y reglas por `public_id` cargadas de
`media-selector.js`; es una ayuda de edición y no altera el HTML guardado.
