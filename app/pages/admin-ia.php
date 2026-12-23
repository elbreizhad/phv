<?php
require_once __DIR__ . '/../data/fiches-import.php';
/**
 * Administration - IA (Claude, pack Premium) : réglages, accès des
 * praticiens et consommation.
 */
require_once __DIR__ . '/../data/transcription.php';

$db = getDB();
$cfg = iaConfig();
$cleOk = iaCle() !== null;
$phpOk = PHP_VERSION_ID >= 80100;
$euro = fn(float $usd) => ($usd > 0 && $usd * $cfg['taux_eur'] < 0.005) ? '< 0,01 €' : number_format($usd * $cfg['taux_eur'], 2, ',', ' ') . ' €';
$nb = fn($n) => number_format((int)$n, 0, ',', ' ');

$schemaOk = true;
try {
    try {
        $praticiens = $db->query("SELECT id, prenom, nom, username, role, actif, ia_premium, formule FROM users ORDER BY role = 'admin' DESC, nom, prenom")->fetchAll();
    } catch (PDOException $e) {
        $praticiens = $db->query("SELECT id, prenom, nom, username, role, actif, ia_premium, NULL AS formule FROM users ORDER BY role = 'admin' DESC, nom, prenom")->fetchAll();
    }
    // Crédits IA du mois utilisés (hors crédits achetés)
    $seancesIa = [];
    try {
        $stS = $db->prepare("SELECT user_id, SUM(credits) FROM ia_mouvements WHERE mois = ? AND source = 'quota' GROUP BY user_id");
        $stS->execute([date('Y-m')]);
        $seancesIa = array_map('intval', $stS->fetchAll(PDO::FETCH_KEY_PAIR));
    } catch (PDOException $e) {
    }
    $debutMois = date('Y-m-01 00:00:00');
    $st = $db->prepare("SELECT user_id, usage_type, modele, COUNT(*) n, SUM(tokens_entree) e, SUM(tokens_sortie) s
        FROM ia_journal WHERE created_at >= ? AND statut = 'ok' GROUP BY user_id, usage_type, modele");
    $st->execute([$debutMois]);
    $moisParUser = [];
    foreach ($st->fetchAll() as $r) {
        $u = &$moisParUser[(int)$r['user_id']];
        $u[$r['usage_type']] = ($u[$r['usage_type']] ?? 0) + (int)$r['n'];
        $u['cout'] = ($u['cout'] ?? 0) + iaCout((int)$r['e'], (int)$r['s'], $r['modele']);
        unset($u);
    }
    // Coût calculé modèle par modèle (chaque modèle a son tarif), puis regroupé par mois
    $parMois = [];
    foreach ($db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') mois, modele,
            SUM(usage_type = 'brouillon_phv' AND statut = 'ok') brouillons, SUM(usage_type = 'questions' AND statut = 'ok') questions,
            SUM(statut <> 'ok') echecs, SUM(tokens_entree) e, SUM(tokens_sortie) s
        FROM ia_journal WHERE created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 11 MONTH)
        GROUP BY mois, modele ORDER BY mois DESC")->fetchAll() as $r) {
        $m = &$parMois[$r['mois']];
        $m ??= ['mois' => $r['mois'], 'brouillons' => 0, 'questions' => 0, 'echecs' => 0, 'e' => 0, 's' => 0, 'usd' => 0.0];
        foreach (['brouillons', 'questions', 'echecs', 'e', 's'] as $k) {
            $m[$k] += (int)$r[$k];
        }
        $m['usd'] += iaCout((int)$r['e'], (int)$r['s'], $r['modele']);
        unset($m);
    }
    $derniers = $db->query("SELECT j.*, u.prenom, u.nom FROM ia_journal j JOIN users u ON u.id = j.user_id ORDER BY j.id DESC LIMIT 25")->fetchAll();
} catch (PDOException $e) {
    $schemaOk = false;
}
$libUsage = ['import_fiche' => 'Import de fiche PDF', 'import_fiche_long' => 'Import de fiche PDF (long)', 'brouillon_phv' => 'Brouillon PHV', 'questions' => 'Questions', 'correction' => 'Relecture transcription', 'synthese' => "Synthèse d'ouverture", 'suggestion_produits' => 'Suggestions de produits'];
$libStatut = ['ok' => ['Réussi', 'badge-success'], 'erreur' => ['Erreur', 'badge-danger'], 'refus' => ['Refusé', 'badge-warning'],
              'tronque' => ['Coupé', 'badge-warning'], 'limite' => ['Limite atteinte', 'badge-warning']];
