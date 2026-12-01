<?php

declare(strict_types=1);

/**
 * Maintenance pendant un déploiement (deploiement/deployer.sh) : seule la route de
 * migration reste accessible, protégée par son jeton. On compare le chemin seul :
 * les nuits de répétition et de bascule l'appellent avec « ?reprise=1 ».
 */
function chamrousse_bloque_par_maintenance(string $fichierDown, string $requestUri): bool
{
    if (! is_file($fichierDown)) {
        return false;
    }

    $chemin = parse_url($requestUri, PHP_URL_PATH);

    return $chemin !== '/_deploiement/migrer';
}

/**
 * Page affichée pendant la maintenance (proposition C validée par Pascal le 1er déc. 2026) :
 * la cabine monte le long du câble pendant la durée annoncée (Retry-After), en partant du temps
 * déjà écoulé depuis la pose du fichier de maintenance. Servie avant Laravel : aucune dépendance,
 * seulement des fichiers statiques du site (logo, polices).
 */
function chamrousse_page_maintenance(string $fichierDown, int $maintenant, int $duree = 120): string
{
    $debut = is_file($fichierDown) ? (int) filemtime($fichierDown) : $maintenant;
    $ecoule = max(0, min($duree, $maintenant - $debut));
    $restant = $duree - $ecoule;

    if ($restant <= 10) {
        $arrivee = 'Arrivée d\'un instant à l\'autre';
    } else {
        $heure = (new DateTimeImmutable('@'.($debut + $duree)))->setTimezone(new DateTimeZone('Europe/Paris'));
        $arrivee = 'Arrivée prévue vers '.$heure->format('G').' h '.$heure->format('i');
    }

    return strtr((string) file_get_contents(__DIR__.'/maintenance.html'), [
        '{{DUREE}}' => (string) $duree,
        '{{ECOULE}}' => (string) $ecoule,
        '{{PROGRESSION}}' => number_format($ecoule / $duree, 3, '.', ''),
        '{{ARRIVEE}}' => $arrivee,
    ]);
}
