<?php
/**
 * Page d'un praticien, composée de modules (constructeur « Ma page publique » de l'appli).
 * Aussi utilisée pour l'aperçu en direct du constructeur : pages/apercu-praticien.php
 * définit alors $apercu = true, $p (page + brouillon) et $blocs.
 *
 * @var string $slug
 */
require_once __DIR__ . '/../includes/page-praticien.php';

$apercu = $apercu ?? false;
if (!$apercu) {
    try {
        $p = getPraticien($slug);
    } catch (Throwable $e) {
        $p = null;
    }
    if (!$p) {
        notFound();
    }
    $blocs = ppBlocs($p);
}
$app = ppApparenceNettoyer(json_decode((string) ($p['apparence'] ?? ''), true));
$visibles = array_values(array_filter($blocs, fn($b) => $b['visible']));
$parType = [];
foreach ($visibles as $b) {
    $parType[$b['type']] ??= $b;
}

if (!$apercu) {
    startSession();
    $flash = $_SESSION['demande_flash'] ?? null;
    $old = $_SESSION['demande_old'] ?? [];
    unset($_SESSION['demande_flash'], $_SESSION['demande_old']);
    $csrf = csrfToken();
} else {
    $flash = null;
    $old = [];
    $csrf = '';
}

$themes = siteThemes();
$pThemes = array_values(array_filter(explode(',', (string) $p['themes']), fn($t) => isset($themes[$t])));
$url = praticienUrl($p['slug']);
$modalite = $p['modalites'] ?? 'visio';
$ville = (string) ($p['ville'] ?? '');
$ouTexte = praticienOu($p);
$titreBas = mb_strtolower($p['titre'], 'UTF-8');
$desc = $p['accroche'] ?: ($p['nom_affiche'] . ', ' . $titreBas . ' ' . $ouTexte . '. Programme d\'hygiène vitale personnalisé.');
$photoUrl = fn(?string $f) => $f ? rtrim(SITE_APP_URL, '/') . '/uploads/' . $f : null;
$portrait = $photoUrl(ppPhotoValide($p['photo'] ?? null));
$offres = isset($parType['seances']) ? siteOffres($parType['seances'], (int) $p['user_id']) : [];
$siteOuvert = rdvOuvert();
$creneaux = ($siteOuvert || $apercu) && siteCreneaux((int) $p['user_id'], $parType['rdv'] ?? []);

$service = [
    '@context' => 'https://schema.org',
    '@type' => 'ProfessionalService',
    'name' => $p['nom_affiche'] . ', ' . $p['titre'],
    'url' => $url,
    'description' => $desc,
    'areaServed' => ['@type' => 'Country', 'name' => 'France'],
    'parentOrganization' => ['@type' => 'Organization', 'name' => 'NaturoVisio', 'url' => siteUrl('/')],
];
if ($portrait) {
    $service['image'] = $portrait;
}
if ($ville !== '' || isset($parType['cabinet'])) {
    $service['address'] = array_filter(['@type' => 'PostalAddress', 'streetAddress' => $parType['cabinet']['adresse'] ?? null, 'addressLocality' => $ville ?: null, 'addressCountry' => 'FR']);
}
if (!empty($p['certification'])) {
    $service['hasCredential'] = ['@type' => 'EducationalOccupationalCredential', 'name' => $p['certification']];
}
if (!empty($offres[0]['prix'])) {
    $service['priceRange'] = $offres[0]['prix'];
}
$jsonld = [$service];
if (isset($parType['faq']) && $parType['faq']['questions']) {
    $jsonld[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => [
        '@type' => 'Question', 'name' => $q['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['r']],
    ], array_filter($parType['faq']['questions'], fn($q) => $q['q'] !== '' && $q['r'] !== ''))];
}

