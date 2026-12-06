<?php

use App\Services\SePayService;
use Illuminate\Http\Request;

it('builds a stable bounded VietQR reference and exact amount URL', function () {
    config()->set('services.sepay.bank_code', 'VCB');
    config()->set('services.sepay.account_number', '123456789');
    config()->set('services.sepay.qr_base_url', 'https://vietqr.test/img');

    $service = app(SePayService::class);
    $reference = $service->merchantReference(42, 'checkout-abc-123456');

    expect($reference)->toBe($service->merchantReference(42, 'checkout-abc-123456'))
        ->and($reference)->toStartWith('FM-42-')
        ->and(strlen($reference))->toBeLessThanOrEqual(94)
        ->and($service->qrUrl($reference, 110000))
        ->toBe('https://vietqr.test/img?acc=123456789&bank=VCB&amount=110000&des='.rawurlencode($reference));
});

it('accepts only the configured SePay API key and incoming valid webhook payloads', function () {
    config()->set('services.sepay.webhook_auth_mode', 'api_key');
    config()->set('services.sepay.webhook_api_key', 'test-webhook-key');
    config()->set('services.sepay.account_number', '123456789');

    $request = Request::create('/api/payment/sepay/webhook', 'POST', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Apikey test-webhook-key',
        'REMOTE_ADDR' => '127.0.0.1',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode([
        'id' => 123,
        'accountNumber' => '123456789',
        'transferType' => 'in',
        'transferAmount' => 110000,
        'content' => 'FM-42-ABC123',
        'referenceCode' => 'BANK-123',
    ], JSON_THROW_ON_ERROR));

    $service = app(SePayService::class);
    expect($service->authenticateWebhook($request))->toBeTrue()
        ->and($service->parseWebhook($request))->toMatchArray([
            'id' => '123',
            'transfer_type' => 'in',
            'amount' => 110000,
            'content' => 'FM-42-ABC123',
            'reference_code' => 'BANK-123',
            'merchant_reference' => 'FM-42-ABC123',
            'account_number' => '123456789',
        ]);
});

it('rejects wrong auth, outgoing transfers, invalid amounts, and malformed payloads', function () {
    config()->set('services.sepay.webhook_auth_mode', 'api_key');
    config()->set('services.sepay.webhook_api_key', 'test-webhook-key');

    $request = Request::create('/api/payment/sepay/webhook', 'POST', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Apikey wrong-key',
        'CONTENT_TYPE' => 'application/json',
    ], '{"id":1,"transferType":"out","transferAmount":-1}');

    $service = app(SePayService::class);
    expect($service->authenticateWebhook($request))->toBeFalse()
        ->and($service->parseWebhook($request))->toBeNull();
});
