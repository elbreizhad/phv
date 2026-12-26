<?php
/**
 * Tests de l'appli : php .github/tests/tests.php http://127.0.0.1:8099
 *
 * À lancer sur une base JETABLE dont le nom contient « test » (la base est
 * modifiée). Serveur attendu : php -S 127.0.0.1:8099 -t app
 * Le dossier .github n'est jamais installé sur le site par le déploiement.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$app = dirname(__DIR__, 2) . '/app';
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/') . '/index.php';
require $app . '/config/database.php';
if (stripos(DB_NAME, 'test') === false) {
    exit("Refusé : la base « " . DB_NAME . " » n'est pas une base de test.\n");
}
require $app . '/config/app.php';
require $app . '/data/double-auth.php';
require $app . '/data/sauvegardes.php';
require $app . '/data/db-import.php';
$db = getDB();
dbHeureParis($db);
$ko = $n = 0;
function verifie(string $quoi, bool $ok, string $detail = ''): void
{
    global $ko, $n;
    $n++;
    if (!$ok) {
        $ko++;
        echo "ÉCHEC  $quoi" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

/** Petit navigateur : garde les cookies, ne suit pas les redirections. */
class Nav
{
    public array $cookies = [];
    public function __construct(private string $base)
    {
    }
    public function aller(string $page, ?array $post = null): array
    {
        $entetes = [];
        $c = curl_init($this->base . '?page=' . $page);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '',
            CURLOPT_COOKIE => implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies)),
            CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$entetes) {
                if (str_contains($l, ':')) {
                    [$k, $v] = explode(':', $l, 2);
                    $k = strtolower($k);
                    $v = trim($v);
                    if ($k === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', $v, $m)) {
                        $this->cookies[$m[1]] = $m[2];
                    }
                    $entetes[$k] = $v;
                }
                return strlen($l);
            }]);
        if ($post !== null) {
            curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $corps = (string)curl_exec($c);
        return ['code' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'corps' => $corps, 'entetes' => $entetes, 'vers' => $entetes['location'] ?? ''];
    }
    public function connecter(string $u, string $mdp): array
    {
        return $this->aller('login', ['action' => 'login', 'username' => $u, 'password' => $mdp]);
    }
}

// --- Calculs ---
$rfc = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // vecteurs de la RFC 6238
foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130'] as $t => $code) {
    verifie("TOTP à $t", totpCode($rfc, intdiv($t, 30)) === $code);
}
verifie('TOTP : décalage de 30 s toléré, pas plus', totpIntervalle($rfc, '287082', 59 + 30) !== null && totpIntervalle($rfc, '287082', 59 + 90) === null);
verifie("mot de passe d'origine refusé", compteErreurMdp(MDP_ORIGINE) !== null && compteErreurMdp('court') !== null && compteErreurMdp('une phrase correcte') === null);

require_once $app . '/data/adresses.php';
foreach (['11 impasse du Test 27220 La Baronnie' => '11 impasse du Test|27220|La Baronnie', "Bât. 12345\n3 rue X,\n75008 Paris Cedex 08" => "Bât. 12345\n3 rue X|75008|Paris Cedex 08",
    '2 rue Y, 27000 Évreux, France' => '2 rue Y|27000|Évreux', 'Lieu-dit Le Test' => 'Lieu-dit Le Test||'] as $saisie => $attendu) {
    verifie("adresse découpée : $attendu", implode('|', adresseDecouper($saisie)) === $attendu, implode('|', adresseDecouper($saisie)));
}

