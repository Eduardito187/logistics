# logistics/rules — Motor de reglas de negocio (B7, scaffolding seguro)

Bounded context del **motor de reglas de negocio configurable**: «cuando ocurre el evento X [y el
payload cumple una condición] entonces (HARÍA) la acción Y». Primer corte **de bajo riesgo**: evalúa y
audita en modo **simulación (dry-run)**; **NO ejecuta ninguna acción todavía**.

## Responsabilidad

- Definir/editar/activar/desactivar/eliminar reglas (`BusinessRule`) por el bus CQRS.
- Evaluar, en modo simulación, cada evento que pasa por el relay del outbox contra las reglas cuyo
  disparador coincide, y **registrar** en una auditoría append-only (`rules_evaluations`) qué regla se
  evaluó, si matcheó, qué acción haría y si **habría** ejecutado.

## NO responsabilidad (en esta ola)

- **No ejecuta acciones.** No existe en el código ningún camino que despache la acción declarada. El
  interruptor maestro `RULES_ENGINE_EXECUTE` (default `false`) solo alimenta el campo informativo
  `would_execute` de la auditoría. Habilitar la ejecución real es una ola futura, con humano en el lazo.
- No define rutas HTTP ni OpenAPI ni admin Filament (pendiente; ver tests/roadmap).

## Arquitectura

Cuatro capas (Clean Architecture). Domain PHP puro (sin Laravel/Eloquent/helpers), UUID v7, CQRS.

- **Domain**: agregado `BusinessRule`; VOs inmutables `RuleCondition` (umbral/igualdad/presencia +
  ventana declarativa), `RuleAction`, enums `RuleOperator`/`RuleActionType`; entidad de auditoría
  `RuleEvaluation`; contratos `BusinessRuleRepository` y `RuleEvaluationLog`.
- **Application**: Commands (Define/Update/Activate/Deactivate/Delete) + Queries (List/Get/
  ListRuleEvaluations) con ReadModels; servicio `RuleEvaluator` (núcleo dry-run).
- **Infrastructure**: Records/Mappers/Repos Eloquent; `RuleEngineEvaluationObserver` (implements
  `OutboxObserver`); `RulesServiceProvider`.
- **Presentation**: consola `logistics:rules:list` y `logistics:rules:simulate`.

## Por qué NO puede romper la plataforma

El enganche al bus de eventos es un **OutboxObserver**, no un reactor: corre DESPUÉS de persistir el
desenlace del despacho, **aislado en try/catch** por el relay. Nunca cambia el despacho, los reintentos
ni el dead-letter de un mensaje. Además el evaluador solo LEE reglas y APPENDEA auditoría; no emite
eventos de dominio (no realimenta el outbox) e ignora los propios eventos `rules.*`.

## Flag

```
# .env — OFF por defecto: el motor solo simula y audita, nunca ejecuta.
RULES_ENGINE_EXECUTE=false
```

## Probar sin outbox

```
php artisan logistics:rules:simulate execution.delivery_failed --payload='{"attempts":3}'
php artisan logistics:rules:list --event=execution.delivery_failed
```

## Estado

Scaffolding completo (dominio + CQRS + evaluador dry-run + auditoría + migraciones + consola). Tests y
admin Filament: pendientes (ver reporte de la ola).
