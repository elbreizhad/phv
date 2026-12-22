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
    private array $cookies = [];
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
    'paiements', 'ma-page-publique', 'abonnement', 'parametres', 'securite', 'statistiques', 'aide'];
$admin = new Nav($base);
$admin->connecter('test_admin', $mdp);
$pagesAdmin = ['admin-users', "admin-user-edit&id={$ids['test_a']}", 'admin-systeme', 'admin-codes', 'admin-ia', 'admin-paiements', 'admin-abonnements', 'admin-emails', 'admin-fiches', 'admin-site'];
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
$visiteur = new Nav($base);
foreach (['dashboard', "client-view&id=$client", 'admin-systeme', 'consultation-beta-api', 'securite'] as $p) {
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
