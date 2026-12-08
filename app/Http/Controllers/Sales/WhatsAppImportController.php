<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Services\WhatsAppOrderImportService;
use App\Services\WhatsAppOrderParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class WhatsAppImportController extends Controller
{
    public function create(): View
    {
        return view('sales.whatsapp.import', [
            'sellers' => Seller::query()->where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function preview(Request $request, WhatsAppOrderParser $parser): View|RedirectResponse
    {
        $data = $request->validate([
            'seller' => ['required', 'string', 'max:50'],
            'text' => ['required', 'string', 'max:20000'],
        ]);

        $parsed = $parser->parse($data['text'], $data['seller']);
        if ($parsed['orders'] === []) {
            return back()->withInput()->withErrors(['text' => 'No se detectó ningún pedido en el texto.']);
        }

        $request->session()->put('whatsapp_import', [
            'seller' => $data['seller'],
            'text' => $data['text'],
            'parsed' => $parsed,
        ]);

        return view('sales.whatsapp.preview', [
            'seller' => $data['seller'],
            'sellers' => Seller::query()->where('is_active', true)->orderBy('id')->get(),
            'parsed' => $parsed,
        ]);
    }

    public function store(Request $request, WhatsAppOrderImportService $import): RedirectResponse
    {
        $draft = $request->session()->get('whatsapp_import');
        if (! is_array($draft)) {
            return redirect()
                ->route('sales.whatsapp.create')
                ->withErrors(['text' => 'El borrador expiró. Vuelve a pegar el pedido.']);
        }

        $payload = $request->validate([
            'seller' => ['required', 'string', 'max:50'],
            'authorize_return' => ['sometimes', 'boolean'],
            'authorize_duplicate' => ['sometimes', 'boolean'],
            'match_total' => ['sometimes', 'boolean'],
            'orders' => ['required', 'array', 'min:1'],
            'orders.*.customer.name' => ['required', 'string', 'max:255'],
            'orders.*.customer.phone' => ['nullable', 'string', 'max:80'],
            'orders.*.customer.department' => ['nullable', 'string', 'max:100'],
            'orders.*.customer.municipality' => ['nullable', 'string', 'max:100'],
            'orders.*.customer.address' => ['nullable', 'string'],
            'orders.*.notes' => ['nullable', 'string', 'max:2000'],
            'orders.*.target_total' => ['nullable', 'numeric', 'min:0'],
            'orders.*.walk_in' => ['sometimes', 'boolean'],
            'orders.*.items' => ['required', 'array', 'min:1'],
            'orders.*.items.*.query' => ['nullable', 'string', 'max:255'],
            'orders.*.items.*.code' => ['nullable', 'string', 'max:100'],
            'orders.*.items.*.combo_code' => ['nullable', 'string', 'max:100'],
            'orders.*.items.*.quantity' => ['required', 'integer', 'min:1'],
            'orders.*.items.*.unit_price_with_vat' => ['nullable', 'numeric', 'min:0'],
        ]);

        $authorizeReturn = $request->boolean('authorize_return');
        $authorizeDuplicate = $request->boolean('authorize_duplicate');
        $matchTotal = $request->boolean('match_total');

        foreach ($payload['orders'] as $i => $order) {
            $payload['orders'][$i]['authorize_return'] = $authorizeReturn;
            $payload['orders'][$i]['authorize_duplicate'] = $authorizeDuplicate;
            $payload['orders'][$i]['match_total'] = $matchTotal;
            $payload['orders'][$i]['match_prices'] = ! empty($order['walk_in']) || $matchTotal;
            $payload['orders'][$i]['unresolved_lines'] = $draft['parsed']['orders'][$i]['unresolved_lines'] ?? [];
        }

        try {
            $results = $import->import($payload);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withInput()->withErrors(['import' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['import' => 'No se pudieron crear las ventas.']);
        }

        $request->session()->forget('whatsapp_import');

        return redirect()
            ->route('sales.whatsapp.create')
            ->with('whatsapp_results', $results)
            ->with('success', $this->summaryMessage($results));
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function summaryMessage(array $results): string
    {
        $created = collect($results)->where('status', 'created')->count();
        $skipped = collect($results)->where('status', 'skipped')->count();
        $hold = collect($results)->where('status', 'hold')->count();
        $failed = collect($results)->where('status', 'failed')->count();

        return "WhatsApp: {$created} subida(s), {$skipped} omitida(s), {$hold} en espera por devolución, {$failed} fallida(s).";
    }
}