$meta = [
    'title' => $p['nom_affiche'] . ', ' . $titreBas . ' ' . $ouTexte . ' | NaturoVisio',
    'description' => mb_strimwidth($desc, 0, 155, '…', 'UTF-8'),
    'canonical' => $apercu ? null : $url,
    'noindex' => $apercu,
    'og_type' => 'profile',
    'jsonld' => $apercu ? [] : $jsonld,
    'css' => ['/assets/praticien.css'],
];
if ($portrait) {
    $meta['og_image'] = $portrait;
}
$v = fn(string $k) => h($old[$k] ?? '');

/** Paragraphes, puces (« - ») et retours à la ligne. */
$paras = function (string $t): string {
    $html = '';
    foreach (preg_split('/\n{2,}/', trim($t)) as $bloc) {
        $lignes = explode("\n", $bloc);
        if (count(array_filter($lignes, fn($l) => preg_match('/^\s*[-•]\s+/', $l))) === count($lignes)) {
            $html .= '<ul>' . implode('', array_map(fn($l) => '<li>' . h(preg_replace('/^\s*[-•]\s+/', '', $l)) . '</li>', $lignes)) . '</ul>';
        } else {
            $html .= '<p>' . nl2br(h($bloc)) . '</p>';
        }
    }
    return $html;
};
$c = ppCouleurs()[$app['couleur']];
$var = fn(array $paire) => 'light-dark(' . $paire[0] . ',' . $paire[1] . ')';
$styleCouleurs = '--sage:' . $var($c['a']) . ';--sage-deep:' . $var($c['d']) . ';--sage-tint:' . $var($c['t']) . ';--clay:' . $var($c['c']);

require __DIR__ . '/../includes/header.php';
?>
<?php if ($apercu): ?><div class="apercu-bar">Aperçu de votre page : rien n'est publié tant que vous n'avez pas enregistré.</div><?php endif; ?>
<div class="pp pp-entete-<?= h($app['entete']) ?> pp-police-<?= h($app['police']) ?>" style="<?= h($styleCouleurs) ?>">

<section class="hero pp-hero">
  <div class="wrap<?= $portrait ? ' avec-photo' : '' ?>">
    <div>
      <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › <a href="<?= h(siteUrl('/naturopathes')) ?>">Naturopathes</a> › <?= h($p['nom_affiche']) ?></nav>
      <?php if ($portrait && $app['entete'] === 'centre'): ?><img class="pp-portrait" src="<?= h($portrait) ?>" alt="<?= h($p['nom_affiche']) ?>" width="160" height="160"><?php endif; ?>
      <span class="eyebrow"><?= h($p['titre']) ?> · <?= h($ouTexte) ?></span>
      <h1><?= h($p['nom_affiche']) ?></h1>
      <?php if ($p['accroche']): ?><p class="lead"><?= h($p['accroche']) ?></p><?php endif; ?>
      <?php if (!empty($p['certification'])): ?><p class="cred"><?= preg_match('/^\s*(certif|dipl[oô]m)/iu', $p['certification']) ? '' : 'Certification : ' ?><?= h($p['certification']) ?></p><?php endif; ?>
      <?php if ($pThemes): ?>
        <div class="tagline"><?php foreach ($pThemes as $t): ?><span><?= h($themes[$t]) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
      <div class="actions">
        <a class="btn btn-primary" href="#reserver"><?= $siteOuvert || $apercu ? 'Prendre rendez-vous' : 'Être prévenu(e) de l\'ouverture' ?></a>
        <?php if ($offres): ?><a class="btn btn-ghost" href="#seances">Voir les séances</a><?php endif; ?>
      </div>
    </div>
    <?php if ($portrait && $app['entete'] !== 'centre'): ?><img class="pp-portrait" src="<?= h($portrait) ?>" alt="<?= h($p['nom_affiche']) ?>" width="420" height="420"><?php endif; ?>
  </div>
</section>

