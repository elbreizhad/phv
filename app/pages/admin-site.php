<?php
/**
 * Administration - Site public : liste d'attente, candidatures de
 * naturopathes fondateurs, relecteurs des articles (« Relu par »).
 */
require_once __DIR__ . '/../data/site-public.php';
$db = getDB();
$onglet = in_array($_GET['onglet'] ?? '', ['attente', 'candidatures', 'relecteurs', 'tchat'], true) ? $_GET['onglet'] : 'attente';

try {
    $attente = $db->query("SELECT * FROM liste_attente ORDER BY created_at DESC")->fetchAll();
    $candidatures = $db->query("SELECT * FROM candidatures_fondateurs ORDER BY FIELD(statut,'nouvelle','contactee','acceptee','refusee'), created_at DESC")->fetchAll();
    $relecteurs = $db->query("SELECT slug, user_id, relu_le FROM article_relecteurs")->fetchAll(PDO::FETCH_UNIQUE);
    $praticiens = $db->query("SELECT u.id, pp.nom_affiche, pp.publie FROM praticien_pages pp JOIN users u ON u.id = pp.user_id WHERE u.actif = 1 ORDER BY pp.nom_affiche")->fetchAll();
    $schemaOk = true;
    $fils = $db->query("SELECT f.*, (SELECT COUNT(*) FROM tchat_messages m WHERE m.fil_id = f.id) AS nb FROM tchat_fils f ORDER BY f.lu, f.maj_at DESC LIMIT 200")->fetchAll();
} catch (PDOException $e) {
    $attente = $candidatures = $relecteurs = $praticiens = $fils = [];
    $schemaOk = false;
}
$articles = siteArticlesPublic();
$parTheme = [];
foreach ($attente as $a) {
    $parTheme[$a['theme']] = ($parTheme[$a['theme']] ?? 0) + 1;
}
arsort($parTheme);
$nbNouvelles = count(array_filter($candidatures, fn($c) => $c['statut'] === 'nouvelle'));
$statuts = ['nouvelle' => 'Nouvelle', 'contactee' => 'Contactée', 'acceptee' => 'Acceptée', 'refusee' => 'Refusée'];
$siteUrl = defined('SITE_PUBLIC_URL') ? rtrim(SITE_PUBLIC_URL, '/') : 'https://naturovisio.fr';
?>

<div class="page-header">
    <div>
        <h1>Administration — Site public</h1>
        <p class="subtitle">Liste d'attente, candidatures de naturopathes fondateurs, relecteurs des articles et tchat du site</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$schemaOk): ?>
        <div class="alert alert-warning">Les tables ne sont pas encore créées : lancez un déploiement (deploy.php) pour les mettre en place.</div>
    <?php endif; ?>

    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1.5rem;">
        <a class="btn <?= $onglet === 'attente' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'attente']) ?>">Liste d'attente (<?= count($attente) ?>)</a>
        <a class="btn <?= $onglet === 'candidatures' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'candidatures']) ?>">Candidatures fondateurs (<?= count($candidatures) ?><?= $nbNouvelles ? ', ' . $nbNouvelles . ' nouvelle' . ($nbNouvelles > 1 ? 's' : '') : '' ?>)</a>
        <a class="btn <?= $onglet === 'relecteurs' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'relecteurs']) ?>">Relecteurs des articles (<?= count($relecteurs) ?>)</a>
        <?php $nbNonLus = count(array_filter($fils, fn($f) => !$f['lu'])); ?>
        <a class="btn <?= $onglet === 'tchat' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'tchat']) ?>">Tchat (<?= count($fils) ?><?= $nbNonLus ? ', ' . $nbNonLus . ' à lire' : '' ?>)</a>
    </div>

