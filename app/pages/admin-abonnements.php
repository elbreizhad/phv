<?php
/**
 * Administration - Abonnements : une liste (état de chaque réglage) et de
 * petites rubriques &rub=…, qui n'enregistrent chacune que leurs propres
 * champs (voir pages/actions/admin-abonnements-save.php).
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
$rubriques = ['suivi' => 'Abonnés', 'offre' => 'Formules et essai', 'page' => "Page d'inscription", 'prix' => 'Prix Stripe', 'webhook' => 'Lien avec Stripe'];
$rub = (string)getGet('rub');
$rub = isset($rubriques[$rub]) ? $rub : '';

$schemaOk = true;
$suivi = [];
if ($rub === '' || $rub === 'suivi') {
    try {
        $suivi = $db->query("SELECT u.id, u.prenom, u.nom, u.username, u.email, u.actif, u.created_at, s.statut, s.source, s.formule AS abo_formule,
                s.periodicite, s.stripe_mode, s.stripe_statut, s.prochain_prelevement, s.fin_programmee, s.date_fin
            FROM users u LEFT JOIN subscriptions s ON s.user_id = u.id
            WHERE u.role != 'admin' ORDER BY u.created_at DESC, u.id DESC LIMIT 300")->fetchAll();
    } catch (PDOException $e) {
        $schemaOk = false;
    }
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
        $stats['retard'] += $s['stripe_statut'] === 'past_due' ? 1 : 0;
        $m = aboMontant((string)$s['abo_formule'], (string)($s['periodicite'] ?: 'mensuel'));
        $stats['mensuel'] += $m ? ($s['periodicite'] === 'annuel' ? $m / 12 : $m) : 0;
    }
}

if ($rub === ''):
    // Prix attendus : chaque formule proposée, pour chaque périodicité proposée
    $attendus = count($cfg['formules']) * count($cfg['periodicites']);
    $regles = 0;
    foreach ($cfg['formules'] as $f) {
        foreach ($cfg['periodicites'] as $p) {
            $regles += aboPrix($f, $p) !== '' ? 1 : 0;
        }
    }
    $webhookOk = $cfg['webhook_compte_' . $mode] !== '';
?>
<div class="ios">
    <?= adminRetour() ?>
    <h1>Abonnements</h1>
    <?php if (!$schemaOk): ?><div class="alert alert-warning mb-2">Les colonnes des abonnements ne sont pas encore créées : lancez le déploiement.</div><?php endif; ?>

    <form method="POST" action="<?= url('admin-abonnements') ?>" data-inter>
        <input type="hidden" name="action" value="admin-abonnements-save"><input type="hidden" name="quoi" value="ouverture">
        <div class="ios-groupe">
            <?= reglagesInter('guide', '#4a6741', 'Inscriptions ouvertes', 'inscription_ouverte', $cfg['inscription_ouverte']) ?>
            <?= reglagesLigne('voir', '#5c6553', "Voir la page d'inscription", '', $lienInscription, false, true) ?>
        </div>
        <p class="ios-note" role="status">Ouvertes : un praticien crée son compte seul. Fermées : la page l'invite à vous écrire, et vous créez son compte dans « Praticiens ».</p>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></noscript>
    </form>

    <h2>Suivi</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('praticiens', '#4a7a9b', 'Abonnés', $stats['retard'] ? $stats['retard'] . ' en retard' : $stats['actif'] . ' payant' . ($stats['actif'] > 1 ? 's' : '') . ', ' . $stats['essai'] . ' à l\'essai', url('admin-abonnements', ['rub' => 'suivi']), $stats['retard'] > 0) ?>
        <div class="ios-ligne"><?= reglagesIcone('stats', '#b8863b') ?><span class="ios-nom">Revenu par mois</span><span class="ios-val">≈ <?= e(number_format($stats['mensuel'], 2, ',', ' ')) ?> €</span></div>
    </div>

    <h2>Offre</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('abo', '#b8863b', 'Formules et essai', $cfg['formules'] ? ($cfg['essai_jours'] ? 'Essai ' . $cfg['essai_jours'] . ' jours' : 'Sans essai') : 'Aucune formule', url('admin-abonnements', ['rub' => 'offre']), !$cfg['formules']) ?>
        <?= reglagesLigne('page', '#4a7a9b', "Page d'inscription", 'Lien, textes', url('admin-abonnements', ['rub' => 'page'])) ?>
    </div>

    <h2>Stripe, mode <?= e($libMode) ?></h2>
    <div class="ios-groupe">
        <?= reglagesLigne('seances', '#c4704b', 'Prix des formules', $regles < $attendus ? $regles . ' sur ' . $attendus : 'Réglés', url('admin-abonnements', ['rub' => 'prix']), $regles < $attendus) ?>
        <?= reglagesLigne('maj', '#6b4a9b', 'Lien avec Stripe', $webhookOk ? 'Réglé' : 'À régler', url('admin-abonnements', ['rub' => 'webhook']), !$webhookOk) ?>
        <?= reglagesLigne('paiements', '#5c6553', 'Clés et mode', payCle() ? 'Mode ' . $libMode : 'Clé à ajouter', url('admin-paiements'), !payCle()) ?>
    </div>
</div>
<?php else: ?>
<div class="ios">
    <?= reglagesLienRetour(url('admin-abonnements'), 'Abonnements') ?>
    <h1><?= e($rubriques[$rub]) ?></h1>

<?php if ($rub === 'suivi'): ?>
    <?php if (!$schemaOk): ?><div class="alert alert-warning mb-2">Les colonnes des abonnements ne sont pas encore créées : lancez le déploiement.</div><?php endif; ?>
    <div class="ios-groupe">
        <?php foreach ($suivi as $s):
            $stripe = ($s['stripe_mode'] ?? '') === $mode && $s['stripe_statut'];
            [$cls, $lib] = $stripe ? aboStatutStripe($s['stripe_statut']) : match ((string)$s['statut']) {
                'essai' => ['', 'Essai offert'],
                'actif' => ['', $s['source'] === 'grandfather' ? 'Ancien compte' : 'Offert'],
                'expire' => ['badge-danger', 'Expiré'],
                'annule' => ['', 'Annulé'],
                default => ['', 'Aucun'],
            };
            $fin = !$stripe && $s['date_fin'] ? $s['date_fin'] : null;
            if ($fin && $fin < date('Y-m-d') && in_array($s['statut'], ['essai', 'actif'], true)) {
                [$cls, $lib] = ['badge-danger', 'Expiré'];
            }
            $detail = array_filter([
                ($formules[formuleDe((int)$s['id'])] ?? '') . ($stripe && $s['periodicite'] ? ' ' . mb_strtolower($periodicites[$s['periodicite']] ?? '') : ''),
                $s['created_at'] ? 'inscrit le ' . formatDate(substr((string)$s['created_at'], 0, 10)) : '',
            ]);
            $suite = $stripe ? ((int)$s['fin_programmee'] === 1 ? 'Résiliation programmée' : ($s['prochain_prelevement'] ? 'Prochain prélèvement le ' . formatDate($s['prochain_prelevement']) : ''))
                : ($fin ? 'Fin le ' . formatDate($fin) : ''); ?>
        <a class="ios-ligne" href="<?= url('admin-user-edit', ['id' => (int)$s['id']]) ?>">
            <span class="ios-nom"><?= e(trim($s['prenom'] . ' ' . $s['nom']) ?: $s['username']) ?><?= (int)$s['actif'] === 0 ? ' (désactivé)' : '' ?>
                <small><?= e(implode(' · ', $detail)) ?></small><?php if ($suite !== ''): ?><small><?= e($suite) ?></small><?php endif; ?></span>
            <span class="ios-val<?= in_array($cls, ['badge-danger', 'badge-warning'], true) ? ' ios-alerte' : '' ?>"><?= e($lib) ?></span><i class="ios-fl"></i></a>
        <?php endforeach; ?>
        <?php if (!$suivi): ?><div class="ios-ligne"><span class="ios-nom text-muted">Aucun praticien pour le moment.</span></div><?php endif; ?>
    </div>
    <p class="ios-note">Touchez un nom pour ouvrir sa fiche : offrir un essai, ou l'ouvrir dans Stripe. Un remboursement ou un changement fait dans Stripe est suivi automatiquement.</p>

<?php else: ?>
    <form method="POST" action="<?= url('admin-abonnements', ['rub' => $rub]) ?>" autocomplete="off">
        <input type="hidden" name="action" value="admin-abonnements-save">
        <input type="hidden" name="quoi" value="<?= $rub ?>">

    <?php if ($rub === 'offre'): ?>
        <h2>Formules proposées</h2>
        <div class="ios-groupe">
            <?php foreach ($formules as $k => $lib): ?><?= reglagesCoche('checkbox', 'formules[]', $k, $lib, '', in_array($k, $cfg['formules'], true)) ?><?php endforeach; ?>
            <?= reglagesListe('formule_conseillee', 'Mise en avant', $formules, $cfg['formule_conseillee']) ?>
        </div>
        <h2>Paiement</h2>
        <div class="ios-groupe">
            <?php foreach ($periodicites as $k => $lib): ?><?= reglagesCoche('checkbox', 'periodicites[]', $k, $lib, '', in_array($k, $cfg['periodicites'], true)) ?><?php endforeach; ?>
        </div>
        <h2>Essai gratuit</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('essai_jours', 'Durée (jours)', (string)$cfg['essai_jours'], 'min="0" max="90"', 'number') ?>
            <?= reglagesCoche('radio', 'carte_a_l_essai', '1', "Carte demandée dès l'inscription", "Premier prélèvement à la fin de l'essai, sauf résiliation. Moins d'inscriptions, mais plus d'abonnés ensuite.", $cfg['carte_a_l_essai']) ?>
            <?= reglagesCoche('radio', 'carte_a_l_essai', '0', 'Essai sans carte', "Le praticien ajoute sa carte avant la fin ; sinon l'abonnement s'arrête.", !$cfg['carte_a_l_essai']) ?>
        </div>
        <p class="ios-note">0 jour = pas d'essai.</p>

    <?php elseif ($rub === 'page'): ?>
        <div class="ios-groupe">
            <?= reglagesChamp('', 'Lien', $lienInscription, 'readonly onclick="this.select()"') ?>
            <a class="ios-ligne ios-action" href="<?= e($lienInscription) ?>" target="_blank" rel="noopener">Voir la page</a>
        </div>
        <p class="ios-note">Ajoutez <code>&amp;formule=pro</code> (ou essentiel, premium) à la fin du lien pour choisir une formule d'avance.</p>
        <div class="ios-groupe">
            <?= reglagesChamp('url_conditions', 'Conditions générales', $cfg['url_conditions'], 'placeholder="https://…"', 'url') ?>
            <label class="ios-ligne ios-champ ios-haut"><span>Message d'accueil</span><textarea name="message_accueil" rows="3" maxlength="600" placeholder="Ex. : 2 mois offerts avec le code LANCEMENT."><?= e($cfg['message_accueil']) ?></textarea></label>
        </div>
        <p class="ios-note">Conditions vides : la page « Conditions » du site est utilisée. Le message est facultatif.</p>

    <?php elseif ($rub === 'prix'):
        // Prix récurrents disponibles chez Stripe, pour chaque mode qui a une clé (choix dans une liste)
        foreach ($mode === 'reel' ? ['reel' => 'réel', 'test' => 'test'] : ['test' => 'test', 'reel' => 'réel'] as $m => $libM):
            $prixStripe = [];
            $erreur = '';
            if ($pay['cle_secrete_' . $m] !== '') {
                try {
                    $r = stripeAppel('GET', '/v1/prices', ['active' => 'true', 'type' => 'recurring', 'limit' => 100, 'expand' => ['data.product']], $pay['cle_secrete_' . $m]);
                    foreach ((array)($r['data'] ?? []) as $p) {
                        $produit = is_array($p['product'] ?? null) ? (string)($p['product']['name'] ?? '') : '';
                        $interv = (string)($p['recurring']['interval'] ?? '');
                        $prixStripe[(string)$p['id']] = trim($produit . ' · ' . number_format(((int)($p['unit_amount'] ?? 0)) / 100, 2, ',', ' ') . ' ' . strtoupper((string)($p['currency'] ?? '')) . ' par ' . (['year' => 'an', 'month' => 'mois'][$interv] ?? $interv));
                    }
                    asort($prixStripe);
                } catch (RuntimeException $e) {
                    $erreur = messageErreur($e);
                }
            } ?>
        <h2>Mode <?= e($libM) ?><?= $m === $mode ? ' (en cours)' : '' ?></h2>
        <?php if ($erreur): ?><div class="alert alert-warning mb-2"><span>Vos prix sont illisibles chez Stripe (<?= e($erreur) ?>). Collez les identifiants <code>price_…</code> à la main, ou donnez à la clé les autorisations « Prices : Lecture » et « Products : Lecture ».</span></div><?php endif; ?>
        <div class="ios-groupe">
            <?php foreach ($formules as $fk => $fl): foreach ($periodicites as $pk => $pli):
                $v = $cfg['prix_' . $m][$fk][$pk];
                $nom = "prix_{$m}[$fk][$pk]";
                $titre = $fl . ', ' . mb_strtolower($pli);
                echo $prixStripe
                    ? reglagesListe($nom, $titre, ['' => 'Aucun'] + $prixStripe + ($v !== '' && !isset($prixStripe[$v]) ? [$v => $v . ' (introuvable)'] : []), $v)
                    : reglagesChamp($nom, $titre, $v, 'placeholder="price_…" pattern="price_[A-Za-z0-9]+"');
            endforeach; endforeach; ?>
        </div>
        <?php if ($pay['cle_secrete_' . $m] === ''): ?><p class="ios-note">Aucune clé Stripe pour ce mode : <a href="<?= url('admin-paiements') ?>">ajoutez-la</a> pour choisir vos prix dans une liste.</p><?php endif; ?>
        <?php endforeach; ?>
        <p class="ios-note" style="margin-top:0">Dans Stripe, créez un produit par formule avec un prix récurrent. Sans prix, la formule s'ouvre en essai seulement. Pour que le praticien change lui-même de formule : Stripe &gt; Paramètres &gt; Billing &gt; Portail client.</p>

    <?php else: ?>
        <p class="ios-note" style="margin-top:0">Stripe prévient l'appli à chaque paiement ou résiliation. Les abonnements sont sur votre compte : ce lien (« webhook ») s'ajoute à celui des praticiens, réglé dans Paiements par carte.</p>
        <h2>À faire dans Stripe</h2>
        <div class="ios-groupe">
            <div class="ios-ligne"><span class="ios-nom">1. Ajouter une destination<small>Développeurs &gt; Webhooks, puis « Votre compte ».</small></span></div>
            <div class="ios-ligne"><span class="ios-nom">2. Cocher ces quatre événements<small>checkout.session.completed</small><small>customer.subscription.created</small><small>customer.subscription.updated</small><small>customer.subscription.deleted</small></span></div>
            <?= reglagesChamp('', '3. Coller cette adresse', payUrlAbsolue('stripe-webhook'), 'readonly onclick="this.select()"') ?>
            <div class="ios-ligne"><span class="ios-nom">4. Copier le secret ci-dessous<small>Il commence par whsec_.</small></span></div>
        </div>
        <h2>Secret</h2>
        <div class="ios-groupe">
            <?php foreach (['test' => 'Mode test', 'reel' => 'Mode réel'] as $m => $libM): ?>
            <?= reglagesChamp('webhook_compte_' . $m, $libM, '', 'autocomplete="new-password" placeholder="' . ($cfg['webhook_compte_' . $m] !== '' ? 'Enregistré, vide pour le garder' : 'whsec_…') . '"', 'password') ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>
    </form>
<?php endif; ?>
</div>
<?php endif; ?>
