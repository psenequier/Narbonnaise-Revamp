<?php

declare(strict_types=1);

namespace App\Domain\Emails;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Événement iCalendar (RFC 5545) d'une réservation, en journées entières.
 * Même UID à chaque envoi ; la séquence augmente à chaque modification.
 */
final class Ics
{
    /**
     * @param  string  $debut  premier jour (Y-m-d)
     * @param  string  $finExclusive  lendemain du dernier jour occupé (Y-m-d)
     */
    public static function evenement(
        string $uid,
        int $sequence,
        string $debut,
        string $finExclusive,
        string $titre,
        string $description,
        bool $annule = false,
        ?DateTimeImmutable $horodatage = null,
    ): string {
        $horodatage ??= new DateTimeImmutable('now');
        $utc = $horodatage->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');

        $lignes = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Appartement Chamrousse//Reservations//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.self::texte($uid),
            'SEQUENCE:'.$sequence,
            'DTSTAMP:'.$utc,
            'DTSTART;VALUE=DATE:'.str_replace('-', '', $debut),
            'DTEND;VALUE=DATE:'.str_replace('-', '', $finExclusive),
            'SUMMARY:'.self::texte($titre),
            'DESCRIPTION:'.self::texte($description),
            'STATUS:'.($annule ? 'CANCELLED' : 'CONFIRMED'),
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::plier(...), $lignes))."\r\n";
    }

    /**
     * Flux d'abonnement (US-206) : un calendrier nommé, en lecture seule, d'événements en journées entières.
     *
     * @param  list<array{uid: string, debut: string, fin: string, titre: string, description: string, url?: string}>  $evenements  fin exclusive
     */
    public static function calendrier(string $nom, string $couleur, array $evenements, ?DateTimeImmutable $horodatage = null): string
    {
        $horodatage ??= new DateTimeImmutable('now');
        $utc = $horodatage->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');

        $lignes = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Appartement Chamrousse//Reservations//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            // Nom et couleur du calendrier à part (Mac, iPhone, Google), relu toutes les heures si l'agenda le permet.
            'X-WR-CALNAME:'.self::texte($nom),
            'NAME:'.self::texte($nom),
            'X-WR-TIMEZONE:Europe/Paris',
            'X-APPLE-CALENDAR-COLOR:'.$couleur,
            'COLOR:'.$couleur,
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ];
        foreach ($evenements as $e) {
            $lignes[] = 'BEGIN:VEVENT';
            $lignes[] = 'UID:'.self::texte($e['uid']);
            $lignes[] = 'DTSTAMP:'.$utc;
            $lignes[] = 'DTSTART;VALUE=DATE:'.str_replace('-', '', $e['debut']);
            $lignes[] = 'DTEND;VALUE=DATE:'.str_replace('-', '', $e['fin']);
            $lignes[] = 'SUMMARY:'.self::texte($e['titre']);
            $lignes[] = 'DESCRIPTION:'.self::texte($e['description']);
            if (isset($e['url'])) {
                $lignes[] = 'URL:'.$e['url'];
            }
            $lignes[] = 'TRANSP:TRANSPARENT';
            $lignes[] = 'END:VEVENT';
        }
        $lignes[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::plier(...), $lignes))."\r\n";
    }

    /** Échappement des valeurs texte (RFC 5545, 3.3.11). */
    private static function texte(string $valeur): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\\,', '\\n', '\\n', ''], $valeur);
    }

    /** Lignes de 75 octets au plus, continuées par un espace, sans couper un caractère UTF-8. */
    private static function plier(string $ligne): string
    {
        $morceaux = [];
        $courant = '';
        foreach (mb_str_split($ligne) as $caractere) {
            $limite = $morceaux === [] ? 75 : 74;
            if (strlen($courant.$caractere) > $limite) {
                $morceaux[] = $courant;
                $courant = '';
            }
            $courant .= $caractere;
        }
        $morceaux[] = $courant;

        return implode("\r\n ", $morceaux);
    }
}
