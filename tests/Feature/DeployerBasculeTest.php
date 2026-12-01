<?php

use Illuminate\Support\Facades\Process;

/*
 * Le script de déploiement, joué avec un faux lftp et un faux curl : on lit ce
 * qu'il aurait fait sur le serveur, sans réseau.
 */
beforeEach(function () {
    $this->bin = sys_get_temp_dir().'/faux-bin-'.bin2hex(random_bytes(4));
    mkdir($this->bin);
    $this->journal = $this->bin.'/lftp.log';
    // Faux lftp : note la commande ; liste releases/ (FAUX_RELEASES) ; rend le manifeste du
    // dossier FAUX_MANIFESTE_DE (precedente par défaut) s'il est fourni ;
    // recopie dans le journal le script d'envoi incrémental (« source »).
    file_put_contents($this->bin.'/lftp', <<<'SH'
        #!/usr/bin/env bash
        printf '%s\n' "$2" >> "$FAUX_JOURNAL"
        if [[ "$2" == *"cls -1 "* ]]; then printf '%b' "${FAUX_RELEASES:-}"; fi
        if [[ "$2" == *"get "*" -o "* ]]; then
          [ -n "${FAUX_MANIFESTE:-}" ] || exit 1
          [[ "$2" == *"${FAUX_MANIFESTE_DE:-precedente}/"* ]] || exit 1
          cible="${2##* -o }"; cible="${cible%%;*}"
          printf '%s' "$FAUX_MANIFESTE" > "$cible"
        fi
        if [[ "$2" == *"source "* ]]; then
          script="${2##*source }"; script="${script%%;*}"
          cat "$script" >> "$FAUX_JOURNAL"
        fi
        SH);
    file_put_contents($this->bin.'/curl', <<<'SH'
        #!/usr/bin/env bash
        url=""; entetes=0; agent=""; precedent=""; corps=""
        for a in "$@"; do
          [ "$precedent" = "-A" ] && agent="$a"
          [ "$precedent" = "-d" ] && corps="$a"
          case "$a" in http*) url="$a" ;; -A|-d) ;; -*I*) entetes=1 ;; esac
          precedent="$a"
        done
        printf 'curl %s\n' "$url" >> "$FAUX_JOURNAL"
        printf 'agent %s\n' "$agent" >> "$FAUX_JOURNAL"
        printf 'corps %s\n' "$corps" >> "$FAUX_JOURNAL"
        case "$url" in
          */_deploiement/migrer*) printf '%s' "$FAUX_MIGRER"; exit "${FAUX_MIGRER_CODE:-0}" ;;
          */sante) printf '%s' "$FAUX_SANTE"; exit 0 ;;
        esac
        if [ "$entetes" = 1 ]; then printf 'content-security-policy: x\nstrict-transport-security: y\n'; else printf 'ok'; fi
        SH);
    file_put_contents($this->bin.'/sleep', "#!/usr/bin/env bash\nexit 0\n");
    foreach (['lftp', 'curl', 'sleep'] as $outil) {
        chmod($this->bin.'/'.$outil, 0755);
    }
});

