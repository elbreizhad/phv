<?php
/**
 * Administration - Abonnements : création des comptes praticiens (page
 * d'inscription publique), formules et prix Stripe, essai gratuit, webhook
 * « Votre compte », et suivi des abonnements.
 */
require_once __DIR__ . '/../data/abonnements.php';

$db = getDB();
$cfg = aboConfig();
$pay = payConfig();
$mode = $pay['mode'];
$libMode = $mode === 'reel' ? 'réel' : 'test';
$formules = formulesListe();
$periodicites = aboPeriodicites();
$lienInscription = payUrlAbsolue('inscription');
$webhookUrl = payUrlAbsolue('stripe-webhook');

// Prix récurrents disponibles chez Stripe, pour chaque mode qui a une clé (choix dans une liste)
$prixStripe = ['test' => [], 'reel' => []];
$erreurPrix = ['test' => '', 'reel' => ''];
foreach (['test', 'reel'] as $m) {
    $cleM = $pay['cle_secrete_' . $m];
    if ($cleM === '') {
        continue;
    }
    try {
        $r = stripeAppel('GET', '/v1/prices', ['active' => 'true', 'type' => 'recurring', 'limit' => 100, 'expand' => ['data.product']], $cleM);
        foreach ((array)($r['data'] ?? []) as $p) {
            $produit = is_array($p['product'] ?? null) ? (string)($p['product']['name'] ?? '') : '';
            $interv = ($p['recurring']['interval'] ?? '') === 'year' ? 'an' : (($p['recurring']['interval'] ?? '') === 'month' ? 'mois' : (string)($p['recurring']['interval'] ?? ''));
            $prixStripe[$m][(string)$p['id']] = trim($produit . ' — ' . number_format(((int)($p['unit_amount'] ?? 0)) / 100, 2, ',', ' ') . ' ' . strtoupper((string)($p['currency'] ?? '')) . ' / ' . $interv);
        }
        asort($prixStripe[$m]);
    } catch (RuntimeException $e) {
        $erreurPrix[$m] = $e->getMessage();
    }
}

