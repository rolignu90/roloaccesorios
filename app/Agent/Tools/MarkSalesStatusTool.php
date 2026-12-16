<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Agent\Tools\Concerns\ScopesSales;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Marca ventas entregadas o devueltas por número, con SaleService (la devolución repone stock FIFO).
 */
abstract class MarkSalesStatusTool extends Tool
{
    use ScopesSales;

    public function __construct(protected SaleService $sales) {}

    abstract protected function targetStatus(): string;

    abstract protected function canMark(Sale $sale): bool;

    abstract protected function apply(Sale $sale): Sale;

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'numbers' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Números de venta. Si solo tienes teléfonos, búscalos antes con find_sales.',
                ],
            ],
            'required' => ['numbers'],
        ];
    }

    public function rules(): array
    {
        return [
            'numbers' => ['required', 'array', 'min:1', 'max:150'],
            'numbers.*' => ['required', 'string', 'max:40'],
        ];
    }

    public function permission(): string
    {
        return 'sales.edit';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function preview(array $args, ToolContext $ctx): array
    {
        [$ready, $skipped] = $this->classify($args['numbers'], $ctx);
        if ($ready->isEmpty()) {
            throw new ToolException('Ninguna de esas ventas se puede marcar: '.collect($skipped)->map(fn ($s) => $s['number'].' ('.$s['reason'].')')->implode(', ').'.');
        }

        $label = Sale::STATUS_LABELS[$this->targetStatus()];
        $summary = 'Marcar como «'.$label.'» '.$ready->count().' venta(s): '
            .$ready->map(fn (Sale $s) => $s->number.' '.($s->customer?->name ?? ''))->implode(', ').'.';
        if ($this->targetStatus() === Sale::STATUS_RETURNED) {
            $summary .= ' El stock de esas ventas vuelve al inventario.';
        }
        if ($skipped !== []) {
            $summary .= ' Se omiten: '.collect($skipped)->map(fn ($s) => $s['number'].' ('.$s['reason'].')')->implode(', ').'.';
        }

        return [
            'summary' => $summary,
            'details' => [
                'ready' => $ready->map(fn (Sale $s) => ['number' => $s->number, 'customer' => $s->customer?->name, 'status' => $s->statusLabel()])->values()->all(),
                'skipped' => $skipped,
            ],
        ];
    }

    public function run(array $args, ToolContext $ctx): array
    {
        [$ready, $skipped] = $this->classify($args['numbers'], $ctx);
        $done = [];
        $failed = [];

        foreach ($ready as $sale) {
            try {
                $updated = $this->apply($sale);
                $done[] = ['number' => $updated->number, 'status' => $updated->statusLabel(), 'url' => $this->saleUrl($updated)];
            } catch (Throwable $e) {
                $failed[] = ['number' => $sale->number, 'error' => $e->getMessage()];
            }
        }

        return ['done' => $done, 'failed' => $failed, 'skipped' => $skipped];
    }

    /**
     * @param  list<string>  $numbers
     * @return array{0: Collection<int, Sale>, 1: list<array{number: string, reason: string}>}
     */
    private function classify(array $numbers, ToolContext $ctx): array
    {
        $numbers = collect($numbers)->map(fn ($n) => strtoupper(trim($n)))->filter()->unique()->values();
        $found = $this->scopeVisible(Sale::query(), $ctx)
            ->with('customer')
            ->whereIn('number', $numbers->all())
            ->get()
            ->keyBy('number');

        $ready = collect();
        $skipped = [];
        foreach ($numbers as $number) {
            $sale = $found->get($number);
            if (! $sale) {
                $skipped[] = ['number' => $number, 'reason' => 'no existe'];
            } elseif ($sale->status === $this->targetStatus()) {
                $skipped[] = ['number' => $number, 'reason' => 'ya está '.$sale->statusLabel()];
            } elseif (! $this->canMark($sale)) {
                $skipped[] = ['number' => $number, 'reason' => 'no se puede desde '.$sale->statusLabel()];
            } else {
                $ready->push($sale);
            }
        }

        return [$ready, $skipped];
    }
}
