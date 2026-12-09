<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Journal en ajout seul (A09) : toute modification ou suppression par le modèle lève une
 * exception. Seules exceptions, par requête directe : la purge des lignes de plus de 4 mois
 * (stockage:menage, décision du 1er déc. 2026) et l'effacement d'un compte supprimé (US-110).
 *
 * @property int|null $user_id
 * @property string|null $auteur_login adresse e-mail de l'auteur au moment de l'action
 */
class Journal extends Model
{
    protected $table = 'journal';

    public $timestamps = false;

    protected $fillable = ['user_id', 'auteur_login', 'action', 'objet_type', 'objet_id', 'details', 'ip'];

    protected function casts(): array
    {
        return ['details' => 'array', 'cree_le' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le journal ne se modifie pas.'));
        static::deleting(fn () => throw new LogicException('Le journal ne se supprime pas.'));
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  int|null  $auteur  à préciser quand l'auteur n'est pas encore connecté (événement de connexion)
     */
    public static function ecrire(string $action, ?Model $objet = null, array $details = [], ?int $auteur = null): self
    {
        $id = $auteur ?? auth()->id();
        $login = $auteur === null
            ? auth()->user()?->getAttribute('email')
            : User::query()->whereKey($auteur)->value('email');

        if (! str_starts_with($action, 'assistant.') && $action !== 'connexion') {
            // Les réponses des assistants gardées en cache sont renouvelées à chaque modification des données.
            \App\Domain\Assistants\CacheLectures::donneesModifiees();
        }

        return self::create([
            'user_id' => $id,
            // Login de l'auteur (son adresse e-mail), recopié pour rester lisible s'il change.
            'auteur_login' => is_string($login) ? $login : null,
            'action' => $action,
            'objet_type' => $objet ? class_basename($objet) : null,
            'objet_id' => $objet?->getKey(),
            // US-1004-P4 : une action faite par un assistant IA le dit (« via »).
            'details' => \Illuminate\Support\Facades\Context::has('journal_via') ? $details + ['via' => \Illuminate\Support\Facades\Context::get('journal_via')] : $details,
            'ip' => request()->ip(),
        ]);
    }
}
