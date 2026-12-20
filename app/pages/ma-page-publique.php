<?php
/**
 * Ma page publique : la page du praticien sur le site NaturoVisio.
 */
require_once __DIR__ . '/../data/site-schema.php';

$db = getDB();
$userId = currentUserId();

$stmt = $db->prepare("SELECT * FROM praticien_pages WHERE user_id = ?");
$stmt->execute([$userId]);
$pp = $stmt->fetch() ?: null;

$userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$user = $userStmt->fetch();

function pagePubliqueSlug(string $s): string {
    $s = strtr(mb_strtolower($s, 'UTF-8'), [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
    ]);
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

$val = $pp ?? [
    'slug' => pagePubliqueSlug(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')),
    'publie' => 0,
    'nom_affiche' => trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')),
    'titre' => 'Naturopathe',
    'accroche' => '', 'presentation' => '', 'ville' => '',
    'email_public' => $user['email'] ?? '', 'telephone_public' => '',
    'duree_premiere' => '1 h 15', 'prix_premiere' => '',
    'duree_suivi' => '45 min', 'prix_suivi' => '',
    'certification' => '', 'siret' => $user['siret'] ?? '', 'themes' => '',
];
$themesChoisis = array_filter(explode(',', (string) $val['themes']));

$urlPublique = SITE_PUBLIC_SUBDOMAINS
    ? preg_replace('#^(https?://)#', '$1' . $val['slug'] . '.', SITE_PUBLIC_URL) . '/'
    : SITE_PUBLIC_URL . '/naturopathe/' . $val['slug'];
$aboOk = isAdmin() || hasActiveSubscription($userId);
?>

<div class="page-header">
    <div>
        <h1>Ma page publique</h1>
        <p class="subtitle">Votre page sur NaturoVisio : présentation, tarifs et réservation en visio</p>
    </div>
    <?php if ($pp && $pp['publie']): ?>
        <a href="<?= e($urlPublique) ?>" target="_blank" rel="noopener" class="btn btn-secondary">Voir ma page</a>
    <?php endif; ?>
</div>

<div class="page-body animate-in">
    <?= aidePage('page-publique', 'À quoi sert cette page ?', "<p>Votre <strong>page publique</strong> est une petite page web à votre nom, que vous pouvez partager (réseaux sociaux, carte de visite, Google).</p><ul><li>Elle présente votre activité, vos tarifs et permet aux visiteurs de vous envoyer une demande de rendez-vous.</li><li>Les demandes arrivent dans « Demandes de RDV ». Rien n'est visible tant que vous ne l'avez pas activée.</li></ul>") ?>
    <?php if ($pp): ?>
    <div class="card mb-2">
        <div class="card-body">
            <?php if ($pp['publie'] && $aboOk): ?>
                <span class="badge badge-success">En ligne</span>
                Votre page est visible à l'adresse <strong><?= e($urlPublique) ?></strong>.
            <?php elseif ($pp['publie']): ?>
                <span class="badge badge-warning">Masquée</span>
                Votre page est prête mais n'est pas visible : un abonnement actif est nécessaire.
            <?php else: ?>
                <span class="badge badge-secondary">Brouillon</span>
                Votre page n'est pas encore publiée. Cochez « Publier ma page » quand elle est prête.
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="action" value="page-publique-save">

        <div class="card mb-2">
            <div class="card-header"><h3>Identité</h3></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Nom affiché *</label>
                        <input type="text" name="nom_affiche" class="form-control" required maxlength="150" value="<?= e($val['nom_affiche']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Titre</label>
                        <input type="text" name="titre" class="form-control" maxlength="150" value="<?= e($val['titre']) ?>" placeholder="Naturopathe certifiée">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Adresse de la page *</label>
                        <input type="text" name="slug" class="form-control" required pattern="[a-z0-9\-]{3,60}" maxlength="60" value="<?= e($val['slug']) ?>">
                        <p class="form-hint">Lettres minuscules, chiffres et tirets. Ex. : stephanie-perrin. Évitez de la changer une fois publiée (Google l'aura référencée).</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ville <span class="text-muted">(facultatif)</span></label>
                        <input type="text" name="ville" class="form-control" maxlength="100" value="<?= e($val['ville']) ?>" placeholder="Si vous avez aussi un cabinet">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Accroche</label>
                    <input type="text" name="accroche" class="form-control" maxlength="255" value="<?= e($val['accroche']) ?>" placeholder="Ex. : J'accompagne les femmes en préménopause et les troubles digestifs.">
                    <p class="form-hint">Une phrase. Elle apparaît sous votre nom et dans les résultats Google.</p>
                </div>
                <div class="form-group">
                    <label class="form-label">Présentation</label>
                    <textarea name="presentation" class="form-control" rows="7" maxlength="5000" placeholder="Votre parcours, votre approche, ce qui vous a amené(e) à la naturopathie..."><?= e($val['presentation']) ?></textarea>
                    <p class="form-hint">Séparez les paragraphes par une ligne vide. Rappel : pas de promesse de guérison ni de témoignage inventé.</p>
                </div>
                <div class="form-group">
                    <label class="form-label">Thèmes d'accompagnement</label>
                    <div class="d-flex" style="flex-wrap:wrap;gap:.5rem 1.2rem">
                        <?php foreach (siteThemes() as $k => $label): ?>
                            <label class="form-check" style="margin:0">
                                <input type="checkbox" name="themes[]" value="<?= e($k) ?>" <?= in_array($k, $themesChoisis, true) ? 'checked' : '' ?>>
                                <span><?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="form-hint">Votre page est proposée aux visiteurs qui lisent les questions de ces thèmes.</p>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header"><h3>Séances et tarifs</h3></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Première séance : durée</label>
                        <input type="text" name="duree_premiere" class="form-control" maxlength="30" value="<?= e($val['duree_premiere']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Première séance : tarif</label>
                        <input type="text" name="prix_premiere" class="form-control" maxlength="30" value="<?= e($val['prix_premiere']) ?>" placeholder="70 €">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Suivi : durée</label>
                        <input type="text" name="duree_suivi" class="form-control" maxlength="30" value="<?= e($val['duree_suivi']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Suivi : tarif</label>
                        <input type="text" name="prix_suivi" class="form-control" maxlength="30" value="<?= e($val['prix_suivi']) ?>" placeholder="50 €">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header"><h3>Contact et informations légales</h3></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">E-mail affiché <span class="text-muted">(facultatif)</span></label>
                        <input type="email" name="email_public" class="form-control" maxlength="255" value="<?= e($val['email_public']) ?>">
                        <p class="form-hint">Les demandes de rendez-vous arrivent de toute façon dans votre espace (menu « Demandes de RDV »).</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Téléphone affiché <span class="text-muted">(facultatif)</span></label>
                        <input type="tel" name="telephone_public" class="form-control" maxlength="30" value="<?= e($val['telephone_public']) ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Certification / école</label>
                        <input type="text" name="certification" class="form-control" maxlength="255" value="<?= e($val['certification']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">SIRET</label>
                        <input type="text" name="siret" class="form-control" maxlength="20" value="<?= e($val['siret']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-body">
                <label class="form-check" style="margin:0">
                    <input type="checkbox" name="publie" value="1" <?= !empty($val['publie']) ? 'checked' : '' ?>>
                    <span><strong>Publier ma page</strong> sur NaturoVisio (visible par le public et par Google)</span>
                </label>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</div>
