<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Assistants\Autorisations;
use App\Domain\Assistants\GardeAssistants;
use App\Models\AccesAssistant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * /mcp n'est servi qu'avec un jeton d'accès valide (US-1001-N1) : sinon 401 sans aucune donnée,
 * avec l'adresse des métadonnées pour que l'assistant lance la connexion (RFC 9728).
 * Le membre est ensuite traité comme connecté pour cette seule requête (journal, règles).
 */
final class AuthentifierAssistant
{
    public function __construct(
        private readonly Autorisations $autorisations,
        private readonly GardeAssistants $garde,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        // Protections par adresse IP, avant même l'identification (décision de Pascal du 9 déc. 2026).
        $ip = (string) $request->ip();
        $bloquee = $this->garde->ipBloquee($ip);
        if ($bloquee !== null) {
            return self::tropDeDemandes('Trop de tentatives de connexion invalides depuis cette adresse : réessayez dans '
                .(int) ceil($bloquee / 60).' minute(s).', $bloquee);
        }
        $attente = $this->garde->ipTropDemandes($ip);
        if ($attente !== null) {
            return self::tropDeDemandes('Trop de demandes depuis cette adresse : réessayez dans une minute.', $attente);
        }

        $jeton = (string) $request->bearerToken();
        $acces = $this->autorisations->accesPourJeton($jeton);
        if ($acces === null || $acces->user === null) {
            if ($jeton !== '') {
                $this->garde->jetonInvalide($ip);
            }
            $entete = 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"'
                .($jeton !== '' ? ', error="invalid_token"' : '');

            return response()->json(['error' => 'invalid_token', 'error_description' => 'Connexion de l\'assistant requise.'], 401)
                ->header('WWW-Authenticate', $entete)->header('Cache-Control', 'no-store');
        }

        Auth::setUser($acces->user);
        Context::add('journal_via', 'assistant IA : '.($acces->client !== null ? $acces->client->nom.' ('.$acces->client->domaine.')' : 'inconnu'));
        $request->attributes->set(AccesAssistant::class, $acces);

        if ($acces->utilise_le === null || $acces->utilise_le->lt(now()->subMinute())) {
            $acces->forceFill(['utilise_le' => now()])->saveQuietly();
        }

        // Délai maximal d'une demande, requêtes SQL comprises (MySQL : max_execution_time, en millisecondes ;
        // seulement pour les lectures, une écriture en cours n'est jamais coupée par MySQL).
        $secondes = max(1, (int) config('assistants.duree_max_secondes', 10));
        if (! app()->runningUnitTests()) {
            set_time_limit($secondes);
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION max_execution_time = ?', [$secondes * 1000]);
        }

        try {
            return $next($request);
        } finally {
            Context::forget('journal_via'); // rien ne déborde sur une autre requête du même processus
            if (DB::connection()->getDriverName() === 'mysql') {
                DB::statement('SET SESSION max_execution_time = 0');
            }
        }
    }

    private static function tropDeDemandes(string $message, int $secondes): Response
    {
        return response()->json(['error' => 'too_many_requests', 'error_description' => $message], 429)
            ->header('Retry-After', (string) max(1, $secondes))->header('Cache-Control', 'no-store');
    }
}
