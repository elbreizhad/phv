<?php
/**
 * Mise en page du PHV : choix du modèle et personnalisation (logo, titre,
 * couleurs, polices, coordonnées, textes), avec aperçu en direct.
 */
require_once __DIR__ . '/../data/phv-style.php';

$db = getDB();
$userId = currentUserId();
$s = phvStyleCharger($db, $userId);
$modeles = phvStyleModeles();
$polices = phvStylePolices();
$praticien = phvStylePraticien($db, $userId, $s);
$logoUrl = phvStyleLogoUrl($s['logo']);
$retour = (int)getGet('retour');
?>
<style>
.ps-grille{display:grid;grid-template-columns:minmax(320px,440px) 1fr;gap:1.25rem;align-items:start}
.ps-apercu{position:sticky;top:1rem}
.ps-apercu iframe{width:100%;height:calc(100vh - 7rem);min-height:520px;border:1px solid var(--border,#d9e0da);border-radius:10px;background:#eef1ec}
.ps-apercu .ps-leg{font-size:.8rem;color:var(--text-muted,#667);margin:.35rem 0 0}
.ps-modeles{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:.6rem}
.ps-modele{position:relative;border:2px solid var(--border,#d9e0da);border-radius:10px;padding:.55rem;cursor:pointer;background:#fff;display:block}
.ps-modele input{position:absolute;opacity:0;pointer-events:none}
.ps-modele:has(input:checked){border-color:var(--primary,#2d5a3d);box-shadow:0 0 0 3px color-mix(in srgb,var(--primary,#2d5a3d) 20%,transparent)}
.ps-modele:has(input:focus-visible){outline:2px solid var(--primary,#2d5a3d);outline-offset:2px}
.ps-mini{height:54px;border-radius:6px;margin-bottom:.4rem;background:#f6f7f5;padding:6px;display:flex;flex-direction:column;gap:4px}
.ps-mini i{display:block;height:8px;border-radius:2px;background:#d8ddd9}
.ps-mini i.t{height:14px}
.ps-modele b{display:block;font-size:.9rem}
.ps-modele small{display:block;font-size:.72rem;color:var(--text-muted,#667);line-height:1.25}
.ps-couleurs{display:flex;gap:1rem;align-items:flex-end;flex-wrap:wrap}
.ps-couleurs input[type=color]{width:56px;height:38px;padding:2px;border:1px solid var(--border,#d9e0da);border-radius:6px;background:#fff;cursor:pointer}
.ps-check{display:flex;gap:.5rem;align-items:center;margin:.3rem 0;font-size:.92rem}
.ps-check input{width:18px;height:18px}
.ps-logo{display:flex;gap:.75rem;align-items:center;flex-wrap:wrap}
.ps-logo img{max-height:56px;max-width:140px;object-fit:contain;border:1px solid var(--border,#d9e0da);border-radius:6px;padding:4px;background:#fff}
.ps-seg{display:inline-flex;border:1px solid var(--border,#d9e0da);border-radius:8px;overflow:hidden}
.ps-seg label{padding:.35rem .7rem;cursor:pointer;font-size:.85rem;margin:0}
.ps-seg input{position:absolute;opacity:0;pointer-events:none}
.ps-seg label:has(input:checked){background:var(--primary,#2d5a3d);color:#fff}
.ps-actions{position:sticky;bottom:0;background:var(--bg,#f5f7f4);padding:.75rem 0;display:flex;gap:.5rem;flex-wrap:wrap;z-index:2}
details.card>summary{cursor:pointer;list-style:none;padding:1rem 1.25rem;font-weight:600}
details.card>summary::-webkit-details-marker{display:none}
details.card>summary::after{content:"▾";float:right;opacity:.6}
details.card:not([open])>summary::after{content:"▸"}
@media (max-width:980px){.ps-grille{grid-template-columns:1fr}.ps-apercu{position:static}.ps-apercu iframe{height:70vh}}
</style>

<div class="page-header">
    <div>
        <h1>Modèles de PHV</h1>
        <p class="subtitle">Choisissez un modèle, ajoutez votre logo et vos couleurs : vos programmes prennent l'identité de votre cabinet.</p>
    </div>
    <?php if ($retour): ?>
        <a class="btn btn-outline" href="<?= url('phv-beta-print', ['id' => $retour]) ?>">← Revenir au PHV</a>
    <?php endif; ?>
</div>

<div class="page-body animate-in">
<div class="ps-grille">
<form method="POST" enctype="multipart/form-data" id="psForm">
    <input type="hidden" name="action" value="phv-style-save">

    <div class="card mb-2">
        <div class="card-header"><h3>1. Modèle</h3></div>
        <div class="card-body">
            <div class="ps-modeles" role="radiogroup" aria-label="Modèle du document">
            <?php foreach ($modeles as $k => $m): ?>
                <label class="ps-modele">
                    <input type="radio" name="modele" value="<?= e($k) ?>" <?= $s['modele'] === $k ? 'checked' : '' ?>
                        data-couleur="<?= e($m['couleur']) ?>" data-couleur2="<?= e($m['couleur2']) ?>"
                        data-pt="<?= e($m['police_titres']) ?>" data-px="<?= e($m['police_texte']) ?>">
                    <span class="ps-mini" style="<?= $k === 'nature' ? 'background:#f4f0e6' : '' ?>">
                        <?php if ($k === 'classique'): ?><i class="t" style="background:<?= e($m['couleur']) ?>"></i><i style="width:45%;background:<?= e($m['couleur']) ?>"></i><i></i>
                        <?php elseif ($k === 'moderne'): ?><i class="t" style="width:70%;border-left:5px solid <?= e($m['couleur']) ?>;background:#e5ebec"></i><i style="width:38%;background:<?= e($m['couleur']) ?>"></i><i style="width:80%"></i>
                        <?php elseif ($k === 'epure'): ?><i class="t" style="width:60%;background:#cfd3d1"></i><i style="height:1px;background:<?= e($m['couleur2']) ?>"></i><i style="width:30%;background:<?= e($m['couleur']) ?>"></i>
                        <?php elseif ($k === 'nature'): ?><i class="t" style="border-radius:8px;background:#dde6d2"></i><i style="width:50%;border-radius:9px;background:#ecdcc0"></i><i style="width:80%"></i>
                        <?php else: ?><i class="t" style="width:70%;margin:0 auto;background:transparent;border-top:3px double <?= e($m['couleur2']) ?>;border-bottom:3px double <?= e($m['couleur2']) ?>"></i><i style="width:40%;margin:0 auto;background:<?= e($m['couleur']) ?>"></i><i style="width:80%;margin:0 auto"></i>
                        <?php endif; ?>
                    </span>
                    <b><?= e($m['nom']) ?></b>
                    <small><?= e($m['desc']) ?></small>
                </label>
            <?php endforeach; ?>
            </div>
            <p class="text-sm text-muted" style="margin:.6rem 0 0">Changer de modèle reprend ses couleurs et polices ; vous pouvez ensuite les modifier.</p>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header"><h3>2. Logo et titre</h3></div>
        <div class="card-body">
            <div class="form-group">
                <label class="form-label" for="psLogo">Logo du cabinet</label>
                <div class="ps-logo">
                    <img id="psLogoImg" src="<?= e($logoUrl ?? '') ?>" alt="Logo actuel" <?= $logoUrl ? '' : 'hidden' ?>>
                    <input type="file" name="logo_fichier" id="psLogo" accept="image/jpeg,image/png,image/webp" class="form-control" style="max-width:260px">
                </div>
                <small class="text-muted">JPEG, PNG ou WebP, 2 Mo maximum. Un fond transparent (PNG) rend mieux.</small>
                <?php if ($logoUrl): ?>
                    <label class="ps-check"><input type="checkbox" name="supprimer_logo" value="1" id="psSansLogo"> Retirer le logo</label>
                <?php endif; ?>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <span class="form-label">Position</span>
                    <div class="ps-seg">
                        <?php foreach (['gauche' => 'Gauche', 'centre' => 'Centré', 'droite' => 'Droite'] as $k => $l): ?>
                            <label><input type="radio" name="logo_position" value="<?= $k ?>" <?= $s['logo_position'] === $k ? 'checked' : '' ?>><?= $l ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="form-group">
                    <span class="form-label">Taille</span>
                    <div class="ps-seg">
                        <?php foreach (['s' => 'Petit', 'm' => 'Moyen', 'l' => 'Grand'] as $k => $l): ?>
                            <label><input type="radio" name="logo_taille" value="<?= $k ?>" <?= $s['logo_taille'] === $k ? 'checked' : '' ?>><?= $l ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="psTitre">Titre du document</label>
                <input type="text" name="titre" id="psTitre" class="form-control" maxlength="120" value="<?= e($s['titre']) ?>">
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label" for="psSous">Sous-titre</label>
                <input type="text" name="sous_titre" id="psSous" class="form-control" maxlength="160" value="<?= e($s['sous_titre']) ?>" placeholder="Laisser vide pour ne rien afficher">
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header"><h3>3. Couleurs et polices</h3></div>
        <div class="card-body">
            <div class="ps-couleurs">
                <div><label class="form-label" for="psC1">Principale</label><br><input type="color" name="couleur" id="psC1" value="<?= e($s['couleur']) ?>"></div>
                <div><label class="form-label" for="psC2">Secondaire</label><br><input type="color" name="couleur2" id="psC2" value="<?= e($s['couleur2']) ?>"></div>
                <button type="button" class="btn btn-sm btn-outline" id="psCouleursModele">Couleurs du modèle</button>
            </div>
            <div class="form-row" style="margin-top:1rem">
                <div class="form-group">
                    <label class="form-label" for="psPT">Police des titres</label>
                    <select name="police_titres" id="psPT" class="form-control">
                        <?php foreach ($polices as $k => $p): ?><option value="<?= e($k) ?>" style="font-family:<?= e($p[1]) ?>" <?= $s['police_titres'] === $k ? 'selected' : '' ?>><?= e($p[0]) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="psPX">Police du texte</label>
                    <select name="police_texte" id="psPX" class="form-control">
                        <?php foreach ($polices as $k => $p): ?><option value="<?= e($k) ?>" style="font-family:<?= e($p[1]) ?>" <?= $s['police_texte'] === $k ? 'selected' : '' ?>><?= e($p[0]) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header"><h3>4. Vos coordonnées</h3></div>
        <div class="card-body">
            <input type="hidden" name="infos[]" value="">
            <?php foreach (phvStyleInfos() as $k => $l): $val = $praticien['toutes'][$k] ?? ''; ?>
                <label class="ps-check">
                    <input type="checkbox" name="infos[]" value="<?= e($k) ?>" <?= in_array($k, $s['infos'], true) ? 'checked' : '' ?>>
                    <span><?= e($l) ?><?php if ($k !== 'mention'): ?> <small class="text-muted">— <?= $val !== '' ? e($val) : 'non renseigné' ?></small><?php endif; ?></span>
                </label>
            <?php endforeach; ?>
            <div class="form-group" style="margin:.6rem 0 0">
                <label class="form-label" for="psMention">Ma mention</label>
                <input type="text" name="mention" id="psMention" class="form-control" maxlength="120" value="<?= e($s['mention']) ?>" placeholder="Ex. : Naturopathe certifiée, praticienne en réflexologie">
            </div>
            <p class="text-sm text-muted" style="margin:.6rem 0 0">Adresse, téléphone, e-mail et site se modifient dans <a href="<?= url('parametres') ?>">Paramètres</a>.</p>
        </div>
    </div>

    <details class="card mb-2">
        <summary>5. Citation</summary>
        <div class="card-body" style="padding-top:0">
            <input type="hidden" name="citation_afficher" value="0">
            <label class="ps-check"><input type="checkbox" name="citation_afficher" value="1" <?= $s['citation_afficher'] ? 'checked' : '' ?>> Afficher une citation sous l'en-tête</label>
            <div class="form-group">
                <label class="form-label" for="psCit">Citation</label>
                <textarea name="citation" id="psCit" class="form-control" rows="2" maxlength="300"><?= e($s['citation']) ?></textarea>
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label" for="psCitA">Auteur</label>
                <input type="text" name="citation_auteur" id="psCitA" class="form-control" maxlength="80" value="<?= e($s['citation_auteur']) ?>">
            </div>
        </div>
    </details>

    <details class="card mb-2">
        <summary>6. Titres des parties</summary>
        <div class="card-body" style="padding-top:0">
            <?php foreach (phvStyleTitresDefaut() as $k => $defaut): ?>
                <div class="form-group">
                    <label class="form-label" for="psT<?= e($k) ?>"><?= e($defaut) ?></label>
                    <input type="text" name="titres[<?= e($k) ?>]" id="psT<?= e($k) ?>" class="form-control" maxlength="80" value="<?= e($s['titres'][$k]) ?>" placeholder="<?= e($defaut) ?>">
                </div>
            <?php endforeach; ?>
        </div>
    </details>

    <details class="card mb-2">
        <summary>7. Mot de fin et pied de page</summary>
        <div class="card-body" style="padding-top:0">
            <div class="form-group">
                <label class="form-label" for="psFin">Mot de fin</label>
                <textarea name="mot_fin" id="psFin" class="form-control" rows="3" maxlength="400" placeholder="Ex. : Allez-y pas à pas, chaque petit changement compte. Je reste disponible pour toute question."><?= e($s['mot_fin']) ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label" for="psSign">Signature</label>
                <input type="text" name="signature" id="psSign" class="form-control" maxlength="120" value="<?= e($s['signature']) ?>" placeholder="Ex. : <?= e($praticien['nom'] ?: 'Votre prénom') ?>, naturopathe">
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label" for="psPied">Pied de page</label>
                <textarea name="pied" id="psPied" class="form-control" rows="2" maxlength="300" placeholder="Ex. : Prochain rendez-vous conseillé dans 4 à 6 semaines"><?= e($s['pied']) ?></textarea>
                <small class="text-muted">La mention « ne remplace pas un avis médical » reste toujours affichée.</small>
            </div>
        </div>
    </details>

    <?php require_once __DIR__ . '/../data/phv-beta.php'; $mesModeles = phvModeles($db, $userId); ?>
    <details class="card mb-2" id="modeles"<?= getGet('ouvrir') === 'modeles' ? ' open' : '' ?>>
        <summary>8. Modèles de PHV</summary>
        <div class="card-body" style="padding-top:0">
            <div class="form-group">
                <label class="form-label" for="psModeleDefaut">Modèle de départ d'un nouveau PHV</label>
                <select name="modele_defaut" id="psModeleDefaut" class="form-control">
                    <?php foreach (phvModelesFixes() as $k => $lib): ?><option value="<?= $k ?>" <?= ($s['modele_defaut'] ?? 'base') === $k ? 'selected' : '' ?>><?= e($lib) ?></option><?php endforeach; ?>
                    <?php if ($mesModeles): ?><optgroup label="Mes modèles">
                        <?php foreach ($mesModeles as $id => $nom): ?><option value="<?= (int)$id ?>" <?= (string)($s['modele_defaut'] ?? '') === (string)$id ? 'selected' : '' ?>><?= e($nom) ?></option><?php endforeach; ?>
                    </optgroup><?php endif; ?>
                </select>
                <small class="text-muted">Le « Modèle de base » contient les parties habituelles (objectifs, alimentation, menu, activité, stress, compléments, autres conseils).</small>
            </div>
            <p class="form-label" style="margin-bottom:.35rem">Mes modèles</p>
            <?php if (!$mesModeles): ?>
                <p class="text-sm text-muted" style="margin:0">Aucun pour l'instant. Dans un PHV, composez le document puis cliquez sur « Enregistrer comme modèle » : vous le retrouverez ici et dans la liste « Modèle » du PHV.</p>
            <?php else: foreach ($mesModeles as $id => $nom): ?>
                <div class="d-flex gap-1" style="flex-wrap:wrap;align-items:center;margin:.35rem 0">
                    <input class="form-control" name="nom" form="pmRen<?= (int)$id ?>" value="<?= e($nom) ?>" maxlength="120" aria-label="Nom du modèle" style="flex:1;min-width:180px">
                    <button type="submit" class="btn btn-secondary btn-sm" form="pmRen<?= (int)$id ?>">Renommer</button>
                    <button type="submit" class="btn btn-outline btn-sm" form="pmSup<?= (int)$id ?>" onclick="return confirm('Supprimer ce modèle ? Les PHV déjà faits avec ne changent pas.')">Supprimer</button>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </details>

    <div class="ps-actions">
        <button type="submit" class="btn btn-primary">Enregistrer la mise en page</button>
        <button type="submit" name="reinitialiser" value="1" class="btn btn-outline" id="psReinit">Tout remettre par défaut</button>
    </div>
</form>

<?php foreach ($mesModeles as $id => $nom): ?>
    <form method="POST" id="pmRen<?= (int)$id ?>" action="<?= url('phv-style') ?>" hidden><input type="hidden" name="action" value="phv-modele"><input type="hidden" name="op" value="renommer"><input type="hidden" name="id" value="<?= (int)$id ?>"></form>
    <form method="POST" id="pmSup<?= (int)$id ?>" action="<?= url('phv-style') ?>" hidden><input type="hidden" name="action" value="phv-modele"><input type="hidden" name="op" value="supprimer"><input type="hidden" name="id" value="<?= (int)$id ?>"></form>
<?php endforeach; ?>
<div class="ps-apercu">
    <iframe id="psApercu" title="Aperçu du PHV" src="<?= url('phv-style-apercu') ?>"></iframe>
    <p class="ps-leg">Aperçu sur un exemple fictif. Les changements s'affichent tout de suite ; pensez à enregistrer.</p>
</div>
</div>
</div>

<script>
(function () {
    var form = document.getElementById('psForm');
    var frame = document.getElementById('psApercu');
    var base = <?= json_encode(url('phv-style-apercu')) ?>;
    var logoInput = document.getElementById('psLogo');
    var logoImg = document.getElementById('psLogoImg');
    var logoData = null;
    var minuteur = null;

    function adresse() {
        var fd = new FormData(form);
        var p = new URLSearchParams();
        fd.forEach(function (v, k) {
            if (k === 'action' || k === 'logo_fichier' || k === 'reinitialiser') { return; }
            p.append(k, v);
        });
        return base + '&' + p.toString();
    }
    function rafraichir() {
        clearTimeout(minuteur);
        minuteur = setTimeout(function () {
            var y = 0;
            try { y = frame.contentWindow.scrollY; } catch (e) {}
            frame.dataset.y = y;
            frame.src = adresse();
        }, 300);
    }
    frame.addEventListener('load', function () {
        try {
            var w = frame.contentWindow, d = frame.contentDocument;
            if (frame.dataset.y) { w.scrollTo(0, +frame.dataset.y); }
            var sans = document.getElementById('psSansLogo');
            if (logoData && !(sans && sans.checked)) {
                var zone = d.querySelector('.ent-logo');
                if (!zone) {
                    zone = d.createElement('div');
                    zone.className = 'ent-logo';
                    var ent = d.querySelector('.ent');
                    if (ent) { ent.insertBefore(zone, ent.firstChild); }
                }
                zone.innerHTML = '';
                var img = d.createElement('img');
                img.src = logoData;
                img.alt = 'Logo';
                zone.appendChild(img);
            }
        } catch (e) {}
    });
    form.addEventListener('input', rafraichir);
    form.addEventListener('change', function (ev) {
        var t = ev.target;
        if (t.name === 'modele') {
            document.getElementById('psC1').value = t.dataset.couleur;
            document.getElementById('psC2').value = t.dataset.couleur2;
            document.getElementById('psPT').value = t.dataset.pt;
            document.getElementById('psPX').value = t.dataset.px;
        }
        rafraichir();
    });
    document.getElementById('psCouleursModele').addEventListener('click', function () {
        var m = form.querySelector('input[name=modele]:checked');
        if (!m) { return; }
        document.getElementById('psC1').value = m.dataset.couleur;
        document.getElementById('psC2').value = m.dataset.couleur2;
        rafraichir();
    });
    logoInput.addEventListener('change', function () {
        var f = logoInput.files && logoInput.files[0];
        logoData = null;
        if (!f) { rafraichir(); return; }
        if (f.size > 2 * 1024 * 1024 || !/^image\/(jpeg|png|webp)$/.test(f.type)) {
            alert('Logo refusé : image JPEG, PNG ou WebP de 2 Mo maximum.');
            logoInput.value = '';
            return;
        }
        var r = new FileReader();
        r.onload = function () {
            logoData = r.result;
            logoImg.src = logoData;
            logoImg.hidden = false;
            var sans = document.getElementById('psSansLogo');
            if (sans) { sans.checked = false; }
            rafraichir();
        };
        r.readAsDataURL(f);
    });
    document.getElementById('psReinit').addEventListener('click', function (ev) {
        if (!confirm('Remettre toute la mise en page par défaut (modèle Classique) ? Votre logo est conservé.')) {
            ev.preventDefault();
        }
    });
})();
</script>
