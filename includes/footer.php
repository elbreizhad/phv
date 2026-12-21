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
        <a href="<?= h(siteUrl('/naturopathes')) ?>"><?= rdvOuvert() ? 'Trouver un naturopathe en visio' : 'Rendez-vous en visio (bientôt)' ?></a><br>
        <a href="<?= h(siteUrl('/praticiens')) ?>">Vous êtes naturopathe ?</a><br>
        <a href="<?= h(SITE_APP_URL) ?>" rel="nofollow">Espace praticien</a><br>
        <a href="<?= h(siteUrl('/a-propos')) ?>">Qui sommes-nous</a><br>
        <a href="<?= h(siteUrl('/plan-du-site')) ?>">Plan du site</a><br>
        <a href="<?= h(siteUrl('/mentions-legales')) ?>">Mentions légales et confidentialité</a>
      </p>
    </div>
  </div>
</footer>
<script src="<?= h(siteUrl('/assets/site.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/site.js') ?: 1 ?>" defer></script>
</body>
</html>
