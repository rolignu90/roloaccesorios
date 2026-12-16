<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Services\WhatsAppOrderParser;

class ParseWhatsAppOrdersTool extends Tool
{
    public function __construct(private WhatsAppOrderParser $parser) {}

    public function name(): string
    {
        return 'parse_whatsapp_orders';
    }

    public function description(): string
    {
        return 'Lee texto pegado de WhatsApp (uno o varios resúmenes de pedido) y lo separa en pedidos con cliente, teléfono, lugar y productos reconocidos. No guarda nada. Revisa el resultado antes de usar import_whatsapp_orders.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => ['type' => 'string'],
                'seller' => ['type' => 'string', 'description' => 'marve, fatima, samantha u osvaldo.'],
            ],
            'required' => ['text'],
        ];
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:20000'],
            'seller' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function permission(): string
    {
        return 'sales.create';
    }

    public function run(array $args, ToolContext $ctx): array
    {
        return $this->parser->parse($args['text'], $args['seller'] ?? null);
    }
}
