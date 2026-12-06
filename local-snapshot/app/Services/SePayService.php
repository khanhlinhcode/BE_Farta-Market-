<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SePayService
{
    public function merchantReference(int $orderId, string $idempotencyKey): string
    {
        return 'FM-'.$orderId.'-'.strtoupper(substr(hash('sha256', $idempotencyKey), 0, 16));
    }

    public function qrUrl(string $reference, int $amount): string
    {
        $baseUrl = (string) config('services.sepay.qr_base_url', 'https://vietqr.app/img');
        $accountNumber = (string) config('services.sepay.account_number');
        $bankCode = (string) config('services.sepay.bank_code');

        return $baseUrl.'?'.http_build_query([
            'acc' => $accountNumber,
            'bank' => $bankCode,
            'amount' => $amount,
            'des' => $reference,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function authenticateWebhook(Request $request): bool
    {
        $mode = (string) config('services.sepay.webhook_auth_mode', 'api_key');

        if ($mode === 'none') {
            return ! app()->environment('production');
        }

        if ($mode !== 'api_key') {
            return false;
        }

        $configuredKey = (string) config('services.sepay.webhook_api_key');
        $authorization = (string) $request->header('Authorization', '');
        $prefix = 'Apikey ';

        if ($configuredKey === '' || ! Str::startsWith($authorization, $prefix)) {
            return false;
        }

        $providedKey = Str::after($authorization, $prefix);
        if ($providedKey === '' || ! hash_equals($configuredKey, $providedKey)) {
            return false;
        }

        $allowedIps = array_values(array_filter((array) config('services.sepay.webhook_allowed_ips', [])));
        return $allowedIps === [] || in_array((string) $request->ip(), $allowedIps, true);
    }

    public function parseWebhook(Request $request): ?array
    {
        if (! $this->authenticateWebhook($request)) {
            return null;
        }

        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload)) {
            return null;
        }

        $id = $payload['id'] ?? null;
        $transferType = strtolower(trim((string) ($payload['transferType'] ?? '')));
        $amount = $payload['transferAmount'] ?? null;
        $content = trim((string) ($payload['content'] ?? ''));
        $accountNumber = trim((string) ($payload['accountNumber'] ?? ''));
        $configuredAccountNumber = trim((string) config('services.sepay.account_number'));
        $referenceCode = trim((string) ($payload['referenceCode'] ?? ''));
        $merchantReference = $this->extractMerchantReference($content);

        if (
            ($id === null || ! is_scalar($id))
            || $transferType !== 'in'
            || ! is_int($amount) && ! (is_string($amount) && ctype_digit($amount))
            || (int) $amount <= 0
            || $content === ''
            || strlen($content) > 500
            || $accountNumber === ''
            || $configuredAccountNumber === ''
            || ! hash_equals($configuredAccountNumber, $accountNumber)
            || $referenceCode === ''
            || $merchantReference === null
        ) {
            return null;
        }

        return [
            'id' => (string) $id,
            'transfer_type' => $transferType,
            'amount' => (int) $amount,
            'content' => $content,
            'reference_code' => $referenceCode,
            'merchant_reference' => $merchantReference,
            'account_number' => $accountNumber,
            'payload_hash' => hash('sha256', $request->getContent()),
        ];
    }

    private function extractMerchantReference(string $content): ?string
    {
        if (preg_match('/\\b(FM-[A-Za-z0-9-]{3,90})\\b/i', $content, $matches) !== 1) {
            return null;
        }

        return strtoupper($matches[1]);
    }
}
