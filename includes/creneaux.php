<?php
/**
 * Réservation en ligne sur la page d'un praticien : séance, lieu, créneau,
 * coordonnées. Les créneaux sont chargés par assets/creneaux.js.
 *
 * @var array $p  @var bool $apercu  @var array $old  @var ?array $flash  @var string $csrf
 */
$rvSeances = resaPrestations(db(), (int) $p['user_id']);
$rvRegles = resaReglages(db(), (int) $p['user_id']);
$rvChoisie = (int) ($old['prestation'] ?? 0);
if (!in_array($rvChoisie, array_map('intval', array_column($rvSeances, 'id')), true)) {
    // Par défaut, une séance ouverte à une première venue
    $rvOuvertes = array_filter($rvSeances, fn($s) => resaPublic($s) !== 'suivi') ?: $rvSeances;
    $rvChoisie = (int) reset($rvOuvertes)['id'];
}
$rvUrl = fn(string $c) => SITE_SUBDOMAINS && !$apercu ? $c : siteUrl($c);
$rv = fn(string $k) => isset($old['prestation']) ? h($old[$k] ?? '') : '';
?>
<form class="rv" method="POST" action="<?= h($rvUrl('/reserver')) ?>" data-creneaux="<?= h($rvUrl('/creneaux')) ?>" data-lieu="<?= h($old['lieu'] ?? '') ?>" data-date="<?= h($old['date'] ?? '') ?>" data-heure="<?= h($old['heure'] ?? '') ?>"<?= $apercu ? ' data-apercu' : '' ?>>
  <?php if ($flash && !empty($flash['resa'])): ?><div class="f full alert alert-err" role="alert"><?= h($flash['msg']) ?></div><?php endif; ?>
  <input type="hidden" name="slug" value="<?= h($p['slug']) ?>">
  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
  <input type="hidden" name="t" value="<?= time() ?>">
  <?php if ($apercu): ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="jeton" value="<?= h($p['apercu_jeton']) ?>"><?php endif; ?>
  <div class="hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>
  <noscript><p class="f full">Le choix d'un créneau demande JavaScript. Vous pouvez aussi envoyer une demande avec le formulaire plus bas.</p></noscript>

  <fieldset class="f full rv-seances"><legend>Votre séance</legend>
    <?php foreach ($rvSeances as $s): ?>
    <label class="rv-seance"><input type="radio" name="prestation" value="<?= (int) $s['id'] ?>" data-lieux="<?= h(implode(',', $s['lieux'])) ?>"<?= (int) $s['id'] === $rvChoisie ? ' checked' : '' ?>>
      <span><b><?= h($s['nom']) ?></b><small><?= h(resaDuree((int) $s['duree_minutes']) . ' · ' . resaPrix($s['tarif'])) ?><?= resaPublic($s) === 'nouveau' ? ' · première venue' : (resaPublic($s) === 'suivi' ? ' · si vous êtes déjà venu(e)' : '') ?></small></span></label>
    <?php endforeach; ?>
  </fieldset>
  <fieldset class="f full rv-lieux" hidden><legend>Où ?</legend><div class="radios">
    <?php foreach (RESA_LIEUX as $k => $l): ?><label><input type="radio" name="lieu" value="<?= $k ?>"> <?= h($l) ?></label><?php endforeach; ?>
  </div></fieldset>
  <fieldset class="f full rv-quand"><legend>Votre créneau <span class="opt">(heure de Paris)</span></legend>
    <div class="rv-nav"><button type="button" data-sens="-7" aria-label="Semaine précédente" disabled>‹</button><span class="rv-semaine" aria-live="polite">Chargement…</span><button type="button" data-sens="7" aria-label="Semaine suivante" disabled>›</button></div>
    <div class="rv-jours"></div>
  </fieldset>
  <input type="hidden" name="date"><input type="hidden" name="heure">

  <div class="rv-qui full" hidden>
    <p class="rv-choix full" role="status"></p>
    <div class="f"><label for="rv-prenom">Prénom</label><input id="rv-prenom" name="prenom" autocomplete="given-name" maxlength="100" required value="<?= $rv('prenom') ?>"></div>
    <div class="f"><label for="rv-nom">Nom</label><input id="rv-nom" name="nom" autocomplete="family-name" maxlength="100" required value="<?= $rv('nom') ?>"></div>
    <div class="f"><label for="rv-email">E-mail</label><input id="rv-email" name="email" type="email" autocomplete="email" maxlength="255" required value="<?= $rv('email') ?>"></div>
    <div class="f"><label for="rv-tel">Téléphone <span class="opt">(facultatif)</span></label><input id="rv-tel" name="telephone" type="tel" autocomplete="tel" maxlength="20" value="<?= $rv('telephone') ?>"></div>
    <label class="check full f" style="flex-direction:row"><input type="checkbox" name="ok_medical" value="1" required> <span>J'ai compris que la naturopathie ne remplace pas un avis ou un traitement médical.</span></label>
    <label class="check full f" style="flex-direction:row"><input type="checkbox" name="ok_rgpd" value="1" required> <span>J'accepte que mes coordonnées soient transmises à <?= h($p['nom_affiche']) ?> pour ce rendez-vous (<a href="<?= h(siteUrl('/confidentialite-site#rendez-vous')) ?>">confidentialité</a>).</span></label>
    <div class="f full"><button class="btn btn-primary" type="submit" style="justify-content:center"<?= $apercu ? ' disabled title="Aperçu"' : '' ?>><?= $rvRegles['validation'] ? 'Demander ce rendez-vous' : 'Confirmer le rendez-vous' ?></button></div>
    <p class="hint full"><?= $rvRegles['annulation_heures'] ? 'Annulation en ligne possible jusqu\'à ' . (int) $rvRegles['annulation_heures'] . ' h avant.' : 'Annulation en ligne possible jusqu\'à l\'heure du rendez-vous.' ?></p>
  </div>
</form>