$schemaOk = true;
try {
    $suivi = $db->query("SELECT u.id, u.prenom, u.nom, u.username, u.email, u.actif, u.created_at, s.statut, s.source, s.formule AS abo_formule,
            s.periodicite, s.stripe_mode, s.stripe_client, s.stripe_statut, s.prochain_prelevement, s.fin_programmee, s.date_fin
        FROM users u LEFT JOIN subscriptions s ON s.user_id = u.id
        WHERE u.role != 'admin' ORDER BY u.created_at DESC, u.id DESC LIMIT 300")->fetchAll();
} catch (PDOException $e) {
    $schemaOk = false;
    $suivi = [];
}
$stats = ['essai' => 0, 'actif' => 0, 'retard' => 0, 'mensuel' => 0.0];
foreach ($suivi as $s) {
    if (($s['stripe_mode'] ?? '') !== $mode) {
        continue;
    }
    if ($s['stripe_statut'] === 'trialing') {
        $stats['essai']++;
    } elseif (in_array($s['stripe_statut'], ['active', 'past_due'], true)) {
        $stats['actif']++;
        if ($s['stripe_statut'] === 'past_due') {
            $stats['retard']++;
        }
        $m = aboMontant((string)$s['abo_formule'], (string)($s['periodicite'] ?: 'mensuel'));
        $stats['mensuel'] += $m ? ($s['periodicite'] === 'annuel' ? $m / 12 : $m) : 0;
    }
}
$dash = 'https://dashboard.stripe.com/' . ($mode === 'test' ? 'test/' : '');
?>

<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>Abonnements</h1>
        <p class="subtitle">Création des comptes praticiens, formules et prélèvements automatiques par Stripe</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$schemaOk): ?>
        <div class="alert alert-warning mb-2">Les colonnes des abonnements ne sont pas encore créées : lancez le déploiement.</div>
    <?php endif; ?>

    <div class="card mb-2">
        <div class="card-header"><h3>État</h3></div>
        <div class="card-body">
            <p style="margin:0">
                <span class="badge <?= $cfg['inscription_ouverte'] ? 'badge-success' : 'badge-secondary' ?>"><?= $cfg['inscription_ouverte'] ? 'Inscriptions ouvertes' : 'Inscriptions fermées' ?></span>
                <span class="badge <?= aboStripePret() ? 'badge-success' : 'badge-warning' ?>" style="margin-left:.35rem"><?= aboStripePret() ? 'Prélèvements Stripe prêts' : 'Prix Stripe non réglés' ?></span>
                <span class="badge <?= $mode === 'reel' ? 'badge-danger' : 'badge-info' ?>" style="margin-left:.35rem">Mode <?= e($libMode) ?></span>
                <?php if (!$cfg['webhook_compte_' . $mode]): ?><span class="badge badge-warning" style="margin-left:.35rem">Webhook « Votre compte » non réglé</span><?php endif; ?>
            </p>
            <p class="text-sm" style="margin:.75rem 0 0">
                <strong><?= (int)$stats['actif'] ?></strong> abonnement(s) payant(s)<?= $stats['retard'] ? ' dont <strong>' . (int)$stats['retard'] . '</strong> en retard de paiement' : '' ?>,
                <strong><?= (int)$stats['essai'] ?></strong> en essai gratuit —
                environ <strong><?= e(number_format($stats['mensuel'], 2, ',', ' ')) ?> €</strong> par mois (mode <?= e($libMode) ?>).
            </p>
            <div class="form-group" style="margin:.9rem 0 0">
                <label class="form-label">Lien de la page d'inscription</label>
                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <input type="text" class="form-control" readonly value="<?= e($lienInscription) ?>" onclick="this.select()" style="max-width:520px">
                    <a class="btn btn-secondary" href="<?= e($lienInscription) ?>" target="_blank" rel="noopener">Voir la page</a>
                </div>
                <p class="form-hint">Ajoutez <code>&amp;formule=pro</code> (ou essentiel, premium) pour présélectionner une formule. Les boutons de la page publique « Praticiens » y mènent.</p>
            </div>
        </div>
    </div>

    <form method="POST" action="<?= url('admin-abonnements') ?>" autocomplete="off">
        <input type="hidden" name="action" value="admin-abonnements-save">

        <div class="card mb-2">
            <div class="card-header"><h3>Création des comptes</h3></div>
            <div class="card-body">
                <label style="display:flex;gap:.5rem;align-items:flex-start;margin-bottom:1rem;cursor:pointer">
                    <input type="checkbox" name="inscription_ouverte" value="1" <?= $cfg['inscription_ouverte'] ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                    <span><strong>Inscriptions ouvertes</strong> — un praticien peut créer son compte seul depuis la page d'inscription. Fermées : la page invite à vous écrire, et vous créez les comptes dans « Praticiens ».</span>
                </label>

                <div class="form-group">
                    <label class="form-label">Formules proposées à l'inscription</label>
                    <?php foreach ($formules as $k => $lib): ?>
                        <label style="display:inline-flex;gap:.4rem;align-items:center;margin:.25rem 1.25rem .25rem 0;cursor:pointer">
                            <input type="checkbox" name="formules[]" value="<?= e($k) ?>" <?= in_array($k, $cfg['formules'], true) ? 'checked' : '' ?> style="width:18px;height:18px">
                            <?= e($lib) ?>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Formule mise en avant</label>
                        <select name="formule_conseillee" class="form-control">
                            <?php foreach ($formules as $k => $lib): ?>
                                <option value="<?= e($k) ?>" <?= $cfg['formule_conseillee'] === $k ? 'selected' : '' ?>><?= e($lib) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Paiement</label>
                        <?php foreach ($periodicites as $k => $lib): ?>
                            <label style="display:inline-flex;gap:.4rem;align-items:center;margin:.45rem 1.25rem 0 0;cursor:pointer">
                                <input type="checkbox" name="periodicites[]" value="<?= e($k) ?>" <?= in_array($k, $cfg['periodicites'], true) ? 'checked' : '' ?> style="width:18px;height:18px">
                                <?= e($lib) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Essai gratuit (jours, 0 = aucun)</label>
                        <input type="number" name="essai_jours" class="form-control" min="0" max="90" value="<?= (int)$cfg['essai_jours'] ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Pendant l'essai</label>
                    <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                        <input type="radio" name="carte_a_l_essai" value="1" <?= $cfg['carte_a_l_essai'] ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                        <span><strong>Carte demandée dès l'inscription</strong> : rien n'est prélevé pendant l'essai, le premier prélèvement a lieu à la fin, sauf résiliation. Moins d'inscriptions, mais beaucoup plus d'abonnés à la fin de l'essai.</span>
                    </label>
                    <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                        <input type="radio" name="carte_a_l_essai" value="0" <?= !$cfg['carte_a_l_essai'] ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                        <span><strong>Essai sans carte</strong> : le praticien ajoute sa carte avant la fin de l'essai (Stripe lui envoie un rappel si les e-mails clients sont activés) ; sans carte, l'abonnement s'arrête.</span>
                    </label>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Lien de vos conditions générales (https://…)</label>
                        <input type="url" name="url_conditions" class="form-control" value="<?= e($cfg['url_conditions']) ?>" placeholder="https://naturovisio.fr/conditions">
                        <p class="form-hint">À accepter pour créer un compte. Vide : la page « Conditions » du site est utilisée.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Message d'accueil (facultatif)</label>
                        <textarea name="message_accueil" class="form-control" rows="2" maxlength="600" placeholder="Ex. : Offre de lancement : 2 mois offerts avec le code LANCEMENT."><?= e($cfg['message_accueil']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header"><h3>Prix Stripe des formules</h3></div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin-top:0">Un produit par formule dans Stripe (Catalogue de produits), avec un prix récurrent mensuel et, si vous le proposez, annuel. Choisissez ici le prix correspondant à chaque case. Sans prix, la formule s'ouvre en essai gratuit seulement (pas de prélèvement).</p>

                <?php foreach (['test' => 'test', 'reel' => 'réel'] as $m => $libM): ?>
                <fieldset style="border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:1rem;margin-bottom:1rem">
                    <legend style="padding:0 .4rem;font-weight:600">Mode <?= e($libM) ?><?= $m === $mode ? ' (en cours)' : '' ?></legend>
                    <?php if ($erreurPrix[$m]): ?>
                        <div class="alert alert-warning">Impossible de lire vos prix du mode <?= e($libM) ?> chez Stripe (<?= e($erreurPrix[$m]) ?>). Collez les identifiants <code>price_…</code> à la main, ou donnez à la clé les autorisations <strong>Prices : Lecture</strong> et <strong>Products : Lecture</strong>.</div>
                    <?php elseif ($pay['cle_secrete_' . $m] === ''): ?>
                        <p class="text-sm text-muted">Aucune clé Stripe pour ce mode (Administration &gt; Paiements) : collez les identifiants <code>price_…</code> à la main.</p>
                    <?php endif; ?>
                    <div style="overflow-x:auto">
                    <table class="table" style="min-width:520px">
                        <thead><tr><th>Formule</th><?php foreach ($periodicites as $pk => $pl): ?><th><?= e($pl) ?></th><?php endforeach; ?></tr></thead>
                        <tbody>
                        <?php foreach ($formules as $fk => $fl): ?>
                            <tr>
                                <td><strong><?= e($fl) ?></strong></td>
                                <?php foreach ($periodicites as $pk => $pl):
                                    $val = $cfg['prix_' . $m][$fk][$pk];
                                    $nom = 'prix_' . $m . '[' . $fk . '][' . $pk . ']'; ?>
                                    <td>
                                        <?php if ($prixStripe[$m]): ?>
                                            <select name="<?= e($nom) ?>" class="form-control">
                                                <option value="">— aucun —</option>
                                                <?php foreach ($prixStripe[$m] as $pid => $plib): ?>
                                                    <option value="<?= e($pid) ?>" <?= $val === $pid ? 'selected' : '' ?>><?= e($plib) ?></option>
                                                <?php endforeach; ?>
                                                <?php if ($val !== '' && !isset($prixStripe[$m][$val])): ?><option value="<?= e($val) ?>" selected><?= e($val) ?> (introuvable)</option><?php endif; ?>
                                            </select>
                                        <?php else: ?>
                                            <input type="text" name="<?= e($nom) ?>" class="form-control" value="<?= e($val) ?>" placeholder="price_…" pattern="price_[A-Za-z0-9]+">
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                </fieldset>
                <?php endforeach; ?>
                <p class="form-hint">Pour que le praticien change lui-même de formule, ajoutez aussi ces produits dans Stripe : Paramètres &gt; Billing &gt; <strong>Portail client</strong> &gt; « Les clients peuvent changer d'offre ».</p>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header"><h3>Webhook « Votre compte »</h3></div>
            <div class="card-body">
                <p class="text-sm" style="margin-top:0">Les abonnements sont sur <strong>votre</strong> compte Stripe, pas sur ceux des praticiens : il faut un second webhook, distinct de celui des comptes connectés (Administration &gt; Paiements).</p>
                <ol class="text-sm" style="padding-left:1.2rem">
                    <li>Stripe &gt; Développeurs &gt; Webhooks &gt; <strong>Ajouter une destination</strong>, choisir <strong>« Votre compte »</strong>.</li>
                    <li>Événements : <code>checkout.session.completed</code>, <code>customer.subscription.created</code>, <code>customer.subscription.updated</code>, <code>customer.subscription.deleted</code>.</li>
                    <li>Adresse : <input type="text" class="form-control" readonly value="<?= e($webhookUrl) ?>" onclick="this.select()" style="display:inline-block;max-width:520px;margin-top:.3rem"></li>
                    <li>Copiez le secret de signature (<code>whsec_…</code>) ci-dessous.</li>
                </ol>
                <div class="form-row">
                    <?php foreach (['test' => 'test', 'reel' => 'réel'] as $m => $libM): ?>
                        <div class="form-group">
                            <label class="form-label">Secret du webhook — mode <?= e($libM) ?></label>
                            <input type="password" name="webhook_compte_<?= $m ?>" class="form-control" autocomplete="new-password"
                                   placeholder="<?= $cfg['webhook_compte_' . $m] ? 'Enregistré — vide pour le garder' : 'whsec_…' ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="d-flex gap-1 mb-2" style="flex-wrap:wrap">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>

    <?php if ($schemaOk): ?>
    <div class="card mb-2">
        <div class="card-header"><h3>Suivi des abonnements</h3></div>
        <div class="card-body" style="overflow-x:auto">
            <?php if (!$suivi): ?>
                <p class="text-muted" style="margin:0">Aucun praticien pour le moment.</p>
            <?php else: ?>
            <table class="table">
                <thead><tr><th>Praticien</th><th>Inscrit le</th><th>Formule</th><th>Statut</th><th>Prochaine échéance</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($suivi as $s):
                    $stripe = ($s['stripe_mode'] ?? '') === $mode && $s['stripe_statut'];
                    [$cls, $lib] = $stripe ? aboStatutStripe($s['stripe_statut']) : match ((string)$s['statut']) {
                        'essai' => ['badge-info', 'Essai (sans Stripe)'],
                        'actif' => ['badge-success', $s['source'] === 'grandfather' ? 'Actif (ancien compte)' : 'Actif (offert)'],
                        'expire' => ['badge-danger', 'Expiré'],
                        'annule' => ['badge-secondary', 'Annulé'],
                        default => ['badge-secondary', 'Aucun'],
                    };
                    $fNom = $formules[formuleDe((int)$s['id'])] ?? '—'; ?>
                    <tr>
                        <td><strong><?= e(trim($s['prenom'] . ' ' . $s['nom'])) ?></strong><br><span class="text-sm text-muted"><?= e((string)$s['email']) ?></span><?= (int)$s['actif'] === 0 ? ' <span class="badge badge-secondary">compte désactivé</span>' : '' ?></td>
                        <td class="text-sm"><?= $s['created_at'] ? e(formatDate(substr((string)$s['created_at'], 0, 10))) : '—' ?></td>
                        <td><?= e($fNom) ?><?= $stripe && $s['periodicite'] ? '<br><span class="text-sm text-muted">' . e($periodicites[$s['periodicite']] ?? '') . '</span>' : '' ?></td>
                        <td><span class="badge <?= $cls ?>"><?= e($lib) ?></span><?= $stripe && (int)$s['fin_programmee'] === 1 ? '<br><span class="text-sm text-muted">résiliation programmée</span>' : '' ?></td>
                        <td class="text-sm"><?= $stripe && $s['prochain_prelevement'] ? e(formatDate($s['prochain_prelevement'])) : (!$stripe && $s['date_fin'] ? 'fin le ' . e(formatDate($s['date_fin'])) : '—') ?></td>
                        <td class="text-sm" style="white-space:nowrap">
                            <a href="<?= url('admin-user-edit', ['id' => (int)$s['id']]) ?>">Fiche</a>
                            <?php if ($stripe && $s['stripe_client']): ?> · <a href="<?= e($dash . 'customers/' . rawurlencode($s['stripe_client'])) ?>" target="_blank" rel="noopener">Stripe</a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="form-hint">Remboursement, geste commercial, changement manuel : depuis la fiche client dans Stripe, l'app suit automatiquement. Pour offrir un accès sans paiement : « Praticiens » &gt; Offrir l'essai, ou un code d'essai.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
