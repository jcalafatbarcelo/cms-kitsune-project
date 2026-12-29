# SPEC: Footer del backoffice con versión del producto

- **Estado:** Completada
- **Perfil:** feature
- **Origen de la planificación:** Decisiones de planificación del 29 de diciembre de 2026 para el primer release `v0.1.0`.
- **Spec relacionada:** `docs/specs/SPEC-minimal-admin-panel.md`, `docs/specs/SPEC-static-language-foundation.md`
- **ADR relacionado:** `docs/adr/ADR-0002-ui-catalogs-json-modulares.md`

## 1. Objetivo o problema

Añadir al backoffice un footer compartido con un copy breve y la versión del
producto, de modo que tras un despliegue pueda comprobarse visualmente si la
versión mostrada corresponde a la actualización esperada.

El producto no declara versión en `composer.json` ni en `package.json`; el tag y
el `CHANGELOG.md` son la fuente de verdad del release. Para que el backoffice
pueda mostrar la versión en runtime se incorpora un archivo `VERSION` en la raíz
como valor legible del producto desplegado.

## 2. Contexto y evidencia

- Las vistas administrativas de Base declaran cada una su propio documento HTML
  e incluyen `_navbar` y `<main class="c-adminshell">`; no existe layout ni
  footer compartido.
- `AdminPresentation::render()` entrega a las presentaciones `locale`, `text` y
  `errorDetails`; `$text` resuelve claves del `UI catalog` de Base con el locale
  de backoffice.
- `Templates/Base/Resources/lang/en.json` es el inventario de claves del
  template; el producto solo distribuye `en` y los locales adicionales son
  artefactos de despliegue opcionales.
- `resources/css/admin.css` concentra los componentes visuales del backoffice y
  se rige por `metodologia-css` (BEM + OOCSS, mobile-first y WCAG AA).
- No existe `VERSION` en la raíz. `resources/views/welcome.blade.php` ya usa
  `v{{ app()->version() }}`, que corresponde a la versión de Laravel y no a la
  del CMS; no se reutiliza.
- Las decisiones de versionado acordadas reservan `VERSION` para la versión del
  producto y dejan el tag y `CHANGELOG.md` como fuente de verdad del release.

## 3. Alcance

- Crear `VERSION` en la raíz con el valor inicial `0.1.0`.
- Añadir un servicio de aplicación que lea `VERSION` y devuelva la versión
  normalizada o `unknown` si el archivo falta, no puede leerse o no contiene un
  SemVer válido.
- Pasar la versión a las presentaciones administrativas desde
  `AdminPresentation::render()`.
- Crear el parcial Blade de Base `system.admin._footer` con un `<footer>`
  semántico que muestra:
  - el copy `CMS Kitsune · Modular, multilingual content management.`;
  - la etiqueta `Version` y el valor `v0.1.0` cuando la versión es válida.
- Incluir el parcial en las once presentaciones autenticadas `system.admin.*`:
  dashboard, auditoría, Pages (índice, nueva y edición), Menus (índice, nuevo y
  detalle) y Media (índice, nueva y edición).
- Añadir las claves `base::admin.footer.copy` y `base::admin.footer.version` al
  `UI catalog` Base `en`, de forma que el copy y la etiqueta sean localizables y
  puedan sustituirse mediante overrides.
- Definir el bloque `.c-adminfooter` en `resources/css/admin.css` siguiendo
  `metodologia-css`, con enfoque mobile-first y contraste WCAG AA.
- Añadir pruebas automatizadas proporcionales y actualizar `CHANGELOG.md`.

### Fuera de alcance

- Footer en login, páginas públicas, API, CLI, correos o logs.
- Endpoint, ruta HTTP o API que exponga la versión.
- Comprobación remota de actualizaciones, aviso de nueva versión o auto-update.
- Declarar `version` en `composer.json`, `package.json` o en
  `Modules/Core/composer.json`.
- Cambios en autenticación, permisos, sesión, `UI catalogs` de otros propietarios
  o contrato de presentaciones.
- JavaScript nuevo o interactividad en el footer.

### Alcance diferido

- Política de versionado en `docs/architecture/versioning.md`, paso de la
  sección `Sin publicar` a la versión `0.1.0` en `CHANGELOG.md`, resumen en
  `docs/changelog/v0.1.0.md`, actualización de la memoria TFM, tag anotado
  `v0.1.0` y GitHub Release. Se abordan en el incremento de release inmediatamente
  posterior; condición de retomada: esta Spec implementada y checks en verde.
- Paquetes de idioma independientes y su instalación manual se abordan en una
  Spec posterior; este incremento solo deja sus claves en el catálogo Base `en`.

## 4. *Clash check*

- **SDD inicial:** no altera la arquitectura modular ni el PageBuilder; añade un
  indicador de versión al backoffice existente.
- **ADR-0002:** las etiquetas nuevas viven en el `UI catalog` Base `en` y
  respetan la resolución y los overrides existentes. El nombre del producto
  visible en el copy es contenido de interfaz del template, no una nueva clave
  de identidad de negocio.
