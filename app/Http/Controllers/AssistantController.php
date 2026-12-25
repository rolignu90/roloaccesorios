<?php

namespace App\Http\Controllers;

use App\Agent\Assistant\AssistantService;
use App\Agent\Assistant\ChatClient;
use App\Models\AgentAction;
use App\Models\OAuthAccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function __construct(private AssistantService $assistant) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $messages = $this->assistant->conversation($user)->messages ?? [];

        $actionIds = collect($messages)->pluck('meta.action_id')->filter()->unique()->all();
        $actions = AgentAction::query()
            ->whereIn('id', $actionIds)
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('id');

        $entries = [];
        foreach ($messages as $message) {
            $role = $message['role'] ?? null;
            $type = $message['meta']['type'] ?? null;

            if ($role === 'meta' && $type === 'action') {
                $entries[] = ['kind' => 'action', 'meta' => $message['meta'], 'action' => $actions->get($message['meta']['action_id'] ?? 0)];
            } elseif ($type === 'action_result') {
                continue;
            } elseif ($role === 'user') {
                $entries[] = ['kind' => 'user', 'text' => (string) $message['content']];
            } elseif ($role === 'assistant' && filled($message['content'] ?? null)) {
                $entries[] = [
                    'kind' => $type === 'error' ? 'error' : 'assistant',
                    'html' => Str::markdown((string) $message['content'], ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                ];
            }
        }

        $connections = OAuthAccessToken::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', now())
            ->with('client')
            ->latest()
            ->get();

        return view('assistant.index', [
            'entries' => $entries,
            'connections' => $connections,
            'configured' => ChatClient::configured(),
            'model' => config('agent.assistant.model'),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:20000']]);
        if (! ChatClient::configured()) {
            return back()->with('error', 'El asistente no está configurado.');
        }

        $this->assistant->send($request->user(), trim($data['message']));

        return redirect()->to(route('assistant.index').'#fin');
    }

    public function confirm(Request $request, AgentAction $action): RedirectResponse
    {
        $this->assistant->confirm($request->user(), $action);

        return redirect()->to(route('assistant.index').'#fin');
    }

    public function cancel(Request $request, AgentAction $action): RedirectResponse
    {
        $this->assistant->cancel($request->user(), $action);

        return redirect()->to(route('assistant.index').'#fin');
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->assistant->reset($request->user());

        return redirect()->route('assistant.index')->with('success', 'Conversación nueva.');
    }
}
