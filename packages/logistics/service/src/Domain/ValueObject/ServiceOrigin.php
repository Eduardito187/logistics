<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Service\Domain\Exception\ServiceException;

/**
 * Origen opcional de una orden de servicio: el pedido o envío del que nace (instalar lo entregado, reparar
 * lo recibido). Value object inmutable. Una orden independiente NO tiene origen (ver ServiceOrder).
 *
 * La referencia es un valor legible del otro contexto (order_reference / shipment id como texto), no una
 * FK: service no depende de orders ni de shipments (cada contexto es extraíble a microservicio).
 */
final readonly class ServiceOrigin
{
    private function __construct(
        public ServiceOriginKind $kind,
        public string $reference,
    ) {}

    public static function of(ServiceOriginKind $kind, string $reference): self
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw ServiceException::because('El origen de la orden de servicio debe indicar una referencia.');
        }

        return new self($kind, $reference);
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->reference === $other->reference;
    }

    /**
     * @return array{kind: string, reference: string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'reference' => $this->reference,
        ];
    }
}