<?php $alt = false; foreach ($visibles as $b):
    $t = $b['type'];
    if ($t === 'rdv') {
        $rdv = $b;
        // la prise de rendez-vous garde sa place dans l'ordre choisi
    }
    $titre = $b['titre'];
    $ancre = $t === 'seances' ? 'seances' : ($t === 'rdv' ? 'reserver' : 'm-' . $b['id']);
    $alt = !$alt;
    $cls = 'pp-m pp-m-' . $t . ($alt ? ' pp-alt' : '');

    if ($t === 'articles') {
        $relus = array_values(array_filter(array_map('siteQuestionBySlug', articlesReluesPar((int) $p['user_id']))));
        if (!$relus) { $alt = !$alt; continue; }
    }
    if (ppBlocVide($b, $p) || ($t === 'seances' && !array_filter($offres, fn($o) => $o['nom'] !== '') && $b['note'] === '')) {
        $alt = !$alt;
        if ($apercu): ?>
<section class="pp-m" id="<?= h($ancre) ?>"><div class="wrap"><p class="rv-note">« <?= h($titre ?: ppModules()[$t]['label']) ?> » est vide : les visiteurs ne le voient pas. Remplissez-le ou retirez-le.</p></div></section>
        <?php endif;
        continue;
    }

    if ($t === 'rdv'):
        $rdvTexte = $b['intro'] ?: ($creneaux ? 'Choisissez votre séance et l\'heure qui vous convient' . (resaReglages(db(), (int) $p['user_id'])['validation'] ? ' : ' . $p['nom_affiche'] . ' confirme ensuite votre rendez-vous.' : ' : votre rendez-vous est confirmé tout de suite.') : 'Indiquez vos disponibilités : ' . $p['nom_affiche'] . ' vous recontacte pour confirmer le créneau' . ($modalite === 'cabinet' ? '.' : ' et, pour une séance en visio, vous envoyer le lien.'));
        if (!$siteOuvert && !$apercu): ?>
<section class="ask" id="reserver"><div class="wrap"><?= rdvBientot('La prise de rendez-vous avec ' . $p['nom_affiche'] . ' ouvre bientôt') ?></div></section>
        <?php else: ?>