// --- Jeu de données : deux praticiens qui ne doivent rien voir l'un de l'autre ---
(new Nav($base))->aller('login'); // première page : met la base à niveau
$mdp = 'Phrase-de-test-42';
$ids = $clients = $consults = [];
foreach (['test_a', 'test_b', 'test_admin', 'test_origine'] as $u) {
    $db->prepare("DELETE FROM users WHERE username = ?")->execute([$u]);
    $db->prepare("INSERT INTO users (username, password_hash, nom, prenom, email, role, formule, actif) VALUES (?, ?, 'Test', ?, ?, ?, 'pro', 1)")
        ->execute([$u, password_hash($u === 'test_origine' ? MDP_ORIGINE : $mdp, PASSWORD_DEFAULT), $u, "$u@example.com", $u === 'test_admin' ? 'admin' : 'praticien']);
    $ids[$u] = (int)$db->lastInsertId();
    $db->prepare("DELETE FROM subscriptions WHERE user_id = ?")->execute([$ids[$u]]);
    $db->prepare("INSERT INTO subscriptions (user_id, statut, date_debut, date_fin) VALUES (?, 'actif', CURDATE(), CURDATE() + INTERVAL 1 YEAR)")->execute([$ids[$u]]);
}
$a = new Nav($base);
$r = $a->connecter('test_a', $mdp);
verifie('connexion', str_contains($r['vers'], 'dashboard'), $r['vers']);
$a->aller('clients', ['action' => 'client-save', 'prenom' => 'Zoé', 'nom' => "O'Test-Secret", 'date_naissance' => '1988-03-02', 'notes' => "Ligne 1\nemoji 🌿 ; -- # 'guillemets' \\ fin"]);
$st = $db->prepare("SELECT id FROM clients WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$st->execute([$ids['test_a']]);
$client = (int)$st->fetchColumn();
verifie('création cliente', $client > 0);
$a->aller('consultation-new', ['action' => 'consultation-create', 'client_id' => $client, 'motif' => 'Sommeil', 'type_seance' => 'premiere']);
$st = $db->prepare("SELECT id FROM consultations WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$st->execute([$ids['test_a']]);
$consult = (int)$st->fetchColumn();
verifie('création consultation', $consult > 0);

// --- Toutes les pages s'affichent sans erreur PHP ---
$pages = ['dashboard', 'agenda', 'demandes', 'clients', 'client-new', "client-view&id=$client", "client-edit&id=$client", "client-evolution&id=$client",
    "client-objectifs&id=$client", "client-timeline&id=$client", "client-export&id=$client", 'consultations', 'consultation-new', "consultation-beta&id=$consult",
    "phv-beta&id=$consult", 'phv-modeles', 'bibliotheque', 'fiches', 'ressources', 'produits', 'protocoles', 'recettes', 'phv-templates', 'factures', 'facture-new',
    'paiements', 'ma-page-publique', 'abonnement', 'reglements', 'parametres', 'parametres&rub=profil', 'parametres&rub=cabinet', 'parametres&rub=seances', 'parametres&rub=seance', 'parametres&rub=agenda', 'demarrage', 'demarrage&etape=cabinet', 'demarrage&etape=seances', 'demarrage&etape=reglement', 'demarrage&etape=page', 'demarrage&etape=fin', 'securite', 'statistiques', 'aide'];
$admin = new Nav($base);
$admin->connecter('test_admin', $mdp);
$pagesAdmin = ['admin', 'admin-catalogue', 'admin-site&onglet=tchat', 'admin-site&onglet=candidatures', 'admin-site&onglet=relecteurs', 'admin-users', "admin-user-edit&id={$ids['test_a']}", 'admin-systeme', 'admin-codes', 'admin-ia', 'admin-paiements', 'admin-abonnements', 'admin-emails', 'admin-visio', 'admin-fiches', 'admin-site'];
foreach (['admin-ia' => ['cle', 'modeles', 'transcription', 'credits', 'limites', 'acces', 'conso', 'appels'], 'admin-abonnements' => ['suivi', 'offre', 'page', 'prix', 'webhook']] as $p => $rubs) {
    foreach ($rubs as $rub) {
        $pagesAdmin[] = "$p&rub=$rub";
    }
}
foreach ([[$a, $pages], [$admin, $pagesAdmin]] as [$nav, $liste]) {
    foreach ($liste as $p) {
        $r = $nav->aller($p);
        $erreur = preg_match('/(Fatal error|Warning|Notice|Deprecated|Uncaught)\b[^\n]{0,20}(:|<\/b>)[^\n]*/', $r['corps'], $m) ? strip_tags($m[0]) : '';
        verifie("page $p", $r['code'] === 200 && $erreur === '' && strlen($r['corps']) > 500, $r['code'] . ' ' . $r['vers'] . ' ' . $erreur);
    }
}
foreach ($pagesAdmin as $p) {
    verifie("page $p interdite à un praticien", $a->aller($p)['code'] === 302);
}
// IA et Abonnements : chaque rubrique n'enregistre que ses champs, le reste ne bouge pas
$dossier = __DIR__ . '/../../app/config/';
$avantConfig = [];
foreach (['ia', 'abonnements'] as $f) {
    $avantConfig[$f] = is_file("$dossier$f.php") ? file_get_contents("$dossier$f.php") : null;
}
$ecrire = fn(string $f, array $c) => file_put_contents("$dossier$f.php", '<?php return ' . var_export($c, true) . ';');
$lire = function (string $f) use ($dossier) {
    return eval('?>' . file_get_contents("$dossier$f.php"));
};
$envoyer = function (string $page, string $f, string $rub, array $champs, array $attendu) use ($admin, $lire) {
    $avant = $lire($f);
    $admin->aller("$page&rub=$rub", ['action' => "$page-save", 'quoi' => $rub] + $champs);
    $apres = $lire($f);
    $faux = array_filter($attendu, fn($v, $k) => $apres[$k] != $v, ARRAY_FILTER_USE_BOTH);
    $touche = array_filter(array_diff_key($avant, $attendu), fn($v, $k) => $apres[$k] != $v, ARRAY_FILTER_USE_BOTH);
    verifie("$page : rubrique $rub enregistrée seule", !$faux && !$touche, 'non enregistré : ' . implode(', ', array_keys($faux)) . ' ; modifié à tort : ' . implode(', ', array_keys($touche)));
};
try {
    require_once __DIR__ . '/../../app/data/ia.php';
    require_once __DIR__ . '/../../app/data/abonnements.php';
    $c = array_diff_key(iaReglagesDefaut(), array_flip(['seances_mois', 'seances_mois_pro', 'credit_unite_eur', 'credit_pack_nb']));
    $ecrire('ia', ['cle' => 'cle-de-test', 'cle_mistral' => 'cle-de-test', 'plafond_minutes' => 77, 'plafond_brouillons' => 3, 'credits_mois' => 555, 'cout_seance' => 7] + $c);
    $envoyer('admin-ia', 'ia', 'active', [], ['active' => false]);
    $x = ['modele_questions' => 'claude-opus-5-5', 'modele_brouillon' => 'claude-opus-5-5', 'modele_corrections' => 'claude-sonnet-5-5', 'modele_import' => 'claude-sonnet-5-5', 'modele_import_long' => 'claude-opus-5-5', 'import_seuil_pages' => '9'];
    $envoyer('admin-ia', 'ia', 'modeles', $x, $x);
    $x = ['transcription' => 'voxtral', 'modele_transcription' => 'voxtral-small-transcribe-3', 'plafond_minutes' => '120'];
    $envoyer('admin-ia', 'ia', 'transcription', $x + ['cle_mistral' => ''], $x);
    $x = ['credits_mois' => '400', 'credits_mois_pro' => '60', 'cout_seance' => '11', 'cout_biblio_question' => '2', 'cout_biblio_phv' => '4', 'cout_langage_simple' => '3', 'cout_reservation' => '6', 'import_pages_par_credit' => '5',
        'credit_prix_eur' => '0.35', 'credit_min_achat' => '12', 'credit_pack_credits' => '150', 'credit_pack_eur' => '19.5'];
    $envoyer('admin-ia', 'ia', 'credits', $x, $x);
    $x = ['plafond_brouillons' => '8', 'plafond_questions' => '9', 'taux_eur' => '0.88'];
    $envoyer('admin-ia', 'ia', 'limites', $x, $x);
    $r = $admin->aller('admin-ia&rub=cle', ['action' => 'admin-ia-save', 'quoi' => 'cle', 'cle' => 'mauvaise']);
    verifie('admin-ia : clé refusée sans rien perdre', str_contains($r['vers'], 'rub=cle') && $lire('ia')['cle'] === 'cle-de-test');
    verifie('admin-ia : clé jamais affichée en entier', !str_contains($admin->aller('admin-ia&rub=cle')['corps'], 'cle-de-test'));
    $admin->aller('admin-ia&rub=acces', ['action' => 'admin-ia-save', 'quoi' => 'acces', 'praticiens' => [$ids['test_b']], 'ia' => [$ids['test_b']]]);
    $premium = fn() => (int)$db->query("SELECT ia_premium FROM users WHERE id = {$ids['test_b']}")->fetchColumn();
    $oui = $premium();
    $admin->aller('admin-ia&rub=acces', ['action' => 'admin-ia-save', 'quoi' => 'acces', 'praticiens' => [$ids['test_b']]]);
    verifie('admin-ia : accès Premium donné puis retiré', $oui === 1 && $premium() === 0);

    $px = 'price_' . str_repeat('A1', 6);
    $vide = aboReglagesDefaut()['prix_test'];
    $ecrire('abonnements', ['prix_test' => ['pro' => ['mensuel' => $px, 'annuel' => '']] + $vide, 'webhook_compte_test' => 'secret-de-test', 'message_accueil' => 'Bonjour'] + aboReglagesDefaut());
    $envoyer('admin-abonnements', 'abonnements', 'ouverture', ['inscription_ouverte' => '1'], ['inscription_ouverte' => true]);
    $envoyer('admin-abonnements', 'abonnements', 'offre', ['formules' => ['pro', 'premium'], 'formule_conseillee' => 'premium', 'periodicites' => ['mensuel'], 'essai_jours' => '15', 'carte_a_l_essai' => '0'],
        ['formules' => ['pro', 'premium'], 'formule_conseillee' => 'premium', 'periodicites' => ['mensuel'], 'essai_jours' => 15, 'carte_a_l_essai' => false]);
    $x = ['url_conditions' => 'https://example.com/cgv', 'message_accueil' => 'Bienvenue'];
    $envoyer('admin-abonnements', 'abonnements', 'page', $x, $x);
    $prix = ['premium' => ['mensuel' => $px . 'B', 'annuel' => ''], 'pro' => ['mensuel' => $px, 'annuel' => '']] + $vide;
    $envoyer('admin-abonnements', 'abonnements', 'prix', ['prix_test' => $prix, 'prix_reel' => $vide], ['prix_test' => $prix]);
    $envoyer('admin-abonnements', 'abonnements', 'webhook', ['webhook_compte_test' => '', 'webhook_compte_reel' => ''], []);
    $admin->aller('admin-abonnements&rub=page', ['action' => 'admin-abonnements-save', 'quoi' => 'page', 'url_conditions' => 'pas-un-lien', 'message_accueil' => 'Perdu']);
    verifie('admin-abonnements : saisie fausse refusée', $lire('abonnements')['message_accueil'] === 'Bienvenue');
    verifie("admin-abonnements : l'offre arrive sur la page d'inscription", str_contains((new Nav($base))->aller('inscription')['corps'], 'Bienvenue'));
} finally {
    foreach ($avantConfig as $f => $contenu) {
        $contenu === null ? @unlink("$dossier$f.php") : file_put_contents("$dossier$f.php", $contenu);
    }
}
// Une seule page d'administration : tout s'ouvre depuis elle, et ce qui attend y est signalé
$db->exec("INSERT INTO candidatures_fondateurs (prenom, nom, email, statut) VALUES ('Test', 'Candidat', 'candidat@example.com', 'nouvelle')");
$h = $admin->aller('admin')['corps'];
$menu = strstr($h, 'id="piedMenu"', true); // le pied (nom, abonnement) a ses propres raccourcis
$oublis = array_filter(['admin-users', 'admin-abonnements', 'admin-codes', 'onglet=candidatures', 'onglet=tchat', 'onglet=attente', 'onglet=relecteurs', 'admin-fiches', 'admin-catalogue',
    'admin-paiements', 'admin-ia', 'admin-emails', 'admin-visio', 'admin-systeme'], fn($l) => !str_contains(strstr($h, '</aside>'), $l));
verifie('administration : tout sur une page', !$oublis && !str_contains($menu, 'page=admin-'), implode(', ', $oublis));
verifie('administration : candidature signalée', (bool)preg_match('/ios-alerte">\d+ nouvelle/', $h) && str_contains($menu, 'à traiter'));
preg_match_all('/page=(admin|parametres)#([a-z]+)"/', $menu, $m, PREG_SET_ORDER);
$corps = ['admin' => $h, 'parametres' => $admin->aller('parametres')['corps']];
verifie('sous-menus : chaque lien mène à sa rubrique', count($m) === 9 && !array_filter($m, fn($l) => !str_contains($corps[$l[1]], '<h2 id="' . $l[2] . '"')));
$sous = strstr($admin->aller('admin-site&onglet=tchat')['corps'], '</aside>', true);
verifie('menu : thème ouvert signalé', substr_count($sous, 'aria-current="true"') === 1 && str_contains($sous, '#site" aria-current'));
verifie('administration absente du menu praticien', !str_contains($a->aller('dashboard')['corps'], 'page=admin'));
$db->exec("DELETE FROM candidatures_fondateurs WHERE email = 'candidat@example.com'");
$r = $admin->aller("admin-user-edit&id={$ids['test_b']}", ['action' => 'admin-user-toggle', 'user_id' => $ids['test_b']]);
verifie('compte désactivé depuis la fiche', str_contains($r['vers'], 'admin-user-edit') && str_contains($admin->aller('admin-users')['corps'], 'Désactivé'));
$admin->aller("admin-user-edit&id={$ids['test_b']}", ['action' => 'admin-user-toggle', 'user_id' => $ids['test_b']]);
$admin->aller("admin-user-edit&id={$ids['test_b']}", ['action' => 'admin-user-grant-trial', 'user_id' => $ids['test_b'], 'jours' => '20']);
verifie('essai offert depuis la fiche', $db->query("SELECT CONCAT(statut, date_fin) FROM subscriptions WHERE user_id = {$ids['test_b']}")->fetchColumn() === 'essai' . date('Y-m-d', strtotime('+20 days'))
    && (int)$db->query("SELECT actif FROM users WHERE id = {$ids['test_b']}")->fetchColumn() === 1);
$db->prepare("UPDATE subscriptions SET statut = 'actif', date_fin = CURDATE() + INTERVAL 1 YEAR WHERE user_id = ?")->execute([$ids['test_b']]);
$r = $admin->aller('admin-visio', ['action' => 'admin-visio-save', 'quoi' => 'cle', 'cle_id' => 'court', 'secret' => 'x']);
verifie('visio : clé de relais mal formée refusée', str_contains($r['vers'], 'admin-visio') && !is_file(__DIR__ . '/../../app/config/visio-relais.php'));
verifie('visio : accès au relais fermé à un praticien', !str_contains($a->aller('admin-visio', ['action' => 'admin-visio-save', 'quoi' => 'test'])['corps'], '"ok"'));
$visiteur = new Nav($base);
foreach (['dashboard', "client-view&id=$client", 'admin', 'admin-systeme', 'consultation-beta-api', 'securite'] as $p) {
    verifie("page $p fermée sans connexion", str_contains($visiteur->aller($p)['vers'], 'login'));
}
$h = $a->aller('dashboard')['entetes'];
verifie("protection contre l'affichage dans un autre site", ($h['x-frame-options'] ?? '') === 'SAMEORIGIN' && ($h['x-content-type-options'] ?? '') === 'nosniff');

// --- Cloisonnement entre praticiens ---
$b = new Nav($base);
$b->connecter('test_b', $mdp);
foreach (["client-view&id=$client", "client-edit&id=$client", "client-export&id=$client", "client-timeline&id=$client", "client-evolution&id=$client",
    "consultation-beta&id=$consult", "consultation-view&id=$consult", "phv-beta&id=$consult", "phv-beta-print&id=$consult"] as $p) {
    verifie("$p invisible pour un autre praticien", !str_contains($b->aller($p)['corps'], 'Test-Secret'));
}
$b->aller('clients', ['action' => 'client-save', 'id' => $client, 'prenom' => 'Pirate', 'nom' => 'Pirate']);
$b->aller('clients', ['action' => 'client-delete', 'client_id' => $client]);
$b->aller('consultations', ['action' => 'consultation-delete', 'consultation_id' => $consult]);
$b->aller("client-evolution&id=$client", ['action' => 'mesure-save', 'client_id' => $client, 'date_mesure' => '2026-01-01', 'poids_kg' => '99']);
$st = $db->prepare("SELECT (SELECT nom FROM clients WHERE id = ? AND archive_at IS NULL) AS nom, (SELECT COUNT(*) FROM consultations WHERE id = ?) AS c, (SELECT COUNT(*) FROM client_mesures WHERE client_id = ?) AS m");
$st->execute([$client, $consult, $client]);
$e = $st->fetch();
verifie("un autre praticien ne peut ni modifier ni supprimer", $e['nom'] === "O'Test-Secret" && (int)$e['c'] === 1 && (int)$e['m'] === 0, json_encode($e));

// Une action envoyée à une page publique ne contourne pas les contrôles
$avant = (int)$db->query("SELECT COUNT(*) FROM protocoles")->fetchColumn();
$b->aller('payer', ['action' => 'protocole-save', 'nom' => 'Contournement', 'duree_jours' => 7]);
verifie('pas d\'action par une page publique', (int)$db->query("SELECT COUNT(*) FROM protocoles")->fetchColumn() === $avant);

// --- Mot de passe d'origine ---
$o = new Nav($base);
verifie("mot de passe d'origine : renvoyé vers Sécurité", str_contains($o->connecter('test_origine', MDP_ORIGINE)['vers'], 'securite'));
verifie("mot de passe d'origine : le reste est fermé", str_contains($o->aller('clients')['vers'], 'securite') && $o->aller('securite')['code'] === 200);
$o->aller('securite', ['action' => 'securite-mdp', 'mdp_actuel' => MDP_ORIGINE, 'mdp_nouveau' => $mdp, 'mdp_confirme' => $mdp]);
verifie("mot de passe changé : accès ouvert", $o->aller('clients')['code'] === 200);

// --- Double authentification ---
$b->aller('securite', ['action' => 'securite-totp-preparer', 'mdp_actuel' => 'faux']);
verifie('2FA : mot de passe exigé', !str_contains($b->aller('securite')['corps'], 'totpQr'));
$b->aller('securite', ['action' => 'securite-totp-preparer', 'mdp_actuel' => $mdp]);
preg_match('/secret=([A-Z2-7]{32})/', $b->aller('securite')['corps'], $m);
$cle = $m[1] ?? '';
$b->aller('securite', ['action' => 'securite-totp-activer', 'code' => totpCode($cle, intdiv(time(), 30))]);
preg_match_all('/<li[^>]*>([a-f0-9]{5}-[a-f0-9]{5})<\/li>/', $b->aller('securite')['corps'], $m);
$secours = $m[1];
verifie('2FA : 8 codes de secours', count($secours) === 8);
$c = new Nav($base);
verifie('2FA : code demandé', str_contains($c->connecter('test_b', $mdp)['vers'], 'double-auth'));
verifie('2FA : rien d\'ouvert avant le code', str_contains($c->aller('clients')['vers'], 'login'));
verifie('2FA : mauvais code refusé', str_contains($c->aller('double-auth', ['action' => 'totp-verifier', 'code' => '000000'])['vers'], 'double-auth'));
verifie('2FA : code déjà utilisé refusé', str_contains($c->aller('double-auth', ['action' => 'totp-verifier', 'code' => totpCode($cle, intdiv(time(), 30))])['vers'], 'double-auth')
    || intdiv(time(), 30) > (int)$db->query("SELECT totp_dernier FROM users WHERE username = 'test_b'")->fetchColumn());
verifie('2FA : code de secours accepté', str_contains($c->aller('double-auth', ['action' => 'totp-verifier', 'code' => $secours[0] ?? ''])['vers'], 'dashboard'));
$c = new Nav($base);
$c->connecter('test_b', $mdp);
verifie('2FA : code de secours à usage unique', !str_contains($c->aller('double-auth', ['action' => 'totp-verifier', 'code' => $secours[0] ?? ''])['vers'], 'dashboard'));
for ($i = 0; $i < 9; $i++) {
    $r = $c->aller('double-auth', ['action' => 'totp-verifier', 'code' => '000000']);
}
$c->connecter('test_b', $mdp);
verifie('2FA : bloquée après trop d\'essais', str_contains($c->aller('double-auth', ['action' => 'totp-verifier', 'code' => $secours[1] ?? ''])['vers'], 'login'));

// --- Partage du PHV, statut de la séance ---
$statut = fn(string $sql, array $p) => (function () use ($db, $sql, $p) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); })();
$a->aller("consultation-beta&id=$consult", ['action' => 'consultation-beta-finish', 'consultation_id' => $consult]);
verifie('séance à l\'étape PHV', $statut("SELECT statut FROM consultations WHERE id = ?", [$consult]) === 'phv');
require_once $app . '/data/phv-beta.php';
$contenu = phvBetaContenu($db, $consult);
phvBetaEnregistrer($db, $consult, $ids['test_a'], $contenu);
$a->aller("phv-beta&id=$consult", ['action' => 'phv-beta-partager', 'consultation_id' => $consult]);
verifie('PHV vide non partagé', !$statut("SELECT partage_token FROM phv_beta WHERE consultation_id = ?", [$consult]) && str_contains($a->aller("phv-beta&id=$consult")['corps'], 'ce PHV est vide'));
$contenu = phvBetaContenu($db, $consult);
$contenu['sections']['objectifs'] = 'Mieux dormir';
unset($contenu['modules'], $contenu['sans_modules']);
phvBetaEnregistrer($db, $consult, $ids['test_a'], $contenu);
$a->aller("phv-beta&id=$consult", ['action' => 'phv-beta-partager', 'consultation_id' => $consult]);
$jeton = (string)$statut("SELECT partage_token FROM phv_beta WHERE consultation_id = ?", [$consult]);
verifie('PHV partagé : séance terminée', $jeton !== '' && $statut("SELECT statut FROM consultations WHERE id = ?", [$consult]) === 'terminee');
verifie('programme ouvert par le client, avec ses informations', str_contains($r = $visiteur->aller("programme&t=$jeton")['corps'], 'Mieux dormir') && str_contains($r, '/confidentialite'));
$a->aller("phv-beta&id=$consult", ['action' => 'phv-beta-partager', 'consultation_id' => $consult, 'op' => 'retirer']);
verifie('partage retiré', $statut("SELECT statut FROM consultations WHERE id = ?", [$consult]) === 'phv' && !str_contains($visiteur->aller("programme&t=$jeton")['corps'], 'Mieux dormir'));

// --- Un accord garde le texte lu le jour où il a été donné ---
require_once $app . '/data/consultation-beta.php';
consultBetaCreer($db, $consult, $ids['test_a']);
$db->prepare("UPDATE consultation_beta SET mode = 'notes', consentement_at = '2026-01-02 10:00:00', consentement_detail = 'Ancien texte' WHERE consultation_id = ?")->execute([$consult]);
consultBetaEnregistrer($db, $consult, $ids['test_a'], ['mode' => 'notes', 'consentement' => true]);
verifie("accord : texte d'origine gardé", $statut("SELECT consentement_detail FROM consultation_beta WHERE consultation_id = ?", [$consult]) === 'Ancien texte');
consultBetaEnregistrer($db, $consult, $ids['test_a'], ['mode' => 'transcription', 'consentement' => true]);
verifie('accord : nouveau mode, nouveau texte', str_contains((string)$statut("SELECT consentement_detail FROM consultation_beta WHERE consultation_id = ?", [$consult]), 'Anthropic'));
foreach (consultBetaModes() as $k => $m) {
    verifie("texte d'accord « $k » assez court", mb_strlen((string)$m[1]) <= 255, (string)mb_strlen((string)$m[1]));
}

