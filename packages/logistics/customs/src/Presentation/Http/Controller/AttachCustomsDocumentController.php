<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocument;
use Logistics\Customs\Presentation\Http\ApiController;
use Logistics\Customs\Presentation\Http\Request\AttachCustomsDocumentRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Adjunta un documento aduanero a una entrada en depósito despachando AttachCustomsDocument al bus CQRS.
 */
final class AttachCustomsDocumentController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(AttachCustomsDocumentRequest $request, string $bondedEntryId): JsonResponse
    {
        return $this->guard(function () use ($request, $bondedEntryId): JsonResponse {
            $issuedAt = $request->input('issued_at');

            $this->commands->dispatch(new AttachCustomsDocument(
                bondedEntryId: $bondedEntryId,
                type: $request->string('type')->toString(),
                reference: $request->string('reference')->toString(),
                issuedAt: is_string($issuedAt) && $issuedAt !== '' ? $issuedAt : null,
            ));

            return $this->accepted(['bonded_entry_id' => $bondedEntryId]);
        });
    }
}
