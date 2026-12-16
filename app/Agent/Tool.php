<?php

namespace App\Agent;

abstract class Tool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /**
     * JSON Schema (type object) de los argumentos, para la IA.
     *
     * @return array<string, mixed>
     */
    abstract public function inputSchema(): array;

    /**
     * Reglas de validación de Laravel sobre los mismos argumentos.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    abstract public function permission(): string;

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    abstract public function run(array $args, ToolContext $ctx): array;

    public function allowed(ToolContext $ctx): bool
    {
        return $ctx->can($this->permission());
    }

    /** Las que escriben pasan por vista previa + confirmación. */
    public function mutates(): bool
    {
        return false;
    }

    /**
     * Qué va a pasar, sin escribir nada. Debe fallar con ToolException si no se puede hacer.
     *
     * @param  array<string, mixed>  $args
     * @return array{summary: string, details?: array<string, mixed>}
     */
    public function preview(array $args, ToolContext $ctx): array
    {
        return ['summary' => $this->name()];
    }
}
