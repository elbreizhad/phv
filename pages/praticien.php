<?php
/** @var string $slug */
try {
    $p = getPraticien($slug);
} catch (Throwable $e) {
    $p = null;
}
if (!$p) {
    notFound();
}

startSession();
$flash = $_SESSION['demande_flash'] ?? null;
$old = $_SESSION['demande_old'] ?? [];
unset($_SESSION['demande_flash'], $_SESSION['demande_old']);
$csrf = csrfToken();

$themes = siteThemes();
$pThemes = array_values(array_filter(explode(',', (string) $p['themes']), fn($t) => isset($themes[$t])));
$url = praticienUrl($p['slug']);
$desc = $p['accroche'] ?: ($p['nom_affiche'] . ', ' . mb_strtolower($p['titre'], 'UTF-8') . ' : consultations de naturopathie en visio partout en France. Programme d\'hygiène vitale personnalisé.');

$service = [
    '@context' => 'https://schema.org',
    '@type' => 'ProfessionalService',
    'name' => $p['nom_affiche'] . ', ' . $p['titre'],
    'url' => $url,
    'description' => $desc,
    'areaServed' => ['@type' => 'Country', 'name' => 'France'],
    'parentOrganization' => ['@type' => 'Organization', 'name' => 'NaturoVisio', 'url' => siteUrl('/')],
];
if ($p['ville']) {
    $service['address'] = ['@type' => 'PostalAddress', 'addressLocality' => $p['ville'], 'addressCountry' => 'FR'];
}
if (!empty($p['certification'])) {
    $service['hasCredential'] = ['@type' => 'EducationalOccupationalCredential', 'name' => $p['certification']];
}
if ($p['prix_premiere']) {
    $service['priceRange'] = $p['prix_premiere'];
}

$meta = [
    'title' => $p['nom_affiche'] . ', ' . mb_strtolower($p['titre'], 'UTF-8') . ' en visio | NaturoVisio',
    'description' => mb_strimwidth($desc, 0, 155, '…', 'UTF-8'),
    'canonical' => $url,
    'og_type' => 'profile',
    'jsonld' => [$service],
];
$v = fn(string $k) => h($old[$k] ?? '');
require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
  <div class="wrap" style="grid-template-columns:1fr">
    <div>
      <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › <a href="<?= h(siteUrl('/naturopathes')) ?>">Naturopathes</a> › <?= h($p['nom_affiche']) ?></nav>
      <span class="eyebrow"><?= h($p['titre']) ?> · en visio<?= $p['ville'] ? ' · ' . h($p['ville']) : '' ?></span>
      <h1><?= h($p['nom_affiche']) ?></h1>
      <?php if ($p['accroche']): ?><p class="lead"><?= h($p['accroche']) ?></p><?php endif; ?>
      <?php if (!empty($p['certification'])): ?><p class="cred">Certification : <?= h($p['certification']) ?></p><?php endif; ?>
      <?php if ($pThemes): ?>
        <div class="tagline"><?php foreach ($pThemes as $t): ?><span><?= h($themes[$t]) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if (rdvOuvert()): ?><div class="actions"><a class="btn btn-primary" href="#reserver">Réserver une séance en visio</a></div><?php endif; ?>
    </div>
  </div>
</section>

<?php if ($p['presentation']): ?>
<section style="padding-top:0">
  <div class="wrap prose">
    <h2>Présentation</h2>
    <?php foreach (preg_split('/\R{2,}/', trim($p['presentation'])) as $para): ?>
      <p><?= nl2br(h($para)) ?></p>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php $relus = array_values(array_filter(array_map('siteQuestionBySlug', articlesReluesPar((int) $p['user_id'])))); if ($relus): ?>
<section>
  <div class="wrap">
    <h2>Articles relus par <?= h($p['nom_affiche']) ?></h2>
    <ul class="qlist">
      <?php foreach ($relus as $q): ?><li><a href="<?= h(questionUrl($q['slug'])) ?>"><?= h($q['q']) ?></a></li><?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>
