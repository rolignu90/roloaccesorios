<?php

namespace App\Agent;

use App\Agent\Tools\CreateProductTool;
use App\Agent\Tools\FindSalesTool;
use App\Agent\Tools\GetProductTool;
use App\Agent\Tools\ImportWhatsAppOrdersTool;
use App\Agent\Tools\ListSuppliersTool;
use App\Agent\Tools\MarkSalesDeliveredTool;
use App\Agent\Tools\MarkSalesReturnedTool;
use App\Agent\Tools\ParseWhatsAppOrdersTool;
use App\Agent\Tools\ReceiveStockTool;
use App\Agent\Tools\SalesSummaryTool;
use App\Agent\Tools\SearchProductsTool;
use App\Agent\Tools\StockReportTool;
use App\Agent\Tools\UpdateProductTool;
use App\Models\AgentAction;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Herramientas del CRM para la IA. Lo que escribe nunca corre directo: se guarda como
 * acción pendiente con un token y solo se ejecuta con confirm().
 */
class AgentToolbox
{
    public const CONFIRM_TOOL = 'confirm_action';

    public const CANCEL_TOOL = 'cancel_action';

    /** @var list<class-string<Tool>> */
    private const TOOLS = [
        SearchProductsTool::class,
        GetProductTool::class,
        ListSuppliersTool::class,
        StockReportTool::class,
        CreateProductTool::class,
        UpdateProductTool::class,
        ReceiveStockTool::class,
        ParseWhatsAppOrdersTool::class,
        ImportWhatsAppOrdersTool::class,
        FindSalesTool::class,
        MarkSalesDeliveredTool::class,
        MarkSalesReturnedTool::class,
        SalesSummaryTool::class,
    ];

    /** @var array<string, Tool>|null */
    private ?array $tools = null;

    public function __construct(private Container $container) {}

    /**
     * @return array<string, Tool>
     */
    public function tools(): array
    {
        if ($this->tools === null) {
            $this->tools = [];
            foreach (self::TOOLS as $class) {
                $tool = $this->container->make($class);
                $this->tools[$tool->name()] = $tool;
            }
        }

        return $this->tools;
    }

    /**
     * @return array<string, Tool>
     */
    public function available(ToolContext $ctx): array
    {
        return array_filter($this->tools(), fn (Tool $tool) => $tool->allowed($ctx));
    }