afterEach(function () {
    foreach (glob($this->bin.'/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($this->bin);
});

/** @return array{code: int, sortie: string, journal: string} */
function deployer(object $test, string $siteServi, string $repriseGrr, string $migrer, int $codeMigrer = 0, string $manifeste = '', string $manifesteDe = 'precedente', string $releases = '', string $sante = ''): array
{
    $r = Process::path(base_path())->env([
        'FAUX_SANTE' => $sante !== '' ? $sante : '{"base":true,"cache":true,"planificateur":true}',
        'PATH' => $test->bin.':'.getenv('PATH'),
        'FAUX_MANIFESTE' => $manifeste,
        'FAUX_MANIFESTE_DE' => $manifesteDe,
        'FAUX_RELEASES' => $releases,
        'FAUX_JOURNAL' => $test->journal,
        'FAUX_MIGRER' => $migrer,
        'FAUX_MIGRER_CODE' => (string) $codeMigrer,
        'SFTP_HOTE' => 'sftp.exemple.test', 'SFTP_UTILISATEUR' => 'compte', 'SFTP_CLE' => 'cle', 'SFTP_EMPREINTE_HOTE' => 'empreinte',
        'SITE_URL' => 'https://site.exemple.test', 'DOSSIER_DISTANT' => 'narbonnaise-v2',
        'SITE_SERVI' => $siteServi, 'REPRISE_GRR' => $repriseGrr, 'GITHUB_SHA' => 'abcdef1234567890',
    ])->run(['bash', 'deploiement/deployer.sh']);

    return ['code' => $r->exitCode() ?? 1, 'sortie' => $r->output().$r->errorOutput(), 'journal' => (string) @file_get_contents($test->journal)];
}

/** Chemins distants touchés par les commandes lftp (put -o, mv, rm, mkdir, destination de mirror). */
function cheminsDistants(string $journal): array
{
    $chemins = [];
    foreach (explode("\n", $journal) as $ligne) {
        foreach (array_map('trim', explode(';', $ligne)) as $commande) {
            $mots = preg_split('/\s+/', $commande) ?: [];
            match ($mots[0] ?? '') {
                'put' => $chemins[] = $mots[array_search('-o', $mots, true) + 1] ?? '',
                'mv' => array_push($chemins, $mots[1] ?? '', $mots[2] ?? ''),
                'rm', 'mkdir' => $chemins[] = (string) end($mots),
                'mirror' => $chemins[] = (string) end($mots),
                default => null,
            };
        }
    }

    return array_values(array_filter($chemins));
}

it('US-805-P1 enchaîne sauvegarde, migrations, import et contrôle, puis sort de maintenance quand le contrôle est validé', function () {
    $r = deployer($this, 'oui', 'oui', '{"migre":true,"reprise":{"valide":true,"archives":{"sauvegarde":20,"export_grr":6}}}');

    expect($r['code'])->toBe(0)
        ->and($r['journal'])->toContain('curl https://site.exemple.test/_deploiement/migrer?reprise=1')
        ->and($r['journal'])->toContain('rm -f narbonnaise-v2/partage/storage/framework/down');
});

it('US-805-N1 s\'arrête avant la mise en service si le contrôle n\'est pas validé : maintenance gardée, consigne de remettre www', function () {
    $r = deployer($this, 'oui', 'oui', '{"migre":true,"reprise":{"valide":false}}');

    $apresMigration = substr($r['journal'], (int) strpos($r['journal'], '_deploiement/migrer'));
    expect($r['code'])->not->toBe(0)
        ->and($r['sortie'])->toContain('Bascule arrêtée')->toContain('dossier racine www')
        ->and($apresMigration)->not->toContain('framework/down')  // la maintenance reste en place
        ->and($apresMigration)->not->toContain('/sante');         // pas de test de fumée
});

it('US-805-N1 s\'arrête aussi quand la sauvegarde, l\'export ou les migrations échouent', function () {
    $r = deployer($this, 'oui', 'oui', '{"migre":false,"etape":"sauvegarde"}', 22);

    $apresMigration = substr($r['journal'], (int) strpos($r['journal'], '_deploiement/migrer'));
    expect($r['code'])->not->toBe(0)
        ->and($r['sortie'])->toContain('Bascule arrêtée')
        ->and($apresMigration)->not->toContain('mv ');
});

it('US-805-N4 n\'écrit jamais hors du dossier du nouveau site, ni dans la configuration PHP de la racine', function () {
    foreach ([['non', 'non', ''], ['oui', 'oui', '{"reprise":{"valide":true}}'], ['oui', 'oui', '{"reprise":{"valide":false}}'], ['oui', 'non', '{"migre":true}']] as [$servi, $reprise, $reponse]) {
        @unlink($this->journal);
        $chemins = cheminsDistants(deployer($this, $servi, $reprise, $reponse)['journal']);

        expect($chemins)->not->toBeEmpty();
        foreach ($chemins as $chemin) {
            expect($chemin)->toStartWith('narbonnaise-v2/')->not->toEndWith('.ovhconfig');
        }
    }

    // Ni le script ni la CI ne mentionnent ce fichier ailleurs qu'en commentaire.
    foreach (['deploiement/deployer.sh', '.github/workflows/ci.yml'] as $fichier) {
        $lignes = array_filter(file(base_path($fichier)) ?: [], fn ($l) => ! str_starts_with(ltrim($l), '#'));
        expect(implode('', $lignes))->not->toContain('ovhconfig');
    }
});

it('envoie toute la version quand precedente/ n\'a pas de manifeste, puis dépose le manifeste', function () {
    $r = deployer($this, 'non', 'non', '');

    expect($r['code'])->toBe(0)
        ->and($r['sortie'])->toContain('complet : pas de manifeste')
        ->and($r['journal'])->toContain('mirror -R')
        ->and($r['journal'])->toContain('-o narbonnaise-v2/releases/abcdef123456/.manifeste-deploiement');
});

it('n\'envoie que les fichiers changés en partant de precedente/ quand son manifeste existe', function () {
    // Base : composer.json avec une autre empreinte, un fichier disparu depuis.
    $base = str_repeat('0', 64)."  ./composer.json\n".str_repeat('1', 64)."  ./ancien-fichier.php\n";
    $r = deployer($this, 'non', 'non', '', 0, $base);

    expect($r['code'])->toBe(0)
        ->and($r['sortie'])->toContain('fichiers changés')
        ->and($r['journal'])->not->toContain('mirror -R')
        ->and($r['journal'])->toContain('mv narbonnaise-v2/precedente narbonnaise-v2/releases/abcdef123456')
        ->and($r['journal'])->toContain('put "./composer.json" -o "narbonnaise-v2/releases/abcdef123456/composer.json"')
        ->and($r['journal'])->toContain('rm -f "narbonnaise-v2/releases/abcdef123456/ancien-fichier.php"')
        ->and($r['journal'])->toContain('mv narbonnaise-v2/releases/abcdef123456 narbonnaise-v2/actuelle');
});

it('reprend comme base une version complète restée dans releases/ quand precedente/ n\'a pas de manifeste', function () {
    $base = str_repeat('0', 64)."  ./composer.json\n";
    $releases = 'narbonnaise-v2/releases/corbeille-x/\nnarbonnaise-v2/releases/df341881b374/\n';
    $r = deployer($this, 'non', 'non', '', 0, $base, 'releases/df341881b374', $releases);

    expect($r['code'])->toBe(0)
        ->and($r['sortie'])->toContain('à partir de releases/df341881b374')
        ->and($r['journal'])->not->toContain('mirror -R')
        ->and($r['journal'])->not->toContain('get narbonnaise-v2/releases/corbeille-x/')
        ->and($r['journal'])->toContain('mv narbonnaise-v2/releases/df341881b374 narbonnaise-v2/releases/abcdef123456');
});

it('n\'efface jamais une version pendant les renommages : précédente mise à la corbeille, effacée en dernier avec un délai', function () {
    foreach ([['non', 'non', ''], ['oui', 'non', '{"migre":true}']] as [$servi, $reprise, $reponse]) {
        @unlink($this->journal);
        $r = deployer($this, $servi, $reprise, $reponse);

        expect($r['code'])->toBe(0)
            ->and($r['journal'])->not->toContain('rm -rf narbonnaise-v2/precedente')
            ->and($r['journal'])->toMatch('#mv narbonnaise-v2/precedente narbonnaise-v2/releases/corbeille-abcdef123456-\d+; *mv narbonnaise-v2/actuelle narbonnaise-v2/precedente#')
            ->and($r['sortie'])->toContain('Nettoyage des anciennes versions')
            ->and(substr($r['journal'], -200))->toContain('glob -a rm -rf narbonnaise-v2/releases/corbeille-*');
    }
});

it('ne crée en envoi incrémental que les dossiers absents de la base, jamais la racine', function () {
    // Base : composer.json et app/ existent ; tests/Unit n'est pas envoyé, deploiement/ est absent.
    $base = str_repeat('0', 64)."  ./composer.json\n".str_repeat('0', 64)."  ./app/Models/User.php\n";
    $r = deployer($this, 'non', 'non', '', 0, $base);

    expect($r['code'])->toBe(0)
        ->and($r['journal'])->not->toContain('mkdir -p "narbonnaise-v2/releases/abcdef123456/."')
        ->and($r['journal'])->not->toContain('mkdir -p "narbonnaise-v2/releases/abcdef123456/app/Models"')
        ->and($r['journal'])->toContain('mkdir -p "narbonnaise-v2/releases/abcdef123456/deploiement"')
        ->and($r['journal'])->toContain('put "./composer.json" -o "narbonnaise-v2/releases/abcdef123456/composer.json"');
});

it('ne s\'annonce jamais comme « curl » auprès du site : l\'hébergement répond 403', function () {
    $r = deployer($this, 'oui', 'non', '{"migre":true}');

    preg_match_all('/^agent (.*)$/m', $r['journal'], $agents);
    expect($r['code'])->toBe(0)
        ->and($agents[1])->not->toBeEmpty();
    foreach ($agents[1] as $agent) {
        expect($agent)->toStartWith('Mozilla/5.0')->not->toContain('curl');
    }
});

it('envoie un corps avec l\'appel de migration : le pare-feu de l\'hébergement refuse un POST vide', function () {
    $r = deployer($this, 'oui', 'oui', '{"migre":true,"reprise":{"valide":true}}');

    expect($r['code'])->toBe(0)
        ->and($r['journal'])->toMatch('#curl https://site\.exemple\.test/_deploiement/migrer\?reprise=1\nagent [^\n]+\ncorps \S+#');
});

it('US-805-P1 ne revient pas en arrière quand seule la tâche planifiée n\'a pas encore tourné (/sante en 503) : simple avertissement', function () {
    $r = deployer($this, 'oui', 'oui', '{"migre":true,"reprise":{"valide":true}}', sante: '{"base":true,"cache":true,"planificateur":false}');

    expect($r['code'])->toBe(0)
        ->and($r['sortie'])->toContain('tâche planifiée OVH')->toContain('en production')
        ->and($r['journal'])->not->toContain('-echec');
});

it('revient en arrière quand la base ne répond pas au test de fumée', function () {
    $r = deployer($this, 'oui', 'non', '{"migre":true}', sante: '{"base":false,"cache":true,"planificateur":true}');

    expect($r['code'])->toBe(1)
        ->and($r['journal'])->toContain('-echec');
});

it('pose la maintenance avant l\'envoi les nuits de répétition et de bascule', function () {
    $r = deployer($this, 'oui', 'oui', '{"migre":true,"reprise":{"valide":true}}');

    $avantEnvoi = substr($r['journal'], 0, (int) strpos($r['journal'], 'mirror'));
    expect($r['code'])->toBe(0)
        ->and($avantEnvoi)->toContain('partage/storage/framework/down');
});

it('ne pose pas la maintenance avant l\'envoi pour un déploiement ordinaire', function () {
    $r = deployer($this, 'oui', 'non', '{"migre":true}');

    $avantEnvoi = substr($r['journal'], 0, (int) strpos($r['journal'], 'mirror'));
    expect($r['code'])->toBe(0)
        ->and($avantEnvoi)->not->toContain('framework/down');
});

it('ne garde que actuelle/ et precedente/ : les restes de releases/ partent à la corbeille après un déploiement réussi', function () {
    $releases = 'narbonnaise-v2/releases/corbeille-x/\nnarbonnaise-v2/releases/a6446384669c-echec/\nnarbonnaise-v2/releases/df341881b374/\n';
    $r = deployer($this, 'oui', 'non', '{"migre":true}', 0, '', 'precedente', $releases);

    expect($r['code'])->toBe(0)
        ->and($r['journal'])->toContain('mv narbonnaise-v2/releases/a6446384669c-echec narbonnaise-v2/releases/corbeille-reste-a6446384669c-echec')
        ->and($r['journal'])->toContain('mv narbonnaise-v2/releases/df341881b374 narbonnaise-v2/releases/corbeille-reste-df341881b374')
        ->and($r['journal'])->not->toContain('corbeille-reste-corbeille')
        ->and(substr($r['journal'], -200))->toContain('glob -a rm -rf narbonnaise-v2/releases/corbeille-*');
});
