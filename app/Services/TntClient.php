<?php

namespace App\Services;

use App\Support\PhoneNumbers;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente para T&T Lite (Facilito ERP) de Express El Salvador.
 * No hay API key aprobada: usa el login del portal del emisor y las llamadas tRPC del panel.
 * Devuelve los datos con la forma que esperan los servicios Sistrack (Nova) para reutilizarlos.
 */
class TntClient
{
    /** Estado T&T → etiqueta Sistrack que ya entienden los servicios de sync. */
    public const STATUS_TO_SISTRACK = [
        'CREATED' => 'CREADO',
        'PICKED_UP' => 'RECOLECTADO',
        'RECEIVED_AT_ORIGIN' => 'EN BODEGA',
        'IN_WAREHOUSE' => 'EN BODEGA',
        'ASSIGNED' => 'EN RUTA',
        'IN_TRANSIT' => 'EN RUTA',
        'AVAILABLE_FOR_PICKUP' => 'EN RUTA',
        'DELIVERED' => 'ENTREGADO',
        'RETURNED' => 'DEVOLUCION',
        'INCIDENT' => 'INCIDENCIA',
        'CANCELLED' => 'CANCELADA',
    ];

    /** Tamaños Sistrack (usados en pantallas/cookies) → tamaños T&T. */
    public const LABEL_SIZE_MAP = [
        'EES4X4' => '4X4',
        'EESSLOGOOBNEW' => '4X6',
        'EES3X4' => '3X4',
        'EESL' => 'LETTER_DOUBLE',
    ];

    private ?string $token = null;

