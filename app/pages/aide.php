<?php
/**
 * Aide : FAQ technique de l'appli (source unique : app/data/aide-faq.php,
 * aussi lue par l'assistant IA de la bulle « Aide »).
 */
require_once __DIR__ . '/../data/aide-faq.php';
$faq = aideFaq();
$n = array_sum(array_map('count', $faq));
?>
<div class="page-header">
    <div>
        <h1>Aide</h1>
        <p class="subtitle"><?= $n ?> réponses sur l'utilisation de l'appli. Pas trouvé ? Écrivez-nous dans la bulle « Aide » en bas à droite.</p>
    </div>
</div>
<div class="page-body animate-in">
    <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-bottom:1.2rem;">
        <input type="search" id="aide-cherche" class="form-control" style="flex:1;min-width:240px;" placeholder="Rechercher : mot de passe, visio, micro, PDF, crédits…" aria-label="Rechercher dans l'aide">
        <a class="btn btn-primary" href="mailto:contact@naturovisio.fr" data-tchat-ouvrir>Poser ma question</a>
    </div>
    <nav class="aide-sommaire" aria-label="Rubriques">
        <?php $i = 0; foreach (array_keys($faq) as $rubrique): ?>
            <a href="#aide-<?= ++$i ?>"><?= e($rubrique) ?></a>
        <?php endforeach; ?>
    </nav>
    <p id="aide-vide" class="text-muted" hidden>Aucune réponse ne correspond. <a href="mailto:contact@naturovisio.fr" data-tchat-ouvrir>Posez votre question dans la bulle « Aide »</a> : l'assistant et l'équipe vous répondent.</p>
    <?php $i = 0; foreach ($faq as $rubrique => $entrees): ?>
        <section class="aide-rubrique" id="aide-<?= ++$i ?>">
            <h2><?= e($rubrique) ?></h2>
            <?php foreach ($entrees as [$q, $r]): ?>
                <details class="aide-q">
                    <summary><?= e($q) ?></summary>
                    <p><?= e($r) ?></p>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
<style>
.aide-sommaire[hidden]{display:none}
.aide-sommaire{display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1.4rem}
.aide-sommaire a{padding:.3rem .7rem;border-radius:999px;background:var(--sage-50,#f4f7f2);border:1px solid var(--sage-200,#c9d7c1);font-size:.85rem;text-decoration:none;color:var(--sage-800,#2f4129)}
.aide-rubrique{margin-bottom:1.6rem}
.aide-rubrique h2{font-size:1.15rem;margin:0 0 .6rem}
.aide-q{background:#fff;border:1px solid var(--cream-300,#ebe3d5);border-radius:10px;margin-bottom:.45rem}
.aide-q summary{cursor:pointer;padding:.7rem .9rem;font-weight:600;list-style-position:inside}
.aide-q p{margin:0;padding:0 .9rem .8rem;line-height:1.55}
.aide-q[open]{border-color:var(--sage-300,#a6bc9b)}
</style>
<script>
(function () {
  var champ = document.getElementById('aide-cherche');
  var sans = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
  champ.addEventListener('input', function () {
    var mots = sans(champ.value).split(/\s+/).filter(Boolean), total = 0;
    document.querySelectorAll('.aide-rubrique').forEach(function (s) {
      var vus = 0;
      s.querySelectorAll('.aide-q').forEach(function (d) {
        var t = sans(d.textContent), ok = mots.every(function (m) { return t.indexOf(m) >= 0; });
        d.hidden = !ok; d.open = ok && mots.length > 0; if (ok) vus++;
      });
      s.hidden = vus === 0; total += vus;
    });
    document.getElementById('aide-vide').hidden = total > 0;
    document.querySelector('.aide-sommaire').hidden = mots.length > 0;
  });
})();
</script>
