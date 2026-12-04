<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGatewayAudit;
use App\Models\PaymentGatewayConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PaymentGatewayController extends Controller
{
    public function index(): JsonResponse
    {
        $gateways = PaymentGatewayConfig::query()
            ->latest()
            ->get()
            ->map(fn ($gateway) => $this->safeData($gateway));

        return response()->json(['gateways' => $gateways]);
    }

    public function audits(Request $request): JsonResponse
    {
        $audits = PaymentGatewayAudit::query()
            ->with('admin:id,name')
            ->latest()
            ->paginate(20);

        return response()->json($audits);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => [
                'required', 'string', 'max:50',
                'regex:/^[a-z0-9_-]+$/',
                'unique:payment_gateway_configs,provider',
            ],
            'display_name' => ['required', 'string', 'max:100'],
            'environment' => ['sometimes', Rule::in(['sandbox', 'production'])],
            'credentials' => ['sometimes', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:5000'],
            'payment_methods' => ['sometimes', 'array'],
            'payment_methods.*' => ['string', 'max:50'],
        ]);

        $credentials = $this->cleanCredentials($validated['credentials'] ?? []);
        if (
            $validated['provider'] === 'midtrans'
            && (! $this->hasServerKey($credentials) || ! $this->hasClientKey($credentials))
        ) {
            abort(422, 'Midtrans memerlukan field server_key dan client_key.');
        }

        $gateway = DB::transaction(function () use ($request, $validated) {
            $credentials = $this->cleanCredentials(
                $validated['credentials'] ?? []
            );

            $gateway = PaymentGatewayConfig::create([
                'provider' => $validated['provider'],
                'display_name' => $validated['display_name'],
                'environment' => $validated['environment'] ?? 'sandbox',
                'credentials' => $credentials,
                'payment_methods' => $validated['payment_methods'] ?? [],
                'is_active' => false,
                'connection_status' => 'not_tested',
            ]);

            $this->writeAudit($request, $gateway, 'created', [
                'environment' => $gateway->environment,
                'payment_methods' => $gateway->payment_methods,
                'credentials_updated' => ! empty($credentials),
            ]);

            return $gateway;
        });

        return response()->json([
            'message' => 'Konfigurasi gateway berhasil dibuat.',
            'gateway' => $this->safeData($gateway),
        ], 201);
    }

    public function update(Request $request, int $gatewayId): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['sometimes', 'required', 'string', 'max:100'],
            'environment' => ['sometimes', Rule::in(['sandbox', 'production'])],
            'is_active' => ['sometimes', 'boolean'],
            'credentials' => ['sometimes', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:5000'],
            'payment_methods' => ['sometimes', 'array'],
            'payment_methods.*' => ['string', 'max:50'],
        ]);

        $gateway = DB::transaction(function () use ($request, $gatewayId, $validated) {
            $gateway = PaymentGatewayConfig::query()
                ->whereKey($gatewayId)
                ->lockForUpdate()
                ->firstOrFail();

            $changes = [];
            $oldCredentials = $gateway->credentials ?? [];
            $incoming = array_key_exists('credentials', $validated)
                ? $this->cleanCredentials($validated['credentials'])
                : [];
            $effectiveCredentials = array_merge($oldCredentials, $incoming);

            $credentialsChanged = ! empty(array_diff_assoc(
                $incoming,
                array_intersect_key($oldCredentials, $incoming)
            ));
            $hasRequiredCredentials = $gateway->provider === 'midtrans'
                ? $this->hasServerKey($effectiveCredentials) && $this->hasClientKey($effectiveCredentials)
                : ! empty($effectiveCredentials);

            $environmentChanged = isset($validated['environment']) &&
                $validated['environment'] !== $gateway->environment;

            if (($validated['is_active'] ?? false) && ! $hasRequiredCredentials) {
                abort(422, $gateway->provider === 'midtrans'
                    ? 'Midtrans tidak dapat diaktifkan sebelum Server Key dan Client Key disimpan.'
                    : 'Gateway tidak dapat diaktifkan sebelum kredensial API diisi.');
            }

            foreach (['display_name', 'environment', 'payment_methods'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $changes[$field] = $validated[$field];
                }
            }

            if (array_key_exists('credentials', $validated)) {
                $gateway->credentials = $effectiveCredentials;
                $changes['credentials_updated'] = ! empty($incoming);
            }

            $gateway->fill(array_intersect_key(
                $validated,
                array_flip(['display_name', 'environment', 'payment_methods'])
            ));

            if ($environmentChanged || $credentialsChanged) {
                $gateway->is_active = false;
                $gateway->connection_status = 'not_tested';
                $gateway->last_tested_at = null;
                $changes['is_active'] = false;
                $changes['connection_status'] = 'not_tested';
            } elseif (array_key_exists('is_active', $validated)) {
                $gateway->is_active = (bool) $validated['is_active'];
                $changes['is_active'] = $gateway->is_active;
            }

            if (! empty($changes)) {
                $gateway->save();
                $this->writeAudit($request, $gateway, 'updated', $changes);
            }

            return $gateway;
        });

        return response()->json([
            'message' => 'Konfigurasi gateway berhasil diperbarui.',
            'gateway' => $this->safeData($gateway->refresh()),
        ]);
    }

    private function cleanCredentials(array $credentials): array
    {
        return array_filter(
            $credentials,
            fn ($value) => is_string($value) && trim($value) !== ''
        );
    }

    private function hasServerKey(array $credentials): bool
    {
        return isset($credentials['server_key'])
            && is_string($credentials['server_key'])
            && trim($credentials['server_key']) !== '';
    }

    private function hasClientKey(array $credentials): bool
    {
        return isset($credentials['client_key'])
            && is_string($credentials['client_key'])
            && trim($credentials['client_key']) !== '';
    }

    private function safeData(PaymentGatewayConfig $gateway): array
    {
        return [
            'id' => $gateway->id,
            'provider' => $gateway->provider,
            'display_name' => $gateway->display_name,
            'environment' => $gateway->environment,
            'is_active' => $gateway->is_active,
            'payment_methods' => $gateway->payment_methods ?? [],
            'credentials_configured' => ! empty($gateway->credentials),
            'server_key_configured' => $gateway->provider === 'midtrans'
                && $this->hasServerKey($gateway->credentials ?? []),
            'client_key_configured' => $gateway->provider === 'midtrans'
                && $this->hasClientKey($gateway->credentials ?? []),
            'connection_status' => $gateway->connection_status,
            'last_tested_at' => $gateway->last_tested_at,
            'created_at' => $gateway->created_at,
            'updated_at' => $gateway->updated_at,
        ];
    }

    private function writeAudit(
        Request $request,
        PaymentGatewayConfig $gateway,
        string $action,
        array $changes
    ): void {
        PaymentGatewayAudit::create([
            'admin_id' => $request->user()->id,
            'payment_gateway_config_id' => $gateway->id,
            'provider' => $gateway->provider,
            'action' => $action,
            'changes' => $changes,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
