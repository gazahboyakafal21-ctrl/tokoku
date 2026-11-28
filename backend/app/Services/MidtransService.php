<?php

namespace App\Services;

use App\Models\PaymentGatewayConfig;
use Illuminate\Http\Client\Response;
use RuntimeException;

class MidtransService
{
    public function gateway(): PaymentGatewayConfig
    {
        $gateway = PaymentGatewayConfig::query()
            ->where('provider', 'midtrans')
            ->where('is_active', true)
            ->first();

        if (! $gateway) {
            throw new RuntimeException('Midtrans belum dikonfigurasi atau belum diaktifkan.');
        }

        return $gateway;
    }

    public function serverKey(): string
    {
        $key = $this->gateway()->credentials['server_key'] ?? null;

        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('Server Key Midtrans belum dikonfigurasi.');
        }

        return $key;
    }

    public function createSnapTransaction(array $credentials, string $environment, array $payload): Response
    {
        $serverKey = $credentials['server_key'] ?? null;
        if (! is_string($serverKey) || trim($serverKey) === '') {
            throw new RuntimeException('Server Key Midtrans belum dikonfigurasi.');
        }

        $baseUrl = $environment === 'production'
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        return \Illuminate\Support\Facades\Http::acceptJson()
            ->withBasicAuth($serverKey, '')
            ->timeout(20)
            ->post($baseUrl.'/snap/v1/transactions', $payload);
    }

    public function createIrisPayout(array $payload): Response
    {
        return $this->irisRequest('iris_creator_key', 'post', '/api/v1/payouts', $payload);
    }

    public function approveIrisPayout(string $reference, string $otp): Response
    {
        return $this->irisRequest('iris_approver_key', 'post', '/api/v1/payouts/approve', [
            'reference_nos' => [$reference],
            'otp' => $otp,
        ]);
    }

    public function rejectIrisPayout(string $reference, string $reason): Response
    {
        return $this->irisRequest('iris_approver_key', 'post', '/api/v1/payouts/reject', [
            'reference_nos' => [$reference],
            'reject_reason' => $reason,
        ]);
    }

    public function getIrisPayout(string $reference): Response
    {
        return $this->irisRequest(
            'iris_creator_key',
            'get',
            '/api/v1/payouts/'.rawurlencode($reference)
        );
    }

    public function notificationSignatureIsValid(array $payload): bool
    {
        $signature = $payload['signature_key'] ?? null;
        if (! is_string($signature)) {
            return false;
        }

        $gateway = PaymentGatewayConfig::query()
            ->where('provider', 'midtrans')
            ->first();
        $serverKey = $gateway?->credentials['server_key'] ?? null;
        if (! is_string($serverKey) || trim($serverKey) === '') {
            return false;
        }

        $expected = hash(
            'sha512',
            (string) ($payload['order_id'] ?? '').
            (string) ($payload['status_code'] ?? '').
            (string) ($payload['gross_amount'] ?? '').
            $serverKey
        );

        return hash_equals($expected, $signature);
    }

    private function irisRequest(
        string $credential,
        string $method,
        string $path,
        ?array $payload = null
    ): Response {
        $gateway = $this->gateway();
        $apiKey = $gateway->credentials[$credential] ?? null;

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('Kredensial Midtrans Iris belum dikonfigurasi.');
        }

        $baseUrl = $gateway->environment === 'production'
            ? 'https://app.midtrans.com/iris'
            : 'https://app.sandbox.midtrans.com/iris';

        $request = \Illuminate\Support\Facades\Http::acceptJson()
            ->withBasicAuth($apiKey, '')
            ->timeout(20);

        return $method === 'get'
            ? $request->get($baseUrl.$path)
            : $request->post($baseUrl.$path, $payload ?? []);
    }
}
