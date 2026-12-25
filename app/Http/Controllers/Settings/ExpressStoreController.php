<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\ExpressConectorClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Soporte a las tiendas registradas en el conector de Express: ver, editar y borrar su configuración.
 */
class ExpressStoreController extends Controller
{
    public function __construct(private readonly ExpressConectorClient $conector) {}

    public function index(): View
    {
        $stores = [];
        $error = null;

        try {
            $stores = $this->conector->get('/api/admin/tiendas')['data'] ?? [];
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('settings.express-stores.index', ['stores' => $stores, 'error' => $error]);
    }

    public function show(Request $request, int $store): View|RedirectResponse
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:pending,sent,failed'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $data = $this->conector->get('/api/admin/tiendas/'.$store)['data'];
            $result = $this->conector->get('/api/admin/tiendas/'.$store.'/envios?'.http_build_query(array_filter($filters)));
        } catch (Throwable $e) {
            return redirect()->route('settings.express-stores.index')->with('error', $e->getMessage());
        }

        $meta = $result['meta'] ?? [];
        $shipments = new LengthAwarePaginator(
            $result['data'] ?? [],
            (int) ($meta['total'] ?? 0),
            max(1, (int) ($meta['por_pagina'] ?? 20)),
            (int) ($meta['pagina'] ?? 1),
            ['path' => $request->url(), 'query' => $request->except('page'), 'fragment' => 'envios'],
        );

        return view('settings.express-stores.show', ['store' => $data, 'shipments' => $shipments, 'filters' => $filters]);
    }

    public function update(Request $request, int $store): RedirectResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'express_email' => ['nullable', 'email', 'max:190'],
            'express_password' => ['nullable', 'string', 'max:190'],
            'origin_agency_id' => ['nullable', 'integer'],
            'default_delivery_type' => ['required', 'string', 'max:30'],
            'ai_instructions' => ['nullable', 'string', 'max:3000'],
        ]);
        $data['probar'] = $request->boolean('probar');

        return $this->call(fn () => $this->conector->put('/api/admin/tiendas/'.$store, $data), withInput: true);
    }

    public function verify(int $store): RedirectResponse
    {
        return $this->call(fn () => $this->conector->post('/api/admin/tiendas/'.$store.'/probar'));
    }

    public function clearCredentials(int $store): RedirectResponse
    {
        return $this->call(fn () => $this->conector->post('/api/admin/tiendas/'.$store.'/borrar-credenciales'));
    }

    public function revokeApp(int $store, int $token): RedirectResponse
    {
        return $this->call(fn () => $this->conector->post('/api/admin/tiendas/'.$store.'/apps/'.$token.'/revocar'));
    }

    public function resetPassword(int $store, int $user): RedirectResponse
    {
        try {
            $result = $this->conector->post('/api/admin/tiendas/'.$store.'/usuarios/'.$user.'/contrasena');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $result['message'] ?? 'Contraseña cambiada.')->with('new_password', $result['password'] ?? null);
    }

    public function support(int $store): RedirectResponse
    {
        try {
            $result = $this->conector->post('/api/admin/tiendas/'.$store.'/soporte');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $link = (string) ($result['enlace'] ?? '');
        if (! str_starts_with($link, $this->conector->url().'/')) {
            return back()->with('error', 'El conector devolvió un enlace no válido.');
        }

        return redirect()->away($link);
    }

    public function destroy(Request $request, int $store): RedirectResponse
    {
        $data = $request->validate(['confirmar' => ['required', 'string', 'max:60']]);

        try {
            $result = $this->conector->delete('/api/admin/tiendas/'.$store, $data);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('settings.express-stores.index')->with('success', $result['message'] ?? 'Tienda eliminada.');
    }

    private function call(callable $request, bool $withInput = false): RedirectResponse
    {
        try {
            $result = $request();
        } catch (Throwable $e) {
            $back = back()->with('error', $e->getMessage());

            return $withInput ? $back->withInput(request()->except('express_password')) : $back;
        }

        $message = (string) ($result['message'] ?? 'Listo.');

        return back()->with(str_contains($message, 'rechazó') ? 'error' : 'success', $message);
    }
}
