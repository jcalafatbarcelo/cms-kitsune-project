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

El parcial público se documenta en
[Media](media.md) y [CMS Templates](cms-templates.md).