<section class="book ask" id="reserver">
  <div class="wrap">
    <div>
      <span class="eyebrow"><?= h($titre ?: 'Prendre rendez-vous') ?></span>
      <h2><?= $creneaux ? 'Réserver' : 'Demander' ?> une séance avec <?= h($p['nom_affiche']) ?></h2>
      <?= $paras($rdvTexte) ?>
      <?php if ($apercu && !$siteOuvert): ?><p class="rv-note">Dans l'aperçu seulement : les visiteurs voient « Bientôt » tant que la prise de rendez-vous n'est pas ouverte sur naturovisio.fr.</p><?php endif; ?>
      <p class="hint">Pour protéger vos données de santé, ne détaillez pas votre dossier médical ici : vous en parlerez pendant la séance.</p>
      <?php if ($p['email_public'] || $p['telephone_public']): ?>
      <ul class="contact-list">
        <?php if ($p['email_public']): ?><li><b>E-mail</b><?= h($p['email_public']) ?></li><?php endif; ?>
        <?php if ($p['telephone_public']): ?><li><b>Téléphone</b><?= h($p['telephone_public']) ?></li><?php endif; ?>
      </ul>
      <?php endif; ?>
    </div>

    <div>
    <?php if ($creneaux) { require __DIR__ . '/../includes/creneaux.php'; ?>
    <details class="rv-autre"<?= isset($old['disponibilites']) || ($flash && empty($flash['resa'])) ? ' open' : '' ?>><summary>Aucun créneau ne vous convient ?</summary>
    <?php } ?>
    <form method="POST" action="<?= h(SITE_SUBDOMAINS ? '/demande' : siteUrl('/demande')) ?>"<?= $apercu ? ' onsubmit="return false"' : '' ?>>
      <?php if ($flash && empty($flash['resa'])): ?>
        <div class="f full alert <?= $flash['ok'] ? 'alert-ok' : 'alert-err' ?>" id="demande" style="scroll-margin-top:90px" role="alert"><?= h($flash['msg']) ?></div>
      <?php endif; ?>
      <input type="hidden" name="slug" value="<?= h($p['slug']) ?>">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="t" value="<?= time() ?>">
      <div class="hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>

      <div class="f"><label for="prenom">Prénom</label><input id="prenom" name="prenom" autocomplete="given-name" maxlength="100" required value="<?= $v('prenom') ?>"></div>
      <div class="f"><label for="nom">Nom</label><input id="nom" name="nom" autocomplete="family-name" maxlength="100" required value="<?= $v('nom') ?>"></div>
      <div class="f"><label for="email">E-mail</label><input id="email" name="email" type="email" autocomplete="email" maxlength="255" required value="<?= $v('email') ?>"></div>
      <div class="f"><label for="tel">Téléphone <span class="opt">(facultatif)</span></label><input id="tel" name="telephone" type="tel" autocomplete="tel" maxlength="30" value="<?= $v('telephone') ?>"></div>
      <?php if (count($offres) > 0): ?>
      <div class="f full"><label for="offre">Séance souhaitée</label>
        <select id="offre" name="offre">
          <?php foreach ($offres as $i => $o): if ($o['nom'] === '') continue; ?>
            <option value="<?= $i ?>" <?= (string) ($old['offre'] ?? '0') === (string) $i ? 'selected' : '' ?>><?= h($o['nom']) ?><?= $o['duree'] !== '' ? ' · ' . h($o['duree']) : '' ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php else: ?>
      <div class="f full"><span style="font-weight:600;font-size:.95rem">Type de séance</span>
        <div class="radios">
          <label><input type="radio" name="type_seance" value="premiere" <?= ($old['type_seance'] ?? 'premiere') === 'premiere' ? 'checked' : '' ?>> Première séance</label>
          <label><input type="radio" name="type_seance" value="suivi" <?= ($old['type_seance'] ?? '') === 'suivi' ? 'checked' : '' ?>> Suivi</label>
        </div>
      </div>
      <?php endif; ?>
      <?php if ($modalite === 'mixte'): ?>
      <div class="f full"><span style="font-weight:600;font-size:.95rem">Où ?</span>
        <div class="radios">
          <label><input type="radio" name="lieu" value="visio" <?= ($old['lieu'] ?? 'visio') === 'visio' ? 'checked' : '' ?>> En visio</label>
          <label><input type="radio" name="lieu" value="cabinet" <?= ($old['lieu'] ?? '') === 'cabinet' ? 'checked' : '' ?>> Au cabinet</label>
        </div>
      </div>
      <?php endif; ?>
      <div class="f full"><label for="theme">Thème principal</label>
        <select id="theme" name="theme">
          <?php foreach ($themes as $k => $label): ?>
            <option value="<?= h($k) ?>" <?= ($old['theme'] ?? '') === $k ? 'selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
          <option value="general" <?= ($old['theme'] ?? '') === 'general' ? 'selected' : '' ?>>Hygiène de vie générale</option>
          <option value="autre" <?= ($old['theme'] ?? '') === 'autre' ? 'selected' : '' ?>>Autre</option>
        </select></div>
      <div class="f full"><label for="dispo">Vos disponibilités</label><input id="dispo" name="disponibilites" maxlength="255" placeholder="Ex. : mardi ou jeudi en fin de journée" required value="<?= $v('disponibilites') ?>"></div>
      <div class="f full"><label for="msg">Un mot pour présenter votre demande <span class="opt">(facultatif)</span></label><textarea id="msg" name="message" maxlength="400" placeholder="En une ou deux phrases, sans détail médical."><?= $v('message') ?></textarea></div>
      <label class="check full f" style="flex-direction:row"><input type="checkbox" name="ok_medical" value="1" required> <span>J'ai compris que la naturopathie ne remplace pas un avis ou un traitement médical.</span></label>
      <label class="check full f" style="flex-direction:row"><input type="checkbox" name="ok_rgpd" value="1" required> <span>J'accepte que mes coordonnées soient transmises à <?= h($p['nom_affiche']) ?> pour traiter ma demande (<a href="<?= h(siteUrl('/confidentialite-site#rendez-vous')) ?>">confidentialité</a>).</span></label>
      <div class="f full"><button class="btn btn-primary" type="submit" style="justify-content:center"<?= $apercu ? ' disabled title="Aperçu"' : '' ?>>Envoyer ma demande</button></div>
    </form>
    <?php if ($creneaux): ?></details><?php endif; ?>
    </div>
  </div>