<section class="phv" id="tarifs">
  <div class="wrap" style="display:block">
    <span class="eyebrow">Formats & tarifs</span>
    <h2>Deux formats, en visio</h2>
    <div class="offers">
      <div class="offer feat">
        <span class="dur">Environ <?= h($p['duree_premiere']) ?></span>
        <h3>Première séance</h3>
        <?php if ($p['prix_premiere']): ?><div class="price"><?= h($p['prix_premiere']) ?></div><?php endif; ?>
        <ul>
          <li>Bilan complet de votre hygiène de vie</li>
          <li>Vos objectifs et vos priorités</li>
          <li>Programme d'hygiène vitale personnalisé et écrit</li>
        </ul>
        <?php if (rdvOuvert()): ?><a class="btn btn-primary" href="#reserver" data-type-pick="premiere">Réserver une première séance</a><?php endif; ?>
      </div>
      <div class="offer">
        <span class="dur">Environ <?= h($p['duree_suivi']) ?></span>
        <h3>Séance de suivi</h3>
        <?php if ($p['prix_suivi']): ?><div class="price"><?= h($p['prix_suivi']) ?></div><?php endif; ?>
        <ul>
          <li>Point sur ce qui a changé</li>
          <li>Ajustement du programme</li>
          <li>Nouvelles étapes adaptées</li>
        </ul>
        <?php if (rdvOuvert()): ?><a class="btn btn-ghost" href="#reserver" data-type-pick="suivi">Réserver un suivi</a><?php endif; ?>
      </div>
    </div>
    <p class="note">Facture remise après chaque séance. Renseignez-vous auprès de votre mutuelle pour une éventuelle prise en charge.</p>
  </div>
</section>

<?php if (!rdvOuvert()): ?>
<section class="ask" id="reserver"><div class="wrap"><?= rdvBientot('La prise de rendez-vous avec ' . $p['nom_affiche'] . ' ouvre bientôt') ?></div></section>
<?php else: ?>
<section class="book ask" id="reserver">
  <div class="wrap">
    <div>
      <span class="eyebrow">Prendre rendez-vous</span>
      <h2>Demander une séance avec <?= h($p['nom_affiche']) ?></h2>
      <p>Indiquez vos disponibilités : <?= h($p['nom_affiche']) ?> vous recontacte pour confirmer le créneau et vous envoyer le lien de visio.</p>
      <p class="hint">Pour protéger vos données de santé, ne détaillez pas votre dossier médical ici : vous en parlerez pendant la séance.</p>
      <?php if ($p['email_public'] || $p['telephone_public']): ?>
      <ul class="contact-list">
        <?php if ($p['email_public']): ?><li><b>E-mail</b><?= h($p['email_public']) ?></li><?php endif; ?>
        <?php if ($p['telephone_public']): ?><li><b>Téléphone</b><?= h($p['telephone_public']) ?></li><?php endif; ?>
      </ul>
      <?php endif; ?>
    </div>

    <form method="POST" action="<?= h(SITE_SUBDOMAINS ? '/demande' : siteUrl('/demande')) ?>">
      <?php if ($flash): ?>
        <div class="f full alert <?= $flash['ok'] ? 'alert-ok' : 'alert-err' ?>" role="alert"><?= h($flash['msg']) ?></div>
      <?php endif; ?>
      <input type="hidden" name="slug" value="<?= h($p['slug']) ?>">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="t" value="<?= time() ?>">
      <div class="hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>

      <div class="f"><label for="prenom">Prénom</label><input id="prenom" name="prenom" autocomplete="given-name" maxlength="100" required value="<?= $v('prenom') ?>"></div>
      <div class="f"><label for="nom">Nom</label><input id="nom" name="nom" autocomplete="family-name" maxlength="100" required value="<?= $v('nom') ?>"></div>
      <div class="f"><label for="email">E-mail</label><input id="email" name="email" type="email" autocomplete="email" maxlength="255" required value="<?= $v('email') ?>"></div>
      <div class="f"><label for="tel">Téléphone <span class="opt">(facultatif)</span></label><input id="tel" name="telephone" type="tel" autocomplete="tel" maxlength="30" value="<?= $v('telephone') ?>"></div>
      <div class="f full"><span style="font-weight:600;font-size:.95rem">Type de séance</span>
        <div class="radios">
          <label><input type="radio" name="type_seance" value="premiere" <?= ($old['type_seance'] ?? 'premiere') === 'premiere' ? 'checked' : '' ?>> Première séance</label>
          <label><input type="radio" name="type_seance" value="suivi" <?= ($old['type_seance'] ?? '') === 'suivi' ? 'checked' : '' ?>> Suivi</label>
        </div>
      </div>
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
      <label class="check full f" style="flex-direction:row"><input type="checkbox" name="ok_medical" value="1" required> J'ai compris que la naturopathie ne remplace pas un avis ou un traitement médical.</label>
      <label class="check full f" style="flex-direction:row"><input type="checkbox" name="ok_rgpd" value="1" required> J'accepte que mes coordonnées soient transmises à <?= h($p['nom_affiche']) ?> pour traiter ma demande (<a href="<?= h(siteUrl('/mentions-legales#confidentialite')) ?>">confidentialité</a>).</label>
      <div class="f full"><button class="btn btn-primary" type="submit" style="justify-content:center">Envoyer ma demande</button></div>
    </form>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
