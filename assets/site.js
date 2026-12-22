(function () {
  // Recherche + filtres de la liste des questions (page /questions et accueil)
  var q = document.getElementById('q');
  var items = [].slice.call(document.querySelectorAll('[data-qitem]'));
  var groups = [].slice.call(document.querySelectorAll('[data-qgroup]'));
  var chips = [].slice.call(document.querySelectorAll('.chip[data-cat]'));
  var noresult = document.getElementById('noresult');
  var cat = 'all';

  function norm(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

  function apply() {
    var term = q ? norm(q.value.trim()) : '';
    var any = false;
    items.forEach(function (it) {
      var ok = (cat === 'all' || it.dataset.cat === cat) && (!term || norm(it.textContent + ' ' + (it.dataset.k || '')).indexOf(term) !== -1);
      // Accueil : les questions en plus n'apparaissent qu'en recherche ou par thème.
      if (ok && it.hasAttribute('data-extra') && !term && cat === 'all') ok = false;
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
