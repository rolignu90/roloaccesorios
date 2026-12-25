<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * API privada del conector de Express (app aparte) para invitaciones y soporte a tiendas.
 */
class ExpressConectorClient
{
    public const NOT_CONFIGURED = 'Falta configurar EXPRESS_CONECTOR_KEY en el .env.';

    public function configured(): bool
    {
        return filled(config('services.express_conector.url')) && strlen((string) config('services.express_conector.key')) >= 32;
    }

    public function url(): string
    {
        return rtrim((string) config('services.express_conector.url'), '/');
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $path): array
    {
        return $this->ok($this->http()->get($path));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function post(string $path, array $data = []): array
    {
        return $this->ok($this->http()->post($path, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function put(string $path, array $data): array
    {
        return $this->ok($this->http()->put($path, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function delete(string $path, array $data = []): array
    {
        return $this->ok($this->http()->delete($path, $data));
    }

    private function http(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException(self::NOT_CONFIGURED);
        }

        return Http::baseUrl($this->url())
            ->withToken((string) config('services.express_conector.key'))
            ->acceptJson()
            ->timeout(30);
    }

    /**
     * @return array<string, mixed>
     */
    private function ok(Response $response): array
    {
        if (! $response->successful()) {
            $message = (string) ($response->json('message') ?? '');
            throw new RuntimeException('El conector respondió HTTP '.$response->status().($message !== '' ? ': '.$message : '.'));
        }

        return (array) $response->json();
    }
}
