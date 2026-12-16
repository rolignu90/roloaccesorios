<?php

namespace App\Agent;

use App\Models\AgentAction;
use App\Models\User;

/**
 * Quién usa las herramientas. El conector MCP entra con un token propio y tiene acceso
 * a todas; el asistente del CRM usa los permisos del usuario que inició sesión.
 */
final class ToolContext
{
    private function __construct(
        public readonly string $channel,
        public readonly ?User $user,
    ) {}

    public static function mcp(): self
    {
        return new self(AgentAction::CHANNEL_MCP, null);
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
