<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Assistants\Autorisations;
use App\Models\AccesAssistant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Retrait des accès des assistants IA par un admin (décision de Pascal du 9 déc. 2026). */
final class AssistantsAdminController
{
    public function retirer(Request $request, AccesAssistant $acces, Autorisations $autorisations): RedirectResponse
    {
        if ($acces->revoque_le === null) {
            $autorisations->retirer($acces, 'retiré par un admin');
        }

        return redirect()->to(route('admin.parametres').'#assistants-acces')->with('status', 'Accès retiré.');
    }

    public function retirerTout(Request $request, Autorisations $autorisations): RedirectResponse
    {
        $nombre = 0;
        foreach (AccesAssistant::query()->whereNull('revoque_le')->get() as $acces) {
            $autorisations->retirer($acces, 'tous les accès retirés par un admin');
            $nombre++;
        }

        return redirect()->to(route('admin.parametres').'#assistants-acces')
            ->with('status', $nombre > 0 ? "{$nombre} accès retiré(s). Chaque membre peut autoriser son assistant à nouveau." : 'Aucun accès à retirer.');
    }
}
