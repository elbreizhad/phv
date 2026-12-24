<?php
/**
 * Configuration guidée, juste après l'inscription (reprise possible à tout
 * moment) : cabinet, séances, règlement, page publique, puis premiers pas.
 */
require_once __DIR__ . '/../data/site-schema.php';
require_once __DIR__ . '/../data/demarrage.php';

$db = getDB();
$uid = currentUserId();
$etapes = demarrageEtapes($db, $uid);
if (isset($etapes['page'])) {
    require_once siteDossierPublic() . '/includes/page-praticien.php';
}
$cles = array_keys($etapes);
$etape = (string)getGet('etape');
if (!isset($etapes[$etape]) && $etape !== 'fin') {
    // Première étape non faite (la page publique, facultative, vient en dernier)
    $etape = demarrageReste($etapes) ?? (isset($etapes['page']) && !$etapes['page']['fait'] ? 'page' : 'fin');
}
$rang = $etape === 'fin' ? count($cles) : array_search($etape, $cles, true);
$suivante = $cles[$rang + 1] ?? 'fin';
$precedente = $rang > 0 ? $cles[$rang - 1] : null;

$erreur = '';
$saisie = saisieReprise('demarrage-' . $etape) ?? []; // étape refusée : saisie remise telle quelle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && getPost('action') === 'demarrage' && $etape !== 'fin') {
    $saisie = $_POST;
    try {
        match ($etape) {
            'cabinet' => demarrageCabinet($db, $uid, $_POST),
            'seances' => demarrageSeances($db, $uid, $_POST),
            'reglement' => demarrageReglement($db, $uid, $_POST),
            'page' => demarragePage($db, $uid, $_POST),
        };
        redirect('demarrage', ['etape' => $suivante]);
    } catch (PDOException $e) {
        error_log('Configuration guidée (' . $etape . ') : ' . $e->getMessage());
        $erreur = 'Enregistrement impossible pour le moment. Réessayez dans quelques minutes.';
    } catch (RuntimeException $e) {
        $erreur = messageErreur($e);
    }
    // Retour sur la page en GET : « page précédente » et « actualiser » restent possibles
    saisieGarder('demarrage-' . $etape);
    $_SESSION['demarrage_erreur'] = $erreur;
    redirect('demarrage', ['etape' => $etape]);
}
if (!empty($_SESSION['demarrage_erreur'])) {
    $erreur = (string)$_SESSION['demarrage_erreur'];
    unset($_SESSION['demarrage_erreur']);
}