- **`SPEC-minimal-admin-panel`:** Base sigue siendo propietario de las
  presentaciones `system.admin.*`; se añade un parcial compartido a las vistas
  existentes sin cambiar rutas, autorización ni el contrato de presentaciones.
- **`SPEC-static-language-foundation`:** no cambia el registro de idiomas, el
  manifiesto ni los comandos de instalación; las claves nuevas respetan el
  formato de `UI catalogs` y el fallback existente.
- **`SPEC-english-only-ui-catalogs`:** el producto sigue distribuyendo solo
  `en.json`; no se versionan catálogos localizados.
- **Metodología CSS:** el componente `.c-adminfooter` se nombra y documenta con
  BEM + OOCSS, sin estilos para hooks JavaScript, mobile-first y contraste
  accesible.
- **Seguridad de dependencias:** no se añaden dependencias Composer ni npm.
- Sin conflictos con Specs o ADR vigentes.

## 5. Requisitos y bloques técnicos aplicables

### 5.1 `VERSION` y servicio de versión

- `VERSION` es un archivo regular versionado en la raíz del repositorio. Su
  contenido inicial será `0.1.0`.
- El formato admitido es SemVer `X.Y.Z` con números no negativos y sin ceros a
  la izquierda; se ignoran espacios en blanco exteriores. No se admiten
  pre-release ni build metadata en este incremento.
- `App\Support\Version\CmsVersion` expone `current(): string` y devuelve la
  versión normalizada o la constante `unknown` cuando el archivo falta, no es
  legible, está vacío o no cumple el formato. Su ruta por defecto es
  `base_path('VERSION')` y debe poder sustituirse en pruebas.
- La lectura se realiza en cada llamada, sin caché persistente, para que un
  despliegue que sustituya `VERSION` se refleje en el siguiente render sin
  limpiar cachés de aplicación.
- El servicio no escribe archivos ni expone rutas, errores internos o contenido
  no validado.

### 5.2 Presentación administrativa y footer

- `AdminPresentation::render()` añade `version` a los datos de la vista con el
  valor de `CmsVersion::current()`.
- El parcial Base `system.admin._footer` se renderiza como
  `<footer class="c-adminfooter">` con un contenedor `.c-adminfooter__inner`, el
  copy en `.c-adminfooter__copy` y la versión en `.c-adminfooter__version`.
- El copy se obtiene con `$text('admin.footer.copy')` y la etiqueta con
  `$text('admin.footer.version')`; el valor de versión se escapa con la sintaxis
  Blade estándar.
- Con versión válida se muestra `Version v0.1.0`; con `unknown` se muestra
  `Version unknown`, sin prefijo `v`.
- El parcial se incluye antes de `</body>` y después de `</main>` en las once
  vistas autenticadas `system.admin.*`. La vista de login `system.auth.login` no
  lo incluye.
- Las claves nuevas del catálogo Base `en` son:
  - `base::admin.footer.copy`: `CMS Kitsune · Modular, multilingual content management.`
  - `base::admin.footer.version`: `Version`

### 5.3 Datos, API y módulos

- **Datos/E-R:** no aplica; sin entidades, tablas, columnas, migraciones ni
  backfill.
- **API/HTTP:** no aplica; no se añaden rutas, endpoints, parámetros ni códigos
  de error.
- **Módulos Laravel:** el servicio de versión vive en `app/Support/Version`;
  `AdminPresentation` en `app/Services/Admin` lo consume. No se añade un módulo
  nuevo ni dependencias entre módulos.
- **PageBuilder JSON:** no aplica; no hay schema, versión, campos traducibles ni
  renderizado PageBuilder en este incremento.
- **Vue 3:** no aplica; no hay componente Vue ni estado de cliente.
- **Asincronía e integraciones:** no aplica; sin colas, eventos externos ni
  llamadas de red.
- **Frontend/CSS:** bloques `.c-adminfooter`, `.c-adminfooter__inner`,
  `.c-adminfooter__copy` y `.c-adminfooter__version` en `admin.css`, declarando
  variables de componente al inicio y media queries mobile-first después del
  bloque base. Sin `@custom-media`, sin animaciones y sin estilos para hooks
  `js-`.

### 5.4 Seguridad, validación y entrega

- **Entrada no confiable:** ninguna; la versión procede de un archivo del
  repositorio y no se acepta por HTTP. El copy y la etiqueta pasan por `$text` y
  Blade escapa el resultado.
- **Fallback seguro:** un `VERSION` ausente o inválido nunca produce `500`, `503`
  ni expone la ruta del archivo; muestra `unknown`.
- **Permisos y secretos:** no se añaden permisos, credenciales ni configuración
  de entorno.
- **Despliegue y rollback:** `VERSION` se despliega con el código; revertir el
  cambio elimina footer, claves y servicio. No requiere migraciones ni comandos
  de instalación. En un entorno local existente puede requerirse
  `php artisan cms:template:sync` tras actualizar las vistas/catálogo de Base
  para revalidar el manifiesto, sin cambiar el contrato de templates.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- Prueba unitaria de `CmsVersion` con versión válida con espacios, archivo
  ausente, archivo vacío, formato inválido y archivo ilegible.