</section>
        <?php endif;
        $alt = false;
        continue;
    endif;
?>
<section class="<?= h($cls) ?>" id="<?= h($ancre) ?>">
  <div class="wrap">
    <?php if ($titre !== '' && $t !== 'citation'): ?><h2><?= h($titre) ?></h2><?php endif; ?>

    <?php if ($t === 'presentation'):
        $ph = $photoUrl($b['photo'] ?: null); ?>
      <div class="pp-texte<?= $ph ? ' avec-photo' : '' ?>">
        <div class="prose"><?= $paras($b['texte']) ?></div>
        <?php if ($ph): ?><img src="<?= h($ph) ?>" alt="" loading="lazy"><?php endif; ?>
      </div>

    <?php elseif ($t === 'texte'): ?>
      <div class="prose"><?= $paras($b['texte']) ?></div>

    <?php elseif ($t === 'approche' || $t === 'deroule'): ?>
      <?php if (($b['intro'] ?? '') !== ''): ?><div class="prose"><?= $paras($b['intro']) ?></div><?php endif; ?>
      <ol class="pp-etapes">
        <?php foreach ($b['etapes'] as $e): if ($e['titre'] === '' && $e['texte'] === '') continue; ?>
          <li><h3><?= h($e['titre']) ?></h3><?php if ($e['texte'] !== ''): ?><p><?= nl2br(h($e['texte'])) ?></p><?php endif; ?></li>
        <?php endforeach; ?>
      </ol>

    <?php elseif ($t === 'themes'): ?>
      <?php if ($b['intro'] !== ''): ?><div class="prose"><?= $paras($b['intro']) ?></div><?php endif; ?>
      <div class="pp-cartes">
        <?php foreach ($b['cartes'] as $ca): if ($ca['titre'] === '') continue; ?>
          <div class="pp-carte"><h3><?= h($ca['titre']) ?></h3><?php if ($ca['texte'] !== ''): ?><p><?= nl2br(h($ca['texte'])) ?></p><?php endif; ?></div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($t === 'seances'):
        $lieux = ['visio' => 'En visio', 'cabinet' => 'Au cabinet', 'les-deux' => 'Visio ou cabinet']; ?>
      <div class="offers<?= count($offres) >= 3 ? ' offers-3' : '' ?>">
        <?php foreach ($offres as $i => $o): if ($o['nom'] === '') continue; $reservable = $creneaux && !empty($o['prestation']); ?>
          <div class="offer<?= $o['avant'] ? ' feat' : '' ?>">
            <span class="dur"><?= h(implode(' · ', array_filter([$o['duree'], $o['lieu_texte'] ?? ($lieux[$o['lieu']] ?? '')]))) ?></span>
            <h3><?= h($o['nom']) ?></h3>
            <?php if ($o['prix'] !== ''): ?><div class="price"><?= h($o['prix']) ?></div><?php endif; ?>
            <?php $pts = array_filter(array_map('trim', explode("\n", $o['points']))); if ($pts): ?>
              <ul><?php foreach ($pts as $pt): ?><li><?= h(ltrim($pt, '-• ')) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <a class="btn <?= $o['avant'] ? 'btn-primary' : 'btn-ghost' ?>" href="#reserver" data-offre="<?= $i ?>"<?= $reservable ? ' data-prestation="' . (int) $o['prestation'] . '"' : '' ?>><?= $reservable ? 'Choisir un créneau' : ($siteOuvert || $apercu ? 'Demander cette séance' : 'Être prévenu(e)') ?></a>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($b['note'] !== ''): ?><p class="note"><?= nl2br(h($b['note'])) ?></p><?php endif; ?>

    <?php elseif ($t === 'parcours'): ?>
      <ul class="pp-parcours">
        <?php foreach ($b['elements'] as $el): if ($el['libelle'] === '') continue; ?>
          <li><span><?= h($el['annee']) ?></span><?= h($el['libelle']) ?></li>
        <?php endforeach; ?>
      </ul>

    <?php elseif ($t === 'cabinet'):
        $ph = $photoUrl($b['photo'] ?: null); ?>
      <div class="pp-cabinet<?= $ph ? ' avec-photo' : '' ?>">
        <div>
          <?php if ($b['adresse'] !== ''): ?>
            <p class="pp-adresse"><?= h($b['adresse']) ?><br><a href="https://www.openstreetmap.org/search?query=<?= h(rawurlencode($b['adresse'])) ?>" target="_blank" rel="noopener">Voir sur la carte</a></p>
          <?php endif; ?>
          <?php if ($b['acces'] !== ''): ?><h3>Accès</h3><p><?= nl2br(h($b['acces'])) ?></p><?php endif; ?>
          <?php if ($b['horaires'] !== ''): ?><h3>Horaires</h3><p><?= nl2br(h($b['horaires'])) ?></p><?php endif; ?>
        </div>
        <?php if ($ph): ?><img src="<?= h($ph) ?>" alt="Le cabinet" loading="lazy"><?php endif; ?>
      </div>

    <?php elseif ($t === 'infos'): ?>
      <dl class="pp-infos">
        <?php foreach ($b['lignes'] as $l): if ($l['titre'] === '' && $l['texte'] === '') continue; ?>
          <div><dt><?= h($l['titre']) ?></dt><dd><?= nl2br(h($l['texte'])) ?></dd></div>
        <?php endforeach; ?>
      </dl>

    <?php elseif ($t === 'faq'): ?>
      <div class="pp-faq">
        <?php foreach ($b['questions'] as $q): if ($q['q'] === '') continue; ?>
          <details><summary><?= h($q['q']) ?></summary><div><?= $paras($q['r']) ?></div></details>
        <?php endforeach; ?>
      </div>

    <?php elseif ($t === 'citation'): ?>
      <blockquote class="pp-citation"><p><?= nl2br(h($b['texte'])) ?></p><?php if ($b['auteur'] !== ''): ?><cite><?= h($b['auteur']) ?></cite><?php endif; ?></blockquote>

    <?php elseif ($t === 'articles'): ?>
      <ul class="qlist">
        <?php foreach ($relus as $q): ?><li><a href="<?= h(questionUrl($q['slug'])) ?>"><?= h($q['q']) ?></a></li><?php endforeach; ?>
      </ul>

    <?php elseif ($t === 'contact'):
        $res = array_filter(['Instagram' => $b['instagram'], 'Facebook' => $b['facebook'], 'LinkedIn' => $b['linkedin'], 'Mon site' => $b['site']]); ?>
      <ul class="pp-reseaux">
        <?php foreach ($res as $nom => $lien): ?><li><a href="<?= h($lien) ?>" target="_blank" rel="noopener nofollow me"><?= h($nom) ?></a></li><?php endforeach; ?>
        <?php if ($p['email_public']): ?><li><a href="mailto:<?= h($p['email_public']) ?>"><?= h($p['email_public']) ?></a></li><?php endif; ?>
        <?php if ($p['telephone_public']): ?><li><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $p['telephone_public'])) ?>"><?= h($p['telephone_public']) ?></a></li><?php endif; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php endforeach; ?>
</div>
<script>
document.querySelectorAll('[data-offre]').forEach(function (a) {
  a.addEventListener('click', function () {
    var s = document.getElementById('offre'), d = document.querySelector('.rv-autre');
    if (s) s.value = a.getAttribute('data-offre');
    if (d && !a.hasAttribute('data-prestation')) d.open = true; // pas réservable en ligne : le formulaire
  });
});
</script>
<?php if ($creneaux): ?><script src="<?= h(siteUrl('/assets/creneaux.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/creneaux.js') ?: 1 ?>"></script><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
