</main>
<footer>
  <div class="wrap">
    <div>
      <strong style="font-family:Fraunces,serif;color:var(--ink);font-size:1.1rem">NaturoVisio</strong>
      <p style="margin-top:.6em">Les informations de ce site sont données à titre éducatif. La naturopathie est une approche complémentaire d'hygiène de vie : elle ne se substitue pas à un avis, un diagnostic ou un traitement médical. En cas de symptôme inquiétant, consultez votre médecin. Urgence : 15 ou 112. Détresse psychologique : 3114.</p>
    </div>
    <div>
      <p>
        <a href="<?= h(siteUrl('/questions')) ?>">Toutes les questions</a><br>
        <a href="<?= h(siteUrl('/naturopathes')) ?>"><?= rdvOuvert() ? 'Trouver un naturopathe' : 'Rendez-vous en visio (bientôt)' ?></a><br>
        <a href="<?= h(siteUrl('/praticiens')) ?>">Vous êtes naturopathe ?</a><br>
        <a href="<?= h(SITE_APP_URL) ?>" rel="nofollow">Espace praticien</a><br>
        <a href="<?= h(siteUrl('/a-propos')) ?>">Qui sommes-nous</a><br>
        <a href="<?= h(siteUrl('/plan-du-site')) ?>">Plan du site</a><br>
        <a href="<?= h(siteUrl('/mentions-legales')) ?>">Mentions légales</a><br>
        <a href="<?= h(siteUrl('/confidentialite-site')) ?>">Confidentialité du site</a><br>
        <a href="<?= h(siteUrl('/confidentialite')) ?>">Confidentialité de l'appli</a><br>
        <a href="<?= h(siteUrl('/conditions')) ?>">Conditions de l'appli</a>
      </p>
    </div>
  </div>
</footer>
<?php
// Bulle « Une question ? » (tchat relayé sur Telegram), si elle est activée dans l'appli.
$tchatVisible = false;
try {
    require_once __DIR__ . '/tchat-ia.php';
    $tchatVisible = tchatDisponible(db()) || apercuAdmin();
    $tchatIa = $tchatVisible && tchatIaDisponible(db(), 'site');
} catch (Throwable $e) {
}
if ($tchatVisible): ?>
<link rel="stylesheet" href="<?= h(siteUrl('/assets/tchat.css')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/tchat.css') ?: 1 ?>">
<div id="tchat" class="tchat" data-api="<?= h(siteUrl('/tchat')) ?>" data-ia="<?= $tchatIa ? '1' : '0' ?>">
  <button type="button" class="tchat-btn" aria-expanded="false" aria-controls="tchat-panneau">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/></svg>
    <span>Une question ?</span><b class="tchat-pastille" hidden aria-label="Nouvelle réponse"></b>
  </button>
  <div class="tchat-panneau" id="tchat-panneau" role="dialog" aria-label="Poser une question à l'équipe NaturoVisio" hidden>
    <div class="tchat-tete">
      <div><strong>Une question ?</strong><span><?= $tchatIa ? 'Assistant IA et équipe NaturoVisio' : 'L\'équipe NaturoVisio vous répond' ?></span></div>
      <button type="button" class="tchat-fermer" aria-label="Fermer">×</button>
    </div>
    <p class="tchat-erreur" role="alert" hidden></p>
    <form class="tchat-form" novalidate>
      <p class="tchat-intro">Une question sur le site, la naturopathie au cabinet ou en visio, ou l'appli pour les praticiens ? <?= $tchatIa ? 'Notre assistant IA vous répond tout de suite ; l\'équipe lit aussi chaque message et peut prendre le relais, ici ou par e-mail.' : 'Écrivez-nous : nous répondons ici, ou par e-mail.' ?></p>
      <label>Votre question<textarea name="texte" rows="3" maxlength="800" required></textarea></label>
      <label>Prénom<input name="prenom" maxlength="60" autocomplete="given-name" required></label>
      <label>E-mail ou téléphone<input name="joindre" maxlength="120" autocomplete="email" required></label>
      <input name="site" tabindex="-1" autocomplete="off" class="tchat-piege" aria-hidden="true">
      <p class="tchat-note">Merci de ne pas détailler votre santé ici : pour un conseil personnalisé, consultez un naturopathe ou votre médecin.</p>
      <label class="tchat-ok"><input type="checkbox" name="ok" value="1"> <span>J'accepte que ma question et mes coordonnées soient conservées 6 mois pour me répondre (<a href="<?= h(siteUrl('/confidentialite-site')) ?>#tchat">en savoir plus</a>).</span></label>
      <button type="submit" class="btn btn-primary">Envoyer</button>
    </form>
    <div class="tchat-fil" hidden>
      <div class="tchat-messages" aria-live="polite"></div>
      <p class="tchat-etat"></p>
      <form class="tchat-envoi">
        <textarea name="texte2" rows="1" maxlength="800" placeholder="Votre message…" aria-label="Votre message"></textarea>
        <button type="submit" class="btn btn-primary" aria-label="Envoyer">➤</button>
      </form>
    </div>
  </div>
</div>
<script src="<?= h(siteUrl('/assets/tchat.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/tchat.js') ?: 1 ?>" defer></script>
<?php endif; ?>
<script src="<?= h(siteUrl('/assets/site.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/site.js') ?: 1 ?>" defer></script>
</body>
</html>
