(function () {
  // Recherche + filtres de la liste des questions (page /questions et accueil)
  var q = document.getElementById('q');
  var items = [].slice.call(document.querySelectorAll('[data-qitem]'));
  var groups = [].slice.call(document.querySelectorAll('[data-qgroup]'));
  var chips = [].slice.call(document.querySelectorAll('.chip[data-cat]'));
  var noresult = document.getElementById('noresult');
  var cat = 'all';

  function norm(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/œ/g, 'oe').replace(/[^a-z0-9]+/g, ' ').trim(); }
  // Recherche mot par mot : les petits mots ne comptent pas, le pluriel non plus
  var VIDES = ' le la les l un une des du de d et ou a au aux en dans sur pour par avec sans que qui quoi quel quelle quels quelles comment pourquoi est ce c s se sont il elle on je j me m mon ma mes ai suis fait faire plus trop y ';
  function mots(s) {
    var tous = norm(s).split(' ').filter(Boolean);
    var utiles = tous.filter(function (m) { return VIDES.indexOf(' ' + m + ' ') < 0; });
    return (utiles.length ? utiles : tous).map(function (m) { return m.length > 4 ? m.replace(/[sx]$/, '') : m; });
  }

  function contient(it, term) {
    var texte = it._norm || (it._norm = ' ' + norm(it.textContent + ' ' + (it.dataset.k || '')));
    return term.every(function (m) { return texte.indexOf(' ' + m) !== -1; }); // début de mot
  }

  function apply() {
    var term = q ? mots(q.value) : [];
    var any = false;
    items.forEach(function (it) {
      var ok = (cat === 'all' || it.dataset.cat === cat) && (!term.length || contient(it, term));
      // Accueil : les questions en plus n'apparaissent qu'en recherche ou par thème.
      if (ok && it.hasAttribute('data-extra') && !term.length && cat === 'all') ok = false;
      it.hidden = !ok;
      if (ok) any = true;
    });
    groups.forEach(function (g) {
      g.hidden = !g.querySelector('[data-qitem]:not([hidden])');
    });
    if (noresult) noresult.style.display = any ? 'none' : 'block';
  }

  if (q) q.addEventListener('input', apply);
  chips.forEach(function (c) {
    c.addEventListener('click', function () {
      cat = c.dataset.cat;
      chips.forEach(function (x) { x.setAttribute('aria-pressed', x === c ? 'true' : 'false'); });
      apply();
    });
  });

  // Formulaire de demande : choix du type de séance depuis les cartes tarifs
  document.querySelectorAll('[data-type-pick]').forEach(function (a) {
    a.addEventListener('click', function () {
      var r = document.querySelector('input[name=type_seance][value="' + a.dataset.typePick + '"]');
      if (r) r.checked = true;
    });
  });
})();
