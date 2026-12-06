# SPEC: Seguridad de validación numérica de Laravel

- **Estado:** Completada
- **Perfil:** maintenance
- **Origen de la planificación:** Fallo de `Dependency security / Composer security audit` en la PR #64.
- **Spec relacionada:** [Fundación de Media](SPEC-media-foundation.md) y [mantenimiento de seguridad previo de Laravel](SPEC-laravel-framework-security-maintenance.md).

## 1. Objetivo o problema

Restaurar el audit Composer de la PR #64 corrigiendo la versión vulnerable de
Laravel sin alterar los contratos, datos ni reglas propias del CMS.
No cambian las reglas de negocio, el modelo de datos ni los contratos públicos. La política
de `docs/architecture/dependency-security.md` exige lockfiles sin advisories ni
paquetes abandonados y controles reproducibles antes de recomendar una fusión.

## 2. Contexto y evidencia

El [job de GitHub Actions](https://github.com/jcalafatbarcelo/cms-kitsune-project/actions/runs/47703931651/job/146254009358)
del 6 de diciembre de 2026 falla con `PKSA-7567-ypy7-f3yn`,
`CVE-2026-142610`, [GHSA-c25c-x5r7-2v5m](https://github.com/advisories/GHSA-c25c-x5r7-2v5m):
la validación numérica de Laravel puede agotar recursos con exponentes extremos.
En Laravel 13 afecta a versiones anteriores a `13.44.1`. La rama bloquea
`laravel/framework` `13.43.0`; `composer.json` permite Laravel `^13.17`.

**Fuente del comportamiento esperado:** la política de seguridad de dependencias
exige un audit sin vulnerabilidades ni paquetes abandonados.

**Pasos de reproducción:** sobre el lockfile de la PR #64 ejecutar `composer
audit --locked --abandoned=fail --no-plugins --no-scripts`.

**Resultado actual:** informa el advisory y termina con código 1.

**Resultado esperado:** código 0 sin advisories ni paquetes abandonados.
La existencia del advisory no demuestra por sí sola una vía explotable en el
CMS; la revisión debe comprobar las superficies de validación existentes.

La iniciativa comprende este incremento vertical de remediación del lockfile y,
por separado, la validación y cierre de Media. Este contrato solo cubre el primero.

## 3. Alcance

- Actualizar `laravel/framework` de `13.43.0` a `13.44.1`, primera versión
  corregida de Laravel 13, usando Composer y la resolución mínima compatible.
- Revisar los cambios transitivos imprescindibles, las notas de publicación y
  compatibilidad de las dependencias afectadas.
- Validar la reparación y su interacción con Media y las superficies existentes;
  revisar el diff y los checks reales de la PR #64.

### Fuera de alcance

- Actualizar deliberadamente `nwidart/laravel-modules` u otras dependencias
  directas, excepto si su actualización resulta imprescindible y se aprueba
  expresamente como nuevo alcance.
- Cambiar `composer.json`, versiones de PHP, reglas, contratos, migraciones,
  permisos o código del CMS para adaptarse a una dependencia.
- Ignorar advisories, deshabilitar controles o reducir umbrales.
- Incorporar el resto de actualizaciones agrupadas de la PR #63, o cerrar o
  fusionar PR automáticamente.

### Alcance diferido

La revisión de cualquier actualización independiente de dependencias, incluida
la PR #63, requiere su propio incremento. El cierre funcional de Media sigue
regido por su Spec y verificaciones propias.

## 4. *Clash check*

- El SDD inicial y ADR-0001 conservan Laravel, Blade y Vue; ADR-0003 mantiene
  las garantías multi-motor. No se propone cambiar esa arquitectura.
- La Spec anterior de Laravel limita su incremento a `13.40.0` y difiere
  explícitamente versiones posteriores; esta reparación del nuevo advisory es
  independiente y no altera el estado de aquella Spec.
- `SPEC-media-foundation.md` define la funcionalidad de Media y sus garantías;
  este mantenimiento no sustituye su aceptación ni permite regresiones.
- `composer.json`, `composer.lock`, pruebas de validación y la política de
  dependencias son fuentes para compatibilidad. Ante incompatibilidades que
  requieren cambios funcionales o ampliación de alcance, detener y pedir nueva
  aprobación.

## 5. Requisitos y bloques técnicos aplicables

### Dependencias y compatibilidad

Antes de actualizar, ejecutar un dry-run orientado a `laravel/framework`
`13.44.1`, con cambios mínimos y sin scripts ni plugins, y revisar el diff de
resolución. No actualizar otras dependencias directas. Si Composer exige cambios
transitivos, justificar cada uno y contrastar sus versiones, requisitos y notas.
Si exige cambiar una dependencia directa, detenerse y solicitar decisión.

Revisar los cambios de Laravel de `13.43.0` a `13.44.1`, en especial validación
numérica y las superficies efectivamente usadas por Media y el CMS, junto con
PHP, Symfony, `nwidart/laravel-modules` y Pest. Instalar sin ignorar requisitos
de plataforma y verificar el lockfile y la versión instalada.

### Datos, contratos, módulos y frontend

No cambian las reglas de negocio, el modelo de datos ni los contratos públicos.
No se introducen entidades, relaciones E-R, migraciones, backfills, API, rutas,
firmas o reglas de negocio. No se modifica JSON PageBuilder. Media y los demás
módulos conservan sus contratos; sus pruebas detectan regresiones. No se modifica
Vue ni Blade; el build frontend sigue siendo un control transversal.

### Lógica crítica y seguridad

Verificar la remediación del advisory y las validaciones numéricas usadas en el
CMS sin suprimir reglas ni rebajar garantías. No permitir secretos ni excepciones
de audit. Ejecutar revisión independiente de seguridad del diff final con
`security-audit`, incluyendo las fronteras afectadas y los cambios transitivos.

## 6. Calidad, seguridad y deuda

### Garantías obligatorias

- TDD no aporta ventaja neta para una actualización acotada sin cambio propio de
  comportamiento: usar pruebas de regresión existentes y verificar el advisory.
  Si se detecta una regresión funcional, detener y tratarla con alcance aprobado.
- Ejecutar primero pruebas enfocadas de validación, HTTP y Media, después la
  suite completa y la matriz SQLite/MySQL/MariaDB configurada.
- Ejecutar `composer validate --strict --no-check-publish --no-plugins
  --no-scripts`, `composer install --no-interaction --prefer-dist`,
  `composer test`, `composer lint` y `composer audit --locked --abandoned=fail
  --no-plugins --no-scripts`.
- Ejecutar `npm ci --ignore-scripts`, `npm run test:js`, `npm run build` y
  `npm audit --package-lock-only --audit-level=low --ignore-scripts` como
  controles transversales de la PR.
- Verificar checks reales en el commit final de #64, revisar diff y secretos y
  documentar los resultados, omisiones e impacto documental. No recomendar
  fusión si una comprobación aplicable falla o queda pendiente.

### Riesgos aceptados

No aplica: no se aceptan advisories, incompatibilidades ni controles omitidos.

### Deuda técnica

No aplica: no se autoriza ninguna excepción temporal ni reducción de cobertura.

## 7. Criterios de aceptación

- **CA-01:** `composer.lock` contiene Laravel `13.44.1`; `composer.json` no
  cambia y los cambios transitivos se justifican como necesarios.
- **CA-02:** La validación Composer, instalación reproducible y audit terminan
  correctamente, sin advisories ni paquetes abandonados.
- **CA-03:** Las pruebas enfocadas, suite y matriz de bases de datos pasan sin
  regresiones en validación, Media y contratos existentes.
- **CA-04:** Formato, pruebas JavaScript, build y audit npm pasan; la auditoría
  de seguridad independiente no deja hallazgos confirmados pendientes.
- **CA-05:** Los checks aplicables de la PR #64 pasan sobre el commit final; el
  diff no incorpora cambios ajenos ni secretos y se registra el impacto
  documental y, si corresponde, el changelog.

## 8. Trazabilidad de pruebas y documentación

| Criterio | Riesgo cubierto | Nivel de prueba | Evidencia esperada | Impacto documental |
| :--- | :--- | :--- | :--- | :--- |
| CA-01 | Resolución ampliada | Integración de Composer | Dry-run, diff y versiones | Sin cambios de uso |
| CA-02 | Vulnerabilidad y lockfile inválido | Gestor de dependencias | Validación, instalación y audit | Changelog si corresponde |
| CA-03 | Regresiones del CMS | HTTP, integración y matriz | Pruebas enfocadas, suite y motores | Revisar impacto en Media |
| CA-04 | Regresiones y seguridad transversal | Frontend y auditoría independiente | Comandos y revisión del diff | Sin cambios de uso |
| CA-05 | CI obsoleto o cambios ajenos | CI y revisión documental | Checks del commit, diff e impacto | Revisar changelog y documentación |

## 9. Plan de implementación

1. Verificar de nuevo el fallo, la rama, el advisory y la resolución mínima.
2. Revisar notas y actualizar el lockfile dentro del alcance aprobado.
3. Ejecutar pruebas enfocadas, suites, matriz, formato, build y audits.
4. Realizar auditoría independiente y corregir hallazgos sin ampliar alcance.
5. Revisar diff e impacto documental y comprobar CI en el commit de la PR.

## 10. Decisiones abiertas

No aplica. Un cambio de alcance o comportamiento exige nueva aprobación.