// --- Factures : identité obligatoire ---
$facture = ['action' => 'facture-save', 'client_id' => $client, 'date_facture' => date('Y-m-d'), 'statut' => 'envoyee', 'lignes' => [['description' => 'Séance', 'quantite' => 1, 'prix' => 70]]];
$a->aller('facture-new', $facture);
verifie('sans SIRET : brouillon', $statut("SELECT statut FROM factures WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$ids['test_a']]) === 'brouillon');
$db->prepare("UPDATE users SET siret = '12345678900011', adresse = '1 rue du Test, 27000 Évreux' WHERE id = ?")->execute([$ids['test_a']]);
$a->aller('facture-new', $facture);
verifie('avec SIRET : facture émise', $statut("SELECT statut FROM factures WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$ids['test_a']]) === 'envoyee');

// --- Inscription puis configuration guidée, jusqu'à un cabinet prêt ---
require_once $app . '/data/abonnements.php';
$fichierAbo = $app . '/config/abonnements.php';
if (is_file($fichierAbo)) {
    echo "Inscription non testée : config/abonnements.php existe déjà.\n";
} else {
    $db->exec("DELETE FROM users WHERE email = 'nouvelle@example.com'");
    aboEnregistrerConfig(['inscription_ouverte' => true]);
    try {
        $n1 = new Nav($base);
        preg_match('/name="jeton" value="([a-f0-9]+)"/', $n1->aller('inscription')['corps'], $m);
        sleep(4); // délai anti-robot du formulaire
        $r = $n1->aller('inscription', ['action' => 'inscription', 'jeton' => $m[1] ?? '', 'formule' => 'pro', 'periodicite' => 'mensuel', 'prenom' => 'Zoé', 'nom' => "D'Été",
            'email' => 'Nouvelle@example.com', 'password' => 'Phrase-de-test-43', 'conditions' => '1', 'site_web' => '']);
    } finally {
        unlink($fichierAbo);
    }
    verifie('inscription : essai ouvert puis configuration', str_contains($r['vers'], 'page=demarrage'), $r['code'] . ' ' . $r['vers']);
    $neuf = (int)$statut("SELECT id FROM users WHERE email = ?", ['nouvelle@example.com']);
    verifie('identifiant créé automatiquement', str_starts_with((string)$statut("SELECT username FROM users WHERE id = ?", [$neuf]), 'zoe.d-ete'));
    verifie('connexion avec l\'e-mail', str_contains((new Nav($base))->connecter('nouvelle@example.com', 'Phrase-de-test-43')['vers'], 'dashboard'));
    $etape = fn(string $e, array $d) => $n1->aller("demarrage&etape=$e", ['action' => 'demarrage'] + $d);
    $refusEtape = function (string $e, array $d) use ($etape, $n1): string {
        $r = $etape($e, $d); // refusée : retour sur la même étape, qui redonne la saisie
        return $r['code'] === 302 && str_ends_with($r['vers'], 'etape=' . $e) ? $n1->aller('demarrage&etape=' . $e)['corps'] : '';
    };
    $r = $refusEtape('cabinet', ['rue_cabinet' => '3 rue du Test', 'code_postal_cabinet' => '27000', 'ville_cabinet' => 'Évreux', 'siret' => '123', 'telephone_cabinet' => '0102030405']);
    verifie('SIRET incomplet refusé, saisie gardée', str_contains($r, '14 chiffres') && str_contains($r, '3 rue du Test'));
    verifie('cabinet enregistré', str_contains($etape('cabinet', ['rue_cabinet' => '3 rue du Test', 'code_postal_cabinet' => '27000', 'ville_cabinet' => 'Évreux', 'siret' => '123 456 789 00011'])['vers'], 'etape=seances')
        && $statut("SELECT siret FROM user_settings WHERE user_id = ?", [$neuf]) === '12345678900011');
    verifie('séance sans aucun tarif refusée', $refusEtape('seances', ['prestations' => [['nom' => 'Bilan', 'duree' => 75, 'tarif' => '']], 'heure_debut' => '07:00', 'heure_fin' => '21:00']) !== '');
    $seances = ['prestations' => [['nom' => 'Bilan', 'duree' => 75, 'tarif' => '72,50'], ['nom' => 'Suivi', 'duree' => 45, 'tarif' => '']], 'heure_debut' => '07:00', 'heure_fin' => '21:00'];
    $etape('seances', $seances);
    $etape('seances', $seances);
    verifie('tarif enregistré une seule fois', (int)$statut("SELECT COUNT(*) FROM prestations WHERE user_id = ? AND tarif = 72.50", [$neuf]) === 1);
    verifie("horaires repris par l'agenda", str_contains($n1->aller('agenda')['corps'], '07:00') && $statut("SELECT adresse_cabinet FROM user_settings WHERE user_id = ?", [$neuf]) === "3 rue du Test\n27000 Évreux");
    $autre = (int)$statut("SELECT id FROM prestations WHERE user_id = ? LIMIT 1", [$neuf]);
    $a->aller('demarrage&etape=seances', ['action' => 'demarrage', 'prestations' => [['id' => $autre, 'nom' => 'Pris', 'duree' => 60, 'tarif' => '1']], 'heure_debut' => '08:00', 'heure_fin' => '20:00']);
    verifie("tarifs d'un autre praticien intouchables", $statut("SELECT nom FROM prestations WHERE id = ?", [$autre]) === 'Bilan');
    verifie('IBAN faux refusé', $refusEtape('reglement', ['modes' => ['virement'], 'virement_titulaire' => 'Zoé', 'virement_iban' => 'FR7612345']) !== '');
    $r = $etape('reglement', ['cabinet' => ['especes'], 'modes' => ['virement'], 'virement_titulaire' => 'Zoé', 'virement_iban' => 'FR76 3000 6000 0112 3456 7890 189']);
    verifie('règlement enregistré', str_contains($r['vers'], 'etape=page') && $statut("SELECT modes FROM praticien_paiements WHERE user_id = ?", [$neuf]) === 'virement,sur_place', (string)$statut("SELECT modes FROM praticien_paiements WHERE user_id = ?", [$neuf]));
    $etape('page', ['accroche' => 'Votre énergie au quotidien', 'modalites' => 'mixte', 'ville' => 'Évreux', 'themes' => ['stress'], 'presentation' => 'Bonjour', 'titre' => 'Naturopathe', 'publie' => '1']);
    $pp = $db->query("SELECT * FROM praticien_pages WHERE user_id = $neuf")->fetch();
    verifie('page publiée avec le tarif', $pp && (int)$pp['publie'] === 1 && str_contains((string)$pp['prix_premiere'], '72,5') && $pp['presentation'] === 'Bonjour' && $pp['themes'] === 'stress', json_encode($pp));
    $r = $n1->aller('demarrage');
    verifie('cabinet prêt', str_contains($r['corps'], 'Votre cabinet est prêt') && !preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>/', $r['corps']));
    // --- Réglages ---
    $rub = fn(string $r, array $d) => $n1->aller("parametres&rub=$r", ['action' => 'reglage'] + $d);
    $r = $n1->aller('parametres');
    verifie('réglages : état affiché', str_contains($r['corps'], '07:00 – 21:00') && str_contains($r['corps'], '1 séance') && str_contains($r['corps'], 'En ligne'));
    verifie('réglages : e-mail vide ou déjà pris refusé', $rub('profil', ['prenom' => 'Zoé', 'nom' => 'Été', 'email' => ''])['code'] === 200
        && $rub('profil', ['prenom' => 'Zoé', 'nom' => 'Été', 'email' => 'test_b@example.com'])['code'] === 200 && $statut("SELECT email FROM users WHERE id = ?", [$neuf]) === 'nouvelle@example.com');
    $rub('cabinet', ['rue_cabinet' => '5 rue Neuve', 'code_postal_cabinet' => '27 220', 'ville_cabinet' => 'La Baronnie', 'telephone_cabinet' => '0203040506', 'email_cabinet' => 'cabinet@example.com', 'siret' => '98765432100022', 'site_web' => 'exemple.fr', 'mentions_facture' => 'Merci']);
    verifie('réglages : une seule saisie du cabinet', $statut("SELECT CONCAT(telephone, siret) FROM users WHERE id = ?", [$neuf]) === '020304050698765432100022'
        && $statut("SELECT siret FROM praticien_pages WHERE user_id = ?", [$neuf]) === '98765432100022' && str_starts_with((string)$statut("SELECT premiere_heure_agenda FROM user_settings WHERE user_id = ?", [$neuf]), '07:00'));
    $db->exec("INSERT INTO clients (user_id, nom, prenom) VALUES ($neuf, 'Test', 'Client')");
    $n1->aller('facture-new', ['client_id' => (int)$db->lastInsertId()] + $facture);
    $idf = (int)$statut("SELECT id FROM factures WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$neuf]);
    verifie('adresse en trois champs', $statut("SELECT CONCAT(rue_cabinet, '|', code_postal_cabinet, '|', ville_cabinet) FROM user_settings WHERE user_id = ?", [$neuf]) === '5 rue Neuve|27220|La Baronnie');
    verifie('code postal incomplet refusé', $rub('cabinet', ['rue_cabinet' => '5 rue Neuve', 'code_postal_cabinet' => '272', 'ville_cabinet' => 'X'])['code'] === 200);
    verifie('facture : coordonnées du cabinet', str_contains($n1->aller("facture-export&id=$idf")['corps'], '0203040506') && str_contains($n1->aller("facture-view&id=$idf")['corps'], 'cabinet@example.com'));
    $rub("seance&id=$autre", ['nom' => 'Bilan', 'duree' => '80', 'tarif' => '62,50 €']);
    verifie('réglages : tarif avec virgule', (float)$statut("SELECT tarif FROM prestations WHERE id = ?", [$autre]) === 62.5);
    $a->aller("parametres&rub=seance&id=$autre", ['action' => 'reglage', 'nom' => 'Pris', 'duree' => '60', 'tarif' => '1']);
    $a->aller("parametres&rub=seance&id=$autre", ['action' => 'reglage-supprimer']);
    verifie("réglages : séances d'un autre praticien intouchables", $statut("SELECT nom FROM prestations WHERE id = ?", [$autre]) === 'Bilan');
    $rub('agenda', ['debut' => '09:00', 'fin' => '18:00', 'duree' => '50']);
    verifie("réglages : durée proposée par l'agenda", str_contains($n1->aller('agenda')['corps'], 'value="suivi" data-duree="50"'));
    $n1->aller('parametres', ['action' => 'automatismes-reglages', 'auto_suivi' => '1']);
    verifie('réglages : interrupteurs', $statut("SELECT CONCAT(auto_rappel, auto_suivi) FROM users WHERE id = ?", [$neuf]) === '01');
    $db->exec("UPDATE subscriptions SET statut = 'expire' WHERE user_id = $neuf");
    $n1->aller('parametres&rub=seance', ['action' => 'reglage', 'nom' => 'Interdit', 'duree' => '60', 'tarif' => '1']);
    verifie('réglages en lecture seule sans abonnement', str_contains($n1->aller('parametres')['corps'], 'Votre accès est terminé') && !$statut("SELECT 1 FROM prestations WHERE user_id = ? AND nom = 'Interdit'", [$neuf]));
    verifie('configuration fermée sans abonnement', str_contains($n1->aller('demarrage')['vers'], 'abonnement'));
    $db->exec("DELETE FROM users WHERE id = $neuf");
}

// --- Fin d'abonnement : lecture et export seulement ---
$db->prepare("UPDATE subscriptions SET statut = 'expire', date_fin = CURDATE() - INTERVAL 1 DAY WHERE user_id = ?")->execute([$ids['test_a']]);
verifie('accès terminé : dossier lisible', str_contains($a->aller("client-view&id=$client")['corps'], 'Test-Secret'));
verifie('accès terminé : pas de nouvelle séance', str_contains($a->aller('consultation-new')['vers'], 'abonnement'));
$a->aller('clients', ['action' => 'client-save', 'id' => $client, 'prenom' => 'Modifié', 'nom' => 'Modifié']);
$a->aller('facture-new', $facture);
verifie('accès terminé : rien ne se modifie', $statut("SELECT prenom FROM clients WHERE id = ?", [$client]) === 'Zoé' && (int)$statut("SELECT COUNT(*) FROM factures WHERE user_id = ?", [$ids['test_a']]) === 2);
$r = $a->aller('export-complet');
file_put_contents($tmpZip = tempnam(sys_get_temp_dir(), 'exp'), $r['corps']);
$z = new ZipArchive();
$ouvert = $z->open($tmpZip) === true;
$noms = [];
for ($i = 0; $ouvert && $i < $z->numFiles; $i++) {
    $noms[$z->getNameIndex($i)] = (string)$z->getFromIndex($i);
}
$html = implode('', array_filter($noms, fn($k) => str_ends_with($k, '.html'), ARRAY_FILTER_USE_KEY));
verifie('export complet : dossiers et factures', $ouvert && count($noms) === 5 && str_contains($html, 'Zoé') && str_contains($html, '12345678900011') && !preg_match('/(Warning|Notice|Fatal error)<\/b>/', implode('', $noms)), implode(', ', array_keys($noms)));
unlink($tmpZip);
$db->prepare("UPDATE subscriptions SET statut = 'actif', date_fin = CURDATE() + INTERVAL 1 YEAR WHERE user_id = ?")->execute([$ids['test_a']]);

// --- Conservation limitée ---
require_once $app . '/data/automatismes.php';
$db->exec("DELETE FROM liste_attente WHERE email IN ('vieux@example.com', 'attend@example.com')");
$db->exec("INSERT INTO liste_attente (email, created_at, prevenu_at) VALUES ('vieux@example.com', NOW() - INTERVAL 1 YEAR, NOW() - INTERVAL 4 MONTH), ('attend@example.com', NOW() - INTERVAL 1 YEAR, NULL)");
autoPurger($db, true);
verifie('liste d\'attente : effacée 3 mois après l\'avis', $db->query("SELECT GROUP_CONCAT(email) FROM liste_attente WHERE email IN ('vieux@example.com', 'attend@example.com')")->fetchColumn() === 'attend@example.com');
$admin->aller('admin-site', ['action' => 'admin-attente-prevenue']);
verifie('liste d\'attente : marquée prévenue', (bool)$db->query("SELECT prevenu_at FROM liste_attente WHERE email = 'attend@example.com'")->fetchColumn());

// --- Réservation en ligne ---
require_once $app . '/data/reservation-suite.php';
require_once $app . '/data/reservation-reglages.php';
require_once $app . '/data/rgpd.php';
verifie('jours fériés 2027', isset(resaFeries(2027)['2027-03-29'], resaFeries(2027)['2027-05-06'], resaFeries(2027)['2027-05-17']));
$h = static fn(array $c): string => implode(' ', array_map('resaHeure', $c));
verifie('créneaux : durée, temps après et pause déjeuner', $h(resaCreneauxJour([[540, 750], [840, 1080]], [], 75, 15)) === '09:00 10:30 14:00 15:30');
verifie('créneaux : repartent après un rendez-vous', $h(resaCreneauxJour([[540, 750]], [[600, 660]], 60, 0)) === '09:00 11:00');
$ua = $ids['test_a'];
$db->exec("DELETE FROM prestations WHERE user_id = $ua");
$semaine = array_fill(1, 7, [['debut' => '09:00', 'fin' => '12:00', 'lieu' => 'tous']]);
$proposition = static fn(string $tarif, string $cle = 'x') => ['faire' => 'appliquer', 'activer' => '1', 'p' => [$cle => ['id' => '0', 'nom' => 'Bilan test', 'description' => '', 'duree' => '60', 'tarif' => $tarif, 'pause' => '0', 'lieux' => ['visio', 'telephone'], 'public' => 'tous', 'reservable' => '1']],
    'h' => $semaine, 'r' => ['validation' => '0', 'delai_heures' => '24', 'horizon_jours' => '60', 'pas_minutes' => '0', 'max_jour' => '0', 'annulation_heures' => '24', 'feries' => '1']];
$a->aller('reservation&rub=assistant', ['faire' => 'modele', 'modele' => 'plein']);
verifie('assistant : semaine toute faite', str_contains($a->aller('reservation&rub=proposition')['corps'], 'Votre proposition'));
$a->aller('reservation&rub=proposition', $proposition('beaucoup'));
verifie('assistant : tarif illisible refusé, rien activé', !resaOuverte($db, $ua) && !$statut('SELECT COUNT(*) FROM prestations WHERE user_id = ?', [$ua]));
$a->aller('reservation&rub=proposition', $proposition('62,50'));
$sa = (int)$statut("SELECT id FROM prestations WHERE user_id = ? AND nom = 'Bilan test' AND tarif = 62.5", [$ua]);
verifie('assistant : séances, horaires et activation', $sa && resaOuverte($db, $ua) && count(array_filter(resaHoraires($db, $ua))) === 7);
foreach (['', '&rub=horaires', '&rub=regles', '&rub=conges', '&rub=assistant'] as $rub1) {
    $r = $a->aller('reservation' . $rub1);
    verifie("page reservation$rub1", $r['code'] === 200 && !preg_match('/(Warning|Notice|Fatal error|Deprecated)<\/b>/', $r['corps']));
}
$jour = resaMaintenant()->modify('+10 days')->format('Y-m-d');
$presta = resaPrestations($db, $ua)[0];
$libres = static fn(string $j) => implode(' ', resaCreneaux($db, $ua, $presta, 'visio', $j, 1)[$j] ?? []);
verifie('créneaux du jour', $libres($jour) === '09:00 10:00 11:00', $libres($jour));
verifie('délai minimum et horizon respectés', $libres(resaMaintenant()->format('Y-m-d')) === '' && $libres(resaMaintenant()->modify('+90 days')->format('Y-m-d')) === '');
$qui = static fn(string $n, string $tel = '') => ['prenom' => $n, 'nom' => 'Résa', 'email' => strtolower($n) . '@example.com', 'telephone' => $tel];
$refus = static function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
$t1 = resaReserver($db, $ua, $sa, 'visio', $jour, '10:00', $qui('Lea'), 'ip1');
verifie('réservation : créneau retiré', $libres($jour) === '09:00 11:00');
verifie('réservation : pas deux fois le même créneau', str_contains($refus(fn() => resaReserver($db, $ua, $sa, 'visio', $jour, '10:00', $qui('Max'), 'ip2')), 'vient d\'être pris'));
verifie('réservation : heure inventée refusée', $refus(fn() => resaReserver($db, $ua, $sa, 'visio', $jour, '09:20', $qui('Max'), 'ip2')) !== '');
verifie('réservation : lieu non proposé refusé', $refus(fn() => resaReserver($db, $ua, $sa, 'cabinet', $jour, '09:00', $qui('Max'), 'ip2')) !== '');
verifie('réservation : téléphone exigé par téléphone', str_contains($refus(fn() => resaReserver($db, $ua, $sa, 'telephone', $jour, '09:00', $qui('Max'), 'ip2')), 'téléphone'));
verifie("réservation : séance d'un autre praticien refusée", $refus(fn() => resaReserver($db, $ids['test_b'], $sa, 'visio', $jour, '09:00', $qui('Max'), 'ip2')) !== '');
$public = new Nav($base);
$r = $public->aller("rdv-client&t=$t1");
verifie('page du client : confirmé, fiche créée', str_contains($r['corps'], 'est confirmé') && (int)$statut("SELECT COUNT(*) FROM clients c JOIN rendez_vous r ON r.client_id = c.id WHERE r.resa_token = ? AND c.user_id = $ua AND c.email = 'lea@example.com'", [$t1]) === 1);
$public->aller("rdv-client&t=$t1");
verifie('page du client : une seule fiche', (int)$statut("SELECT COUNT(*) FROM clients WHERE user_id = $ua AND email = 'lea@example.com'", []) === 1);
verifie('page du client : jeton inconnu', !str_contains($public->aller('rdv-client&t=' . str_repeat('0', 32))['corps'], 'Bilan test'));
$agendaA = $a->aller("agenda&date=$jour&vue=jour")['corps'];
verifie('agenda : jeton du client jamais affiché', !str_contains($agendaA, $t1));
$export = json_encode(rgpdExport($db, $ua, (int)$statut('SELECT client_id FROM rendez_vous WHERE resa_token = ?', [$t1])), JSON_UNESCAPED_UNICODE);
verifie('export du dossier : sans jeton ni empreinte', str_contains($export, 'Bilan test') && !str_contains($export, $t1) && !str_contains($export, 'ip_hash'));
verifie('annulation : créneau libéré', resaAnnuler($db, resaParJeton($db, $t1), 'client') && $libres($jour) === '09:00 10:00 11:00');
resaReglesEnregistrer($db, $ua, ['validation' => 1]);
$t2 = resaReserver($db, $ua, $sa, 'visio', $jour, '09:00', $qui('Nina'), 'ip3');
verifie('validation : en attente, créneau bloqué', !str_contains($public->aller("rdv-client&t=$t2")['corps'], 'est confirmé') && $libres($jour) === '10:00 11:00' && resaNbDemandes($db, $ua) >= 1);
$r2 = (int)$statut('SELECT id FROM rendez_vous WHERE resa_token = ?', [$t2]);
$b->aller('demandes', ['action' => 'resa-accepter', 'rdv_id' => $r2]);
verifie('validation : un autre praticien ne peut pas répondre', $statut('SELECT statut FROM rendez_vous WHERE id = ?', [$r2]) === 'planifie');
$a->aller('demandes', ['action' => 'resa-accepter', 'rdv_id' => $r2]);
verifie('validation : accepté', $statut('SELECT CONCAT(statut, resa_etat) FROM rendez_vous WHERE id = ?', [$r2]) === 'confirmeconfirmee');
$t3 = resaReserver($db, $ua, $sa, 'visio', $jour, '11:00', $qui('Paul'), 'ip3');
$public->aller("rdv-client&t=$t3");
$a->aller('demandes', ['action' => 'resa-refuser', 'rdv_id' => (int)$statut('SELECT id FROM rendez_vous WHERE resa_token = ?', [$t3])]);
verifie('validation : refusé, créneau libéré', $libres($jour) === '10:00 11:00');
$j2 = resaMaintenant()->modify('+11 days')->format('Y-m-d');
foreach (['09:00', '10:00', '11:00'] as $x) {
    resaReserver($db, $ua, $sa, 'visio', $j2, $x, $qui('Bavard'), 'ip-' . $x);
}
verifie('limite : trois rendez-vous à venir par personne', str_contains($refus(fn() => resaReserver($db, $ua, $sa, 'visio', $jour, '10:00', $qui('Bavard'), 'ip9')), 'trois rendez-vous'));
$j3 = resaMaintenant()->modify('+12 days')->format('Y-m-d');
$db->prepare('INSERT INTO resa_conges (user_id, debut, fin) VALUES (?, ?, ?)')->execute([$ua, $j3, $j3]);
verifie('congés : aucun créneau', $libres($j3) === '');
$db->exec("UPDATE users SET formule = 'essentiel' WHERE id = $ua");
verifie('formule Essentiel : réglages fermés', $a->aller('reservation&rub=horaires')['code'] === 302);
$db->exec("UPDATE users SET formule = 'pro' WHERE id = $ua");

// --- Cohérence du parcours : dossier de santé, statuts, envois, règlements ---
require_once $app . '/data/profil-sante.php';
require_once $app . '/data/automatismes.php';
$db->prepare("INSERT INTO clients (user_id, nom, prenom, email, taille_cm, poids_kg) VALUES (?, 'Suivi', 'Lina', 'lina@example.com', 168, 61.5)")->execute([$ua]);
$cs = (int)$db->lastInsertId();
$a->aller('clients', ['action' => 'client-save', 'id' => $cs, 'prenom' => 'Lina', 'nom' => 'Suivi', 'email' => 'lina@example.com']);
verifie('fiche client : taille et poids gardés', $statut('SELECT CONCAT(taille_cm, "/", poids_kg) FROM clients WHERE id = ?', [$cs]) === '168/61.5');
$a->aller('clients', ['action' => 'client-save', 'id' => $cs, 'prenom' => 'Lina', 'nom' => 'Suivi', 'email' => 'lina@example.com', 'allergies' => 'pollens', 'grossesse' => '1']);
verifie('fiche client : champs de santé enregistrés', $statut('SELECT CONCAT(allergies, grossesse) FROM clients WHERE id = ?', [$cs]) === 'pollens1');
$seanceDe = static function (string $date, array $notes, bool $accord = true) use ($db, $ua, $cs): int {
    $db->prepare("INSERT INTO consultations (client_id, user_id, motif, date_consultation, type_seance, statut) VALUES (?, ?, 'Fatigue', ?, 'suivi', 'en_cours')")->execute([$cs, $ua, $date]);
    $id = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO consultation_beta (consultation_id, user_id, notes, consentement_at) VALUES (?, ?, ?, ?)')->execute([$id, $ua, json_encode($notes), $accord ? $date . ' 10:00:00' : null]);
    return $id;
};
$note = static fn(string $t, string $theme = '', string $qui = '') => ['id' => md5($t), 't' => '2026-01-01 10:00:00', 'texte' => $t, 'theme' => $theme, 'qui' => $qui];
$s1 = $seanceDe(date('Y-m-d', strtotime('-30 days')), [$note('Prend du Levothyrox 75'), $note('Aime la marche'), $note('Vous prenez la pilule ?', '', 'naturo')]);
$s0 = $seanceDe(date('Y-m-d', strtotime('-60 days')), [$note('Sous Previscan depuis mars')], false);
$s2 = $seanceDe(date('Y-m-d'), []);
$c2 = phvBetaConsultation($db, $s2, $ua);
verifie('santé : traitements des séances passées repris, pas les questions du praticien', str_contains($c2['client_sante'], 'Levothyrox') && str_contains($c2['client_sante'], 'Previscan') && !str_contains($c2['client_sante'], 'pilule') && !str_contains($c2['client_sante'], 'marche'));
require_once $app . '/data/ia.php';
$ctx = iaContexteSeance($c2, consultBetaCharger($db, $s2, $ua), 5000);
$ctx = is_array($ctx) ? implode("\n", array_map('strval', $ctx)) : (string)$ctx;
verifie("santé : l'IA connaît le traitement noté avec accord, jamais celui noté sans", str_contains($ctx, 'Levothyrox') && !str_contains($ctx, 'Previscan') && str_contains($ctx, 'pollens'));
verifie('santé : un autre praticien ne voit rien', santeReprise($db, $ids['test_b'], $cs) === []);
santeAjouterFiche($db, $ua, $cs, $s2);
verifie('santé : recopié dans la fiche, plus rien à reprendre', str_contains((string)$statut('SELECT traitements_en_cours FROM clients WHERE id = ?', [$cs]), 'Levothyrox') && santeReprise($db, $ua, $cs) === []);

phvBetaEnregistrer($db, $s1, $ua, ['sections' => ['objectifs' => 'Mieux dormir'], 'produits' => [], 'fiches' => []]);
verifie('PHV : le précédent est proposé et se reprend', (int)(phvBetaPrecedent($db, $ua, $c2)['id'] ?? 0) === $s1 && (phvModeleCharger($db, $ua, "seance-$s1")['sections']['objectifs'] ?? '') === 'Mieux dormir' && phvModeleCharger($db, $ids['test_b'], "seance-$s1") === null);

$creerRdv = static function (string $quand, string $statut = 'confirme', ?int $consult = null) use ($db, $ua, $cs): int {
    $t = strtotime($quand);
    $db->prepare("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, statut, date_rdv, heure_debut, heure_fin, duree_minutes, consultation_id) VALUES (?, ?, 'x', 'suivi', ?, ?, ?, ?, 30, ?)")
        ->execute([$ua, $cs, $statut, date('Y-m-d', $t), date('H:i:s', $t), '23:59:00', $consult]);
    return (int)$db->lastInsertId();
};
$passe = $creerRdv('-3 days 10:00');
$futur = $creerRdv('+2 days 10:00');
$annule = $creerRdv('-3 days 12:00', 'annule');
rdvCloturer($db, $ua);
verifie('rendez-vous : les passés se terminent, ni les futurs ni les annulés', $statut('SELECT GROUP_CONCAT(statut ORDER BY id) FROM rendez_vous WHERE id IN (?, ?, ?)', [$passe, $futur, $annule]) === 'termine,confirme,annule');
$b->aller('agenda', ['action' => 'rdv-statut', 'rdv_id' => $passe, 'statut' => 'no_show']);
verifie("rendez-vous : absence impossible sur l'agenda d'un autre", $statut('SELECT statut FROM rendez_vous WHERE id = ?', [$passe]) === 'termine');
$a->aller('agenda', ['action' => 'rdv-statut', 'rdv_id' => $passe, 'statut' => 'no_show']);
verifie('rendez-vous : client absent', $statut('SELECT statut FROM rendez_vous WHERE id = ?', [$passe]) === 'no_show');

questCreer($db, $ua, $cs, null, 'avant', null, null, $futur);
$s3 = $seanceDe(date('Y-m-d', strtotime('+2 days')), []);
verifie('questionnaire envoyé avant la séance : retrouvé dans la séance du même jour', questPourSeance($db, $ua, $cs, $s2)['avant'] === null && questPourSeance($db, $ua, $cs, $s3)['avant'] !== null);
verifie('séance préparée à l\'avance : « Prévue »', isset(consultBetaAVenir($db, $ua)[$s3]) && !isset(consultBetaAVenir($db, $ua)[$s1]));

$ca = array_sum(payEncaissements($db, $ua, (int)date('Y')));
$pay = paySeanceCreer($db, $ua, ['libelle' => 'Séance de suivi', 'montant_cents' => 5500, 'contexte' => 'apres', 'client_id' => $cs, 'consultation_id' => $s1, 'email' => 'lina@example.com']);
$pay = is_array($pay) ? $pay : paySeanceParId($db, (int)$pay);
paySeanceMarquerPaye($db, $pay, 'especes');
$fact = $db->query('SELECT f.* FROM paiements_seance p JOIN factures f ON f.id = p.facture_id WHERE p.id = ' . (int)$pay['id'])->fetch();
verifie('règlement sans facture : facture créée du bon montant', $fact && (float)$fact['montant_ttc'] === 55.0 && (int)$fact['client_id'] === $cs);
verifie("règlement : compté une seule fois dans le chiffre d'affaires", abs(array_sum(payEncaissements($db, $ua, (int)date('Y'))) - $ca - 55) < 0.01);
paySeanceMarquerPaye($db, $pay, 'especes');
verifie('règlement : deux signaux, une seule facture', (int)$statut('SELECT COUNT(*) FROM factures WHERE client_id = ?', [$cs]) === 1);
verifie('type de séance réservée : nom et public', resaPublic(['public_vise' => 'tous', 'nom' => 'Première séance']) === 'nouveau' && resaPublic(['public_vise' => 'tous', 'nom' => 'Séance de suivi']) === 'suivi' && resaPublic(['public_vise' => 'tous', 'nom' => 'Séance']) === 'tous');
verifie('motifs devinés', motifCategorie('Ballonnements après les repas') === 'digestif' && motifCategorie('Je dors mal') === 'stress_sommeil' && motifCategorie('Encourager') === 'autre');

// --- Demande de rendez-vous : une fiche, un rendez-vous, une demande classée ---
$db->prepare("INSERT INTO demandes_rdv (user_id, prenom, nom, email, type_seance, lieu, disponibilites) VALUES (?, 'Alix', 'Demande', 'alix@example.com', 'premiere', 'cabinet', 'mardi soir')")->execute([$ua]);
$dem = (int)$db->lastInsertId();
$nbAlix = fn() => (int)$statut("SELECT COUNT(*) FROM clients WHERE user_id = $ua AND email = 'alix@example.com'", []);
$b->aller('demandes', ['action' => 'demande-planifier', 'demande_id' => $dem]);
verifie("demande : un autre praticien n'y touche pas", $statut('SELECT client_id FROM demandes_rdv WHERE id = ?', [$dem]) === null && $nbAlix() === 0);
$r = $a->aller('demandes', ['action' => 'demande-planifier', 'demande_id' => $dem]);
$a->aller('demandes', ['action' => 'demande-planifier', 'demande_id' => $dem]);
$a->aller('clients', ['action' => 'client-save', 'demande_id' => $dem, 'prenom' => 'Alix', 'nom' => 'Demande', 'email' => 'alix@example.com']);
verifie('demande : agenda prérempli, jamais de fiche en double', str_contains($r['vers'], 'demande=' . $dem) && $nbAlix() === 1, $r['vers'] . ' ' . $nbAlix());
$cAlix = (int)$statut('SELECT client_id FROM demandes_rdv WHERE id = ?', [$dem]);
$a->aller('agenda', ['action' => 'rdv-save', 'client_id' => $cAlix, 'demande_id' => $dem, 'type_rdv' => 'premiere_consultation', 'date_rdv' => date('Y-m-d', strtotime('+20 days')), 'heure_debut' => '18:00', 'duree_minutes' => 60]);
verifie('demande : classée une fois le rendez-vous fixé', $statut('SELECT statut FROM demandes_rdv WHERE id = ?', [$dem]) === 'traitee'
    && (int)$statut('SELECT COUNT(*) FROM rendez_vous WHERE client_id = ?', [$cAlix]) === 1);

// --- Questionnaires : signe d'alerte vu partout, notes dans l'évolution ---
require_once $app . '/data/questionnaires.php';
verifie('alerte : repérée dans un texte, médecin en premier', (consultBetaAlertesTexte('Sous Eliquis, je saigne du nez')[0][0] ?? '') === 'medecin' && consultBetaAlertesTexte('Je dors mieux') === []);
foreach ([[7, 4, 3, 'Je dors mieux', '-14 days'], [21, 6, 8, 'Je saigne du nez, selles noires', '-1 hour']] as [$j, $e, $ser, $txt, $quand]) {
    $db->prepare("INSERT INTO questionnaires_cliente (user_id, client_id, type, jour, token, reponses, envoye_at, rempli_at, expire_at) VALUES (?, ?, 'suivi', ?, ?, ?, NOW(), ?, NOW() + INTERVAL 30 DAY)")
        ->execute([$ua, $cAlix, $j, bin2hex(random_bytes(16)), json_encode(['energie' => $e, 'sommeil' => $e, 'serenite' => $ser, 'commentaire' => $txt]), date('Y-m-d H:i:s', strtotime($quand))]);
}
verifie('alerte : en tête du tableau de bord', str_contains($a->aller('dashboard')['corps'], 'À lire en priorité · Alix'));
$evo = $a->aller("client-evolution&id=$cAlix")['corps'];
verifie('évolution : questionnaires pris en compte, stress = inverse de la sérénité', str_contains($evo, 'stressData = [8,3]') && str_contains($evo, 'energieData = [4,6]'));
$db->prepare("INSERT INTO consultations (client_id, user_id, motif, date_consultation, type_seance, statut) VALUES (?, ?, 'Fatigue', CURDATE(), 'premiere', 'en_cours')")->execute([$cAlix, $ua]);
$sAlix = (int)$db->lastInsertId();
$db->prepare('INSERT INTO consultation_beta (consultation_id, user_id) VALUES (?, ?)')->execute([$sAlix, $ua]);
verifie('alerte : réponses lues par la séance', str_contains($a->aller("consultation-beta&id=$sAlix")['corps'], 'REPONSES_QUEST="Je saigne du nez, selles noires'));

// --- PHV : aucun texte d'exemple n'arrive au client ---
$exemple = fn(string $x) => ['sections' => ['rappels' => 'Boire'], 'modules' => [['id' => 'rappels', 'type' => 'std', 'cle' => 'rappels'], ['id' => 'mabcd', 'type' => 'priorites', 'd' => ['items' => [$x]]]]];
verifie('PHV : textes d\'exemple repérés', phvBetaExemplesRestants($exemple('Première priorité')) === ['À retenir'] && phvBetaExemplesRestants($exemple('Dormir à 22 h')) === []);
$db->prepare('INSERT INTO phv_beta (consultation_id, user_id, contenu) VALUES (?, ?, ?)')->execute([$sAlix, $ua, json_encode($exemple('Première priorité'))]);
$a->aller("phv-beta&id=$sAlix", ['action' => 'phv-beta-partager', 'consultation_id' => $sAlix, 'op' => 'partager']);
verifie('PHV : partage refusé tant qu\'il en reste', str_contains($a->aller("phv-beta&id=$sAlix")['corps'], 'textes d&#039;exemple') && $statut('SELECT statut FROM consultations WHERE id = ?', [$sAlix]) !== 'terminee');
$db->prepare("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, statut, date_rdv, heure_debut, heure_fin, lieu) VALUES (?, ?, 'x', 'suivi', 'planifie', CURDATE(), '23:58', '23:59', 'Cabinet')")->execute([$ua, $cAlix]);
verifie('PHV : prochain rendez-vous, pas celui du jour', str_contains(phvBetaProchainRdv($db, $ua, $cAlix)['quand'], '18 h'));

// --- Messages d'erreur et page publique ---
require_once $app . '/includes/helpers.php';
verifie('erreur technique jamais affichée', !str_contains(messageErreur(new PDOException('SQLSTATE[42S22] Unknown column')), 'SQL') && messageErreur(new RuntimeException('Tarif invalide.')) === 'Tarif invalide.');
require_once dirname($app) . '/includes/page-praticien.php';
$vides = array_filter(array_keys(ppModules()), fn($t) => ppBlocVide(['titre' => 'T', 'type' => $t] + array_map(fn($d) => $d['t'] === 'liste' ? [] : '', ppChamps()[$t])));
verifie('page publique : modules vides non publiés', !array_diff(['presentation', 'texte', 'approche', 'cabinet', 'faq', 'contact'], $vides) && !in_array('rdv', $vides, true)
    && !ppBlocVide(['type' => 'cabinet', 'adresse' => '1 rue du Test']));

// --- Abonnement terminé : l'agenda et les demandes se lisent, sans rien modifier ---
$db->exec("UPDATE subscriptions SET statut = 'expire', date_fin = CURDATE() - INTERVAL 1 DAY WHERE user_id = $ua");
$r = $a->aller('agenda');
verifie('lecture seule : agenda consultable, sans création', $r['code'] === 200 && !str_contains($r['corps'], 'onclick="openRdvModal()"'), (string)$r['code']);
verifie('lecture seule : demandes consultables, sans action', ($r = $a->aller('demandes&statut=traitee'))['code'] === 200 && str_contains($r['corps'], 'Alix') && !str_contains($r['corps'], 'demande-statut'));
$nbRdv = (int)$statut("SELECT COUNT(*) FROM rendez_vous WHERE user_id = $ua", []);
$a->aller('agenda', ['action' => 'rdv-save', 'client_id' => $cAlix, 'type_rdv' => 'suivi', 'date_rdv' => date('Y-m-d', strtotime('+21 days')), 'heure_debut' => '10:00']);
verifie('lecture seule : aucun rendez-vous créé', (int)$statut("SELECT COUNT(*) FROM rendez_vous WHERE user_id = $ua", []) === $nbRdv);
$db->exec("UPDATE subscriptions SET statut = 'actif', date_fin = CURDATE() + INTERVAL 1 YEAR WHERE user_id = $ua");

// --- Liens d'essai : créés par l'administration, utilisables inscriptions fermées et sans carte ---
$db->exec("DELETE FROM users WHERE email LIKE 'essai-%@example.com'");
$creerLien = static function (array $d) use ($admin, $statut): array {
    preg_match('/voir=(\d+)/', $admin->aller('admin-codes', ['action' => 'admin-code-save'] + $d + ['duree_jours' => 60, 'usage_max' => 1, 'formule' => 'essentiel', 'expires_at' => ''])['vers'], $m);
    return [$id = (int)($m[1] ?? 0), (string)$statut('SELECT code FROM trial_codes WHERE id = ?', [$id])];
};
$parLien = static function (string $code, string $email) use ($base): array {
    $n = new Nav($base);
    preg_match('/name="jeton" value="([a-f0-9]+)"/', $n->aller('inscription&essai=' . $code)['corps'], $m);
    return [$n, ['action' => 'inscription', 'essai' => $code, 'jeton' => $m[1] ?? '', 'prenom' => 'Lou', 'nom' => 'Essai', 'email' => $email, 'password' => 'Phrase-de-test-44', 'conditions' => '1', 'site_web' => '']];
};
[$idLien, $codeLien] = $creerLien(['prenom' => 'Lou', 'email' => 'essai-1@example.com']);
$r = $admin->aller("admin-codes&voir=$idLien")['corps'];
verifie("lien d'essai : créé, message prêt", strlen($codeLien) === 10 && str_contains($r, 'essai=' . $codeLien) && str_contains($r, 'Bonjour Lou,') && str_contains($r, '60 jours offerts'));
verifie("lien d'essai : réservé à l'administration", $a->aller('admin-codes', ['action' => 'admin-code-save', 'duree_jours' => 60])['code'] === 302 && !str_contains($a->aller("admin-codes&voir=$idLien")['corps'], $codeLien));
$r = (new Nav($base))->aller('inscription&essai=' . $codeLien)['corps'];
verifie("lien d'essai : ouvert même inscriptions fermées, sans e-mail affiché", str_contains($r, 'Commencer mon essai') && str_contains($r, 'Aucune carte bancaire') && !str_contains($r, 'essai-1@example.com'));
verifie("lien d'essai : aperçu de l'administration sans envoi possible", str_contains($r = $admin->aller('inscription&essai=' . $codeLien)['corps'], 'Aperçu') && str_contains($r, ' disabled>'));
[$n1, $d1] = $parLien($codeLien, 'essai-1@example.com');
[$n2, $d2] = $parLien($codeLien, 'essai-2@example.com');
sleep(4); // délai anti-robot du formulaire
$r = $n1->aller('inscription', $d1);
$idEssai = (int)$statut('SELECT id FROM users WHERE email = ?', ['essai-1@example.com']);
$sEssai = $db->query("SELECT statut, date_fin, source, formule, essai_utilise FROM subscriptions WHERE user_id = $idEssai")->fetch(PDO::FETCH_ASSOC);
verifie("lien d'essai : compte et essai ouverts", str_contains($r['vers'], 'demarrage') && $sEssai == ['statut' => 'essai', 'date_fin' => date('Y-m-d', strtotime('+60 days')), 'source' => 'code:' . $codeLien, 'formule' => 'essentiel', 'essai_utilise' => 1]
    && $statut('SELECT formule FROM users WHERE id = ?', [$idEssai]) === 'essentiel', json_encode($sEssai));
$n2->aller('inscription', $d2);
verifie("lien d'essai : une seule personne, sans compte à moitié créé", !$statut('SELECT COUNT(*) FROM users WHERE email = ?', ['essai-2@example.com']) && (int)$statut('SELECT usage_count FROM trial_codes WHERE id = ?', [$idLien]) === 1);
verifie("lien d'essai : déjà utilisé, message clair", str_contains((new Nav($base))->aller('inscription&essai=' . $codeLien)['corps'], 'déjà été utilisé'));
$admin->aller('admin-codes', ['action' => 'admin-code-save', 'email' => 'essai-1@example.com', 'duree_jours' => 30]);
verifie("lien d'essai : compte existant repéré", !$statut("SELECT COUNT(*) FROM trial_codes WHERE invite_email = 'essai-1@example.com' AND id > ?", [$idLien]));
[$idG, $codeG] = $creerLien(['usage_max' => 3, 'duree_jours' => 90, 'formule' => 'pro']);
$n1->aller('inscription&essai=' . $codeG);
verifie("lien d'essai : compte existant, proposé sur la page Abonnement", str_contains($n1->aller('abonnement')['corps'], 'Activer mon essai'));
$n1->aller('abonnement', ['action' => 'abonnement-activer-code', 'code' => strtolower($codeG)]);
$n1->aller('abonnement', ['action' => 'abonnement-activer-code', 'code' => $codeG]);
verifie("lien d'essai : prolonge un essai, une fois par compte", $statut('SELECT date_fin FROM subscriptions WHERE user_id = ?', [$idEssai]) === date('Y-m-d', strtotime('+90 days'))
    && (int)$statut('SELECT usage_count FROM trial_codes WHERE id = ?', [$idG]) === 1 && $statut('SELECT formule FROM users WHERE id = ?', [$idEssai]) === 'pro');
$db->exec("UPDATE subscriptions SET statut = 'actif', stripe_abonnement = 'sub_test123456', stripe_statut = 'active', source = 'stripe', date_fin = NULL WHERE user_id = $idEssai");
[, $codeP] = $creerLien([]);
$n1->aller('abonnement', ['action' => 'abonnement-activer-code', 'code' => $codeP]);
verifie("lien d'essai : n'efface jamais un abonnement payé", $statut('SELECT stripe_abonnement FROM subscriptions WHERE user_id = ?', [$idEssai]) === 'sub_test123456');
$db->prepare('UPDATE trial_codes SET expires_at = CURDATE() - INTERVAL 1 DAY WHERE code = ?')->execute([$codeP]);
verifie("lien d'essai : expiré", str_contains((new Nav($base))->aller('inscription&essai=' . $codeP)['corps'], 'a expiré le'));
$admin->aller('admin-codes', ['action' => 'admin-code-toggle', 'code_id' => $idG]);
verifie("lien d'essai : désactivé", str_contains((new Nav($base))->aller('inscription&essai=' . $codeG)['corps'], 'pas valable') && str_contains((new Nav($base))->aller('inscription&essai[]=x')['corps'], 'pas encore ouvertes'));
require_once $app . '/data/comptes.php';
$db->exec("UPDATE subscriptions SET stripe_abonnement = NULL, stripe_statut = NULL WHERE user_id = $idEssai");
compteSupprimer($db, $idEssai);
verifie("lien d'essai : compte supprimé, plus de nom ni d'e-mail sur le lien", !$statut('SELECT COUNT(*) FROM trial_codes WHERE invite_email IS NOT NULL OR invite_prenom IS NOT NULL', []));

// --- Pied du menu : l'abonnement et les crédits d'un coup d'œil ---
$pied = static fn(): string => preg_match('~id="piedMenu">.*?</button>\s*</div>~s', $a->aller('clients')['corps'], $m) ? $m[0] : '';
$abo = static fn(string $sql) => $db->exec("UPDATE subscriptions SET $sql WHERE user_id = $ua");
$abo("statut = 'essai', date_fin = CURDATE() + INTERVAL 9 DAY");
verifie('pied de menu : essai et jours restants', str_contains($pied(), 'Essai Pro · encore 9 jours'), strip_tags($pied()));
$abo("statut = 'expire', date_fin = CURDATE() - INTERVAL 1 DAY");
verifie('pied de menu : abonnement terminé, bouton visible, sans jauge', str_contains($x = $pied(), 'Terminé · lecture seule') && str_contains($x, 'pm-alerte') && !str_contains($x, 'pm-jauge'));
$abo("statut = 'actif', date_fin = CURDATE() + INTERVAL 1 YEAR");
verifie('pied de menu : abonnement actif, sans alerte', str_contains($x = $pied(), 'Pro · jusqu') && !str_contains($x, 'pm-alerte'), strip_tags($x));
verifie('pied de menu : administrateur sans abonnement', str_contains($admin->aller('clients')['corps'], 'Administrateur · accès complet'));

// --- Informations légales accessibles depuis l'appli ---
$legal = static fn(string $h): bool => !array_filter(['/mentions-legales', '/confidentialite', '/conditions', '/contrat-donnees'], fn($l) => !str_contains($h, $l . '"') && !str_contains($h, $l . '#'));
verifie('liens légaux : connexion, inscription, page et réglages', $legal((new Nav($base))->aller('login')['corps']) && $legal((new Nav($base))->aller('mot-de-passe')['corps'])
    && $legal($a->aller('clients')['corps']) && str_contains($a->aller('parametres')['corps'], 'id="legal"'));

// --- Prudence : contre-indications, négation, brouillon IA jamais montré au client ---
require_once $app . '/data/matiere-medicale.php';
$profil = static fn(string $t, array $x = []) => $x + ['grossesse' => false, 'allaitement' => false, 'age' => 40, 'traitements' => $t, 'traitements_ia' => $t, 'antecedents' => '', 'allergies' => ''];
foreach ([['Ginkgo 120 mg', $profil('Kardégic'), true], ['Tisane de sauge le soir', $profil('', ['grossesse' => true]), true], ['Prendre du millepertuis', $profil('Zoloft'), true],
    ['Éviter la réglisse', $profil('hypertension'), false], ['Un peu d\'ail en cuisine', $profil('Kardégic'), false]] as [$l, $pr, $attendu]) {
    verifie("précaution « $l »", (bool)array_filter(mmVerifierLignes([$l], $pr), fn($x) => $x['niveau'] === 'fort') === $attendu);
}
verifie('alertes de séance : la négation compte', !consultBetaAlertesTexte('Pas de fièvre ni saignement') && consultBetaAlertesTexte('Fièvre depuis hier'));
$brouillonIa = json_decode((string)$statut("SELECT contenu FROM phv_beta WHERE consultation_id = ?", [$consult]), true) ?: [];
$avantIa = json_encode($brouillonIa, JSON_UNESCAPED_UNICODE);
$db->prepare("UPDATE phv_beta SET contenu = ? WHERE consultation_id = ?")->execute([json_encode(['ia' => ['a_verifier' => 1]] + array_diff_key($brouillonIa, ['version_client' => 1])), $consult]);
verifie('brouillon IA jamais montré au client', phvBetaContenuClient($db, $consult) === null);
$db->prepare("UPDATE phv_beta SET contenu = ? WHERE consultation_id = ?")->execute([$avantIa, $consult]);

// --- Fiche client et mesures : saisie refusée gardée, valeurs facultatives, suppression ---
$nbCl = (int)$statut("SELECT COUNT(*) FROM clients WHERE user_id = ?", [$ids['test_a']]);
$a->aller('clients', ['action' => 'client-save', 'prenom' => 'Gardée', 'nom' => 'Saisie', 'poids_kg' => '99999']);
verifie('client refusé : rien créé, saisie gardée', (int)$statut("SELECT COUNT(*) FROM clients WHERE user_id = ?", [$ids['test_a']]) === $nbCl && str_contains($a->aller('client-new')['corps'], 'value="Gardée"'));
$a->aller('clients', ['action' => 'client-save', 'prenom' => 'Mia', 'nom' => 'Dupont', 'telephone' => '06 98 76 54 32']);
$mia = (int)$statut("SELECT id FROM clients WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$ids['test_a']]);
verifie('recherche : prénom et nom, téléphone sans espaces', str_contains($a->aller('clients&search=mia%20dupont')['corps'], "client-view&id=$mia") && str_contains($a->aller('clients&search=0698765432')['corps'], "client-view&id=$mia"));
$a->aller("client-evolution&id=$mia", ['action' => 'mesure-save', 'client_id' => $mia, 'date_mesure' => date('Y-m-d'), 'poids_kg' => '61']);
$a->aller("client-evolution&id=$mia", ['action' => 'mesure-save', 'client_id' => $mia, 'date_mesure' => '2020-01-05', 'poids_kg' => '80']);
$a->aller("client-evolution&id=$mia", ['action' => 'mesure-save', 'client_id' => $mia, 'date_mesure' => date('Y-m-d', strtotime('+1 year')), 'poids_kg' => '70']);
verifie('mesures : non noté reste vide, date future refusée, poids récent dans la fiche', $statut("SELECT CONCAT(COUNT(*), '|', COUNT(niveau_stress)) FROM client_mesures WHERE client_id = ?", [$mia]) === '2|0'
    && (float)$statut("SELECT poids_kg FROM clients WHERE id = ?", [$mia]) === 61.0);
$mes = (int)$statut("SELECT id FROM client_mesures WHERE client_id = ? LIMIT 1", [$mia]);
$b->aller("client-evolution&id=$mia", ['action' => 'mesure-save', 'client_id' => $mia, 'supprimer' => $mes]);
verifie('mesure : intouchable pour un autre praticien', (bool)$statut("SELECT id FROM client_mesures WHERE id = ?", [$mes]));
$a->aller("client-evolution&id=$mia", ['action' => 'mesure-save', 'client_id' => $mia, 'supprimer' => $mes]);
verifie('mesure supprimée', !$statut("SELECT id FROM client_mesures WHERE id = ?", [$mes]));

// --- Factures : dates dans l'ordre, encaissement, avoir ---
$fac = static fn(array $x = []) => $x + ['action' => 'facture-save', 'client_id' => $mia, 'date_facture' => date('Y-m-d'), 'statut' => 'envoyee', 'lignes' => [['description' => 'Séance', 'quantite' => 3, 'prix' => '5.01']]];
$derniere = static fn() => $db->query("SELECT * FROM factures WHERE user_id = {$ids['test_a']} ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$a->aller('facture-new', $fac());
$f1 = $derniere();
$a->aller('facture-new', $fac(['date_facture' => date('Y-m-d', strtotime('-20 days'))]));
$f2 = $derniere();
verifie('facture : centimes justes, date antérieure ramenée à celle de la dernière émise', $f1['montant_ttc'] === '15.03' && $f1['statut'] === 'envoyee' && $f2['id'] !== $f1['id'] && $f2['date_facture'] === $f1['date_facture'] && $f2['numero_facture'] > $f1['numero_facture'], json_encode($f2));
$a->aller('factures', ['action' => 'facture-payer', 'facture_id' => $f1['id'], 'mode_paiement' => 'cheque', 'date_paiement' => date('Y-m-d')]);
verifie('facture encaissée avec son moyen', $statut("SELECT CONCAT(statut, '|', mode_paiement) FROM factures WHERE id = ?", [$f1['id']]) === 'payee|cheque');
$b->aller('factures', ['action' => 'facture-avoir', 'facture_id' => $f1['id']]);
verifie('avoir : refusé à un autre praticien', !$statut("SELECT id FROM factures WHERE avoir_de = ?", [$f1['id']]));
$a->aller('factures', ['action' => 'facture-avoir', 'facture_id' => $f1['id']]);
$a->aller('factures', ['action' => 'facture-avoir', 'facture_id' => $f1['id']]);
verifie('avoir : un seul, montant négatif, numéro à la suite', $statut("SELECT CONCAT(COUNT(*), '|', MAX(montant_ttc), '|', MAX(numero_facture) > ?) FROM factures WHERE avoir_de = ?", [$f1['numero_facture'], $f1['id']]) === '1|-15.03|1');

// --- Rendez-vous déplacé : rappel remis à zéro, saisie impossible refusée ---
$rd = ['action' => 'rdv-save', 'client_id' => $mia, 'type_rdv' => 'suivi', 'date_rdv' => date('Y-m-d', strtotime('+30 days')), 'heure_debut' => '10:00', 'heure_fin' => '10:47', 'duree_minutes' => 47];
$a->aller('agenda', $rd);
$rid = (int)$statut("SELECT id FROM rendez_vous WHERE client_id = ? ORDER BY id DESC LIMIT 1", [$mia]);
$db->exec("UPDATE rendez_vous SET rappel_envoye = 1 WHERE id = $rid");
$a->aller('agenda', ['rdv_id' => $rid, 'date_rdv' => date('Y-m-d', strtotime('+31 days'))] + $rd);
verifie('rendez-vous déplacé : le rappel repartira', $rid && $statut("SELECT CONCAT(date_rdv, '|', rappel_envoye) FROM rendez_vous WHERE id = ?", [$rid]) === date('Y-m-d', strtotime('+31 days')) . '|0');
$a->aller('agenda', ['heure_debut' => '23:30', 'heure_fin' => '00:30', 'duree_minutes' => 60] + $rd);
verifie('rendez-vous après minuit refusé', (int)$statut("SELECT COUNT(*) FROM rendez_vous WHERE client_id = ?", [$mia]) === 1);

// --- Une séance, un seul règlement ; brouillon émis ; 0 € refusé ; remboursement partiel ---
$caS = static fn() => array_sum(payEncaissements($db, $ids['test_a'], (int)date('Y')));
$av = $caS();
$demande = paySeanceCreer($db, $ids['test_a'], ['libelle' => 'Séance visio', 'montant_cents' => 7100, 'contexte' => 'avant_visio', 'client_id' => $mia]);
$autre = paySeanceCreer($db, $ids['test_a'], ['libelle' => 'Autre séance', 'montant_cents' => 9900, 'contexte' => 'avant_visio', 'client_id' => $mia]);
$a->aller('facture-new', $fac(['statut' => 'brouillon', 'lignes' => [['description' => 'Séance', 'quantite' => 1, 'prix' => 71]]]));
$f3 = $derniere();
$b->aller('factures', ['action' => 'facture-emettre', 'facture_id' => $f3['id']]);
verifie('brouillon : intouchable pour un autre praticien', $derniere()['statut'] === 'brouillon');
$a->aller('factures', ['action' => 'facture-emettre', 'facture_id' => $f3['id']]);
verifie('brouillon émis avec son numéro', $derniere()['statut'] === 'envoyee' && str_starts_with($derniere()['numero_facture'], 'F'));
$a->aller('factures', ['action' => 'facture-payer', 'facture_id' => $f3['id'], 'mode_paiement' => 'especes', 'date_paiement' => date('Y-m-d')]);
verifie('facture encaissée : le lien de règlement de la séance est fermé, pas les autres', $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$demande['id']]) === 'annule'
    && $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$autre['id']]) === 'a_payer');
verifie('séance encaissée : comptée une seule fois', abs($caS() - $av - 71) < 0.01);
paySeanceMarquerPaye($db, $autre, 'especes');
$db->exec("UPDATE paiements_seance SET rembourse_cents = 1900, rembourse_at = NOW() WHERE id = " . (int)$autre['id']);
verifie('remboursement partiel retiré des encaissements', abs($caS() - $av - 71 - 80) < 0.01, (string)$caS());
$a->aller('facture-new', $fac(['lignes' => [['description' => 'Offerte', 'quantite' => 1, 'prix' => 0]]]));
verifie('facture à 0 € : non émise, saisie gardée', (float)$derniere()['montant_ttc'] > 0 && str_contains($a->aller('facture-new')['corps'], 'Offerte'));
$db->prepare("INSERT INTO consultations (client_id, user_id, motif, date_consultation, type_seance, statut) VALUES (?, ?, 'Suivi', CURDATE(), 'suivi', 'en_cours')")->execute([$mia, $ids['test_a']]);
$csR = (int)$db->lastInsertId();
$db->prepare("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, tarif, consultation_id) VALUES (?, ?, 'Mia', 'suivi', CURDATE(), '08:00', '09:00', 63, ?)")->execute([$ids['test_a'], $mia, $csR]);
$rdR = (int)$db->lastInsertId();
$nbS = (int)$statut('SELECT COUNT(*) FROM consultations WHERE client_id = ?', [$mia]);
$r = $a->aller('consultation-new', ['action' => 'consultation-create', 'client_id' => $mia, 'rdv_id' => $rdR, 'motif' => 'Suivi']);
verifie('démarrer un rendez-vous déjà préparé : même séance', str_contains((string)$r['vers'], "id=$csR") && (int)$statut('SELECT COUNT(*) FROM consultations WHERE client_id = ?', [$mia]) === $nbS, (string)$r['vers']);
verifie('facturer la séance : tarif repris', (bool)preg_match('/,1(\.0)?,63(\.0)?\]/', $a->aller("facture-new&consultation_id=$csR")['corps']));
verifie("facturer : séance d'un autre praticien ignorée", !preg_match('/,63(\.0)?\]/', $b->aller("facture-new&consultation_id=$csR")['corps']));
$db->exec("DELETE FROM rendez_vous WHERE id = $rdR");
$db->exec("DELETE FROM consultations WHERE id = $csR");

// Payé à la réservation : la séance le sait ; annulé : visio et demandes fermées, remboursement signalé
require_once $app . '/data/agenda.php';
require_once $app . '/data/tableau.php';
$uP = (int)$ids['test_a'];
$neufRdv = static function (string $h, float $tarif) use ($db, $uP, $mia): array {
    $db->prepare("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, tarif, visio_enabled, statut) VALUES (?, ?, 'Mia', 'suivi', CURDATE() + INTERVAL 9 DAY, ?, '23:00', ?, 1, 'confirme')")->execute([$uP, $mia, $h, $tarif]);
    return $db->query('SELECT * FROM rendez_vous WHERE id = ' . (int)$db->lastInsertId())->fetch();
};
$rP = $neufRdv('06:00', 64);
$pP = paySeanceCreer($db, $uP, ['libelle' => 'Suivi', 'montant_cents' => 6400, 'contexte' => 'reservation', 'client_id' => $mia, 'rdv_id' => (int)$rP['id']]);
paySeanceMarquerPaye($db, $pP, 'virement');
$cP = rdvPreparerVisio($db, $rP, $uP);
$vuP = paySeanceConsultation($db, $cP);
verifie('payé à la réservation : la séance le sait', $vuP && (int)$vuP['id'] === (int)$pP['id'] && $vuP['statut'] === 'paye');
$r = $a->aller("facture-new&consultation_id=$cP");
verifie('payé à la réservation : pas de deuxième facture', str_contains((string)$r['vers'], 'facture-view') && str_contains((string)$r['vers'], 'id=' . $vuP['facture_id']), (string)$r['vers']);
$rQ = $neufRdv('07:00', 52);
$cQ = rdvPreparerVisio($db, $rQ, $uP);
$pQ = paySeanceCreer($db, $uP, ['libelle' => 'Suivi', 'montant_cents' => 5200, 'contexte' => 'avant_visio', 'client_id' => $mia, 'consultation_id' => $cQ]);
$b->aller('agenda', ['action' => 'rdv-cancel', 'rdv_id' => $rQ['id']]);
verifie("annulation : sans effet sur le rendez-vous d'un autre", $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$pQ['id']]) === 'a_payer' && $statut('SELECT statut FROM visio_salles WHERE consultation_id = ?', [$cQ]) === 'ouverte');
$a->aller('agenda', ['action' => 'rdv-cancel', 'rdv_id' => $rQ['id']]);
verifie('annulation : lien de visio et demande de règlement fermés', $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$pQ['id']]) === 'annule' && $statut('SELECT statut FROM visio_salles WHERE consultation_id = ?', [$cQ]) === 'terminee');
$a->aller('agenda', ['action' => 'rdv-cancel', 'rdv_id' => $rP['id']]);
$acc = $a->aller('dashboard')['corps'];
verifie('annulation déjà réglée : signalée', str_contains($acc, 'Rendez-vous annulé, déjà réglé') && str_contains($acc, '64,00 €'));
$a->aller('factures', ['action' => 'facture-avoir', 'facture_id' => $vuP['facture_id']]);
verifie('avoir : règlement remboursé, plus rien à faire', $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$pP['id']]) === 'rembourse' && !str_contains($a->aller('dashboard')['corps'], 'Rendez-vous annulé, déjà réglé'));
$db->exec("DELETE FROM rendez_vous WHERE id IN ({$rP['id']}, {$rQ['id']})");
$db->exec("DELETE FROM consultations WHERE id IN ($cP, $cQ)");
$db->exec("INSERT INTO paiements_seance (user_id, token, libelle, montant_cents, contexte, origine) SELECT $uP, MD5(CONCAT('p', seq)), IF(seq = 1, 'Tout premier règlement', 'x'), 1000, 'apres', 'praticien' FROM seq_1_to_60");
verifie('règlements : les plus anciens restent accessibles', !str_contains($a->aller('reglements')['corps'], 'Tout premier règlement') && str_contains($a->aller('reglements&p=2')['corps'], 'Tout premier règlement'));
$db->exec("DELETE FROM paiements_seance WHERE user_id = $uP AND token IN (SELECT MD5(CONCAT('p', seq)) FROM seq_1_to_60)");

