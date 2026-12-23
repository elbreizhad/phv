<?php
/**
 * Administration - IA : une liste (état de chaque réglage) et de petites
 * rubriques &rub=…, qui n'enregistrent chacune que leurs propres champs
 * (voir pages/actions/admin-ia-save.php).
 */
require_once __DIR__ . '/../data/fiches-import.php';
require_once __DIR__ . '/../data/transcription.php';

$db = getDB();
$cfg = iaConfig();
$rubriques = ['cle' => 'Clé Claude', 'modeles' => 'Modèles', 'transcription' => 'Transcription', 'credits' => 'Crédits', 'limites' => 'Limites et taux de change',
    'acces' => 'Accès des praticiens', 'conso' => 'Consommation', 'appels' => 'Derniers appels'];
$rub = (string)getGet('rub');
$rub = isset($rubriques[$rub]) ? $rub : '';
$cleOk = iaCle() !== null;
$euro = fn(float $usd) => ($usd > 0 && $usd * $cfg['taux_eur'] < 0.005) ? '< 0,01 €' : number_format($usd * $cfg['taux_eur'], 2, ',', ' ') . ' €';
$nb = fn($n) => number_format((int)$n, 0, ',', ' ');
$pl = fn(int $n, string $mot) => $nb($n) . ' ' . $mot . ($n > 1 ? 's' : '');

$schemaOk = true;
$praticiens = $moisParUser = $creditsMois = $parMois = $derniers = [];
$nbPremium = 0;
try {
    if ($rub === '' || $rub === 'acces') {
        $st = $db->prepare("SELECT user_id, usage_type, modele, COUNT(*) n, SUM(tokens_entree) e, SUM(tokens_sortie) s
            FROM ia_journal WHERE created_at >= ? AND statut = 'ok' GROUP BY user_id, usage_type, modele");
        $st->execute([date('Y-m-01 00:00:00')]);
        foreach ($st->fetchAll() as $r) {
            $u = &$moisParUser[(int)$r['user_id']];
            $u[$r['usage_type']] = ($u[$r['usage_type']] ?? 0) + (int)$r['n'];
            $u['cout'] = ($u['cout'] ?? 0) + iaCout((int)$r['e'], (int)$r['s'], $r['modele']);
            unset($u);
        }
        $nbPremium = (int)$db->query("SELECT COUNT(*) FROM users WHERE ia_premium = 1 AND role <> 'admin' AND actif = 1")->fetchColumn();
    }
    if ($rub === 'acces') {
        $praticiens = $db->query("SELECT * FROM users ORDER BY role = 'admin' DESC, nom, prenom")->fetchAll();
        try { // crédits du mois utilisés (hors crédits achetés)
            $st = $db->prepare("SELECT user_id, SUM(credits) FROM ia_mouvements WHERE mois = ? AND source = 'quota' GROUP BY user_id");
            $st->execute([date('Y-m')]);
            $creditsMois = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
        } catch (PDOException $e) {
        }
    }
    if ($rub === 'conso') {
        // Coût calculé modèle par modèle (chaque modèle a son tarif), puis regroupé par mois
        foreach ($db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') mois, modele,
                SUM(usage_type = 'brouillon_phv' AND statut = 'ok') brouillons, SUM(usage_type = 'questions' AND statut = 'ok') questions,
                SUM(statut <> 'ok') echecs, SUM(tokens_entree) e, SUM(tokens_sortie) s
            FROM ia_journal WHERE created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 11 MONTH)
            GROUP BY mois, modele ORDER BY mois DESC")->fetchAll() as $r) {
            $m = &$parMois[$r['mois']];
            $m ??= ['brouillons' => 0, 'questions' => 0, 'echecs' => 0, 'e' => 0, 's' => 0, 'usd' => 0.0];
            foreach (['brouillons', 'questions', 'echecs', 'e', 's'] as $k) {
                $m[$k] += (int)$r[$k];
            }
            $m['usd'] += iaCout((int)$r['e'], (int)$r['s'], $r['modele']);
            unset($m);
        }
    }
    if ($rub === 'appels') {
        $derniers = $db->query("SELECT j.*, u.prenom, u.nom FROM ia_journal j JOIN users u ON u.id = j.user_id ORDER BY j.id DESC LIMIT 25")->fetchAll();
    }
} catch (PDOException $e) {
    $schemaOk = false;
}