    /**
     * Definiciones para la IA. $withConfirmTools agrega confirm_action / cancel_action
     * (en el asistente del CRM se confirma con un botón y no se exponen).
     *
     * @return list<array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    public function definitions(ToolContext $ctx, bool $withConfirmTools): array
    {
        $defs = [];
        foreach ($this->available($ctx) as $tool) {
            $defs[] = [
                'name' => $tool->name(),
                'description' => $tool->description().($tool->mutates()
                    ? ' No guarda nada: devuelve un resumen y un confirmation_token. Muéstrale el resumen al usuario y espera que diga que sí antes de confirmar.'
                    : ''),
                'inputSchema' => $tool->inputSchema(),
            ];
        }

        if ($withConfirmTools) {
            $tokenSchema = [
                'type' => 'object',
                'properties' => [
                    'confirmation_token' => ['type' => 'string', 'description' => 'Token que devolvió la herramienta al preparar la acción.'],
                ],
                'required' => ['confirmation_token'],
            ];
            $defs[] = [
                'name' => self::CONFIRM_TOOL,
                'description' => 'Ejecuta una acción preparada. Úsala solo después de que el usuario vio el resumen y respondió que sí en este chat.',
                'inputSchema' => $tokenSchema,
            ];
            $defs[] = [
                'name' => self::CANCEL_TOOL,
                'description' => 'Descarta una acción preparada que el usuario no quiere.',
                'inputSchema' => $tokenSchema,
            ];
        }

        return $defs;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function call(string $name, array $args, ToolContext $ctx): array
    {
        if ($name === self::CONFIRM_TOOL) {
            return $this->confirm((string) ($args['confirmation_token'] ?? ''), $ctx);
        }
        if ($name === self::CANCEL_TOOL) {
            return $this->cancel((string) ($args['confirmation_token'] ?? ''), $ctx);
        }

        $tool = $this->tools()[$name] ?? null;
        if (! $tool) {
            throw new ToolException("No existe la herramienta {$name}.");
        }
        if (! $tool->allowed($ctx)) {
            throw new ToolException('No tienes permiso para usar '.$name.'.');
        }

        $data = $this->validate($tool, $args);

        if (! $tool->mutates()) {
            return $tool->run($data, $ctx);
        }

        $preview = $tool->preview($data, $ctx);
        $action = AgentAction::query()->create([
            'channel' => $ctx->channel,
            'user_id' => $ctx->user?->id,
            'tool' => $name,
            'arguments' => $data,
            'summary' => $preview['summary'],
            'status' => AgentAction::STATUS_PENDING,
            'confirmation_token' => Str::random(40),
            'expires_at' => now()->addMinutes(max(1, (int) config('agent.confirmation_ttl_minutes', 30))),
        ]);

        return [
            'status' => 'needs_confirmation',
            'confirmation_token' => $action->confirmation_token,
            'summary' => $preview['summary'],
            'details' => $preview['details'] ?? null,
            'expires_at' => $action->expires_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function confirm(string $token, ToolContext $ctx): array
    {
        $action = $this->pendingAction($token, $ctx);

        $claimed = AgentAction::query()
            ->whereKey($action->id)
            ->where('status', AgentAction::STATUS_PENDING)
            ->update(['status' => AgentAction::STATUS_RUNNING, 'updated_at' => now()]);
        if ($claimed !== 1) {
            throw new ToolException('Esa acción ya se está ejecutando o ya se ejecutó.');
        }

        $tool = $this->tools()[$action->tool] ?? null;
        if (! $tool || ! $tool->allowed($ctx)) {
            $this->finish($action, AgentAction::STATUS_FAILED, null, 'Sin permiso para '.$action->tool.'.');
            throw new ToolException('No tienes permiso para '.$action->tool.'.');
        }

        try {
            $result = $tool->run($action->arguments ?? [], $ctx);
        } catch (Throwable $e) {
            $this->finish($action, AgentAction::STATUS_FAILED, null, $e->getMessage());
            if (! $e instanceof ToolException) {
                report($e);
            }

            return [
                'status' => 'failed',
                'tool' => $action->tool,
                'summary' => $action->summary,
                'error' => $e->getMessage(),
            ];
        }

        $this->finish($action, AgentAction::STATUS_DONE, $result, null);

        return [
            'status' => 'done',
            'tool' => $action->tool,
            'summary' => $action->summary,
            'result' => $result,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(string $token, ToolContext $ctx): array
    {
        $action = $this->pendingAction($token, $ctx);
        $this->finish($action, AgentAction::STATUS_CANCELLED, null, null);

        return ['status' => 'cancelled', 'tool' => $action->tool, 'summary' => $action->summary];
    }

    private function pendingAction(string $token, ToolContext $ctx): AgentAction
    {
        $token = trim($token);
        if ($token === '') {
            throw new ToolException('Falta el confirmation_token.');
        }

        $action = AgentAction::query()
            ->where('confirmation_token', $token)
            ->where('channel', $ctx->channel)
            ->when($ctx->user, fn ($q) => $q->where('user_id', $ctx->user->id))
            ->first();

        if (! $action) {
            throw new ToolException('No encontré esa acción.');
        }
        if ($action->status !== AgentAction::STATUS_PENDING) {
            throw new ToolException('Esa acción ya no está pendiente (estado: '.$action->status.').');
        }
        if ($action->isExpired()) {
            $this->finish($action, AgentAction::STATUS_CANCELLED, null, 'Venció sin confirmarse.');
            throw new ToolException('La acción venció. Prepárala otra vez.');
        }

        return $action;
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function finish(AgentAction $action, string $status, ?array $result, ?string $error): void
    {
        DB::table('agent_actions')->where('id', $action->id)->update([
            'status' => $status,
            'result' => $result === null ? null : json_encode($result, JSON_UNESCAPED_UNICODE),
            'error' => $error,
            'executed_at' => in_array($status, [AgentAction::STATUS_DONE, AgentAction::STATUS_FAILED], true) ? now() : null,
            'confirmation_token' => null,
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function validate(Tool $tool, array $args): array
    {
        try {
            return Validator::make($args, $tool->rules())->validate();
        } catch (ValidationException $e) {
            throw new ToolException('Datos inválidos: '.implode(' ', $e->validator->errors()->all()));
        }
    }
}