    public function __construct(
        private string $baseUrl,
        private string $email,
        private string $password,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function login(): void
    {
        $response = $this->http()
            ->asJson()
            ->post($this->baseUrl.'/api/trpc/auth.login', [
                'json' => [
                    'email' => $this->email,
                    'password' => $this->password,
                    'sessionStarted' => now()->timestamp,
                ],
            ]);

        $data = $this->unwrap($response, 'No se pudo iniciar sesión en T&T');
        $token = (string) ($data['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('T&T no devolvió token de sesión.');
        }

        $this->token = $token;
    }

    /**
     * @return list<array{id: string, order_id: ?string, shipping_status: ?string}>
     */
    public function searchOrders(string $term, int $perPage = 25): array
    {
        $data = $this->query('tnt.shipment.list', [
            'page' => 1,
            'limit' => min(100, max(1, $perPage)),
            'search' => $term,
        ]);

        return array_map(fn (array $item) => [
            'id' => (string) $item['id'],
            'order_id' => isset($item['merchantOrderId']) ? (string) $item['merchantOrderId'] : null,
            'shipping_status' => $this->statusLabel($item['status'] ?? null),
        ], $data['items'] ?? []);
    }

    /**
     * @return list<array{id: string, order_id: string, shipping_status: ?string}>
     */
    public function findOrdersByCommerceId(string $commerceId): array
    {
        $commerceId = trim($commerceId);
        if ($commerceId === '') {
            return [];
        }

        return array_values(array_filter(
            $this->searchOrders($commerceId, 50),
            fn (array $order) => ($order['order_id'] ?? null) === $commerceId,
        ));
    }

    /**
     * @return array{id: string, fields: array<string, mixed>}
     */
    public function getOrder(int|string $id): array
    {
        $item = $this->query('tnt.shipment.getById', ['id' => (int) $id]);
        if (! is_array($item) || ! isset($item['id'])) {
            throw new RuntimeException('No se encontró la orden T&T #'.$id.'.');
        }

        $status = $this->statusLabel($item['status'] ?? null);
        $recipient = $item['recipient'] ?? [];

        return [
            'id' => (string) $item['id'],
            'fields' => [
                'order_id' => $item['merchantOrderId'] ?? null,
                'shipping_status' => $status,
                'shipping_status_label' => $status,
                'tnt_status' => $item['status'] ?? null,
                'payment_status' => $item['paymentStatus'] ?? null,
                'tracking_code' => $item['trackingCode'] ?? null,
                'tracking_prefix' => $item['trackingPrefix'] ?? null,
                'tracking_url' => $this->publicTrackingUrl($item['publicToken'] ?? null),
                'cod_amount' => $item['codAmount'] ?? null,
                'delivered_at' => $item['deliveredAt'] ?? null,
                'Recipient' => isset($recipient['id']) ? $recipient['id'].' - '.($recipient['name'] ?? '') : null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload  Forma Sistrack (order_id, Recipient, description, declared_value…)
     * @return array<string, mixed>
     */
    public static function buildShipmentCreateInput(array $payload): array
    {
        $type = \App\Support\TntAgencies::normalizeType(
            $payload['delivery_type'] ?? $payload['deliveryType'] ?? config('tnt.default_delivery_type', 'DOOR_TO_DOOR')
        );

        $input = [
            'recipientId' => (int) ($payload['Recipient'] ?? $payload['recipientId'] ?? 0),
            'deliveryType' => $type,
            'packageCount' => max(1, (int) ($payload['batches'] ?? $payload['packageCount'] ?? 1)),
            'codAmount' => round(max(0, (float) ($payload['declared_value'] ?? $payload['codAmount'] ?? 0)), 2),
            'merchantOrderId' => filled($payload['order_id'] ?? $payload['merchantOrderId'] ?? null)
                ? (string) ($payload['order_id'] ?? $payload['merchantOrderId'])
                : null,
            'contents' => Str::limit(trim((string) ($payload['description'] ?? $payload['contents'] ?? '')) ?: 'Paquete', 500, ''),
            'notes' => filled($payload['observations'] ?? $payload['notes'] ?? null)
                ? Str::limit((string) ($payload['observations'] ?? $payload['notes']), 1000, '')
                : null,
            'isFragile' => (bool) ($payload['is_fragile'] ?? $payload['isFragile'] ?? false),
            'requiresSignedInvoice' => false,
        ];

        if ($type === \App\Support\TntAgencies::TYPE_AGENCY) {
            $origin = (int) ($payload['origin_agency_id'] ?? $payload['originAgencyId'] ?? config('tnt.default_origin_agency_id'));
            $destination = (int) ($payload['destination_agency_id'] ?? $payload['destinationAgencyId'] ?? 0);
            if ($origin > 0) {
                $input['originAgencyId'] = $origin;
            }
            if ($destination > 0) {
                $input['destinationAgencyId'] = $destination;
            }
        }

        if ($type === \App\Support\TntAgencies::TYPE_MEETING) {
            $place = trim((string) ($payload['meeting_place'] ?? $payload['meetingPlace'] ?? ''));
            if ($place !== '') {
                $input['meetingPlace'] = $place;
            }
        }

        return array_filter($input, fn ($value) => $value !== null);
    }

    /**
     * @return list<array{id:int,name:string,department:?string,municipality:?string}>
     */
    public function listAgencies(bool $activeOnly = true): array
    {
        $rows = $this->query('tnt.config.agency.list', ['activeOnly' => $activeOnly]);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || empty($row['id'])) {
                continue;
            }
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                'department' => isset($row['department']) ? (string) $row['department'] : null,
                'municipality' => isset($row['municipality']) ? (string) $row['municipality'] : null,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $payload  Forma Sistrack (order_id, Recipient, description, declared_value…)
     * @return array{id: string, tracking_code: ?string}
     */
    public function createOrder(array $payload): array
    {
        $recipientId = (int) ($payload['Recipient'] ?? 0);
        if ($recipientId <= 0) {
            throw new RuntimeException('Falta el destinatario para crear la orden en T&T.');
        }

        $input = self::buildShipmentCreateInput($payload);
        if (($input['deliveryType'] ?? '') === \App\Support\TntAgencies::TYPE_AGENCY
            && empty($input['destinationAgencyId'])) {
            throw new RuntimeException('Falta la agencia de destino para envío agencia a agencia.');
        }

        $data = $this->mutate('tnt.shipment.create', $input, 'No se pudo crear la orden en T&T');
        if (! isset($data['id'])) {
            throw new RuntimeException('T&T creó la orden pero no devolvió ID.');
        }

        return [
            'id' => (string) $data['id'],
            'tracking_code' => isset($data['trackingCode']) ? (string) $data['trackingCode'] : null,
            'tracking_url' => $this->publicTrackingUrl($data['publicToken'] ?? null),
        ];
    }

    /**
     * T&T solo permite cambiar el COD de una orden existente.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{resource: array<string, mixed>, fields: array<string, mixed>}
     */
    public function updateOrder(int|string $id, array $overrides): array
    {
        if (array_key_exists('declared_value', $overrides)) {
            $this->mutate('tnt.shipment.setCodAmount', [
                'id' => (int) $id,
                'codAmount' => round(max(0, (float) $overrides['declared_value']), 2),
            ], 'No se pudo actualizar el cobro de la orden T&T #'.$id);
        }

        return ['resource' => [], 'fields' => []];
    }

    /**
     * @param  array<string, mixed>  $payload  Forma Sistrack (name, phone, address_line_1, state, city…)
     * @return array{id: string, fields: array<string, mixed>}
     */
    public function createRecipient(array $payload): array
    {
        $data = $this->mutate('tnt.recipient.create', $this->recipientInput($payload), 'No se pudo crear destinatario en T&T');
        if (! isset($data['id'])) {
            throw new RuntimeException('T&T creó el destinatario pero no devolvió ID.');
        }

        return ['id' => (string) $data['id'], 'fields' => $payload];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{id: string, fields: array<string, mixed>}
     */
    public function updateRecipient(string $id, array $payload): array
    {
        $this->mutate(
            'tnt.recipient.update',
            ['id' => (int) $id] + $this->recipientInput($payload),
            'No se pudo actualizar destinatario T&T #'.$id,
        );

        return ['id' => $id, 'fields' => $payload];
    }

    public function searchRecipientId(?string $search, ?string $name = null, ?string $phone = null): ?string
    {
        $term = PhoneNumbers::primary($search) ?: ($search ?: ($phone ?: $name));
        if (! filled($term)) {
            return null;
        }

        try {
            $data = $this->query('tnt.recipient.list', [
                'search' => (string) $term,
                'sort' => 'name',
                'page' => 1,
                'limit' => 25,
            ]);
        } catch (RuntimeException) {
            return null;
        }

        $wantPhone = PhoneNumbers::primary($phone);
        $wantName = $name ? Str::lower(trim($name)) : null;

        foreach ($data['items'] ?? [] as $item) {
            $itemPhone = PhoneNumbers::primary($item['phone'] ?? null);
            if ($wantPhone && $itemPhone && $wantPhone === $itemPhone) {
                return (string) $item['id'];
            }
            if ($wantName && Str::lower(trim((string) ($item['name'] ?? ''))) === $wantName) {
                return (string) $item['id'];
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>> departamento => municipios válidos en T&T
     */
    public function departmentCityMap(): array
    {
        $path = (string) config('tnt.catalog_path');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data) || empty($data['municipios'])) {
            throw new RuntimeException('Catálogo de municipios T&T no disponible.');
        }

        return $data['municipios'];
    }

    /**
     * @param  list<int|string>  $orderIds
     */
    public function labelsPdf(array $orderIds, string $size = 'EES4X4'): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if ($ids === []) {
            throw new RuntimeException('No hay órdenes T&T para imprimir.');
        }
        if (count($ids) > SistrackClient::LABEL_MAX_PER_BATCH) {
            throw new RuntimeException('T&T imprime máximo '.SistrackClient::LABEL_MAX_PER_BATCH.' etiquetas por vez.');
        }

        $this->ensureSession();
        $response = Http::timeout(90)
            ->withToken((string) $this->token)
            ->get($this->baseUrl.'/api/tnt/shipments/label-pdf', [
                'ids' => implode(',', $ids),
                'size' => self::LABEL_SIZE_MAP[$size] ?? '4X4',
            ]);

        if (! $response->successful() || ! str_starts_with($response->body(), '%PDF')) {
            $message = (string) ($response->json('message') ?? '');
            throw new RuntimeException('T&T no generó la etiqueta (HTTP '.$response->status().')'.($message !== '' ? ': '.$message : '').'.');
        }

        return $response->body();
    }

    public function publicTrackingUrl(?string $publicToken): ?string
    {
        return filled($publicToken) ? $this->baseUrl.'/public/tnt/track/'.$publicToken : null;
    }

    public function statusLabel(?string $status): ?string
    {
        if ($status === null || $status === '') {
            return null;
        }

        return self::STATUS_TO_SISTRACK[$status] ?? $status;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function recipientInput(array $payload): array
    {
        $phone = PhoneNumbers::primary($payload['phone'] ?? null);
        if ($phone === null) {
            throw new RuntimeException('T&T requiere un teléfono de 8 dígitos.');
        }

        return array_filter([
            'name' => Str::limit(trim((string) ($payload['name'] ?? '')) ?: 'Sin nombre', 120, ''),
            'phone' => $phone,
            'email' => filled($payload['email'] ?? null) ? (string) $payload['email'] : null,
            'address' => trim((string) ($payload['address_line_1'] ?? $payload['address'] ?? '')) ?: 'Sin dirección',
            'reference' => filled($payload['address_line_2'] ?? null) ? (string) $payload['address_line_2'] : null,
            'department' => (string) ($payload['state'] ?? $payload['department'] ?? ''),
            'municipality' => (string) ($payload['city'] ?? $payload['municipality'] ?? ''),
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>|null  $input
     */
    private function query(string $procedure, ?array $input = null): mixed
    {
        $this->ensureSession();

        $response = $this->http()
            ->withToken((string) $this->token)
            ->get($this->baseUrl.'/api/trpc/'.$procedure, [
                'input' => json_encode(['json' => $input], JSON_UNESCAPED_UNICODE),
            ]);

        return $this->unwrap($response, 'Error consultando T&T ('.$procedure.')');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function mutate(string $procedure, array $input, string $errorPrefix): mixed
    {
        $this->ensureSession();

        $response = $this->http()
            ->withToken((string) $this->token)
            ->asJson()
            ->post($this->baseUrl.'/api/trpc/'.$procedure, ['json' => $input]);

        return $this->unwrap($response, $errorPrefix);
    }

    private function unwrap(Response $response, string $errorPrefix): mixed
    {
        $json = $response->json();
        if ($response->successful() && is_array($json) && array_key_exists('result', $json)) {
            return data_get($json, 'result.data.json');
        }

        $message = (string) (data_get($json, 'error.json.message') ?? '');
        if ($message === '' && ! is_array($json)) {
            $message = Str::limit(trim(strip_tags($response->body())), 160);
        }

        throw new RuntimeException($errorPrefix.' (HTTP '.$response->status().')'.($message !== '' ? ': '.$message : '').'.');
    }

    private function ensureSession(): void
    {
        if ($this->token === null) {
            $this->login();
        }
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(60);
    }
}