if ($rub === ''):
    $coutMois = array_sum(array_column($moisParUser, 'cout'));
    $nomCourt = fn(string $id) => preg_replace('/^Claude (\w+).*/', '$1', iaModeleNom($id));
    $voxAlerte = $cfg['transcription'] === 'voxtral' && voxCle() === null;
?>
<div class="ios">
    <?= adminRetour() ?>
    <h1>IA</h1>
    <?php if (!$schemaOk): ?><div class="alert alert-warning mb-2">Les tables de l'IA ne sont pas encore créées : lancez le déploiement (deux fois).</div><?php endif; ?>
    <?php if (PHP_VERSION_ID < 80100): ?><div class="alert alert-warning mb-2">IA indisponible : le serveur utilise PHP <?= e(PHP_VERSION) ?>, il faut 8.1 ou plus.</div><?php endif; ?>

    <form method="POST" action="<?= url('admin-ia') ?>" data-inter>
        <input type="hidden" name="action" value="admin-ia-save"><input type="hidden" name="quoi" value="active">
        <div class="ios-groupe">
            <?= reglagesInter('ia', '#6b4a9b', 'IA activée', 'active', $cfg['active']) ?>
            <?= reglagesLigne('securite', '#5c6553', 'Clé Claude', $cleOk ? 'Enregistrée' : 'À ajouter', url('admin-ia', ['rub' => 'cle']), !$cleOk) ?>
        </div>
        <p class="ios-note" role="status">Couper l'IA la coupe pour tout le monde, sans effacer la clé ni les accès.</p>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></noscript>
    </form>

    <h2>Réglages</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('services', '#4a6741', 'Modèles', implode(', ', array_unique([$nomCourt($cfg['modele_questions']), $nomCourt($cfg['modele_brouillon'])])), url('admin-ia', ['rub' => 'modeles'])) ?>
        <?= reglagesLigne('tchat', '#4a7a9b', 'Transcription', $voxAlerte ? 'Clé à ajouter' : ($cfg['transcription'] === 'voxtral' ? 'Voxtral' : 'Navigateur'), url('admin-ia', ['rub' => 'transcription']), $voxAlerte) ?>
        <?= reglagesLigne('abo', '#b8863b', 'Crédits', $cfg['credits_mois'] ? $nb($cfg['credits_mois']) . ' par mois' : 'Illimités', url('admin-ia', ['rub' => 'credits'])) ?>
        <?= reglagesLigne('attente', '#b54a3a', 'Limites', $cfg['plafond_brouillons'] || $cfg['plafond_questions'] ? 'Réglées' : 'Aucune', url('admin-ia', ['rub' => 'limites'])) ?>
    </div>

    <h2>Suivi</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('praticiens', '#4a6741', 'Accès des praticiens', $nbPremium . ' Premium', url('admin-ia', ['rub' => 'acces'])) ?>
        <?= reglagesLigne('stats', '#c4704b', 'Consommation', $euro($coutMois) . ' ce mois', url('admin-ia', ['rub' => 'conso'])) ?>
        <?= reglagesLigne('suivi', '#5c6553', 'Derniers appels', '', url('admin-ia', ['rub' => 'appels'])) ?>
    </div>
</div>
<?php else: ?>
<div class="ios">
    <?= reglagesLienRetour(url('admin-ia'), 'IA') ?>
    <h1><?= e($rubriques[$rub]) ?></h1>
    <?php if (!$schemaOk): ?><div class="alert alert-warning mb-2">Les tables de l'IA ne sont pas encore créées : lancez le déploiement (deux fois).</div><?php endif; ?>

