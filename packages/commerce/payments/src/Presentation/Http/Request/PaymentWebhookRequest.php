<?php

declare(strict_types=1);

namespace Commerce\Payments\Presentation\Http\Request;

use Commerce\Payments\Domain\Contract\WebhookSignatureVerifier;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * Validación del cuerpo del webhook de confirmación de la pasarela.
 *
 * ANDAMIAJE para checkout real: el proveedor notifica el desenlace del cobro identificando el pago por su
 * id o por la orden (al menos uno), con el tipo de evento (`captured`/`failed`) y los datos del caso. Es
 * el ÚNICO request de usuario que la pasarela origina (puerta `integrations`); solo despacha un command,
 * nunca llama afuera.
 *
 * La FIRMA del proveedor se verifica ANTES de validar el cuerpo (en {@see prepareForValidation()}), contra
 * el secreto configurable `PAYMENTS_WEBHOOK_SECRET`, por HMAC-SHA256 en tiempo constante (la lógica vive
 * en Infrastructure, {@see WebhookSignatureVerifier}). Firma inválida/ausente → 403 RFC 7807.
 */
final class PaymentWebhookRequest extends FormRequest
{
    /** Header donde el proveedor presenta la firma HMAC del cuerpo. */
    public const SIGNATURE_HEADER = 'X-Payments-Signature';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Desenlace notificado. Default 'captured' (compat): un webhook sin `event` se trata como captura.
            'event' => ['nullable', 'string', 'in:captured,failed'],
            'payment_id' => ['required_without:order_id', 'nullable', 'uuid'],
            'order_id' => ['required_without:payment_id', 'nullable', 'uuid'],
            // La referencia del proveedor es obligatoria para una captura; para un fallo no aplica.
            'gateway_ref' => ['required_if:event,captured', 'nullable', 'string', 'max:255'],
            // El motivo del rechazo es obligatorio cuando el evento es un fallo.
            'reason' => ['required_if:event,failed', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Verifica la firma del proveedor ANTES de validar el cuerpo. Falla → 403 con el contrato de error
     * unificado del repo (motivo en `detail` Y en `error.message`, `code` estable, problem+json).
     */
    protected function prepareForValidation(): void
    {
        $signature = $this->header(self::SIGNATURE_HEADER);

        if (!$this->signatureVerifier()->verify($this->rawPayload(), is_string($signature) ? $signature : null)) {
            throw new HttpResponseException($this->invalidSignatureResponse());
        }
    }

    private function signatureVerifier(): WebhookSignatureVerifier
    {
        try {
            $verifier = $this->container->make(WebhookSignatureVerifier::class);
        } catch (BindingResolutionException) {
            $verifier = null;
        }

        // Sin verificador ligado no se puede comprobar la firma: se cierra el webhook (falla segura).
        if (!$verifier instanceof WebhookSignatureVerifier) {
            throw new HttpResponseException($this->invalidSignatureResponse());
        }

        return $verifier;
    }

    /**
     * Cuerpo crudo tal cual llegó (para el HMAC): nunca re-serializado, o la firma no coincidiría.
     */
    private function rawPayload(): string
    {
        $content = $this->getContent();

        return is_string($content) ? $content : '';
    }

    private function invalidSignatureResponse(): JsonResponse
    {
        $code = 'invalid_webhook_signature';
        $message = 'The webhook signature is missing or invalid.';

        return new JsonResponse([
            'type' => rtrim((string) config('api.problem_type_base_uri', '/problems'), '/').'/'.$code,
            'title' => ucfirst(str_replace('_', ' ', $code)),
            'status' => 403,
            'code' => $code,
            'detail' => $message,
            'error' => ['code' => $code, 'message' => $message],
        ], 403, ['Content-Type' => 'application/problem+json']);
    }
}
