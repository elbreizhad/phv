// Visionneuse des captures (liens [data-capture]) : fenêtre plein écran, zoom au doigt
// (pincer, double toucher), à la molette, aux boutons ou au clavier.
// Sans JavaScript, le lien ouvre simplement l'image.
(function () {
  var liens = [].slice.call(document.querySelectorAll('[data-capture]'));
  if (!liens.length || !window.HTMLDialogElement || !window.PointerEvent) return;

  var MAX = 5, pos = 0, z = 1, x = 0, y = 0, doigts = {}, geste = null, dernierTap = 0, origine = null;
  var d = document.createElement('dialog');
  d.className = 'vis';
  d.setAttribute('aria-label', 'Captures de l\'appli');
  d.innerHTML = '<div class="vis-haut"><p class="vis-legende" aria-live="polite"></p>'
    + '<button type="button" class="vis-fermer" data-v="fermer" aria-label="Fermer" autofocus>✕</button></div>'
    + '<div class="vis-scene"><img alt="" draggable="false"></div>'
    + '<div class="vis-barre"><button type="button" data-v="prec" aria-label="Image précédente">‹</button>'
    + '<button type="button" data-v="moins" aria-label="Dézoomer">−</button>'
    + '<button type="button" data-v="ajuster" aria-label="Revenir à la taille de l\'écran"></button>'
    + '<button type="button" data-v="plus" aria-label="Zoomer">+</button>'
    + '<button type="button" data-v="suiv" aria-label="Image suivante">›</button></div>';
  document.body.appendChild(d);
  var scene = d.querySelector('.vis-scene'), img = d.querySelector('img'), legende = d.querySelector('.vis-legende');
  var b = {};
  d.querySelectorAll('[data-v]').forEach(function (n) { b[n.dataset.v] = n; });

  function placer() {
    z = Math.min(MAX, Math.max(1, z));
    // L'image ne sort jamais de l'écran : on la déplace seulement si elle dépasse
    var mx = Math.max(0, (img.offsetWidth * z - scene.clientWidth) / 2);
    var my = Math.max(0, (img.offsetHeight * z - scene.clientHeight) / 2);
    x = Math.min(mx, Math.max(-mx, x));
    y = Math.min(my, Math.max(-my, y));
    img.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + z + ')';
    scene.classList.toggle('zoome', z > 1);
    b.ajuster.textContent = Math.round(z * 100) + ' %';
    b.moins.disabled = z <= 1;
    b.plus.disabled = z >= MAX;
  }
  // Zoome en gardant sous le doigt (ou la souris) le point visé
  function zoomer(nz, cx, cy) {
    var r = scene.getBoundingClientRect();
    var px = (cx === undefined ? r.left + r.width / 2 : cx) - r.left - r.width / 2;
    var py = (cy === undefined ? r.top + r.height / 2 : cy) - r.top - r.height / 2;
    nz = Math.min(MAX, Math.max(1, nz));
    x = px - (px - x) * nz / z;
    y = py - (py - y) * nz / z;
    z = nz;
    placer();
  }
  function montrer(i) {
    pos = (i + liens.length) % liens.length;
    var c = liens[pos].dataset, titre = document.createElement('b');
    img.src = liens[pos].href;
    img.alt = 'Capture de l\'appli : ' + c.titre;
    img.width = c.l;
    img.height = c.h;
    titre.textContent = c.titre;
    legende.replaceChildren(titre, c.texte);
    z = 1; x = y = 0;
    placer();
  }

  liens.forEach(function (a, i) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      origine = a;
      d.showModal();
      document.documentElement.style.overflow = 'hidden';
      montrer(i);
    });
  });
  d.addEventListener('close', function () {
    document.documentElement.style.overflow = '';
    doigts = {}; geste = null;
    origine.focus({ preventScroll: true });
  });
  d.addEventListener('click', function (e) {
    var n = e.target.closest('[data-v]');
    if (!n) return;
    ({ prec: function () { montrer(pos - 1); }, suiv: function () { montrer(pos + 1); },
       moins: function () { zoomer(z / 1.5); }, plus: function () { zoomer(z * 1.5); },
       ajuster: function () { zoomer(1); }, fermer: function () { d.close(); } })[n.dataset.v]();
  });
  d.addEventListener('keydown', function (e) {
    var f = { ArrowLeft: function () { montrer(pos - 1); }, ArrowRight: function () { montrer(pos + 1); },
      '+': function () { zoomer(z * 1.5); }, '=': function () { zoomer(z * 1.5); }, '-': function () { zoomer(z / 1.5); }, '0': function () { zoomer(1); } }[e.key];
    if (f && !e.ctrlKey && !e.metaKey) { e.preventDefault(); f(); }
  });
  scene.addEventListener('wheel', function (e) {
    e.preventDefault();
    zoomer(z * Math.exp(-e.deltaY * (e.ctrlKey ? 0.01 : 0.002)), e.clientX, e.clientY);
  }, { passive: false });

  function points() { return Object.keys(doigts).map(function (k) { return doigts[k]; }); }
  function depart() {
    var p = points();
    geste = !p.length ? null : { n: p.length, x: x, y: y, z: z, px: p[0].x, py: p[0].y, bouge: geste ? geste.bouge : false };
    if (p.length > 1) {
      geste.bouge = true;
      geste.ecart = Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y) || 1;
      geste.cx = (p[0].x + p[1].x) / 2; geste.cy = (p[0].y + p[1].y) / 2;
    }
  }
  scene.addEventListener('pointerdown', function (e) {
    if (e.button) return;
    if (!points().length) geste = null;
    scene.setPointerCapture(e.pointerId);
    doigts[e.pointerId] = { x: e.clientX, y: e.clientY };
    depart();
  });
  scene.addEventListener('pointermove', function (e) {
    if (!doigts[e.pointerId] || !geste) return;
    doigts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var p = points();
    if (p.length > 1) {
      var cx = (p[0].x + p[1].x) / 2, cy = (p[0].y + p[1].y) / 2;
      x = geste.x; y = geste.y; z = geste.z;
      zoomer(geste.z * Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y) / geste.ecart, geste.cx, geste.cy);
      x += cx - geste.cx; y += cy - geste.cy;
      placer();
    } else {
      var dx = p[0].x - geste.px, dy = p[0].y - geste.py;
      if (Math.abs(dx) + Math.abs(dy) > 8) geste.bouge = true;
      if (z > 1) { x = geste.x + dx; y = geste.y + dy; placer(); }
    }
  });
  function fin(e) {
    if (!doigts[e.pointerId]) return;
    var p = doigts[e.pointerId], g = geste;
    delete doigts[e.pointerId];
    if (points().length) { depart(); return; }
    if (e.type === 'pointercancel' || !g) return;
    var dx = p.x - g.px, dy = p.y - g.py;
    if (!g.bouge) {
      var t = Date.now();
      if (t - dernierTap < 320) { zoomer(z > 1 ? 1 : 2.5, p.x, p.y); dernierTap = 0; }
      else {
        dernierTap = t;
        // Toucher à côté de l'image : fermer
        var r = img.getBoundingClientRect();
        if (p.x < r.left || p.x > r.right || p.y < r.top || p.y > r.bottom) d.close();
      }
    } else if (z === 1 && g.n === 1 && g.z === 1 && Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy)) {
      montrer(pos + (dx < 0 ? 1 : -1)); // glisser à l'écran entier : image suivante
    }
  }
  scene.addEventListener('pointerup', fin);
  scene.addEventListener('pointercancel', fin);
  window.addEventListener('resize', function () { if (d.open) placer(); });
})();
