<?php

declare(strict_types=1);

namespace Commerce\Invoicing\Infrastructure\Gateway;

use Commerce\Invoicing\Domain\Contract\TaxDocumentGateway;
use Commerce\Invoicing\Domain\ValueObject\InvoiceId;
use Commerce\Invoicing\Domain\ValueObject\TaxDocument;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Adaptador SANDBOX del sistema tributario: genera un documento fiscal con la FORMA boliviana (número +
 * CUF + CUFD) de manera DETERMINISTA, SIN llamar al SIN. Es ANDAMIAJE para probar la facturación de punta
 * a punta antes de tener el conector real; NO es una emisión válida ante el SIN.
 *
 * Qué simula, imitando los campos de la facturación electrónica (SFE) del SIN:
 *   - number: correlativo fiscal `FAC-<YYYYMMDD>-<6 dígitos>`.
 *   - CUF  (Código Único de Factura): cadena hex larga en mayúsculas, única por documento.
 *   - CUFD (Código Único de Facturación Diaria): cadena hex del día (misma fecha → mismo CUFD base).
 *
 * Determinismo: los códigos se derivan por hash de (id, orden, total, fecha); la MISMA emisión produce el
 * MISMO documento (sin azar). Reloj por el constructor (los tests lo fijan). No hace I/O externo.
 *
 * ADVERTENCIA: CUF/CUFD aquí son simulados; no validan ante el SIN. La emisión real exige credenciales,
 * firma y los algoritmos oficiales del SIN (pendiente externo), que reemplazarán a este adaptador.
 */
final readonly class SandboxTaxDocumentGateway implements TaxDocumentGateway
{
    public function __construct(
        private Clock $clock,
    ) {}

    public function issue(InvoiceId $id, Uuid $orderId, int $totalCents, string $currency): TaxDocument
    {
        $now = $this->clock->now();
        $date = $now->format('Ymd');

        $seed = $id->toString().'|'.$orderId->value.'|'.$totalCents.'|'.$currency;

        // Correlativo determinista de 6 dígitos a partir del id (imita un número de factura del día).
        $sequence = str_pad((string) ((int) hexdec(substr(hash('crc32b', $id->toString()), 0, 6)) % 1000000), 6, '0', STR_PAD_LEFT);
        $number = 'FAC-'.$date.'-'.$sequence;

        // CUF: 40 hex en mayúsculas por documento (imita la longitud del Código Único de Factura).
        $cuf = strtoupper(substr(hash('sha256', 'CUF|'.$seed), 0, 40));

        // CUFD: 50 hex en mayúsculas del día (misma fecha + mismo emisor → mismo CUFD base).
        $cufd = strtoupper(substr(hash('sha256', 'CUFD|'.$date), 0, 50));

        return TaxDocument::of($number, $cuf, $cufd);
    }
}