// Client régulier au même tarif : le règlement d'une séance ne touche pas la facture d'une autre
$db->prepare("INSERT INTO clients (user_id, nom, prenom, email) VALUES (?, 'Régulier', 'Noa', 'noa@example.com')")->execute([$uP]);
$noa = (int)$db->lastInsertId();
$rdvNoa = static function (int $jours) use ($db, $uP, $noa): array {
    $db->prepare("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, tarif, statut, notes) VALUES (?, ?, 'Noa', 'suivi', CURDATE() + INTERVAL ? DAY, '05:00', '05:45', 47, 'confirme', 'sommeil léger')")->execute([$uP, $noa, $jours]);
    return $db->query('SELECT * FROM rendez_vous WHERE id = ' . (int)$db->lastInsertId())->fetch();
};
$ca = fn() => round(array_sum(payEncaissements($db, $uP, (int)date('Y'))), 2);
$factNoa = static function (string $statut, $co = '') use ($a, $noa): int {
    $r = $a->aller('factures', ['action' => 'facture-save', 'client_id' => $noa, 'consultation_id' => $co, 'date_facture' => date('Y-m-d'), 'statut' => $statut, 'lignes' => [['description' => 'Séance', 'quantite' => 1, 'prix' => 47]]]);
    preg_match('/id=(\d+)/', (string)$r['vers'], $m);
    return (int)($m[1] ?? 0);
};
$rB = $rdvNoa(12);
$pB = paySeanceCreer($db, $uP, ['libelle' => 'Suivi', 'montant_cents' => 4700, 'contexte' => 'reservation', 'client_id' => $noa, 'rdv_id' => (int)$rB['id']]);
$fA = $factNoa('envoyee');
$a->aller('factures', ['action' => 'facture-payer', 'facture_id' => $fA, 'mode_paiement' => 'especes']);
verifie("même tarif : encaisser une séance laisse ouverte la demande du rendez-vous suivant", $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$pB['id']]) === 'a_payer');
$fC = $factNoa('envoyee');
paySeanceMarquerPaye($db, $pB, 'virement');
$fB = (int)$statut('SELECT facture_id FROM paiements_seance WHERE id = ?', [$pB['id']]);
verifie("même tarif : régler le rendez-vous suivant ne solde pas la facture d'avant", $fB && $fB !== $fC && $statut('SELECT statut FROM factures WHERE id = ?', [$fC]) === 'envoyee');
// Brouillon d'un règlement reçu, supprimé puis refait : compté une seule fois
$rD = $rdvNoa(0);
$cD = rdvPreparerVisio($db, $rD, $uP);
$pD = paySeanceCreer($db, $uP, ['libelle' => 'Suivi', 'montant_cents' => 4700, 'contexte' => 'avant_visio', 'client_id' => $noa, 'consultation_id' => $cD]);
$avant = $ca();
$fD = $factNoa('brouillon', $cD);
$db->exec("UPDATE paiements_seance SET statut = 'paye', moyen = 'virement', payee_at = NOW(), facture_id = $fD WHERE id = {$pD['id']}");
$a->aller('factures', ['action' => 'facture-delete', 'facture_id' => $fD]);
$fE = $factNoa('envoyee', $cD);
verifie('brouillon refait : la facture émise est déjà payée', $statut('SELECT statut FROM factures WHERE id = ?', [$fE]) === 'payee', (string)$statut('SELECT statut FROM factures WHERE id = ?', [$fE]));
$a->aller('factures', ['action' => 'facture-payer', 'facture_id' => $fE, 'mode_paiement' => 'especes']);
verifie("brouillon refait : chiffre d'affaires compté une fois", abs($ca() - $avant - 47) < 0.01, $ca() . ' / ' . $avant);
// Argent reçu par Stripe sur une demande tout juste annulée : gardé
$pF = paySeanceCreer($db, $uP, ['libelle' => 'Suivi', 'montant_cents' => 4700, 'contexte' => 'reservation', 'client_id' => $noa, 'rdv_id' => (int)$rdvNoa(20)['id']]);
$db->exec("UPDATE paiements_seance SET statut = 'annule' WHERE id = {$pF['id']}");
paySeanceMarquerPaye($db, paySeanceParId($db, (int)$pF['id']), 'stripe', ['paiement' => 'pi_test_annule']);
verifie("paiement en ligne arrivé après l'annulation : noté", $statut('SELECT statut FROM paiements_seance WHERE id = ?', [$pF['id']]) === 'paye');
// Effacement RGPD : rendez-vous et demandes compris, avec ou sans facture
require_once $app . '/data/rgpd.php';
$demNoa = static function (int $c, string $nom) use ($db, $uP): void {
    $db->prepare("INSERT INTO demandes_rdv (user_id, prenom, nom, email, type_seance, disponibilites, message, client_id) VALUES (?, 'Noa', ?, 'noa@example.com', 'suivi', 'lundi', 'message intime', ?)")->execute([$uP, $nom, $c]);
};
$demNoa($noa, 'Régulier');
verifie('export du dossier : demandes de rendez-vous comprises', str_contains(json_encode(rgpdExport($db, $uP, $noa), JSON_UNESCAPED_UNICODE), 'message intime'));
$db->prepare("INSERT INTO clients (user_id, nom, prenom, email) VALUES (?, 'Sansfacture', 'Noa', 'noa@example.com')")->execute([$uP]);
$noa2 = (int)$db->lastInsertId();
$demNoa($noa2, 'Sansfacture');
$db->exec("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, notes) VALUES ($uP, $noa2, 'Noa Sansfacture', 'suivi', CURDATE(), '04:00', '04:30', 'note intime')");
$bilans = [rgpdEffacer($db, $uP, $noa2), rgpdEffacer($db, $uP, $noa)];
verifie('effacement : aucun rendez-vous ni demande ne reste', $bilans === ['supprime', 'archive']
    && (int)$statut("SELECT COUNT(*) FROM rendez_vous WHERE titre LIKE 'Noa%'", []) === 0 && (int)$statut("SELECT COUNT(*) FROM demandes_rdv WHERE email = 'noa@example.com'", []) === 0, json_encode($bilans));