<?php if ($onglet === 'attente'): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p style="margin-top:0;"><strong><?= count($attente) ?></strong> personne<?= count($attente) > 1 ? 's' : '' ?> à prévenir à l'ouverture des rendez-vous.
            <?php if ($attente): ?><a class="btn btn-outline btn-sm" href="<?= url('admin-site-export', ['quoi' => 'attente']) ?>">Exporter (CSV)</a><?php endif; ?></p>
            <?php if ($parTheme): ?>
            <p class="text-muted text-sm" style="margin-bottom:0;">Par thème : <?= e(implode(' · ', array_map(fn($k, $n) => siteThemeLibelle($k) . ' ' . $n, array_keys($parTheme), $parTheme))) ?></p>
            <?php endif; ?>
            <p class="text-muted text-sm" style="margin-bottom:0;">Ces personnes ont accepté un seul e-mail, à l'ouverture. Une fois l'e-mail envoyé, indiquez-le ici : les adresses s'effacent seules 3 mois après.</p>
            <?php $aPrevenir = count(array_filter($attente, fn($a) => empty($a['prevenu_at']))); if ($aPrevenir): ?>
            <form method="POST" style="margin-top:.75rem" onsubmit="return confirm('L\'e-mail d\'ouverture a bien été envoyé à ces <?= $aPrevenir ?> personne(s) ?');">
                <input type="hidden" name="action" value="admin-attente-prevenue">
                <button type="submit" class="btn btn-outline btn-sm">L'e-mail d'ouverture est envoyé</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="card"><div class="card-body" style="padding:0;">
        <table class="table">
            <thead><tr><th>E-mail</th><th>Thème</th><th>Inscription</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($attente as $a): ?>
                <tr>
                    <td><?= e($a['email']) ?></td>
                    <td><?= e(siteThemeLibelle($a['theme'])) ?></td>
                    <td class="text-muted"><?= formatDate($a['created_at']) ?><?= !empty($a['prevenu_at']) ? ' · prévenue le ' . formatDate($a['prevenu_at']) : '' ?></td>
                    <td class="actions">
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Supprimer cette adresse de la liste ?');">
                            <input type="hidden" name="action" value="admin-attente-supprimer">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button type="submit" class="btn btn-outline btn-sm">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$attente): ?>
                <tr><td colspan="4" class="text-muted" style="padding:1rem;">Personne pour l'instant. Le formulaire « Me prévenir » est affiché sur le site tant que la prise de rendez-vous est fermée.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div></div>

