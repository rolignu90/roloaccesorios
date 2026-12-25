<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\ExpressConectorClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Invitaciones para que otras tiendas se registren en el conector de Express (app aparte).
 */
class ExpressInvitationController extends Controller
{
    public function __construct(private readonly ExpressConectorClient $conector) {}

    public function index(): View
    {
        $invitations = [];
        $error = null;

        try {
            $invitations = $this->conector->get('/api/admin/invitaciones')['data'] ?? [];
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('settings.express-invitations.index', [
            'invitations' => $invitations,
            'error' => $error,
            'conectorUrl' => $this->conector->url(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nota' => ['nullable', 'string', 'max:120'],
            'dias' => ['required', 'integer', 'min:1', 'max:30'],
        ]);

        try {
            $invitation = $this->conector->post('/api/admin/invitaciones', $data)['data'];
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('settings.express-invitations.index')
            ->with('invitation_link', $invitation['enlace'])
            ->with('success', 'Invitación creada. Copia el enlace ahora: no se vuelve a mostrar.');
    }

    public function revoke(int $invitation): RedirectResponse
    {
        try {
            $this->conector->post('/api/admin/invitaciones/'.$invitation.'/anular');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Invitación anulada.');
    }
}
