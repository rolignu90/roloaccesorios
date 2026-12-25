<?php

namespace App\Agent;

use App\Models\AgentAction;
use App\Models\User;

/**
 * Quién usa las herramientas. El conector MCP con el token fijo no tiene usuario y tiene acceso
 * a todas; con OAuth o desde el asistente del CRM se usan los permisos del usuario.
 */
final class ToolContext
{
    private function __construct(
        public readonly string $channel,
        public readonly ?User $user,
    ) {}

    public static function mcp(?User $user = null): self
    {
        return new self(AgentAction::CHANNEL_MCP, $user);
    }

    public static function assistant(User $user): self
    {
        return new self(AgentAction::CHANNEL_ASSISTANT, $user);
    }

    public function can(string $permission): bool
    {
        if ($this->user === null) {
            return $this->channel === AgentAction::CHANNEL_MCP;
        }

        return $this->user->isAdmin() || $this->user->hasPermission($permission);
    }

    public function canAny(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