// Valeurs affichées : la saisie refusée, sinon ce qui est enregistré
$st = $db->prepare('SELECT * FROM users WHERE id = ?');
$st->execute([$uid]);
$user = $st->fetch();
$st = $db->prepare('SELECT * FROM user_settings WHERE user_id = ?');
$st->execute([$uid]);
$reg = $st->fetch() ?: [];
$val = static function (string $k, ?string $defaut) use ($saisie): string {
    return $saisie ? (is_string($saisie[$k] ?? null) ? $saisie[$k] : '') : (string)$defaut;
};
$formule = formulesListe()[formuleDe($uid)] ?? '';
$abo = isAdmin() ? null : getSubscription($uid);
$finEssai = !$abo || $abo['statut'] !== 'essai' ? null : (($abo['stripe_statut'] ?? '') === 'trialing' ? $abo['prochain_prelevement'] : $abo['date_fin']);
$flash = flashGet();
$titres = ['cabinet' => ['Votre cabinet', 'Ces informations figurent sur vos factures et vos programmes d\'hygiène vitale.'],
    'seances' => ['Vos séances et vos tarifs', 'Ils servent pour vos factures et vos demandes de règlement' . (isset($etapes['page']) ? ', et sur votre page publique.' : '.')],
    'reglement' => ['Comment vos clients vous règlent', 'Vous pouvez en proposer plusieurs : le client choisit.'],
    'page' => ['Votre page publique', 'Votre vitrine sur naturovisio.fr. Vous pourrez l\'enrichir ensuite.'],
    'fin' => [demarrageReste($etapes) === null ? 'Votre cabinet est prêt' : 'Presque prêt', '']];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titres[$etape][0]) ?> - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1 ?>">
    <style>
        .dem { max-width: 720px; margin: 0 auto; padding: 1.4rem 1rem 3rem; }
        .dem-tete { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1.6rem; }
        .dem-tete strong { font-family: 'Playfair Display', Georgia, serif; font-size: 1.3rem; color: var(--sage-800); }
        .dem h1 { font-size: 1.7rem; margin: 0 0 .3rem; }
        .dem-intro { color: var(--text-muted); margin: 0 0 1.4rem; }
        .dem-pied { display: flex; flex-wrap: wrap; gap: .8rem; align-items: center; margin-top: 1.4rem; }
        .dem-pied .btn-primary { margin-left: auto; }
        .dem-seance { display: grid; grid-template-columns: minmax(0, 1fr) 7rem 7rem; gap: .6rem; margin-bottom: .6rem; }
        .dem-choix { display: flex; flex-wrap: wrap; gap: .5rem; }
        .dem-choix label { display: inline-flex; gap: .45rem; align-items: center; border: 1px solid var(--cream-400); border-radius: 10px; padding: .55rem .8rem; cursor: pointer; background: #fff; }
        .dem-choix label:has(input:checked) { border-color: var(--sage-600); background: var(--sage-50); }
        .dem-choix label:has(input:focus-visible) { outline: 2px solid var(--sage-600); outline-offset: 2px; }
        .dem-bloc { border-top: 1px solid var(--cream-300); padding-top: 1.1rem; margin-top: 1.1rem; }
        .dem-coche { display: flex; gap: .55rem; align-items: flex-start; cursor: pointer; }
        .dem-coche input { width: 20px; height: 20px; margin-top: .1rem; flex: none; }
        .dem-detail { margin: .8rem 0 0 1.8rem; }
        .dem-bloc:not(:has(> .dem-coche input:checked)) > .dem-detail { display: none; }
        .dem-photo { display: flex; gap: 1rem; align-items: center; margin-bottom: 1.1rem; }
        .dem-photo img { width: 76px; height: 76px; border-radius: 50%; object-fit: cover; }
        .dem-liste { list-style: none; margin: 0; padding: 0; }
        .dem-liste li { display: flex; gap: .8rem; align-items: center; padding: .85rem 0; border-top: 1px solid var(--cream-300); }
        .dem-liste li:first-child { border-top: 0; }
        .dem-liste div { flex: 1; min-width: 0; }
        .dem-liste p { margin: .1rem 0 0; color: var(--text-muted); font-size: .92rem; }
        .dem-rond { flex: none; display: grid; place-items: center; width: 1.8rem; height: 1.8rem; border-radius: 50%; background: var(--cream-300); font-weight: 600; }
        .dem-rond.ok { background: var(--sage-600); color: #fff; }
        @media (max-width: 560px) {
            .dem-seance { grid-template-columns: 1fr 1fr; padding-bottom: .8rem; border-bottom: 1px solid var(--cream-300); }
            .dem-seance > :first-child { grid-column: 1 / -1; }
            .dem-detail { margin-left: 0; }
            .dem-liste li { flex-wrap: wrap; }
            .dem-pied .btn-primary { margin-left: 0; width: 100%; order: -1; justify-content: center; }
        }
    </style>
</head>
<body>
<main class="dem">
    <div class="dem-tete"><strong><?= e(APP_NAME) ?></strong><a class="text-sm" href="<?= url('dashboard') ?>"><?= $etape === 'fin' ? 'Tableau de bord' : 'Terminer plus tard' ?></a></div>
    <ol class="dem-etapes" aria-label="Étapes de la configuration">
        <?php foreach ($cles as $i => $k): ?>
            <li class="<?= $k === $etape ? 'ici' : ($etapes[$k]['fait'] ? 'fait' : '') ?>"<?= $k === $etape ? ' aria-current="step"' : '' ?>><a href="<?= url('demarrage', ['etape' => $k]) ?>"><span><?= $etapes[$k]['fait'] && $k !== $etape ? '✓' : $i + 1 ?></span><?= e($etapes[$k]['titre']) ?></a></li>
        <?php endforeach; ?>
    </ol>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?> mb-2" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php if ($erreur): ?><div class="alert alert-error mb-2" role="alert"><?= e($erreur) ?></div><?php endif; ?>

    <h1><?= e($titres[$etape][0]) ?></h1>
    <?php if ($titres[$etape][1]): ?><p class="dem-intro"><?= e($titres[$etape][1]) ?></p><?php endif; ?>

<?php if ($etape !== 'fin'): ?>
    <form method="POST" action="<?= url('demarrage', ['etape' => $etape]) ?>" novalidate>
        <input type="hidden" name="action" value="demarrage">
        <div class="card"><div class="card-body">

        <?php if ($etape === 'cabinet'): ?>
            <div class="form-group">
                <label class="form-label" for="d-nom">Nom du cabinet <span class="text-muted">(facultatif)</span></label>
                <input id="d-nom" name="nom_cabinet" class="form-control" maxlength="255" value="<?= e($val('nom_cabinet', $reg['nom_cabinet'] ?? '')) ?>" placeholder="Laissez vide pour utiliser votre nom">
            </div>
            <div class="form-group">
                <?php $adr = adresseCabinet($reg, $user); ?>
                <label class="form-label" for="d-adr">Adresse professionnelle</label>
                <input id="d-adr" name="rue_cabinet" class="form-control" maxlength="255" autocomplete="street-address" required placeholder="Numéro et rue" value="<?= e($val('rue_cabinet', preg_replace('/\s*\R\s*/u', ', ', $adr['rue']))) ?>">
                <p class="form-hint">En visio uniquement : l'adresse de votre entreprise.</p>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="d-cp">Code postal</label>
                    <input id="d-cp" name="code_postal_cabinet" class="form-control" maxlength="6" inputmode="numeric" autocomplete="postal-code" required value="<?= e($val('code_postal_cabinet', $adr['code_postal'])) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="d-vil">Ville</label>
                    <input id="d-vil" name="ville_cabinet" class="form-control" maxlength="100" autocomplete="address-level2" required value="<?= e($val('ville_cabinet', $adr['ville'])) ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="d-tel">Téléphone</label>
                    <input id="d-tel" type="tel" name="telephone_cabinet" class="form-control" maxlength="20" autocomplete="tel" value="<?= e($val('telephone_cabinet', ($reg['telephone_cabinet'] ?? '') ?: ($user['telephone'] ?? ''))) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="d-mail">E-mail professionnel</label>
                    <input id="d-mail" type="email" name="email_cabinet" class="form-control" maxlength="255" autocomplete="email" value="<?= e($val('email_cabinet', ($reg['email_cabinet'] ?? '') ?: ($user['email'] ?? ''))) ?>">
                </div>
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label" for="d-siret">SIRET</label>
                <input id="d-siret" name="siret" class="form-control" maxlength="20" inputmode="numeric" value="<?= e($val('siret', ($reg['siret'] ?? '') ?: ($user['siret'] ?? ''))) ?>" placeholder="14 chiffres">
                <p class="form-hint">Pas encore reçu ? Laissez vide et continuez : il sera nécessaire pour émettre votre première facture.</p>
            </div>

        <?php elseif ($etape === 'seances'):
            if ($saisie) {
                $lignes = array_map(fn($p) => ['id' => (string)($p['id'] ?? ''), 'nom' => (string)($p['nom'] ?? ''), 'duree' => (string)($p['duree'] ?? ''), 'tarif' => (string)($p['tarif'] ?? '')], array_filter((array)($saisie['prestations'] ?? []), 'is_array'));
            } else {
                $st = $db->prepare('SELECT id, nom, duree_minutes AS duree, tarif FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY id LIMIT 30');
                $st->execute([$uid]);
                $lignes = array_map(fn($p) => ['tarif' => preg_replace('/,00$/', '', number_format((float)$p['tarif'], 2, ',', ''))] + $p, $st->fetchAll());
                if (!$lignes) {
                    $lignes = [['id' => '', 'nom' => 'Première séance', 'duree' => 75, 'tarif' => ''], ['id' => '', 'nom' => 'Séance de suivi', 'duree' => 45, 'tarif' => '']];
                }
            } ?>
            <div id="demSeances">
                <?php foreach (array_values($lignes) as $i => $p): $n = $i + 1; ?>
                <div class="dem-seance">
                    <div><label class="form-label" for="s<?= $i ?>n">Séance <?= $n ?></label><input id="s<?= $i ?>n" name="prestations[<?= $i ?>][nom]" class="form-control" maxlength="255" value="<?= e((string)$p['nom']) ?>"></div>
                    <div><label class="form-label" for="s<?= $i ?>d">Minutes</label><input id="s<?= $i ?>d" type="number" name="prestations[<?= $i ?>][duree]" class="form-control" min="5" max="480" step="5" value="<?= e((string)$p['duree']) ?>"></div>
                    <div><label class="form-label" for="s<?= $i ?>t">Tarif (€)</label><input id="s<?= $i ?>t" name="prestations[<?= $i ?>][tarif]" class="form-control" inputmode="decimal" maxlength="12" value="<?= e((string)$p['tarif']) ?>"></div>
                    <input type="hidden" name="prestations[<?= $i ?>][id]" value="<?= e((string)$p['id']) ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="demAjout">+ Ajouter une séance</button>
            <p class="form-hint">Une séance offerte ? Indiquez 0. Une séance laissée sans tarif n'est pas enregistrée.</p>
            <div class="dem-bloc">
                <p class="form-label">Vos horaires dans l'agenda</p>
                <div class="form-row" style="margin-bottom:0">
                    <div class="form-group" style="margin-bottom:0"><label class="form-label" for="d-hd">Début de journée</label><input id="d-hd" type="time" name="heure_debut" class="form-control" value="<?= e($val('heure_debut', substr($reg['premiere_heure_agenda'] ?? '08:00', 0, 5))) ?>"></div>
                    <div class="form-group" style="margin-bottom:0"><label class="form-label" for="d-hf">Fin de journée</label><input id="d-hf" type="time" name="heure_fin" class="form-control" value="<?= e($val('heure_fin', substr($reg['derniere_heure_agenda'] ?? '20:00', 0, 5))) ?>"></div>
                </div>
            </div>

        <?php elseif ($etape === 'reglement'):
            $p = payPraticien($db, $uid);
            $autorises = payConfig()['modes_autorises'];
            $modesCoches = $saisie ? (array)($saisie['modes'] ?? []) : $p['modes'];
            $cabinet = $saisie ? (array)($saisie['cabinet'] ?? []) : (in_array('sur_place', $p['modes'], true) ? $p['cabinet'] : []);
            if (in_array('sur_place', $autorises, true)): ?>
                <p class="form-label">Au cabinet</p>
                <div class="dem-choix">
                    <?php foreach (payMoyensCabinet() as $k => $lib): ?><label><input type="checkbox" name="cabinet[]" value="<?= e($k) ?>" <?= in_array($k, $cabinet, true) ? 'checked' : '' ?>> <?= e($lib) ?></label><?php endforeach; ?>
                </div>
            <?php endif; if (in_array('virement', $autorises, true)): ?>
                <div class="dem-bloc">
                    <label class="dem-coche"><input type="checkbox" name="modes[]" value="virement" <?= in_array('virement', $modesCoches, true) ? 'checked' : '' ?>><span><strong>Par virement</strong><br><span class="text-sm text-muted">Le client voit votre IBAN et la référence de sa séance.</span></span></label>
                    <div class="dem-detail">
                        <div class="form-group"><label class="form-label" for="d-tit">Titulaire du compte</label><input id="d-tit" name="virement_titulaire" class="form-control" maxlength="140" value="<?= e($val('virement_titulaire', $p['titulaire'] ?: trim($user['prenom'] . ' ' . $user['nom']))) ?>"></div>
                        <div class="form-group" style="margin-bottom:0"><label class="form-label" for="d-iban">IBAN</label><input id="d-iban" name="virement_iban" class="form-control" maxlength="42" autocomplete="off" value="<?= e($val('virement_iban', trim(chunk_split($p['iban'], 4, ' ')))) ?>" placeholder="FR76 …"></div>
                    </div>
                </div>
            <?php endif; if (in_array('lien', $autorises, true)): ?>
                <div class="dem-bloc">
                    <label class="dem-coche"><input type="checkbox" name="modes[]" value="lien" <?= in_array('lien', $modesCoches, true) ? 'checked' : '' ?>><span><strong>Par mon lien de paiement</strong><br><span class="text-sm text-muted">Un lien que vous avez déjà : SumUp, PayPal, Lydia Pro…</span></span></label>
                    <div class="dem-detail"><label class="form-label" for="d-lien">Adresse du lien</label><input id="d-lien" type="url" name="lien_paiement" class="form-control" maxlength="500" value="<?= e($val('lien_paiement', $p['lien'])) ?>" placeholder="https://…"></div>
                </div>
            <?php endif; if (in_array('stripe', $autorises, true) && payStripeDispo()): ?>
                <div class="dem-bloc"><strong>Par carte en ligne</strong><p class="text-sm text-muted" style="margin:.2rem 0 0"><?= $p['pret'] ? 'Votre compte Stripe est prêt à encaisser.' : 'Elle demande un compte Stripe à votre nom (pièce d\'identité, SIRET, IBAN). Vous pourrez l\'ouvrir à la fin de cette configuration.' ?></p></div>
            <?php endif; ?>

        <?php elseif ($etape === 'page'):
            $pp = pagePubliqueObtenir($db, $uid);
            $themes = $saisie ? (array)($saisie['themes'] ?? []) : array_filter(explode(',', (string)$pp['themes']));
            $photo = ppPhotoValide($val('photo', $pp['photo'] ?? ''), $uid) ?? '';
            $lieu = $val('modalites', $pp['modalites'] ?? 'visio');
            $publie = $saisie ? !empty($saisie['publie']) : !empty($pp['publie']); ?>
            <div class="dem-photo">
                <img id="demImg" src="<?= $photo ? e(APP_URL . '/uploads/' . $photo) : '' ?>" alt="Votre photo" <?= $photo ? '' : 'hidden' ?>>
                <div>
                    <input type="hidden" name="photo" id="demPhoto" value="<?= e($photo) ?>">
                    <label class="form-label" for="demFichier">Votre photo <span class="text-muted">(facultatif)</span></label>
                    <input type="file" id="demFichier" accept="image/jpeg,image/png,image/webp">
                    <p class="form-hint" id="demPhotoEtat" role="status"></p>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="d-acc">Votre phrase d'accroche</label>
                <input id="d-acc" name="accroche" class="form-control" maxlength="255" value="<?= e($val('accroche', $pp['accroche'] ?? '')) ?>" placeholder="Ex. : J'accompagne les troubles digestifs et la fatigue.">
                <p class="form-hint">Elle apparaît sous votre nom et dans les résultats Google.</p>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label" for="d-ou">Où consultez-vous ?</label>
                    <select id="d-ou" name="modalites" class="form-control"><?php foreach (ppModalites() as $k => $l): ?><option value="<?= e($k) ?>" <?= $lieu === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="d-ville">Ville</label><input id="d-ville" name="ville" class="form-control" maxlength="100" value="<?= e($val('ville', $pp['ville'] ?? '')) ?>"></div>
            </div>
            <div class="form-group">
                <p class="form-label">Vos thèmes</p>
                <div class="dem-choix"><?php foreach (siteThemes() as $k => $l): ?><label><input type="checkbox" name="themes[]" value="<?= e($k) ?>" <?= in_array($k, $themes, true) ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?></div>
            </div>
            <div class="form-group"><label class="form-label" for="d-pres">Présentez-vous <span class="text-muted">(facultatif)</span></label><textarea id="d-pres" name="presentation" class="form-control" rows="5" maxlength="5000" placeholder="Votre parcours, votre façon d'accompagner…"><?= e($val('presentation', demarragePresentation($pp))) ?></textarea></div>
            <div class="form-row">
                <div class="form-group"><label class="form-label" for="d-titre">Titre</label><input id="d-titre" name="titre" class="form-control" maxlength="150" value="<?= e($val('titre', $pp['titre'] ?? 'Naturopathe')) ?>"></div>
                <div class="form-group"><label class="form-label" for="d-cert">École ou certification <span class="text-muted">(facultatif)</span></label><input id="d-cert" name="certification" class="form-control" maxlength="255" value="<?= e($val('certification', $pp['certification'] ?? '')) ?>"></div>
            </div>
            <div class="form-group"><label class="form-label" for="d-epub">E-mail affiché sur la page <span class="text-muted">(vide : non affiché)</span></label><input id="d-epub" type="email" name="email_public" class="form-control" maxlength="255" value="<?= e($val('email_public', $pp['email_public'] ?? '')) ?>"></div>
            <div class="dem-bloc">
                <label class="dem-coche"><input type="checkbox" name="publie" value="1" <?= $publie ? 'checked' : '' ?>><span><strong>Publier ma page dès maintenant</strong><br><span class="text-sm text-muted">Visible par le public et par Google, à l'adresse <?= e(preg_replace('#^https?://#', '', pagePubliqueUrl($pp['slug']))) ?>. Sinon elle reste en brouillon.</span></span></label>
                <p class="form-hint">Pas de promesse de guérison, ni de conseil d'arrêter un traitement.<?= siteRdvOuvert() ? '' : ' La demande de rendez-vous en ligne n\'est pas encore ouverte sur le site : votre page l\'indiquera.' ?></p>
            </div>
        <?php endif; ?>

        </div></div>
        <div class="dem-pied">
            <?php if ($precedente): ?><a class="btn btn-secondary" href="<?= url('demarrage', ['etape' => $precedente]) ?>">Retour</a><?php endif; ?>
            <a class="text-sm" href="<?= url('demarrage', ['etape' => $suivante]) ?>">Passer cette étape</a>
            <button type="submit" class="btn btn-primary btn-lg"><?= $suivante === 'fin' ? 'Enregistrer et terminer' : 'Enregistrer et continuer' ?></button>
        </div>
    </form>

<?php else:
    $em = factureEmetteur($db, $uid);
    $pay = isset($etapes['reglement']) ? payPraticien($db, $uid) : null;
    $ppFin = isset($etapes['page']) && $etapes['page']['fait'] ? pagePubliqueObtenir($db, $uid) : null;
    $nbClients = $db->prepare('SELECT COUNT(*) FROM clients WHERE user_id = ?');
    $nbClients->execute([$uid]);
    $details = [
        'cabinet' => !$etapes['cabinet']['fait'] ? 'Adresse à renseigner.' : ($em['siret'] === '' ? 'SIRET à ajouter avant votre première facture.' : 'Vos factures peuvent être émises.'),
        'seances' => $etapes['seances']['fait'] ? 'Vos tarifs sont enregistrés.' : 'Indiquez au moins un tarif.',
        'reglement' => !empty($etapes['reglement']['fait']) ? 'Vos clients voient vos moyens de paiement.' : 'Aucun moyen de paiement choisi.',
        'page' => !$ppFin ? 'Facultative : à faire quand vous voulez.' : ($ppFin['publie'] ? 'En ligne.' : 'Enregistrée en brouillon, pas encore publiée.'),
    ]; ?>
    <?php if ($formule && !isAdmin()): ?><p class="dem-intro">Formule <?= e($formule) ?><?= $finEssai ? ', essai gratuit jusqu\'au ' . formatDate($finEssai) : '' ?>.</p><?php endif; ?>
    <div class="card mb-2"><div class="card-body">
        <ul class="dem-liste">
            <?php foreach ($etapes as $k => $et): ?>
            <li><span class="dem-rond<?= $et['fait'] ? ' ok' : '' ?>" aria-hidden="true"><?= $et['fait'] ? '✓' : '–' ?></span>
                <div><strong><?= e($et['titre']) ?></strong><p><?= e($details[$k]) ?></p></div>
                <a class="btn btn-outline btn-sm" href="<?= url('demarrage', ['etape' => $k]) ?>"><?= $et['fait'] ? 'Modifier' : 'Compléter' ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div></div>
    <h2 style="font-size:1.25rem;margin:1.6rem 0 .6rem">Et maintenant</h2>
    <div class="card"><div class="card-body">
        <ul class="dem-liste">
            <li><div><strong>Ajouter <?= (int)$nbClients->fetchColumn() ? 'un' : 'votre premier' ?> client</strong><p>Puis démarrez sa séance depuis sa fiche.</p></div><a class="btn btn-primary btn-sm" href="<?= url('client-new') ?>">Nouveau client</a></li>
            <li><div><strong>Mettre vos programmes à votre image</strong><p>Logo, couleurs et modèle de départ de vos PHV.</p></div><a class="btn btn-outline btn-sm" href="<?= url('phv-modeles') ?>">Modèles de PHV</a></li>
            <?php if ($pay && !$pay['pret'] && payStripeDispo() && in_array('stripe', payConfig()['modes_autorises'], true)): ?>
            <li><div><strong>Encaisser par carte en ligne</strong><p>Ouvrez votre compte Stripe : pièce d'identité, SIRET et IBAN.</p></div><a class="btn btn-outline btn-sm" href="<?= url('paiements') ?>#stripe">Activer la carte</a></li>
            <?php endif; ?>
            <?php if (isset($etapes['page'])): ?>
            <li><div><strong>Laisser vos clients réserver en ligne</strong><p>L'assistant prépare vos créneaux à partir de vos séances et de vos jours.</p></div><a class="btn btn-outline btn-sm" href="<?= url('reservation') ?>">Préparer mes créneaux</a></li>
            <li><div><strong><?= $ppFin && $ppFin['publie'] ? 'Voir votre page en ligne' : 'Compléter votre page publique' ?></strong><p>Questions fréquentes, parcours, photo du cabinet…</p></div><?php if ($ppFin && $ppFin['publie']): ?><a class="btn btn-outline btn-sm" href="<?= e(pagePubliqueUrl($ppFin['slug'])) ?>" target="_blank" rel="noopener">Voir ma page</a><?php else: ?><a class="btn btn-outline btn-sm" href="<?= url('ma-page-publique') ?>">Ouvrir l'éditeur</a><?php endif; ?></li>
            <?php endif; ?>
        </ul>
    </div></div>
    <div class="dem-pied"><a class="btn btn-secondary" href="<?= url('dashboard') ?>">Aller au tableau de bord</a></div>
<?php endif; ?>
</main>
<script>
(function () {
    var ajout = document.getElementById('demAjout');
    if (ajout) ajout.addEventListener('click', function () {
        var zone = document.getElementById('demSeances'), n = zone.children.length;
        if (n >= 30) return;
        var l = zone.children[0].cloneNode(true);
        l.querySelectorAll('[name]').forEach(function (c) { c.name = c.name.replace(/\[\d+\]/, '[' + n + ']'); c.value = /duree/.test(c.name) ? 60 : ''; if (c.id) c.id = c.id.replace(/\d+/, n); });
        l.querySelectorAll('label').forEach(function (c) { c.htmlFor = c.htmlFor.replace(/\d+/, n); });
        l.querySelector('label').textContent = 'Séance ' + (n + 1);
        zone.appendChild(l);
        l.querySelector('input').focus();
    });
    var fichier = document.getElementById('demFichier');
    if (fichier) fichier.addEventListener('change', function () {
        if (!fichier.files[0]) return;
        var etat = document.getElementById('demPhotoEtat'), envoi = document.querySelector('.dem button[type=submit]'), d = new FormData();
        d.append('photo', fichier.files[0]);
        etat.textContent = 'Envoi de la photo…';
        envoi.disabled = true;
        fetch(<?= json_encode(url('page-publique-photo'), JSON_HEX_TAG | JSON_HEX_AMP) ?>, { method: 'POST', body: d }).then(function (r) { return r.json(); }).then(function (r) {
            if (!r.chemin) throw new Error(r.erreur || '');
            document.getElementById('demPhoto').value = r.chemin;
            var img = document.getElementById('demImg');
            img.src = r.url;
            img.hidden = false;
            etat.textContent = 'Photo ajoutée.';
        }).catch(function (e) { etat.textContent = e.message || 'La photo n\'a pas pu être envoyée. Réessayez.'; }).then(function () { envoi.disabled = false; });
    });
})();
</script>
</body>
</html>