- Prueba HTTP autenticada que verifica el footer, copy, etiqueta y
  `Version v<versión>` en el dashboard y en representantes de Pages, Menus,
  Media y Auditoría, incluidas vistas de creación/edición; comprueba también que
  el login no muestra el footer.
- Prueba del fallback `unknown` sin error HTTP y sin prefijo `v`.
- Prueba de que las claves nuevas existen en Base `en` y que un override de
  `base::admin.footer.copy` se refleja en el footer.
- Revisión con `metodologia-css` y comprobación de contraste WCAG AA, foco y
  responsive del bloque.
- Formato PHP, pruebas enfocadas y suite afectada en verde; sin dependencias
  nuevas.

### Riesgos aceptados

- `VERSION` puede desincronizarse del tag o del `CHANGELOG.md` si un release
  olvida actualizarlo. Se acepta en este incremento porque la política de
  versionado y el proceso de release se documentan en el incremento posterior;
  la prueba unitaria garantiza al menos formato SemVer del archivo versionado.
- El copy y la etiqueta son sustituibles mediante `UI catalogs` y overrides; un
  override puede cambiar el texto mostrado, comportamiento esperado del sistema
  de catálogos.

### Deuda técnica

- No aplica.

## 7. Criterios de aceptación

- **CA-01:** el repositorio contiene `VERSION` en la raíz con `0.1.0` y la
  prueba del proyecto confirma que su contenido cumple SemVer `X.Y.Z`.
- **CA-02:** `CmsVersion::current()` devuelve la versión normalizada de un
  `VERSION` válido y `unknown` ante archivo ausente, vacío, ilegible o formato
  inválido, sin lanzar excepciones.
- **CA-03:** todas las vistas autenticadas `system.admin.*` muestran un
  `<footer>` semántico con el copy `CMS Kitsune · Modular, multilingual content
  management.`, la etiqueta `Version` y `v0.1.0` cuando `VERSION` es válido.
- **CA-04:** `system.auth.login` y el frontend público no muestran el footer ni
  reciben comportamiento nuevo.
- **CA-05:** con un `VERSION` inválido o ausente, las vistas administrativas
  siguen respondiendo correctamente y muestran `Version unknown` sin prefijo
  `v`.
- **CA-06:** `base::admin.footer.copy` y `base::admin.footer.version` existen en
  el catálogo Base `en`; los overrides y el fallback de catálogo se aplican al
  footer, y el contenido se renderiza escapado.
- **CA-07:** el bloque `.c-adminfooter` sigue `metodologia-css`, es responsive
  mobile-first y cumple contraste WCAG AA en sus combinaciones de color.
- **CA-08:** `CHANGELOG.md` registra el footer y `VERSION` en la sección
  `Sin publicar` con la fecha de última modificación actualizada, y no se alteran
  `composer.json` ni `package.json`.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Versión de producto ausente o mal formada | Unitaria | Lectura de `VERSION` real y patrón SemVer | `CHANGELOG.md` |
| CA-02 | Excepción o valor no controlado al leer versión | Unitaria | Matriz de archivo válido, ausente, vacío, ilegible e inválido | `CHANGELOG.md` |
| CA-03 | Footer ausente o incorrecto en alguna vista admin | HTTP/componente | Respuestas autenticadas con `<footer>`, copy, etiqueta y `v0.1.0` | `CHANGELOG.md` |
| CA-04 | Footer expuesto fuera del backoffice o regresión de login | HTTP/componente | Login y frontend sin footer; suite de acceso existente en verde | No aplica: login y frontend no cambian |
| CA-05 | Caída del backoffice por `VERSION` inválido | HTTP/componente | Respuesta correcta con `Version unknown` | `CHANGELOG.md` |
| CA-06 | Claves ausentes, override ignorado o HTML interpretado | Integración/HTTP | Catálogo Base y respuesta con override escapado | `docs/developers/ui-catalogs.md` ya describe el mecanismo; sin cambio |
| CA-07 | Regresión visual, responsive o de contraste | Revisión manual/asistida | Checklist `metodologia-css` y comprobación en navegador si está disponible | `docs/developers/frontend-styling.md` ya fija la metodología; sin cambio |
| CA-08 | Registro de cambio o manifiestos alterados incorrectamente | Revisión de diff | Entrada en `CHANGELOG.md` y manifiestos sin cambios | `CHANGELOG.md` |

## 9. Plan de implementación

1. Crear `VERSION` y `CmsVersion` con sus pruebas unitarias en rojo y verdes;
   registrar el enlace de dependencia necesario.
2. Pasar `version` desde `AdminPresentation::render()` y crear el parcial
   `_footer` con las claves del catálogo Base `en`; incluir el parcial en las
   once vistas administrativas.
3. Definir `.c-adminfooter` en `admin.css` aplicando `metodologia-css`.
4. Añadir las pruebas HTTP del footer, fallback, overrides y exclusión de login;
   ejecutar pruebas enfocadas y suite afectada.
5. Actualizar `CHANGELOG.md`, ejecutar formato y revisar el diff completo.

## 10. Decisiones abiertas

- No aplica.
