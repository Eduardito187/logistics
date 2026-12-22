<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\Contract;

use Logistics\Planning\Application\ReadModel\AutoPublishDecisionEntry;

/**
 * BITÁCORA de decisiones de AUTO-PUBLICACIÓN (B1): registra, por cada plan propuesto evaluado en una corrida
 * de auto-publish, si se PUBLICÓ solo o quedó RETENIDO, junto con su score de confianza y el desglose de
 * señales. Es la fuente consultable para medir cuántos planes se publican sin intervención y con qué calidad
 * (auto vs manual).
 *
 * Puerto de salida (append-only): la implementación vive en Infrastructure. El dominio/Application no conoce
 * el almacenamiento. Debe ser tolerante y no frenar la corrida si el registro falla (es telemetría, no la
 * decisión en sí).
 */
interface AutoPublishDecisionJournal
{
    /**
     * Asienta una decisión evaluada. Idempotente por (plan_id, plan_date): re-evaluar el mismo plan para el
     * mismo día no duplica filas (reemplaza la última foto de la decisión).
     */
    public function record(AutoPublishDecisionEntry $entry): void;
}
