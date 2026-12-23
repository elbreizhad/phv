<?php
/**
 * Administration - Paiements : réglage général Stripe (Connect), commissions,
 * moyens de paiement autorisés, et état des praticiens.
 */
require_once __DIR__ . '/../data/paiements.php';

$db = getDB();
$cfg = payConfig();
$modes = payModes();
$schemaOk = true;
try {
    $praticiens = $db->query("SELECT u.id, u.prenom, u.nom, u.username, u.role, u.actif, p.modes, p.stripe_compte_test, p.stripe_compte_reel,
            p.stripe_pret, p.stripe_infos_ok, p.stripe_etat_mode, p.stripe_maj_at
        FROM users u LEFT JOIN praticien_paiements p ON p.user_id = u.id ORDER BY u.role = 'admin' DESC, u.nom, u.prenom")->fetchAll();
} catch (PDOException $e) {
    $schemaOk = false;
    $praticiens = [];
}
$webhookUrl = payUrlAbsolue('stripe-webhook');
$cleMode = payCle();
$libMode = $cfg['mode'] === 'reel' ? 'réel' : 'test';
?>

<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>Paiements par carte</h1>
        <p class="subtitle">Stripe Connect : chaque praticien encaisse sur son propre compte, la commission NaturoVisio est prélevée automatiquement</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$schemaOk): ?>
        <div class="alert alert-warning mb-2">La table des paiements n'est pas encore créée : lancez le déploiement (deux fois).</div>
    <?php endif; ?>

    <div class="card mb-2">
        <div class="card-header"><h3>État</h3></div>
        <div class="card-body">
            <?php
            $etat = !function_exists('curl_init') ? ['badge-danger', 'Indisponible : extension PHP cURL absente']
                : (!$cleMode ? ['badge-warning', 'Non configuré : aucune clé Stripe pour le mode ' . $libMode]
                : (!$cfg['actif'] ? ['badge-secondary', 'Désactivé (interrupteur général)']
                : (!in_array('stripe', $cfg['modes_autorises'], true) ? ['badge-secondary', 'Carte en ligne non proposée aux praticiens'] : ['badge-success', 'Actif'])));
            ?>
            <p style="margin:0"><span class="badge <?= $etat[0] ?>"><?= e($etat[1]) ?></span>
                <span class="badge <?= $cfg['mode'] === 'reel' ? 'badge-danger' : 'badge-info' ?>" style="margin-left:.35rem">Mode <?= e($libMode) ?></span>
                <?php if ($cleMode): ?><span class="text-sm text-muted" style="margin-left:.5rem">Clé : <code><?= e(payCleMasquee($cleMode)) ?></code></span><?php endif; ?></p>
            <p class="text-sm text-muted" style="margin:.5rem 0 0">Commission : <?= e(str_replace('.', ',', (string)$cfg['commission_site'])) ?> % sur les clients venus par le site, <?= e(str_replace('.', ',', (string)$cfg['commission_autres'])) ?> % sur les autres.
                Moyens proposés : <?= e(implode(', ', array_map(fn($m) => $modes[$m][0], $cfg['modes_autorises'])) ?: 'aucun') ?>.</p>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header"><h3>Réglage général Stripe</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= url('admin-paiements') ?>" autocomplete="off">
                <input type="hidden" name="action" value="admin-paiements-save">
                <input type="hidden" name="quoi" value="stripe">

                <label style="display:flex;gap:.5rem;align-items:center;margin-bottom:1rem;cursor:pointer">
                    <input type="checkbox" name="actif" value="1" <?= $cfg['actif'] ? 'checked' : '' ?> style="width:20px;height:20px">
                    <span><strong>Paiements en ligne activés</strong> — décocher coupe le paiement par carte pour tout le monde ; les autres moyens (virement, lien, cabinet) restent affichés.</span>
                </label>

                <div class="form-group">
                    <label class="form-label">Mode</label>
                    <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                        <input type="radio" name="mode" value="test" <?= $cfg['mode'] === 'test' ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                        <span><strong>Test</strong> : aucun vrai paiement. Cartes de test Stripe (4242 4242 4242 4242). Pour tout essayer sans risque.</span>
                    </label>
                    <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                        <input type="radio" name="mode" value="reel" <?= $cfg['mode'] === 'reel' ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                        <span><strong>Réel</strong> : vrais paiements. Les praticiens doivent refaire leur inscription Stripe en mode réel (les comptes de test ne sont pas repris).</span>
                    </label>
                </div>

                <?php foreach (['test' => 'test', 'reel' => 'live'] as $m => $suffixe): ?>
                <fieldset style="border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:1rem;margin-bottom:1rem">
                    <legend style="padding:0 .4rem;font-weight:600">Clés du mode <?= $m === 'reel' ? 'réel' : 'test' ?></legend>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Clé secrète</label>
                            <input type="password" name="cle_secrete_<?= $m ?>" class="form-control" autocomplete="new-password"
                                   placeholder="<?= $cfg['cle_secrete_' . $m] ? 'Enregistrée (' . e(payCleMasquee($cfg['cle_secrete_' . $m])) . ') — vide pour la garder' : 'sk_' . $suffixe . '_… ou rk_' . $suffixe . '_…' ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Clé publique</label>
                            <input type="text" name="cle_publique_<?= $m ?>" class="form-control" value="<?= e($cfg['cle_publique_' . $m]) ?>" placeholder="pk_<?= $suffixe ?>_…">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Secret du webhook</label>
                            <input type="password" name="webhook_<?= $m ?>" class="form-control" autocomplete="new-password"
                                   placeholder="<?= $cfg['webhook_' . $m] ? 'Enregistré — vide pour le garder' : 'whsec_…' ?>">
                        </div>
                    </div>
                </fieldset>
                <?php endforeach; ?>
                <p class="form-hint" style="margin-top:-.25rem">Clés à prendre dans le tableau de bord Stripe, rubrique Développeurs &gt; Clés API (activez d'abord <strong>Connect</strong>, type de plateforme « Marketplace / plateforme », comptes connectés « Standard »). Enregistrées dans config/paiements.php sur le serveur, jamais dans Git, jamais réaffichées en entier.</p>

                <div class="form-group">
                    <label class="form-label">Adresse du webhook à déclarer dans Stripe</label>
                    <input type="text" class="form-control" readonly value="<?= e($webhookUrl) ?>" onclick="this.select()" style="max-width:640px">
                    <p class="form-hint">Développeurs &gt; Webhooks &gt; Ajouter une destination : cochez <strong>« Comptes connectés »</strong> et les événements <code>account.updated</code>, <code>checkout.session.completed</code>, <code>charge.refunded</code>. Copiez ensuite le secret de signature (whsec_…) ci-dessus. Un webhook par mode.</p>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Commission sur les clients venus par naturovisio.fr (%)</label>
                        <input type="number" name="commission_site" class="form-control" min="0" max="50" step="0.1" value="<?= e((string)$cfg['commission_site']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Commission sur les autres clients du praticien (%)</label>
                        <input type="number" name="commission_autres" class="form-control" min="0" max="50" step="0.1" value="<?= e((string)$cfg['commission_autres']) ?>">
                    </div>
                </div>
                <p class="form-hint" style="margin-top:-.5rem">Prélevée automatiquement par Stripe sur chaque paiement par carte et versée sur votre compte. Elle est affichée aux praticiens. Les frais Stripe (≈ 1,5 % + 0,25 € par carte européenne) restent à la charge du praticien, sur son compte.</p>

                <div class="form-group">
                    <label class="form-label">Moyens de paiement que les praticiens peuvent proposer</label>
                    <?php foreach ($modes as $k => [$lib, $desc]): ?>
                        <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                            <input type="checkbox" name="modes_autorises[]" value="<?= e($k) ?>" <?= in_array($k, $cfg['modes_autorises'], true) ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                            <span><strong><?= e($lib) ?></strong> — <?= e($desc) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                    <button type="submit" class="btn btn-secondary" name="tester" value="1">Enregistrer et tester la clé du mode choisi</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($schemaOk): ?>
    <div class="card mb-2">
        <div class="card-header"><h3>Praticiens</h3></div>
        <div class="card-body" style="overflow-x:auto">
            <table class="table">
                <thead><tr><th>Praticien</th><th>Moyens proposés</th><th>Carte en ligne (mode <?= e($libMode) ?>)</th></tr></thead>
                <tbody>
                <?php foreach ($praticiens as $p):
                    $choisis = array_values(array_filter(explode(',', (string)$p['modes'])));
                    $compte = $p['stripe_compte_' . $cfg['mode']] ?? null;
                    $etatOk = $compte && $p['stripe_etat_mode'] === $cfg['mode'];
                    $st = !in_array('stripe', $choisis, true) ? ['badge-secondary', 'Non proposée']
                        : (!$compte ? ['badge-warning', 'Inscription Stripe non commencée']
                        : ($etatOk && $p['stripe_pret'] ? ['badge-success', 'Prêt à encaisser']
                        : ($etatOk && $p['stripe_infos_ok'] ? ['badge-warning', 'En vérification chez Stripe'] : ['badge-warning', 'Inscription Stripe à terminer'])));
                ?>
                    <tr>
                        <td><?= e(trim($p['prenom'] . ' ' . $p['nom']) ?: $p['username']) ?><?= !$p['actif'] ? ' <span class="badge badge-secondary">inactif</span>' : '' ?></td>
                        <td><?= e(implode(', ', array_map(fn($m) => $modes[$m][0] ?? $m, $choisis)) ?: '—') ?></td>
                        <td><span class="badge <?= $st[0] ?>"><?= e($st[1]) ?></span>
                            <?php if ($compte): ?><span class="text-sm text-muted" style="margin-left:.35rem"><code><?= e($compte) ?></code></span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
