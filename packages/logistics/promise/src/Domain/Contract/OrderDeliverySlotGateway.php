<?php

declare(strict_types=1);

namespace Logistics\Promise\Domain\Contract;

/**
 * Puerto hacia el contexto de envíos para leer y fijar la franja de entrega de un pedido.
 *
 * El dominio de promise define QUÉ necesita —saber si el pedido ya tiene franja (para ser idempotente)
 * y fijarle la elegida—; CÓMO se persiste en el envío lo resuelve `logistics/shipments` detrás de este
 * contrato. Así promise no importa el dominio de shipments: lo conoce solo por este puerto y por
 * primitivos (orderId string, fecha y ventana como texto).
 */
interface OrderDeliverySlotGateway
{
    /**
     * Franja de entrega vigente del pedido, o null si todavía no tiene una (o el pedido no existe).
     *
     * @return array{date: string, window_start: string, window_end: string}|null
     */
    public function currentSlot(string $orderId): ?array;

    /**
     * Fecha de entrega SOLICITADA por el pedido que aún NO tiene ventana asignada (Y-m-d), o null si el
     * pedido no tiene fecha, ya tiene ventana, o no existe. Es la señal de "envío sloteable" que leen los
     * reactores de auto-slot: solo se auto-asigna ventana al que trae fecha sin franja (R1.1).
     */
    public function pendingDeliveryDate(string $orderId): ?string;

    /**
     * Nivel de servicio del envío (standard|express|same_day) tal como lo expone el read de shipments, o
     * null si el envío no existe o no lo declara. Lo usan los reactores de auto-slot para propagar el
     * nivel a `ReserveDeliveryDate`; es tolerante por contrato (null → el caso de uso cae a standard).
     */
    public function deliveryServiceLevel(string $orderId): ?string;

    /**
     * Fija (o reemplaza) la franja de entrega del pedido. Idempotente aguas abajo: fijar la misma franja
     * no produce un cambio nuevo.
     */
    public function assignSlot(string $orderId, string $date, string $windowStart, string $windowEnd): void;
}