<?php elseif ($onglet === 'candidatures'): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p style="margin:0;">Page d'invitation à envoyer aux naturopathes : <a href="<?= e($siteUrl) ?>/fondateurs" target="_blank" rel="noopener"><?= e($siteUrl) ?>/fondateurs</a> (non référencée par Google).
            Pour leur offrir l'accès : <a href="<?= url('admin-codes') ?>">Codes d'essai</a>.</p>
        </div>
    </div>
    <?php foreach ($candidatures as $c): ?>
    <div class="card" style="margin-bottom:1rem;">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start;">
                <div>
                    <h3 style="margin:0 0 .3rem;"><?= e($c['prenom'] . ' ' . $c['nom']) ?></h3>
                    <p class="text-muted text-sm" style="margin:0;">
                        <a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a>
                        <?= $c['telephone'] ? ' · ' . e($c['telephone']) : '' ?>
                        <?= $c['ville'] ? ' · ' . e($c['ville']) : '' ?>
                        · reçue le <?= formatDate($c['created_at']) ?>
                    </p>
                </div>
                <form method="POST" style="display:flex;gap:.5rem;align-items:center;">
                    <input type="hidden" name="action" value="admin-candidature-statut">
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <select name="statut" class="form-control" style="width:auto;">
                        <?php foreach ($statuts as $k => $l): ?><option value="<?= $k ?>"<?= $c['statut'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">Enregistrer</button>
                </form>
            </div>
            <p style="margin:.7rem 0 0;" class="text-sm">
                <?php if ($c['specialites']): ?><strong>Thèmes :</strong> <?= e(implode(', ', array_map('siteThemeLibelle', explode(',', $c['specialites'])))) ?><br><?php endif; ?>
                <?php if ($c['formation']): ?><strong>Formation :</strong> <?= e($c['formation']) ?><br><?php endif; ?>
                <?php if ($c['lien']): ?><strong>Lien :</strong> <?= e($c['lien']) ?><br><?php endif; ?>
                <?php if ($c['message']): ?><strong>Message :</strong> <?= nl2br(e($c['message'])) ?><?php endif; ?>
            </p>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if (!$candidatures): ?>
        <div class="card"><div class="card-body text-muted">Aucune candidature pour l'instant.</div></div>
    <?php endif; ?>

<?php elseif ($onglet === 'relecteurs'): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p style="margin-top:0;">Associez un naturopathe qui a <strong>réellement relu</strong> l'article : il apparaît sur la page (« Relu par … », avec un lien vers sa fiche) et l'article apparaît sur sa fiche.
            Sans relecteur, l'article reste signé « L'équipe NaturoVisio ».</p>
            <p class="text-muted text-sm" style="margin-bottom:0;">La mention n'est affichée que si la page publique du naturopathe est publiée et visible. Ne jamais indiquer un relecteur qui n'a pas relu l'article.</p>
        </div>
    </div>
    <?php if (!$articles): ?>
        <div class="alert alert-warning">Les articles du site public sont introuvables depuis l'appli (dossier du site non accessible). Indiquez SITE_TARGET_DIR dans config/deploy-config.php.</div>
    <?php elseif (!$praticiens): ?>
        <div class="alert alert-info">Aucun naturopathe n'a encore de page publique : créez-la d'abord (menu « Ma page publique » de son compte).</div>
    <?php else: ?>
    <form method="POST">
        <input type="hidden" name="action" value="admin-relecteurs-save">
        <div class="card"><div class="card-body" style="padding:0;">
            <table class="table">
                <thead><tr><th>Article</th><th>Relu par</th><th>Date de relecture</th></tr></thead>
                <tbody>
                <?php $catPrec = null; foreach ($articles as $slug => $a): ?>
                    <?php if ($a['cat'] !== $catPrec): $catPrec = $a['cat']; ?>
                        <tr><td colspan="3" style="background:var(--gray-50,#f7f7f5);font-weight:600;"><?= e($a['cat_label']) ?></td></tr>
                    <?php endif; $r = $relecteurs[$slug] ?? null; ?>
                    <tr>
                        <td><a href="<?= e($siteUrl . '/questions/' . $slug) ?>" target="_blank" rel="noopener"><?= e($a['q']) ?></a></td>
                        <td>
                            <select name="relecteur[<?= e($slug) ?>]" class="form-control" style="min-width:12rem;">
                                <option value="">—</option>
                                <?php foreach ($praticiens as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"<?= $r && (int) $r['user_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['nom_affiche']) ?><?= $p['publie'] ? '' : ' (page non publiée)' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="date" name="relu_le[<?= e($slug) ?>]" class="form-control" value="<?= e($r['relu_le'] ?? '') ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
        <p style="margin-top:1rem;"><button type="submit" class="btn btn-primary">Enregistrer les relecteurs</button>
        <span class="text-muted text-sm">Date vide : la date du jour est utilisée.</span></p>
    </form>
    <?php endif; ?>
<?php elseif ($onglet === 'tchat'):
    $dossierSite = siteDossierPublic();
    if ($dossierSite) {
        require_once $dossierSite . '/includes/tchat-ia.php';
    }
    $tr = $dossierSite ? tchatReglages($db) : ['actif' => false, 'token' => '', 'chat' => '', 'secret' => '', 'ia_site' => false, 'ia_appli' => false, 'appli' => false];
    $iaPrete = $dossierSite && tchatIaConfig() !== null;
    $tgEtat = ($tr['token'] !== '' && getGet('etat') === '1' && $dossierSite) ? telegramEtat($tr['token']) : null;
    $filOuvert = (string) getGet('fil');
?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <h3 style="margin-top:0;">Réglages : bulle « Une question ? » et Telegram</h3>
            <p class="text-sm text-muted">Les visiteurs posent leur question dans la bulle du site. Vous recevez une alerte Telegram ; appuyez longuement dessus, « Répondre » : votre réponse s'affiche dans la bulle (ou part par e-mail si le visiteur a quitté le site). Telegram ne reçoit que le prénom et les messages, jamais l'e-mail ni le téléphone.</p>
            <ol class="text-sm">
                <li>Dans Telegram, écrivez à <strong>@BotFather</strong>, envoyez <code>/newbot</code> et choisissez un nom (ex. « NaturoVisio questions »). Il vous donne une clé.</li>
                <li>Collez la clé ci-dessous, ouvrez votre nouveau bot dans Telegram et envoyez-lui <code>/start</code>.</li>
                <li>Cliquez « Trouver mon identifiant », puis « Envoyer un test ». Cochez « Afficher la bulle » et enregistrez.</li>
            </ol>
            <?php if (!$dossierSite): ?><div class="alert alert-warning">Dossier du site public introuvable depuis l'appli : réglez SITE_TARGET_DIR.</div><?php endif; ?>
            <form method="POST" style="display:grid;gap:.8rem;max-width:560px;">
                <input type="hidden" name="action" value="admin-tchat-reglages">
                <label>Clé du bot<input type="password" name="telegram_token" class="form-control" value="<?= e($tr['token']) ?>" autocomplete="off" placeholder="123456789:AA…"></label>
                <label>Identifiant de discussion<input type="text" name="telegram_chat_id" class="form-control" value="<?= e($tr['chat']) ?>" placeholder="rempli par « Trouver mon identifiant »"></label>
                <label style="display:flex;gap:.5rem;align-items:center;"><input type="checkbox" name="tchat_actif" value="1"<?= $tr['actif'] ? ' checked' : '' ?>> Afficher la bulle « Une question ? » sur le site</label>
                <label style="display:flex;gap:.5rem;align-items:center;"><input type="checkbox" name="tchat_appli" value="1"<?= $tr['appli'] ? ' checked' : '' ?>> Afficher la bulle « Aide » dans l'appli, pour les praticiens</label>
                <fieldset style="border:1px solid var(--border,#e5e0d5);border-radius:10px;padding:.7rem .9rem;margin:0;">
                    <legend class="text-sm" style="padding:0 .3rem;"><strong>Assistant IA</strong> : répond tout de suite, vous gardez la main</legend>
                    <label style="display:flex;gap:.5rem;align-items:center;"><input type="checkbox" name="tchat_ia_site" value="1"<?= $tr['ia_site'] ? ' checked' : '' ?>> Dans la bulle du site (visiteurs)</label>
                    <label style="display:flex;gap:.5rem;align-items:center;margin-top:.3rem;"><input type="checkbox" name="tchat_ia_appli" value="1"<?= $tr['ia_appli'] ? ' checked' : '' ?>> Dans la bulle « Aide » de l'appli (praticiens)</label>
                    <p class="text-sm text-muted" style="margin:.5rem 0 0;">Il utilise la clé Claude et le modèle « questions » d'<a href="<?= url('admin-ia') ?>">Administration &gt; IA</a><?= $iaPrete ? '' : ' <strong style="color:var(--danger,#b00);">(clé absente ou IA désactivée : l\'assistant ne répondra pas)</strong>' ?>. Pas de conseil de santé personnalisé, pas de dosage, pas de tarif ; il renvoie vers les articles, un naturopathe ou un médecin. Chaque réponse vous arrive sur Telegram ; si vous répondez, il se tait 30 minutes. Plafonds : 12 réponses par discussion, 400 par jour.</p>
                </fieldset>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                    <button type="submit" name="op" value="trouver" class="btn btn-outline">Trouver mon identifiant</button>
                    <button type="submit" name="op" value="tester" class="btn btn-outline">Envoyer un test</button>
                    <a class="btn btn-outline" href="<?= url('admin-site', ['onglet' => 'tchat', 'etat' => 1]) ?>">Vérifier le branchement</a>
                </div>
            </form>
            <?php if ($tgEtat !== null): ?>
                <p class="text-sm" style="margin:.8rem 0 0;">Réponses Telegram envoyées à : <code><?= e($tgEtat['url'] ?? '(aucune adresse)') ?></code>
                <?= !empty($tgEtat['last_error_message']) ? '<br>Dernière erreur : ' . e($tgEtat['last_error_message']) : '' ?>
                <?= !empty($tgEtat['pending_update_count']) ? '<br>Messages en attente : ' . (int) $tgEtat['pending_update_count'] : '' ?></p>
            <?php elseif (getGet('etat') === '1'): ?>
                <p class="text-sm" style="margin:.8rem 0 0;color:var(--danger,#b00);">Telegram ne répond pas : vérifiez la clé du bot.</p>
            <?php endif; ?>
            <p class="text-sm text-muted" style="margin:.8rem 0 0;">Tant que la bulle n'est pas affichée, vous la voyez quand même sur le site en aperçu administrateur.</p>
        </div>
    </div>

    <?php if (!$fils): ?>
        <p class="text-muted">Aucune discussion pour le moment.</p>
    <?php endif; ?>
    <?php foreach ($fils as $f):
        $ouvert = $filOuvert === $f['id'];
        $msgs = $ouvert && $dossierSite ? tchatMessages($db, $f['id']) : [];
        if ($ouvert && !$f['lu']) {
            $db->prepare("UPDATE tchat_fils SET lu = 1 WHERE id = ?")->execute([$f['id']]);
        }
    ?>
    <div class="card" style="margin-bottom:1rem;<?= !$f['lu'] ? 'border-left:4px solid var(--primary,#3f6b4f);' : '' ?>">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start;">
                <div>
                    <h3 style="margin:0 0 .3rem;"><?= e($f['prenom']) ?> <?= ($f['origine'] ?? 'site') === 'appli' ? '<span class="badge badge-info">Appli · praticien</span>' : '' ?> <?= !$f['lu'] ? '<span class="badge badge-warning">à lire</span>' : '' ?></h3>
                    <p class="text-muted text-sm" style="margin:0;">
                        <?= $f['email'] ? '<a href="mailto:' . e($f['email']) . '">' . e($f['email']) . '</a>' : '' ?>
                        <?= $f['telephone'] ? e($f['telephone']) : '' ?>
                        · <?= (int) $f['nb'] ?> message(s) · dernier le <?= formatDate($f['maj_at']) ?> à <?= date('H:i', strtotime($f['maj_at'])) ?>
                        <?= $f['page'] ? ' · depuis <a href="' . e($siteUrl . $f['page']) . '" target="_blank" rel="noopener">' . e($f['page']) . '</a>' : '' ?>
                    </p>
                </div>
                <div style="display:flex;gap:.5rem;">
                    <a class="btn btn-outline btn-sm" href="<?= url('admin-site', $ouvert ? ['onglet' => 'tchat'] : ['onglet' => 'tchat', 'fil' => $f['id']]) ?>#fil-<?= e($f['id']) ?>"><?= $ouvert ? 'Fermer' : 'Ouvrir' ?></a>
                    <form method="POST" onsubmit="return confirm('Supprimer cette discussion ?');">
                        <input type="hidden" name="action" value="admin-tchat-supprimer">
                        <input type="hidden" name="fil" value="<?= e($f['id']) ?>">
                        <button type="submit" class="btn btn-outline btn-sm">Supprimer</button>
                    </form>
                </div>
            </div>
            <?php if ($ouvert): ?>
            <div id="fil-<?= e($f['id']) ?>" style="margin-top:1rem;display:grid;gap:.5rem;">
                <?php foreach ($msgs as $m): ?>
                    <div style="max-width:80%;padding:.5rem .8rem;border-radius:12px;<?= $m['de'] === 'equipe' ? 'justify-self:end;background:var(--primary-light,#e3ede4);' : ($m['de'] === 'ia' ? 'justify-self:end;background:#fff;border:1px dashed var(--border,#d8d0c0);' : 'background:var(--bg-alt,#f4f1ea);') ?>">
                        <div style="white-space:pre-wrap;"><?= e($m['texte']) ?></div>
                        <div class="text-muted" style="font-size:.75rem;"><?= ['equipe' => 'Équipe', 'ia' => 'Assistant IA'][$m['de']] ?? e($f['prenom']) ?> · <?= formatDate($m['created_at']) ?> <?= date('H:i', strtotime($m['created_at'])) ?></div>
                    </div>
                <?php endforeach; ?>
                <form method="POST" style="display:flex;gap:.5rem;margin-top:.5rem;">
                    <input type="hidden" name="action" value="admin-tchat-repondre">
                    <input type="hidden" name="fil" value="<?= e($f['id']) ?>">
                    <textarea name="texte" class="form-control" rows="2" maxlength="2000" placeholder="Votre réponse (affichée dans la bulle du visiteur)" required></textarea>
                    <button type="submit" class="btn btn-primary">Répondre</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
</div>