<?php if (in_array($rub, ['cle', 'modeles', 'transcription', 'credits', 'limites', 'acces'], true)): ?>
    <form method="POST" action="<?= url('admin-ia', ['rub' => $rub]) ?>" autocomplete="off">
        <input type="hidden" name="action" value="admin-ia-save">
        <input type="hidden" name="quoi" value="<?= $rub ?>">

    <?php if ($rub === 'cle'): ?>
        <div class="ios-groupe">
            <?php if ($cleOk): ?><div class="ios-ligne"><span class="ios-nom">Clé enregistrée</span><span class="ios-val"><?= e(iaCleMasquee()) ?></span></div><?php endif; ?>
            <?= reglagesChamp('cle', $cleOk ? 'Nouvelle clé' : 'Clé', '', 'autocomplete="new-password" placeholder="' . ($cleOk ? 'Vide : garder l\'actuelle' : 'sk-ant-…') . '"', 'password') ?>
        </div>
        <p class="ios-note">À créer sur console.anthropic.com, rubrique API Keys. Elle reste sur le serveur et n'est plus jamais affichée en entier.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok" name="tester" value="1">Enregistrer et tester</button>

    <?php elseif ($rub === 'modeles'):
        // Estimations par appel, en tokens (entrée, sortie)
        $estim = fn(string $id, int $e, int $s) => number_format(iaCout($e, $s, $id) * $cfg['taux_eur'], $id === 'claude-haiku-5-5' ? 3 : 2, ',', ' ') . ' €';
        $choix = function (string $cle, string $titre, int $e, int $s, string $par) use ($cfg, $estim) {
            $o = [];
            foreach (iaModeles() as $id => [$nom]) {
                $o[$id] = $nom . ' · ≈ ' . $estim($id, $e, $s) . ' ' . $par;
            }
            return reglagesListe($cle, $titre, $o, $cfg[$cle]);
        }; ?>
        <h2>En séance</h2>
        <div class="ios-groupe">
            <?= $choix('modele_questions', 'Questions à poser', 4000, 1500, 'par clic') ?>
            <?= $choix('modele_corrections', 'Relecture de la transcription', 5000, 600, 'par relecture') ?>
        </div>
        <p class="ios-note">La rapidité compte : Haiku répond en quelques secondes.</p>
        <h2>Rédaction</h2>
        <div class="ios-groupe"><?= $choix('modele_brouillon', 'Brouillon du PHV', 6000, 5000, 'par brouillon') ?></div>
        <p class="ios-note">La qualité et la prudence comptent : Sonnet ou Opus.</p>
        <h2>Import de fiches PDF</h2>
        <div class="ios-groupe">
            <?= $choix('modele_import', 'Documents courts', 8500, 3000, 'pour 2 pages') ?>
            <?= $choix('modele_import_long', 'Documents longs', 62500, 15000, 'pour 20 pages') ?>
            <?= reglagesChamp('import_seuil_pages', 'Long au-delà de (pages)', (string)$cfg['import_seuil_pages'], 'min="1" max="' . FI_PAGES_MAX . '"', 'number') ?>
        </div>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>
        <details class="card"><summary class="card-body" style="cursor:pointer;font-weight:600">Comparer les modèles</summary>
            <div style="overflow-x:auto"><table class="table">
                <thead><tr><th>Modèle</th><th>Tarif ($ par million de tokens)</th><th>Relecture (1 h)</th><th>Brouillon (1 h)</th><th>À savoir</th></tr></thead>
                <tbody>
                <?php foreach (iaModeles() as $id => [$nom, $pe, $ps, $repli, $desc]): ?>
                    <tr><td><strong><?= e($nom) ?></strong></td>
                        <td><?= e(str_replace('.', ',', $pe . ' / ' . $ps)) ?></td>
                        <td><?= $estim($id, 5000 * 60, 600 * 60) ?></td><td><?= $estim($id, 21000, 5000) ?></td>
                        <td class="text-sm text-muted"><?= e($desc) ?><?= $repli ? '' : ' Pas de repli automatique : un refus s\'affiche comme une erreur.' ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="text-sm text-muted" style="padding:.5rem 1.25rem 1rem;margin:0">Estimations. Le coût réel est dans « Consommation ».</p>
        </details>

    <?php elseif ($rub === 'transcription'): ?>
        <h2>Qui transcrit la voix ?</h2>
        <div class="ios-groupe">
            <?= reglagesCoche('radio', 'transcription', 'navigateur', 'Navigateur', "Gratuit. Dépend de l'appareil de chacun : dictée sur iPhone, micro partagé avec la visio…", $cfg['transcription'] === 'navigateur') ?>
            <?= reglagesCoche('radio', 'transcription', 'voxtral', 'Mistral Voxtral', 'Payant à la minute. Rien à régler chez le client, voix séparées, meilleure qualité.', $cfg['transcription'] === 'voxtral') ?>
        </div>
        <p class="ios-note">Avec Voxtral, seuls les passages parlés sont envoyés et rien n'est gardé sur notre serveur. L'accord du client reste obligatoire.</p>
        <h2>Voxtral</h2>
        <div class="ios-groupe">
            <?php if (voxCle()): ?><div class="ios-ligne"><span class="ios-nom">Clé enregistrée</span><span class="ios-val"><?= e(voxCleMasquee()) ?></span></div><?php endif; ?>
            <?= reglagesChamp('cle_mistral', voxCle() ? 'Nouvelle clé' : 'Clé Mistral', '', 'autocomplete="new-password" placeholder="' . (voxCle() ? 'Vide : garder l\'actuelle' : 'Créée sur console.mistral.ai') . '"', 'password') ?>
            <?php $o = [];
            foreach (voxModeles() as $id => [$nom, $prix]) {
                $o[$id] = $nom . ' · ' . number_format($prix * 60 * $cfg['taux_eur'], 2, ',', ' ') . ' € par heure';
            } ?>
            <?= reglagesListe('modele_transcription', 'Modèle', $o, $cfg['modele_transcription']) ?>
            <?= reglagesChamp('plafond_minutes', 'Minutes par mois', (string)$cfg['plafond_minutes'], 'min="0"', 'number') ?>
        </div>
        <p class="ios-note">Minutes d'audio par praticien, 0 = sans limite. 30 séances d'une heure font environ 2 700 minutes. Une séance en visio coûte environ <?= e(number_format(0.0035 * 90 * $cfg['taux_eur'], 2, ',', ' ')) ?> €.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok" style="margin-bottom:.7rem">Enregistrer</button>
        <button type="submit" class="btn btn-outline btn-lg ios-ok" name="tester" value="1">Enregistrer et tester la clé</button>

    <?php elseif ($rub === 'credits'): ?>
        <h2>Compris chaque mois</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('credits_mois', 'Formule Premium', (string)$cfg['credits_mois'], 'min="0"', 'number') ?>
            <?= reglagesChamp('credits_mois_pro', 'Formule Pro', (string)$cfg['credits_mois_pro'], 'min="0"', 'number') ?>
        </div>
        <p class="ios-note">0 = illimité. Remis à neuf le 1er du mois.</p>
        <h2>Coût de chaque action, en crédits</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('cout_seance', 'Séance avec l\'IA', (string)$cfg['cout_seance'], 'min="0"', 'number') ?>
            <?= reglagesChamp('cout_biblio_question', 'Question à la bibliothèque', (string)$cfg['cout_biblio_question'], 'min="0"', 'number') ?>
            <?= reglagesChamp('cout_biblio_phv', 'PHV préparé', (string)$cfg['cout_biblio_phv'], 'min="0"', 'number') ?>
            <?= reglagesChamp('cout_langage_simple', 'Langage simple', (string)$cfg['cout_langage_simple'], 'min="0"', 'number') ?>
            <?= reglagesChamp('cout_reservation', 'Réservation en ligne', (string)$cfg['cout_reservation'], 'min="0"', 'number') ?>
            <?= reglagesChamp('import_pages_par_credit', 'Import PDF : pages par crédit', (string)$cfg['import_pages_par_credit'], 'min="1" max="40"', 'number') ?>
        </div>
        <p class="ios-note">Une séance est débitée une seule fois par consultation et par mois. Un import n'est débité que si des fiches sont créées.</p>
        <h2>Crédits en plus</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('credit_prix_eur', 'Prix d\'un crédit (€ TTC)', (string)$cfg['credit_prix_eur'], 'min="0" step="0.01"', 'number') ?>
            <?= reglagesChamp('credit_min_achat', 'Minimum par achat', (string)$cfg['credit_min_achat'], 'min="1"', 'number') ?>
            <?= reglagesChamp('credit_pack_credits', 'Crédits du pack', (string)$cfg['credit_pack_credits'], 'min="0"', 'number') ?>
            <?= reglagesChamp('credit_pack_eur', 'Prix du pack (€ TTC)', (string)$cfg['credit_pack_eur'], 'min="0" step="0.5"', 'number') ?>
        </div>
        <p class="ios-note">Ils n'expirent pas. Prix à 0 : pas de vente à l'unité ; pack à 0 : pas de pack. Stripe demande au moins 0,50 € par achat.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>

    <?php elseif ($rub === 'limites'): ?>
        <h2>Par praticien et par mois</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('plafond_brouillons', 'Brouillons de PHV', (string)$cfg['plafond_brouillons'], 'min="0"', 'number') ?>
            <?= reglagesChamp('plafond_questions', 'Suggestions de questions', (string)$cfg['plafond_questions'], 'min="0"', 'number') ?>
        </div>
        <p class="ios-note">0 = sans limite. Les administrateurs ne sont pas limités.</p>
        <h2>Conversion</h2>
        <div class="ios-groupe"><?= reglagesChamp('taux_eur', '1 dollar en euros', (string)$cfg['taux_eur'], 'min="0.1" max="5" step="0.01"', 'number') ?></div>
        <p class="ios-note">Anthropic facture en dollars ; ce taux sert à vos estimations.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>

    <?php elseif ($schemaOk): ?>
        <div class="ios-groupe">
        <?php foreach ($praticiens as $p):
            $id = (int)$p['id'];
            $m = $moisParUser[$id] ?? [];
            $admin = $p['role'] === 'admin';
            $fp = $admin || $p['ia_premium'] ? 'premium' : (($p['formule'] ?? '') === 'essentiel' ? 'essentiel' : 'pro');
            $quota = $admin || $fp === 'essentiel' ? 0 : (int)$cfg[$fp === 'premium' ? 'credits_mois' : 'credits_mois_pro'];
            $pris = $creditsMois[$id] ?? 0;
            $fini = $quota && $quota - $pris <= max(10, (int)round($quota * 0.15));
            $nom = trim($p['prenom'] . ' ' . $p['nom']) ?: $p['username']; ?>
            <label class="ios-ligne"><span class="ios-nom"><?= e($nom) ?>
                <small><?= $admin ? 'Administrateur' : ucfirst($fp) ?><?= $p['actif'] ? '' : ' · désactivé' ?><?php if ($fp !== 'essentiel'): ?> · <span<?= $fini ? ' class="ios-alerte"' : '' ?>><?= $nb($pris) . ($quota ? ' / ' . $nb($quota) : '') ?> crédits</span><?php endif; ?></small>
                <small><?= $pl((int)($m['brouillon_phv'] ?? 0), 'brouillon') ?>, <?= $pl((int)($m['questions'] ?? 0), 'question') ?> · <?= $euro($m['cout'] ?? 0) ?></small></span>
                <?php if ($admin): ?><span class="ios-val">Toujours</span><?php else: ?>
                <input type="hidden" name="praticiens[]" value="<?= $id ?>">
                <input type="checkbox" role="switch" class="ios-inter" name="ia[]" value="<?= $id ?>"<?= $p['ia_premium'] ? ' checked' : '' ?> aria-label="Premium pour <?= e($nom) ?>"><?php endif; ?></label>
        <?php endforeach; ?>
        </div>
        <p class="ios-note">Interrupteur allumé : formule Premium. Chiffres du mois en cours.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer les accès</button>
    <?php endif; ?>
    </form>

    <?php if ($rub === 'transcription'): ?>
    <div class="ios-groupe"><a class="ios-ligne ios-action" href="<?= e(url('transcription-voxtral')) ?>" target="_blank" rel="noopener">Essayer Voxtral avec mon micro</a></div>
    <?php endif; ?>
    <?php if (($rub === 'cle' && $cleOk) || ($rub === 'transcription' && voxCle())): $mi = $rub !== 'cle'; ?>
    <form method="POST" action="<?= url('admin-ia', ['rub' => $rub]) ?>" onsubmit="return confirm('<?= $mi ? 'Supprimer la clé Mistral ? La transcription repassera par le navigateur.' : 'Supprimer la clé ? L\\\'IA sera coupée pour tout le monde.' ?>');">
        <input type="hidden" name="action" value="admin-ia-save"><input type="hidden" name="quoi" value="<?= $mi ? 'supprimer-cle-mistral' : 'supprimer-cle' ?>">
        <div class="ios-groupe"><button type="submit" class="ios-ligne ios-action ios-rouge">Supprimer la clé<?= $mi ? ' Mistral' : '' ?></button></div>
    </form>
    <?php endif; ?>

