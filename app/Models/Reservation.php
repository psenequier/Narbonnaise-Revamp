<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $mode
 * @property string|null $commentaire
 * @property int|null $nombre_personnes
 * @property string|null $invites
 * @property int|null $grr_id
 * @property int $ics_sequence
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Creneau> $creneaux
 * @property-read User|null $user
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon|null $annulee_le
 * @property \Illuminate\Support\Carbon|null $en_conflit_le
 * @property \Illuminate\Support\Carbon|null $conflit_maintenu_le
 * @property \Illuminate\Support\Carbon|null $rappel_envoye_le
 */
class Reservation extends Model
{
    protected $fillable = ['mode', 'commentaire', 'nombre_personnes', 'invites'];

    protected function casts(): array
    {
        return ['annulee_le' => 'datetime', 'en_conflit_le' => 'datetime', 'conflit_maintenu_le' => 'datetime', 'rappel_envoye_le' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Creneau, $this> */
    public function creneaux(): BelongsToMany
    {
        return $this->belongsToMany(Creneau::class, 'reservation_creneau')->orderBy('date')->orderBy('type');
    }

    /** @param Builder<Reservation> $query */
    public function scopeActives(Builder $query): void
    {
        $query->whereNull('annulee_le');
    }
}
