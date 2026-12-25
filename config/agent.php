<?php

return [
    /*
     | Conector MCP (Claude, ChatGPT, Cursor…). Sin token, /api/mcp responde 503.
     | El token puede ir en el header Authorization: Bearer o al final de la URL
     | (/api/mcp/{token}) para clientes que no permiten headers propios.
     */
    'mcp_token' => env('AGENT_MCP_TOKEN'),

    'mcp_debug' => (bool) env('AGENT_MCP_DEBUG', false),

    /** Minutos que vive una acción preparada antes de confirmarse. */
    'confirmation_ttl_minutes' => (int) env('AGENT_CONFIRMATION_TTL', 30),

    /*
     | Asistente dentro del CRM. Cualquier API compatible con chat/completions de OpenAI:
     | xAI (https://api.x.ai/v1) u OpenAI (https://api.openai.com/v1).
     */
    'assistant' => [
        'base_url' => rtrim((string) env('AI_BASE_URL', 'https://api.x.ai/v1'), '/'),
        'api_key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL'),
        'timeout' => (int) env('AI_TIMEOUT', 90),
        'max_tool_rounds' => 6,
        'history_messages' => 40,
    ],
];
