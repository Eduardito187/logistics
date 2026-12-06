<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\RecordCarrierCodCollected;

use Logistics\Carriers\Domain\Contract\SettlementRepository;
use Logistics\Carriers\Domain\Model\Settlement;
use Logistics\Carriers\Domain\ValueObject\BillingPeriod;
use Logistics\Carriers\Domain\ValueObject\CorridorRef;
use Logistics\Carriers\Domain\ValueObject\Money;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Registra el COD cobrado por el transportista contra su liquidación del período (OLA IV).
 *
 * Busca la liquidación ABIERTA (no pagada) del transportista para el período; si no hay, ABRE una
 * pendiente del sistema (monto declarado cero) para acumular el COD hasta que el transportista envíe la
 * suya —lo más simple y consistente: no se pierde el cobro y la operación concilia después—. El COD se
 * acumula de forma ADITIVA (no toca lo adeudado declarado) e IDEMPOTENTE por `deliveryId`: si esa entrega
 * ya se aplicó, es un no-op (sin evento ni doble conteo) y no se persiste de nuevo.
 *
 * @implements CommandHandler<RecordCarrierCodCollected>
 */
final readonly class RecordCarrierCodCollectedHandler implements CommandHandler
{
    public function __construct(
        private SettlementRepository $settlements,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RecordCarrierCodCollected);

        $period = BillingPeriod::of($command->period);

        $settlement = $this->settlements->findOpenByCarrierPeriod($command->carrierId, $period->toString());
        if ($settlement === null) {
            // No hay liquidación abierta del período: se abre una pendiente del sistema para acumular el COD.
            // El corredor puede no conocerse (COD resuelto solo por carrier): se usa un sentinel legible.
            $settlement = Settlement::openForCodCollection(
                $this->settlements->nextIdentity(),
                $command->carrierId,
                CorridorRef::of(
                    $command->corridorFrom !== '' ? $command->corridorFrom : 'unknown',
                    $command->corridorTo !== '' ? $command->corridorTo : 'unknown',
                    'cd_to_customer',
                ),
                $period,
                $command->currency,
            );
        }

        $recorded = $settlement->recordCodCollected(
            Money::of($command->amountCents, $command->currency),
            $command->deliveryId,
        );
        if (!$recorded) {
            // Reentrega de una entrega ya aplicada: no-op idempotente (no suma dos veces, no reescribe).
            return;
        }

        $this->settlements->save($settlement);
        $this->recordEvents->record($settlement->releaseEvents(), 'carriers.settlement');
    }
}
