<?php

declare(strict_types=1);

namespace App\Domain\Fermetures;

use RuntimeException;

/** Refus métier sur une fermeture : message montré tel quel à l'admin. */
final class RefusFermeture extends RuntimeException {}
