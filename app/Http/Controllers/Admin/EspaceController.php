<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Surveillance\EspaceOccupe;
use App\Models\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Écran Admin → Espace occupé : base et fichiers face au quota de l'offre (décision du 1er déc. 2026). */
final class EspaceController
{
    public function index(): View
    {
        $m = EspaceOccupe::derniere();

        return view('admin.espace', [
            'mesure' => $m,
            'quand' => $m !== null ? Carbon::parse($m['quand'])->timezone('Europe/Paris') : null,
            'seuil' => (int) config('chamrousse.seuil_alerte_espace'),
        ]);
    }

    public function mesurer(EspaceOccupe $espace): RedirectResponse
    {
        $espace->mesurer();
        Journal::ecrire('stockage.mesure');

        return redirect()->route('admin.espace')->with('status', 'Mesure faite.');
    }
}