?>

<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>IA</h1>
        <p class="subtitle">Claude (pack Premium) : questions pendant la séance et brouillon du PHV</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$schemaOk): ?>
        <div class="alert alert-warning mb-2">Les tables de l'IA ne sont pas encore créées : lancez le déploiement (deux fois).</div>
    <?php endif; ?>

    <div class="card mb-2">
        <div class="card-header"><h3>État</h3></div>
        <div class="card-body">
            <?php
            $etat = !$phpOk ? ['badge-danger', 'Indisponible : PHP ' . PHP_VERSION . ' sur le serveur (8.1 ou plus requis)']
                : (!$cleOk ? ['badge-warning', 'Non configurée : aucune clé API']
                : (!$cfg['active'] ? ['badge-secondary', 'Désactivée (interrupteur général)'] : ['badge-success', 'Active']));
            ?>
            <p style="margin:0"><span class="badge <?= $etat[0] ?>"><?= e($etat[1]) ?></span>
                <?php if ($cleOk): ?><span class="text-sm text-muted" style="margin-left:.5rem">Clé : <code><?= e(iaCleMasquee()) ?></code></span><?php endif; ?>
                <span class="text-sm text-muted" style="margin-left:.5rem">Questions : <?= e(iaModeleNom($cfg['modele_questions'])) ?> · Relecture : <?= e(iaModeleNom($cfg['modele_corrections'])) ?> · Brouillon : <?= e(iaModeleNom($cfg['modele_brouillon'])) ?></span></p>
            <p style="margin:.5rem 0 0">Transcription :
                <?php if ($cfg['transcription'] === 'voxtral'): ?>
                    <span class="badge <?= voxActif() ? 'badge-success' : 'badge-warning' ?>"><?= voxActif() ? 'Mistral Voxtral' : (voxCle() === null ? 'Voxtral choisi, mais aucune clé Mistral' : (!function_exists('curl_init') ? 'Voxtral : extension PHP curl absente' : 'Voxtral : IA désactivée')) ?></span>
                    <span class="text-sm text-muted" style="margin-left:.5rem"><?= e(voxModeles()[$cfg['modele_transcription']][0] ?? $cfg['modele_transcription']) ?></span>
                <?php else: ?>
                    <span class="badge badge-secondary">Navigateur (gratuit)</span>
                <?php endif; ?></p>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header"><h3>Réglages</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= url('admin-ia') ?>" autocomplete="off">
                <input type="hidden" name="action" value="admin-ia-save">
                <input type="hidden" name="quoi" value="reglages">

                <div class="form-group">
                    <label class="form-label">Clé API Anthropic</label>
                    <input type="password" name="cle" class="form-control" style="max-width:520px" autocomplete="new-password"
                           placeholder="<?= $cleOk ? 'Clé enregistrée — laisser vide pour la conserver' : 'sk-ant-…' ?>">
                    <p class="form-hint">À créer sur console.anthropic.com (rubrique API Keys). Elle est enregistrée sur le serveur dans config/ia.php (dossier fermé au web, jamais dans Git) et n'est plus jamais réaffichée en entier.</p>
                </div>

                <label class="form-check" style="display:flex;gap:.5rem;align-items:center;margin-bottom:1rem;cursor:pointer">
                    <input type="checkbox" name="active" value="1" <?= $cfg['active'] ? 'checked' : '' ?> style="width:20px;height:20px">
                    <span><strong>IA activée</strong> — décocher coupe l'IA pour tout le monde, sans supprimer la clé ni les accès.</span>
                </label>

                <?php
                // Estimation par appel : questions ≈ 4 000 tokens en entrée / 1 500 en sortie,
                // brouillon ≈ 6 000 / 5 000 (notes tapées) ; une heure de transcription ajoute ≈ 15 000 en entrée.
                $estim = fn(string $id, int $e, int $s) => number_format(iaCout($e, $s, $id) * $cfg['taux_eur'], $id === 'claude-haiku-5-5' ? 3 : 2, ',', ' ') . ' €';
                ?>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Modèle pour les questions à poser (en séance)</label>
                        <select name="modele_questions" class="form-control">
                            <?php foreach (iaModeles() as $id => [$nom]): ?>
                                <option value="<?= e($id) ?>" <?= $cfg['modele_questions'] === $id ? 'selected' : '' ?>><?= e($nom) ?> — ≈ <?= $estim($id, 4000, 1500) ?> par clic</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Ici la rapidité compte : Haiku répond en quelques secondes.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Modèle pour le brouillon du PHV</label>
                        <select name="modele_brouillon" class="form-control">
                            <?php foreach (iaModeles() as $id => [$nom]): ?>
                                <option value="<?= e($id) ?>" <?= $cfg['modele_brouillon'] === $id ? 'selected' : '' ?>><?= e($nom) ?> — ≈ <?= $estim($id, 6000, 5000) ?> par brouillon</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">La qualité de rédaction et la prudence comptent : Sonnet ou Opus.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Modèle pour importer une fiche PDF (documents courts)</label>
                        <select name="modele_import" class="form-control">
                            <?php foreach (iaModeles() as $id => [$nom]): ?>
                                <option value="<?= e($id) ?>" <?= $cfg['modele_import'] === $id ? 'selected' : '' ?>><?= e($nom) ?> — ≈ <?= $estim($id, 8500, 3000) ?> pour 2 pages</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Recopier une fiche dans les bonnes cases : Haiku suffit, les fiches importées sont relues par le praticien.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Modèle pour les PDF longs (au-delà du seuil)</label>
                        <select name="modele_import_long" class="form-control">
                            <?php foreach (iaModeles() as $id => [$nom]): ?>
                                <option value="<?= e($id) ?>" <?= $cfg['modele_import_long'] === $id ? 'selected' : '' ?>><?= e($nom) ?> — ≈ <?= $estim($id, 62500, 15000) ?> pour 20 pages</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Cours de plusieurs pages, scans, tableaux : Sonnet découpe et lit plus sûrement.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Seuil « PDF long » (pages)</label>
                        <input type="number" name="import_seuil_pages" class="form-control" min="1" max="<?= FI_PAGES_MAX ?>" value="<?= (int)$cfg['import_seuil_pages'] ?>">
                        <p class="form-hint">PDF de <?= FI_PAGES_MAX ?> pages au plus. L'import se paie en crédits IA (réglage plus bas).</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Modèle pour relire la transcription vocale</label>
                        <select name="modele_corrections" class="form-control">
                            <?php foreach (iaModeles() as $id => [$nom]): ?>
                                <option value="<?= e($id) ?>" <?= $cfg['modele_corrections'] === $id ? 'selected' : '' ?>><?= e($nom) ?> — ≈ <?= $estim($id, 5000, 600) ?> par relecture</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Corrige les noms de médicaments, plantes… mal reconnus, environ toutes les 40 s pendant la transcription. Haiku suffit.</p>
                    </div>
                </div>
                <table class="table table-editable mb-2" style="font-size:.85rem">
                    <thead><tr><th>Modèle</th><th>Tarif ($ / million de tokens, entrée / sortie)</th><th>Questions (par clic)</th><th>Relecture (1 h de transcription)</th><th>Brouillon (notes)</th><th>Brouillon (1 h de transcription)</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (iaModeles() as $id => [$nom, $pe, $ps, $repli, $desc]): ?>
                        <tr>
                            <td><strong><?= e($nom) ?></strong></td>
                            <td><?= e(rtrim(rtrim(number_format($pe, 2, ',', ''), '0'), ',')) ?> / <?= e(rtrim(rtrim(number_format($ps, 2, ',', ''), '0'), ',')) ?></td>
                            <td><?= $estim($id, 4000, 1500) ?></td>
                            <td><?= $estim($id, 5000 * 60, 600 * 60) ?></td>
                            <td><?= $estim($id, 6000, 5000) ?></td>
                            <td><?= $estim($id, 21000, 5000) ?></td>
                            <td class="text-muted"><?= e($desc) ?><?= $repli ? '' : ' Pas de repli automatique : un refus s\'affiche comme une erreur.' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="text-sm text-muted" style="margin-top:-.5rem">Estimations ; le coût réel de chaque appel s'affiche plus bas, dans « Consommation » et « Derniers appels ».</p>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Crédits IA par mois : Premium</label>
                        <input type="number" name="credits_mois" class="form-control" min="0" value="<?= (int)$cfg['credits_mois'] ?>">
                        <p class="form-hint">0 = illimité. Repartent le 1er du mois.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Crédits IA par mois : Pro</label>
                        <input type="number" name="credits_mois_pro" class="form-control" min="0" value="<?= (int)$cfg['credits_mois_pro'] ?>">
                        <p class="form-hint">0 = illimité.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Barème en crédits : séance · question bibliothèque · PHV préparé · langage simple</label>
                        <div class="d-flex gap-1">
                            <input type="number" name="cout_seance" class="form-control" min="0" value="<?= (int)$cfg['cout_seance'] ?>" aria-label="Crédits par séance avec l'IA" title="Séance avec l'IA (une fois par consultation)">
                            <input type="number" name="cout_biblio_question" class="form-control" min="0" value="<?= (int)$cfg['cout_biblio_question'] ?>" aria-label="Crédits par question à la bibliothèque" title="Question à la bibliothèque">
                            <input type="number" name="cout_biblio_phv" class="form-control" min="0" value="<?= (int)$cfg['cout_biblio_phv'] ?>" aria-label="Crédits par PHV préparé depuis les notes" title="PHV préparé depuis les notes">
                            <input type="number" name="cout_langage_simple" class="form-control" min="0" value="<?= (int)$cfg['cout_langage_simple'] ?>" aria-label="Crédits pour le langage simple" title="Langage simple">
                        </div>
                        <p class="form-hint">Une séance avec l'IA est débitée une seule fois par consultation et par mois. Les tokens réels restent suivis plus bas pour les coûts.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Import de document : pages par crédit</label>
                        <input type="number" name="import_pages_par_credit" class="form-control" min="1" max="40" value="<?= (int)$cfg['import_pages_par_credit'] ?>">
                        <p class="form-hint">Ex. 2 : un PDF de 10 pages coûte 5 crédits. Débité seulement si des fiches sont créées.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Crédit acheté à l'unité (€ TTC) et minimum par achat</label>
                        <div class="d-flex gap-1"><input type="number" name="credit_prix_eur" class="form-control" min="0" step="0.01" value="<?= e((string)$cfg['credit_prix_eur']) ?>" aria-label="Prix d'un crédit"><input type="number" name="credit_min_achat" class="form-control" min="1" value="<?= (int)$cfg['credit_min_achat'] ?>" aria-label="Minimum de crédits par achat"></div>
                        <p class="form-hint">Le praticien choisit la quantité (paiement Stripe, 0,50 € minimum). 0 € = pas de vente à l'unité.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Pack de crédits : nombre et prix (€ TTC)</label>
                        <div class="d-flex gap-1"><input type="number" name="credit_pack_credits" class="form-control" min="0" value="<?= (int)$cfg['credit_pack_credits'] ?>" aria-label="Nombre de crédits du pack"><input type="number" name="credit_pack_eur" class="form-control" min="0" step="0.5" value="<?= e((string)$cfg['credit_pack_eur']) ?>" aria-label="Prix du pack"></div>
                        <p class="form-hint">Les crédits achetés n'expirent pas. 0 = pas de pack.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Brouillons de PHV par praticien et par mois</label>
                        <input type="number" name="plafond_brouillons" class="form-control" min="0" value="<?= (int)$cfg['plafond_brouillons'] ?>">
                        <p class="form-hint">0 = illimité.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Suggestions de questions par praticien et par mois</label>
                        <input type="number" name="plafond_questions" class="form-control" min="0" value="<?= (int)$cfg['plafond_questions'] ?>">
                        <p class="form-hint">0 = illimité.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Taux de conversion $ → €</label>
                        <input type="number" name="taux_eur" class="form-control" min="0.1" max="5" step="0.01" value="<?= e((string)$cfg['taux_eur']) ?>">
                        <p class="form-hint">Anthropic facture en dollars ; sert à l'estimation en euros.</p>
                    </div>
                </div>
                <p class="text-sm text-muted">Les administrateurs ne sont pas soumis aux plafonds.</p>

                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                    <button type="submit" class="btn btn-secondary" name="tester" value="1">Enregistrer et tester la clé</button>
                </div>
            </form>
            <?php if ($cleOk): ?>
                <form method="POST" action="<?= url('admin-ia') ?>" style="margin-top:1rem" onsubmit="return confirm('Supprimer la clé API ? L\'IA sera coupée pour tout le monde.');">
                    <input type="hidden" name="action" value="admin-ia-save">
                    <input type="hidden" name="quoi" value="supprimer-cle">
                    <button type="submit" class="btn btn-outline btn-sm">Supprimer la clé</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-2" id="transcription">
        <div class="card-header"><h3>Transcription de la séance</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= url('admin-ia') ?>" autocomplete="off">
                <input type="hidden" name="action" value="admin-ia-save">
                <input type="hidden" name="quoi" value="transcription">

                <div class="form-group">
                    <label class="form-label">Qui transcrit la voix ?</label>
                    <?php foreach (voxFournisseurs() as $k => $lib): ?>
                        <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                            <input type="radio" name="transcription" value="<?= e($k) ?>" <?= $cfg['transcription'] === $k ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                            <span><?= e($lib) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <p class="form-hint">Avec Voxtral, c'est l'écran de la praticienne qui envoie le son : sa voix et celle du client (reçue par la visio) sur deux pistes séparées, ou le micro de la salle en cabinet. Seuls les passages parlés sont envoyés ; rien n'est conservé sur notre serveur. L'accord du client reste obligatoire.</p>
                </div>

                <div class="form-group">
                    <label class="form-label">Clé API Mistral</label>
                    <input type="password" name="cle_mistral" class="form-control" style="max-width:520px" autocomplete="new-password"
                           placeholder="<?= voxCle() ? 'Clé enregistrée (' . e(voxCleMasquee()) . ') — laisser vide pour la conserver' : 'Clé créée sur console.mistral.ai' ?>">
                    <p class="form-hint">À créer sur console.mistral.ai (rubrique API Keys). Enregistrée dans config/ia.php sur le serveur, jamais dans Git.</p>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Modèle de transcription</label>
                        <select name="modele_transcription" class="form-control">
                            <?php foreach (voxModeles() as $id => [$nom, $prix, $desc]): ?>
                                <option value="<?= e($id) ?>" <?= $cfg['modele_transcription'] === $id ? 'selected' : '' ?>><?= e($nom) ?> — <?= e(number_format($prix * 60 * $cfg['taux_eur'], 2, ',', ' ')) ?> € / heure d'audio</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint"><?php foreach (voxModeles() as [$nom, , $desc]): ?><?= e($nom) ?> : <?= e($desc) ?><br><?php endforeach; ?>
                            Une séance d'une heure en visio ≈ 1 à 2 h d'audio (deux voix, silences retirés), soit environ <?= e(number_format(0.0035 * 90 * $cfg['taux_eur'], 2, ',', ' ')) ?> € avec Mini.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Minutes d'audio par praticien et par mois</label>
                        <input type="number" name="plafond_minutes" class="form-control" min="0" value="<?= (int)$cfg['plafond_minutes'] ?>">
                        <p class="form-hint">0 = illimité. Repère : 30 séances d'une heure ≈ 2 700 min.</p>
                    </div>
                </div>

                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                    <button type="submit" class="btn btn-secondary" name="tester" value="1">Enregistrer et tester la clé Mistral</button>
                </div>
            </form>
            <p class="form-hint" style="margin-top:.75rem"><a href="<?= e(url('transcription-voxtral')) ?>" target="_blank" rel="noopener">🎙 Tester Voxtral avec votre micro</a> : vous parlez, le texte revient (fonctionne aussi sur téléphone, une fois connecté).</p>
            <?php if (voxCle()): ?>
                <form method="POST" action="<?= url('admin-ia') ?>" style="margin-top:1rem" onsubmit="return confirm('Supprimer la clé Mistral ? La transcription repassera par le navigateur.');">
                    <input type="hidden" name="action" value="admin-ia-save">
                    <input type="hidden" name="quoi" value="supprimer-cle-mistral">
                    <button type="submit" class="btn btn-outline btn-sm">Supprimer la clé Mistral</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($schemaOk): ?>
    <div class="card mb-2">
        <div class="card-header"><h3>Accès des praticiens</h3></div>
        <div class="card-body" style="padding:0">
            <form method="POST" action="<?= url('admin-ia') ?>">
                <input type="hidden" name="action" value="admin-ia-save">
                <input type="hidden" name="quoi" value="acces">
                <table class="table">
                    <thead><tr><th title="Cochée = formule Premium">Premium</th><th>Praticien</th><th>Formule</th><th title="Crédits du mois utilisés, sur ceux de la formule">Crédits IA ce mois</th><th>Brouillons ce mois</th><th>Questions ce mois</th><th>Coût ce mois</th></tr></thead>
                    <tbody>
                    <?php foreach ($praticiens as $p): $m = $moisParUser[(int)$p['id']] ?? []; $admin = $p['role'] === 'admin'; ?>
                        <tr>
                            <td>
                                <?php if ($admin): ?>
                                    <span class="badge badge-sage" title="Les administrateurs ont toujours accès">Toujours</span>
                                <?php else: ?>
                                    <input type="hidden" name="praticiens[]" value="<?= (int)$p['id'] ?>">
                                    <input type="checkbox" name="ia[]" value="<?= (int)$p['id'] ?>" <?= $p['ia_premium'] ? 'checked' : '' ?> style="width:20px;height:20px" aria-label="Accès IA pour <?= e($p['prenom'] . ' ' . $p['nom']) ?>">
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e($p['prenom'] . ' ' . $p['nom']) ?></strong> <span class="text-sm text-muted"><?= e($p['username']) ?><?= $admin ? ' · admin' : '' ?><?= $p['actif'] ? '' : ' · désactivé' ?></span></td>
                            <?php $fp = $admin || $p['ia_premium'] ? 'premium' : (($p['formule'] ?? '') === 'essentiel' ? 'essentiel' : 'pro');
                                $qp = $admin ? 0 : ($fp === 'premium' ? (int)$cfg['credits_mois'] : ($fp === 'pro' ? (int)$cfg['credits_mois_pro'] : 0));
                                $sp = $seancesIa[(int)$p['id']] ?? 0; ?>
                            <td><?= $admin ? 'Admin' : ['essentiel' => 'Essentiel', 'pro' => 'Pro', 'premium' => 'Premium'][$fp] ?></td>
                            <td<?= ($qp && $sp >= $qp) ? ' style="color:#9b1c1c;font-weight:600"' : (($qp && $qp - $sp <= max(10, (int)round($qp * 0.15))) ? ' style="color:#b45309;font-weight:600"' : '') ?>><?= $fp === 'essentiel' ? '—' : $nb($sp) . ($qp ? ' / ' . $qp : '') ?></td>
                            <td><?= $nb($m['brouillon_phv'] ?? 0) ?><?= (!$admin && $cfg['plafond_brouillons']) ? ' / ' . $cfg['plafond_brouillons'] : '' ?></td>
                            <td><?= $nb($m['questions'] ?? 0) ?><?= (!$admin && $cfg['plafond_questions']) ? ' / ' . $cfg['plafond_questions'] : '' ?></td>
                            <td><?= $euro($m['cout'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="padding:1rem 1.25rem"><button type="submit" class="btn btn-primary">Enregistrer les accès</button></div>
            </form>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header"><h3>Consommation par mois</h3></div>
        <div class="card-body" style="padding:0">
            <?php if (!$parMois): ?>
                <p class="text-muted" style="padding:1rem 1.25rem;margin:0">Aucune utilisation pour l'instant.</p>
            <?php else: ?>
            <table class="table">
                <thead><tr><th>Mois</th><th>Brouillons</th><th>Questions</th><th>Échecs</th><th>Tokens (entrée / sortie)</th><th>Coût estimé</th></tr></thead>
                <tbody>
                <?php foreach ($parMois as $r): $usd = $r['usd']; ?>
                    <tr>
                        <td><?= e(date('m/Y', strtotime($r['mois'] . '-01'))) ?></td>
                        <td><?= $nb($r['brouillons']) ?></td>
                        <td><?= $nb($r['questions']) ?></td>
                        <td><?= $nb($r['echecs']) ?></td>
                        <td class="text-sm"><?= $nb($r['e']) ?> / <?= $nb($r['s']) ?></td>
                        <td><strong><?= $euro($usd) ?></strong> <span class="text-sm text-muted">(<?= number_format($usd, 2, ',', ' ') ?> $)</span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="text-sm text-muted" style="padding:0 1.25rem 1rem;margin:0">Estimation d'après le tarif public de chaque modèle utilisé. Le montant exact figure sur console.anthropic.com.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Derniers appels</h3></div>
        <div class="card-body" style="padding:0">
            <?php if (!$derniers): ?>
                <p class="text-muted" style="padding:1rem 1.25rem;margin:0">Aucun appel pour l'instant.</p>
            <?php else: ?>
            <table class="table">
                <thead><tr><th>Date</th><th>Praticien</th><th>Usage</th><th>Modèle</th><th>Statut</th><th>Coût</th></tr></thead>
                <tbody>
                <?php foreach ($derniers as $r): $s = $libStatut[$r['statut']] ?? [$r['statut'], 'badge-secondary']; ?>
                    <tr>
                        <td class="text-sm"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
                        <td><?= e($r['prenom'] . ' ' . $r['nom']) ?></td>
                        <td><?= e($libUsage[$r['usage_type']] ?? $r['usage_type']) ?></td>
                        <td class="text-sm"><?= e(iaModeleNom($r['modele'])) ?></td>
                        <td><span class="badge <?= $s[1] ?>"><?= e($s[0]) ?></span></td>
                        <td class="text-sm"><?= $euro(iaCout((int)$r['tokens_entree'], (int)$r['tokens_sortie'], $r['modele'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
