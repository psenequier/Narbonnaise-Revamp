<?php

declare(strict_types=1);

namespace App\Domain\Surveillance;

use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use UnexpectedValueException;

/**
 * Place occupée sur l'hébergement (décision de Pascal du 1er déc. 2026) : taille de la base
 * et des fichiers, par dossier de premier niveau. Mesurée chaque nuit (stockage:mesurer) ou à
 * la demande d'un admin, gardée en cache ; une alerte part au-delà du seuil.
 */
final class EspaceOccupe
{
    public const CLE = 'stockage.mesure';

    /**
     * @return array{quand: string, base_mo: float, fichiers_mo: float, quota_base_mo: int, quota_fichiers_mo: int, dossiers: array<string, float>, tables: array<string, float>}
     */
    public function mesurer(): array
    {
        // Taille des tables de la base du site (données et index), en octets.
        $tables = DB::table('information_schema.tables')
            ->whereRaw('table_schema = DATABASE()')
            ->selectRaw('table_name AS nom, COALESCE(data_length, 0) + COALESCE(index_length, 0) AS octets')
            ->orderByDesc('octets')
            ->get();

        $racine = self::racine();
        $dossiers = [];
        foreach (new FilesystemIterator($racine, FilesystemIterator::SKIP_DOTS) as $entree) {
            /** @var \SplFileInfo $entree */
            if ($entree->isLink()) {
                continue; // www pointe vers le site : déjà compté
            }
            $dossiers[$entree->getFilename()] = self::mo($entree->isDir() ? self::taille($entree->getPathname()) : (int) $entree->getSize());
        }
        arsort($dossiers);

        $mesure = [
            'quand' => now()->toIso8601String(),
            'base_mo' => self::mo((int) $tables->sum('octets')),
            'fichiers_mo' => round(array_sum($dossiers), 1),
            'quota_base_mo' => (int) config('chamrousse.quota_base_mo'),
            'quota_fichiers_mo' => (int) config('chamrousse.quota_fichiers_mo'),
            'dossiers' => $dossiers,
            'tables' => $tables->take(10)->mapWithKeys(fn ($t) => [(string) $t->nom => self::mo((int) $t->octets)])->all(),
        ];
        Cache::forever(self::CLE, $mesure);

        return $mesure;
    }

    /**
     * @return array{quand: string, base_mo: float, fichiers_mo: float, quota_base_mo: int, quota_fichiers_mo: int, dossiers: array<string, float>, tables: array<string, float>}|null
     */
    public static function derniere(): ?array
    {
        $m = Cache::get(self::CLE);
        if (! is_array($m)) {
            return null;
        }

        /** @var array{quand: string, base_mo: float, fichiers_mo: float, quota_base_mo: int, quota_fichiers_mo: int, dossiers: array<string, float>, tables: array<string, float>} $m */
        return $m;
    }

    /** Pourcentage du quota ; 0 sans quota. */
    public static function pourcentage(float $mo, int $quota): int
    {
        return $quota > 0 ? (int) round(100 * $mo / $quota) : 0;
    }

    /** Dossier mesuré : la racine de l'hébergement en production (<racine>/narbonnaise-v2/actuelle). */
    public static function racine(): string
    {
        $reglee = (string) config('chamrousse.racine_hebergement');
        if ($reglee !== '') {
            return $reglee;
        }

        return basename(base_path()) === 'actuelle' ? dirname(base_path(), 2) : base_path();
    }

    private static function taille(string $dossier): int
    {
        $octets = 0;
        try {
            $fichiers = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD, // dossier illisible (.ssh) : ignoré
            );
            foreach ($fichiers as $f) {
                /** @var \SplFileInfo $f */
                if (! $f->isLink() && $f->isFile()) {
                    $octets += (int) $f->getSize();
                }
            }
        } catch (UnexpectedValueException) {
            return $octets;
        }

        return $octets;
    }

    private static function mo(int $octets): float
    {
        return round($octets / 1048576, 1);
    }
}