<?php elseif ($rub === 'conso'): ?>
    <div class="ios-groupe">
        <?php foreach ($parMois as $mois => $r): ?>
        <div class="ios-ligne"><span class="ios-nom"><?= e(date('m/Y', strtotime($mois . '-01'))) ?>
            <small><?= $pl($r['brouillons'], 'brouillon') ?>, <?= $pl($r['questions'], 'question') ?><?= $r['echecs'] ? ', ' . $pl($r['echecs'], 'échec') : '' ?></small>
            <small><?= $nb($r['e']) ?> tokens lus, <?= $nb($r['s']) ?> écrits</small></span>
            <span class="ios-val"><?= $euro($r['usd']) ?> (<?= number_format($r['usd'], 2, ',', ' ') ?> $)</span></div>
        <?php endforeach; ?>
        <?php if (!$parMois): ?><div class="ios-ligne"><span class="ios-nom text-muted">Aucune utilisation pour l'instant.</span></div><?php endif; ?>
    </div>
    <p class="ios-note">Estimation au tarif public de chaque modèle. Le montant exact est sur console.anthropic.com.</p>

<?php else:
    $libUsage = ['import_fiche' => 'Import de fiche PDF', 'import_fiche_long' => 'Import de fiche PDF (long)', 'brouillon_phv' => 'Brouillon PHV', 'questions' => 'Questions', 'correction' => 'Relecture transcription', 'synthese' => "Synthèse d'ouverture", 'suggestion_produits' => 'Suggestions de produits'];
    $libStatut = ['erreur' => 'Erreur', 'refus' => 'Refusé', 'tronque' => 'Coupé', 'limite' => 'Limite atteinte']; ?>
    <div class="ios-groupe">
        <?php foreach ($derniers as $r): $ok = $r['statut'] === 'ok'; ?>
        <div class="ios-ligne"><span class="ios-nom"><?= e($libUsage[$r['usage_type']] ?? $r['usage_type']) ?>
            <small><?= e(date('d/m/Y H:i', strtotime($r['created_at'])) . ' · ' . trim($r['prenom'] . ' ' . $r['nom'])) ?></small>
            <small><?= e(iaModeleNom($r['modele'])) ?><?= $ok ? '' : ' · ' . $euro(iaCout((int)$r['tokens_entree'], (int)$r['tokens_sortie'], $r['modele'])) ?></small></span>
            <span class="ios-val<?= $ok ? '' : ' ios-alerte' ?>"><?= $ok ? $euro(iaCout((int)$r['tokens_entree'], (int)$r['tokens_sortie'], $r['modele'])) : e($libStatut[$r['statut']] ?? $r['statut']) ?></span></div>
        <?php endforeach; ?>
        <?php if (!$derniers): ?><div class="ios-ligne"><span class="ios-nom text-muted">Aucun appel pour l'instant.</span></div><?php endif; ?>
    </div>
<?php endif; ?>
</div>
<?php endif; ?>
