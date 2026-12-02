# logistics/service

Servicio técnico amplio (OLA 5.1, R9/D5 del roadmap de modelo operativo de fulfillment).

## Responsabilidad

"Pensar en grande": no es entregar una caja. Este contexto modela la **orden de servicio** técnico:
instalación, entrega atendida, despacho o reparación, con **agenda de técnico**, **estados propios**
(agendado → en sitio → resuelto, con reprogramación y cancelación), **evidencia** (foto obligatoria +
checklist técnico) y **reprogramación**. Una orden puede **nacer de un pedido/envío** (instalar lo
entregado, reparar lo recibido) o ser **independiente**.

## No-responsabilidad

- No valoriza devoluciones/reparaciones ni liquida bodega: eso es la **OLA 5.2** (valorización fraccional).
  El modelo deja el enganche listo (tipo `repair`, evidencia resuelta, evento `service_order_resolved`).
- No conoce orders, shipments, accounts ni access: las referencias (cliente, técnico, origen) se guardan
  como valor/texto, nunca como FK. Cada integración cross-context va por el **outbox**.

## Arquitectura

DDD + CQRS + Clean Architecture (ver `.claude/skills/bounded-context/SKILL.md`). Agregado raíz
`ServiceOrder`; escritura por comandos, lectura por queries/ReadModels; eventos `service.service_order_*`
al outbox; identidad UUID v7.

## Estado

OLA 5.1 implementada (agregado, CQRS, migraciones, Filament, API de app para el técnico). 5.2 pendiente.
