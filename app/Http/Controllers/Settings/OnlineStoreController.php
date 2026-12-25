<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Category;
use App\Models\Product;
use App\Support\StorePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnlineStoreController extends Controller
{
    /** Claves que lee la tienda web (roloaccesorios.com) por la API. */
    public const KEYS = [
        'store.sales_mode',
        'store.whatsapp',
        'store.transfer_instructions',
        'store.instagram',
        'store.facebook',
        'store.address',
        'store.hours',
        'store.maps_url',
        'store.waze_url',
    ];

    public function edit(): View
    {
        return view('settings.online-store.edit', [
            'values' => collect(self::KEYS)->mapWithKeys(fn (string $key) => [$key => AppSetting::get($key)])->all(),
            'methods' => StorePayments::METHODS,
            'enabledMethods' => StorePayments::enabled(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['whatsapp' => preg_replace('/\D+/', '', (string) $request->input('whatsapp'))]);
        $data = $request->validate([
            'pay_whatsapp' => ['sometimes', 'boolean'],
            'pay_cash' => ['sometimes', 'boolean'],
            'pay_transfer' => ['sometimes', 'boolean'],
            'pay_card' => ['sometimes', 'boolean'],
            'whatsapp' => ['nullable', 'regex:/^(503)?[267]\d{7}$/', Rule::requiredIf(fn () => $request->boolean('pay_whatsapp'))],
            'transfer_instructions' => ['nullable', 'string', 'max:1000'],
            'instagram' => ['nullable', 'url:https', 'max:255'],
            'facebook' => ['nullable', 'url:https', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'hours' => ['nullable', 'string', 'max:255'],
            'maps_url' => ['nullable', 'url:https', 'max:500'],
            'waze_url' => ['nullable', 'url:https', 'max:500'],
        ], [
            'whatsapp.required' => 'Para comprar por WhatsApp necesitas escribir el número.',
            'whatsapp.regex' => 'Escribe un número de El Salvador de 8 dígitos (con o sin 503).',
            'instagram.url' => 'Pega el enlace completo, por ejemplo https://instagram.com/roloaccesorios.',
            'facebook.url' => 'Pega el enlace completo, por ejemplo https://facebook.com/roloaccesorios.',
            'maps_url.url' => 'Pega el enlace completo de Google Maps (Compartir → Copiar enlace).',
            'waze_url.url' => 'Pega el enlace completo de Waze (Compartir → Copiar enlace).',
        ]);

        $enabled = [];
        foreach (array_keys(StorePayments::METHODS) as $method) {
            if ($request->boolean('pay_'.$method)) {
                $enabled[] = $method;
            }
        }
        if ($enabled === []) {
            return back()->withInput()->withErrors(['pay_whatsapp' => 'Deja activo al menos un método de compra.']);
        }

        $whatsapp = $data['whatsapp'] ?? '';
        $checkout = array_values(array_intersect($enabled, ['cash', 'transfer', 'card']));
        AppSetting::put([
            'store.sales_mode' => $checkout === [] ? 'whatsapp' : 'cart',
            'store.pay_whatsapp' => in_array('whatsapp', $enabled, true) ? '1' : '0',
            'store.pay_cash' => in_array('cash', $enabled, true) ? '1' : '0',
            'store.pay_transfer' => in_array('transfer', $enabled, true) ? '1' : '0',
            'store.pay_card' => in_array('card', $enabled, true) ? '1' : '0',
            'store.whatsapp' => $whatsapp === '' ? null : '503'.substr($whatsapp, -8),
            'store.transfer_instructions' => trim((string) ($data['transfer_instructions'] ?? '')) ?: null,
            'store.instagram' => $data['instagram'] ?? null,
            'store.facebook' => $data['facebook'] ?? null,
            'store.address' => trim((string) ($data['address'] ?? '')) ?: null,
            'store.hours' => trim((string) ($data['hours'] ?? '')) ?: null,
            'store.maps_url' => $data['maps_url'] ?? null,
            'store.waze_url' => $data['waze_url'] ?? null,
        ]);

        return back()->with('success', 'Datos de la tienda en línea guardados. La tienda los muestra en menos de un minuto.');
    }

    public function categories(): View
    {
        $tree = Category::query()->roots()
            ->withCount('products')
            ->with(['children' => fn ($q) => $q->withCount('products')])
            ->get();

        return view('settings.online-store.categories', [
            'tree' => $tree,
            'uncategorized' => Product::query()->where('is_active', true)->whereNull('category_id')->count(),
        ]);
    }

    public function toggleCategory(Category $category): RedirectResponse
    {
        $category->update(['is_active' => ! $category->is_active]);

        $message = $category->is_active
            ? "«{$category->name}» activada: sus productos vuelven a la tienda en menos de un minuto."
            : "«{$category->name}» desactivada: sus productos".($category->isRoot() ? ' y subcategorías' : '').' salen de la tienda en menos de un minuto. El inventario no cambia.';

        return redirect()->route('settings.online-store.categories')->with('success', $message);
    }
}
