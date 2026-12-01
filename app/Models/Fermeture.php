<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Equite\RegleEquite;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fermeture de l'appartement (US-605) : jours entiers, journées et nuits, du début à la fin inclus.
 *
 * @property int $id
 * @property \Illuminate\Support\Carbon $debut
 * @property \Illuminate\Support\Carbon $fin
 * @property string $motif
 * @property int $saisie_par
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read User|null $auteur
 */
class Fermeture extends Model
{
    protected $table = 'fermetures';

    protected $fillable = ['debut', 'fin', 'motif', 'saisie_par'];

    protected function casts(): array
    {
        return ['debut' => 'date', 'fin' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }

    /** « du lundi 19 avril 2027 au vendredi 23 avril 2027 », ou « le samedi 26 juin 2027 ». */
    public function periode(): string
    {
        return self::periodeEntre($this->debut->format('Y-m-d'), $this->fin->format('Y-m-d'));
    }

    public static function periodeEntre(string $debut, string $fin): string
    {
        $d = RegleEquite::dateLongue(new DateTimeImmutable($debut));

        return $debut === $fin ? "le {$d}" : "du {$d} au ".RegleEquite::dateLongue(new DateTimeImmutable($fin));
    }
}