// ---- audit de fin d'année : visio, agenda, envois automatiques, formulaires publics
require_once $app . '/data/visio.php';
$cV = (int)$statut('SELECT id FROM consultations WHERE user_id = ? ORDER BY id LIMIT 1', [$uP]);
$salleV = visioSalle($db, $cV, $uP, true);
$tV = $salleV['token'];
$visio = static function (array $corps, bool $praticien = false) use ($base, $a): array {
    $c = curl_init($base . '?page=visio-api');
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_POSTFIELDS => json_encode($corps),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Requested-With: phv-visio'],
        CURLOPT_COOKIE => $praticien ? implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($a->cookies), $a->cookies)) : '']);
    return json_decode((string)curl_exec($c), true) ?: [];
};
$r = $visio(['t' => $tV, 'action' => 'arrivee', 'accord' => true, 'accord_transcription' => false, 'poste' => 'aaaaaaaa.1111']);
verifie('visio : le client arrive', !empty($r['ok']), json_encode($r));
$db->prepare('UPDATE visio_salles SET admise = 1 WHERE id = ?')->execute([$salleV['id']]);
verifie('visio : client qui refuse la transcription, serveur fermé', visioTranscriptionRefusee($db, $cV, $uP));
$r = $visio(['t' => $tV, 'action' => 'arrivee', 'accord' => true, 'accord_transcription' => true, 'poste' => 'bbbbbbbb.2222']);
verifie('visio : un second appareil ne prend pas la place', empty($r['ok']) && $statut('SELECT poste_c FROM visio_salles WHERE id = ?', [$salleV['id']]) === 'aaaaaaaa.1111', json_encode($r));
$db->prepare('UPDATE visio_salles SET client_vu_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$salleV['id']]);
$r = $visio(['t' => $tV, 'action' => 'arrivee', 'accord' => true, 'accord_transcription' => true, 'poste' => 'bbbbbbbb.2222']);
verifie('visio : autre appareil, à faire entrer de nouveau', !empty($r['ok']) && (int)$statut('SELECT admise FROM visio_salles WHERE id = ?', [$salleV['id']]) === 0);
$visio(['consultation_id' => $cV, 'action' => 'ouvrir', 'poste' => 'cccccccc'], true);
$r = $visio(['consultation_id' => $cV, 'action' => 'ouvrir', 'poste' => 'dddddddd'], true);
verifie("visio : un second onglet ne vole pas l'appel", !empty($r['ailleurs']), json_encode($r));
$r = $visio(['consultation_id' => $cV, 'action' => 'ouvrir', 'poste' => 'dddddddd', 'prendre' => true], true);
verifie('visio : reprise volontaire possible', !empty($r['ok']) && empty($r['ailleurs']));
$db->prepare("UPDATE visio_salles SET statut = 'terminee' WHERE id = ?")->execute([$salleV['id']]);
$rouverte = visioSalle($db, $cV, $uP, true);
verifie('visio : rouverte après « Terminer », même lien', $rouverte['token'] === $tV && $rouverte['statut'] === 'ouverte' && !$rouverte['admise'] && $rouverte['client_arrive_at'] === null);

// Même note réécrite dans deux onglets
$noteX = static fn(string $texte, ?string $avant = null) => ['notes' => [['id' => 'note-x', 'texte' => $texte, 'theme' => ''] + ($avant === null ? [] : ['avant' => $avant])]];
consultBetaEnregistrer($db, $cV, $uP, $noteX('dort mal'));
consultBetaEnregistrer($db, $cV, $uP, $noteX('dort mal depuis mars', 'dort mal'));
$e = consultBetaEnregistrer($db, $cV, $uP, $noteX('dort bien', 'dort mal'));
$textes = array_column($e['notes'], 'texte');
verifie('note modifiée dans deux onglets : les deux versions restent', in_array('dort bien', $textes, true) && in_array('dort mal depuis mars', $textes, true), json_encode($textes));

// Rendez-vous annulé puis replanifié
$db->exec("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, statut) VALUES ($uP, $mia, 'Mia', 'suivi', CURDATE() + INTERVAL 40 DAY, '10:00', '11:00', 'annule')");
$rR = (int)$db->lastInsertId();
$jourR = $statut('SELECT CURDATE() + INTERVAL 41 DAY', []);
$a->aller('agenda', ['action' => 'rdv-save', 'rdv_id' => $rR, 'client_id' => $mia, 'titre' => 'Mia', 'type_rdv' => 'suivi', 'date_rdv' => $jourR, 'heure_debut' => '10:00', 'heure_fin' => '11:00']);
verifie('agenda : rendez-vous annulé puis replanifié, de nouveau planifié', $statut('SELECT CONCAT(statut, date_rdv) FROM rendez_vous WHERE id = ?', [$rR]) === 'planifie' . $jourR);

// Envois automatiques
require_once $app . '/data/automatismes.php';
$db->prepare('UPDATE users SET auto_suivi = 1, auto_avant = 1, auto_rappel = 1 WHERE id = ?')->execute([$uP]);
$db->prepare("INSERT INTO clients (user_id, nom, prenom, email) VALUES (?, 'Auto', 'Ana', 'ana@example.com')")->execute([$uP]);
$ana = (int)$db->lastInsertId();
$tente = static fn(int $q) => (bool)$statut('SELECT envoye_at IS NOT NULL OR essais > 0 FROM questionnaires_cliente WHERE id = ?', [$q]);
$suivis = [];
foreach ([null, bin2hex(random_bytes(16))] as $partage) {
    $db->prepare("INSERT INTO consultations (user_id, client_id, date_consultation, motif) VALUES (?, ?, CURDATE() - INTERVAL 7 DAY, 'Auto')")->execute([$uP, $ana]);
    $c = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO phv_beta (consultation_id, user_id, partage_token) VALUES (?, ?, ?)')->execute([$c, $uP, $partage]);
    questCreer($db, $uP, $ana, $c, 'suivi', 7, date('Y-m-d'));
    $suivis[] = (int)$statut('SELECT MAX(id) FROM questionnaires_cliente', []);
}
$envoisAvant = static function () use ($db): int { // essais d'envoi pendant un passage
    $cr = array_fill_keys(['avant', 'echecs'], 0);
    autoEnvoyerAvant($db, $cr);
    return $cr['avant'] + $cr['echecs'];
};
$dejaLa = $envoisAvant();
$rdvAna = [];
foreach ([26, 50] as $h) {
    $db->prepare("INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, statut, resa_token, resa_etat) SELECT ?, ?, 'Ana', 'suivi', DATE(NOW() + INTERVAL ? HOUR), TIME(NOW() + INTERVAL ? HOUR), '23:59', 'confirme', ?, 'confirmee'")
        ->execute([$uP, $ana, $h, $h, bin2hex(random_bytes(16))]);
    $rdvAna[] = (int)$db->lastInsertId();
}
$cr = array_fill_keys(['rappels', 'avant', 'suivis', 'liens', 'essais', 'echecs'], 0);
autoEnvoyerSuivis($db, $cr);
verifie('suivi : rien si le programme a été retiré, envoyé sinon', !$tente($suivis[0]) && $tente($suivis[1]));
$ensuite = $envoisAvant();
verifie('avant séance : un seul questionnaire pour deux rendez-vous rapprochés', $ensuite === $dejaLa + 1, "$dejaLa puis $ensuite");
autoEnvoyerRappels($db, $cr);
$rappel = static fn() => (int)$statut('SELECT rappel_envoye + rappel_essais FROM rendez_vous WHERE id = ?', [$rdvAna[0]]);
$aussitot = $rappel();
$db->prepare('UPDATE rendez_vous SET created_at = NOW() - INTERVAL 2 DAY WHERE id = ?')->execute([$rdvAna[0]]);
autoEnvoyerRappels($db, $cr);
verifie("rappel : pas juste après la réservation, mais bien la veille", $aussitot === 0 && $rappel() > 0, $aussitot . ' puis ' . $rappel());

// Double envoi de « Nouvelle consultation »
$compte = static fn() => (int)$statut("SELECT COUNT(*) FROM consultations WHERE client_id = ? AND motif = 'Double envoi'", [$mia]);
foreach ([1, 2] as $_) {
    $a->aller('consultation-new', ['action' => 'consultation-create', 'client_id' => $mia, 'date_consultation' => date('Y-m-d'), 'motif' => 'Double envoi', 'type_consultation' => 'suivi']);
}
verifie('consultation envoyée deux fois : une seule créée', $compte() === 1, (string)$compte());

// Produit refusé : saisie gardée ; protocole : phase sans nom gardée
$a->aller('produit-edit', ['action' => 'produit-save', 'nom' => 'Tisane gardée', 'lien' => 'pas-une-adresse', 'notes' => 'note produit']);
$h = $a->aller('produit-edit')['corps'];
verifie('produit refusé : saisie gardée', str_contains($h, 'Tisane gardée') && str_contains($h, 'note produit'));
$a->aller('protocole-edit', ['action' => 'protocole-save', 'nom' => 'Protocole test P', 'phases' => [['nom' => '', 'description' => 'phase sans nom']]]);
verifie('protocole : phase décrite mais sans nom gardée', str_contains((string)$statut("SELECT JSON_UNQUOTE(phases) FROM protocoles WHERE user_id = ? AND nom = 'Protocole test P'", [$uP]), 'phase sans nom'));

// Photo envoyée : redressée et sans données cachées
if (function_exists('imagecreatetruecolor')) {
    require_once $app . '/includes/helpers.php';
    [$src, $dst] = [tempnam(sys_get_temp_dir(), 'im'), tempnam(sys_get_temp_dir(), 'im')];
    imagejpeg(imagecreatetruecolor(2400, 1200), $src);
    file_put_contents($src, substr_replace((string)file_get_contents($src), "\xFF\xFE\x00\x0DGPS-SECRET!", 2, 0)); // commentaire caché
    verifie('photo : réduite et sans données cachées', imageEnregistrer($src, 'image/jpeg', $dst) && getimagesize($dst)[0] === 1600 && !str_contains((string)file_get_contents($dst), 'GPS-SECRET'));
}

$a->aller('client-new', ['action' => 'client-save', 'nom' => 'Gardé', 'prenom' => '', 'notes' => 'ma longue note']);
verifie('client sans prénom : saisie gardée', str_contains($a->aller('client-new')['corps'], 'ma longue note'));

// --- Fiche commune ajoutée par l'administration : une seule version par praticien ---
require_once $app . '/data/fiches-biblio.php';
$cleF = fbEnregistrer($db, 'matiere', null, null, ['nom' => 'Fiche commune de test']);
foreach (['A1', 'A2'] as $nomF) {
    fbEnregistrer($db, 'matiere', $ids['test_a'], $cleF, ['nom' => $nomF]);
}
fbEnregistrer($db, 'matiere', $ids['test_b'], $cleF, ['nom' => 'B1']);
verifie('fiche commune : modifier deux fois ne crée pas de doublon', $statut("SELECT GROUP_CONCAT(nom) FROM fiches_perso WHERE base_cle = ? AND user_id = ?", [$cleF, $ids['test_a']]) === 'A2');
fbSupprimer($db, 'matiere', $ids['test_a'], $cleF);
verifie('fiche commune : ma suppression ne touche pas les autres', $statut("SELECT GROUP_CONCAT(nom) FROM fiches_perso WHERE base_cle = ?", [$cleF]) === 'B1');
fbSupprimer($db, 'matiere', null, $cleF);
verifie('fiche commune supprimée : la version du praticien lui reste', (bool)$statut("SELECT id FROM fiches_perso WHERE nom = 'B1' AND base_cle IS NULL AND user_id = ?", [$ids['test_b']]));

// --- Comptes : e-mail unique, session coupée quand le compte est désactivé, essai après résiliation ---
$admin->aller('admin-users', ['action' => 'admin-user-save', 'prenom' => 'Dou', 'nom' => 'Blon', 'username' => 'test_doublon', 'email' => 'test_a@example.com', 'password' => $mdp, 'formule' => 'pro']);
verifie('admin : e-mail déjà pris refusé, saisie gardée', !$statut("SELECT id FROM users WHERE username = 'test_doublon'", []) && str_contains($admin->aller('admin-user-edit')['corps'], 'value="Blon"'));
$db->exec("UPDATE subscriptions SET statut = 'expire', stripe_client = 'cus_test', stripe_abonnement = 'sub_test', stripe_statut = 'canceled' WHERE user_id = {$ids['test_b']}");
$admin->aller('admin-users', ['action' => 'admin-user-grant-trial', 'user_id' => $ids['test_b'], 'jours' => 10]);
verifie('essai offert après résiliation : accès rouvert, reste de Stripe oublié', $statut("SELECT CONCAT(statut, '|', stripe_client, '|', COALESCE(stripe_abonnement, '-'), '|', COALESCE(stripe_statut, '-')) FROM subscriptions WHERE user_id = ?", [$ids['test_b']]) === 'essai|cus_test|-|-');
$db->exec("INSERT INTO users (username, password_hash, nom, prenom, email, role, formule, actif) SELECT 'test_coupe', password_hash, 'Test', 'Coupé', 'test_coupe@example.com', 'praticien', 'pro', 1 FROM users WHERE username = 'test_a'");
$coupe = (int)$db->lastInsertId();
$x = new Nav($base);
$x->connecter('test_coupe', $mdp);
$ouvertAvant = !str_contains($x->aller('abonnement')['vers'], 'login');
$db->exec("UPDATE users SET actif = 0 WHERE id = $coupe");
verifie('compte désactivé : session coupée', $ouvertAvant && str_contains($x->aller('abonnement')['vers'], 'login'));
$db->exec("DELETE FROM users WHERE id = $coupe");

// --- Suppression du compte ---
$db->prepare("INSERT INTO users (username, password_hash, nom, prenom, email, role, formule, actif) VALUES ('test_parti', ?, 'Test', 'Parti', 'parti@example.com', 'praticien', 'pro', 1)")->execute([password_hash($mdp, PASSWORD_DEFAULT)]);
$parti = (int)$db->lastInsertId();
$db->prepare("INSERT INTO subscriptions (user_id, statut, date_debut, date_fin) VALUES (?, 'actif', CURDATE(), CURDATE() + INTERVAL 1 YEAR)")->execute([$parti]);
$p = new Nav($base);
$p->connecter('test_parti', $mdp);
$p->aller('clients', ['action' => 'client-save', 'prenom' => 'Partante', 'nom' => 'Partante']);
$cp = (int)$statut("SELECT id FROM clients WHERE user_id = ?", [$parti]);
$p->aller('consultation-new', ['action' => 'consultation-create', 'client_id' => $cp, 'motif' => 'Fatigue', 'type_seance' => 'premiere']);
$p->aller('protocoles', ['action' => 'protocole-save', 'nom' => 'Protocole de Parti', 'duree_jours' => 7]);
$sp = (int)$statut("SELECT id FROM consultations WHERE user_id = ?", [$parti]);
phvBetaEnregistrer($db, $sp, $parti, $contenu);
$db->exec("INSERT INTO resa_reglages (user_id, actif) VALUES ($parti, 1)");
$db->exec("INSERT INTO resa_horaires (user_id, jour, debut, fin) VALUES ($parti, 1, '09:00', '12:00')");
$db->exec("INSERT INTO resa_conges (user_id, debut, fin) VALUES ($parti, '2030-01-01', '2030-01-02')");
$communs = (int)$db->query("SELECT COUNT(*) FROM protocoles WHERE user_id IS NULL")->fetchColumn();
$p->aller('securite', ['action' => 'compte-supprimer', 'mdp_actuel' => 'faux', 'confirmation' => 'SUPPRIMER']);
$p->aller('securite', ['action' => 'compte-supprimer', 'mdp_actuel' => $mdp, 'confirmation' => 'oui']);
verifie('suppression : mot de passe et confirmation exigés', (bool)$statut("SELECT id FROM users WHERE id = ?", [$parti]));
$r = $p->aller('securite', ['action' => 'compte-supprimer', 'mdp_actuel' => $mdp, 'confirmation' => 'SUPPRIMER']);
$reste = [];
foreach ($db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('user_id', 'client_id', 'consultation_id')")->fetchAll(PDO::FETCH_NUM) as [$t, $col]) {
    $v = ['user_id' => $parti, 'client_id' => $cp, 'consultation_id' => $sp][$col];
    if ((int)$statut("SELECT COUNT(*) FROM `$t` WHERE `$col` = ?", [$v])) {
        $reste[] = "$t.$col";
    }
}
verifie('suppression : plus aucune donnée', $cp && $sp && !$statut("SELECT id FROM users WHERE id = ?", [$parti]) && !$reste, implode(', ', $reste));
verifie('suppression : bibliothèque commune inchangée, déconnecté', (int)$db->query("SELECT COUNT(*) FROM protocoles WHERE user_id IS NULL")->fetchColumn() === $communs
    && str_contains($r['vers'], 'login') && str_contains($p->aller('login')['corps'], 'sont supprimés'));

// --- Sauvegarde puis restauration à l'identique ---
$sommes = static function () use ($db): array {
    $s = [];
    foreach ($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (!in_array($t, SAUVEGARDE_SANS_CONTENU, true)) {
            $s[$t] = md5(serialize($db->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_NUM)));
        }
    }
    return $s;
};
$nom = sauvegardeCreer();
$avant = $sommes();
$zip = sauvegardeExporter($nom, 'phrase secrète de test');
$z = new ZipArchive();
$z->open($zip);
verifie('ZIP illisible sans la phrase', @$z->getFromName('import.sql') === false);
$z->setPassword('phrase secrète de test');
$sql = (string)$z->getFromName('import.sql');
$z->close();
unlink($zip);
verifie('sauvegarde complète', str_ends_with(trim($sql), '-- Fin de la sauvegarde'));
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (array_keys($avant) as $t) {
    $db->exec("DROP TABLE `$t`");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$tmp = sys_get_temp_dir() . '/restauration-' . getmypid();
mkdir("$tmp/config", 0700, true);
file_put_contents("$tmp/config/import.sql", $sql);
$log = dbImportIfNeeded($db, $tmp);
@rmdir("$tmp/config");
@rmdir($tmp);
$apres = $sommes();
verifie('restauration identique (' . count($avant) . ' tables)', $apres === $avant, implode(', ', array_keys(array_diff_assoc($avant, $apres))) . ' ' . implode(' ', $log));
$r = $admin->aller('admin-systeme', ['action' => 'sauvegarde-telecharger', 'nom' => $nom, 'phrase' => 'phrase secrète de test', 'phrase2' => 'phrase secrète de test']);
verifie('téléchargement par l\'administrateur', str_starts_with($r['corps'], 'PK'), $r['code'] . ' ' . $r['vers']);
verifie('téléchargement refusé à un praticien', $a->aller('dashboard', ['action' => 'sauvegarde-telecharger', 'nom' => $nom, 'phrase' => 'phrase secrète de test', 'phrase2' => 'phrase secrète de test'])['code'] === 302);
verifie('aucun export en clair laissé', !glob(sauvegardeDossier() . '/export-*'));
foreach (sauvegardeListe() as $s) {
    unlink($s['chemin']);
}

echo $ko ? "\n$ko échec(s) sur $n vérifications.\n" : "Tout est bon : $n vérifications.\n";
exit($ko ? 1 : 0);
