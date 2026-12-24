/*
 * Liaison visio directe entre deux navigateurs (WebRTC), partagée par l'écran
 * de la praticienne (côté « p », qui appelle) et la page de la cliente (côté
 * « c », qui répond). La mise en relation passe par de courts messages relevés
 * sur le serveur (visio-api) ; l'image, le son et le canal de données vont
 * directement d'un appareil à l'autre.
 *
 * Reprise automatique : en cas de coupure, la praticienne relance l'appel
 * (nouvelle « génération ») ; la cliente accepte toujours le dernier appel.
 */
(function () {
  'use strict';

  function VisioLien(o) {
    this.o = o;               // {api, cote, ident, ice, depuis, flux, onFlux, onMessage, onEtat, onConnexion, onErreur}
    this.depuis = o.depuis || 0;
    this.gen = 0;
    this.pc = null;
    this.dc = null;
    this.file = [];           // messages en attente d'un canal ouvert
    this.iceEnAttente = [];
    this.actif = true;
    this.connecte = false;
    this.coupureDepuis = 0;
    this.etat = null;
    this.relever();
  }

  VisioLien.prototype.requete = async function (corps) {
    const r = await fetch(this.o.api, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'phv-visio' },
      body: JSON.stringify(Object.assign({}, this.o.ident, corps))
    });
    const d = await r.json().catch(() => null);
    if (!r.ok || !d || !d.ok) throw new Error(d && d.erreur ? d.erreur : 'erreur ' + r.status);
    return d;
  };

  VisioLien.prototype.signal = function (type, contenu) {
    // Un message perdu bloquait l'appel sur « Connexion… » : il est renvoyé, sauf si un nouvel appel l'a remplacé
    const essai = n => this.requete({ action: 'signal', type, contenu }).catch(e => {
      const perime = contenu && contenu.gen && contenu.gen !== this.gen;
      if (n >= 4 || perime || (!this.actif && type !== 'bye')) { if (!perime && this.o.onErreur) this.o.onErreur(e); return; }
      return new Promise(ok => setTimeout(ok, 500 * Math.pow(2, n))).then(() => essai(n + 1));
    });
    return essai(0);
  };

  /* Relève régulière : état de la salle et messages de l'autre côté. */
  VisioLien.prototype.relever = async function () {
    if (!this.actif) return;
    try {
      const d = await this.requete({ action: 'poll', depuis: this.depuis });
      this.etat = d.etat;
      if (d.etat && d.etat.ailleurs) {        // un autre onglet ou appareil a repris l'appel : celui-ci se retire sans raccrocher
        this.actif = false; clearTimeout(this.minuteur); this.fermerPc();
        if (this.o.onAilleurs) this.o.onAilleurs();
        return;
      }
      if (this.o.onEtat) this.o.onEtat(d.etat);
      for (const m of d.signaux || []) {
        this.depuis = Math.max(this.depuis, m.id);
        await this.recevoir(m);
      }
      if (d.etat && d.etat.statut === 'terminee') { this.fermer(); return; }
      this.surveiller();
    } catch (e) {
      if (this.o.onErreur) this.o.onErreur(e);
    }
    clearTimeout(this.minuteur);
    this.minuteur = setTimeout(() => this.relever(), this.connecte ? 3000 : 1000);
  };

  VisioLien.prototype.recevoir = async function (m) {
    const c = m.contenu || {};
    if (m.type === 'client_pret' || m.type === 'rappel') { // côté p : le client arrive, a rechargé sa page ou vient d'ouvrir sa caméra
      if (this.o.cote !== 'p') return;
      if (this.etat && this.etat.admise) this.appeler(); else this.fermerPc();
    } else if (m.type === 'offer') {          // côté c : nouvel appel, on repart de zéro
      if (this.o.cote !== 'c') return;
      this.gen = c.gen;
      this.iceEnAttente = this.iceEnAttente.filter(x => x.gen === c.gen).map(x => x.c || x);
      this.creerPc();
      await this.pc.setRemoteDescription({ type: 'offer', sdp: c.sdp });
      await this.ajouterIceEnAttente();
      const rep = await this.pc.createAnswer();
      await this.pc.setLocalDescription(rep);
      this.signal('answer', { sdp: this.pc.localDescription.sdp, gen: this.gen });
    } else if (m.type === 'answer') {
      if (this.o.cote !== 'p' || c.gen !== this.gen || !this.pc || this.pc.signalingState !== 'have-local-offer') return;
      await this.pc.setRemoteDescription({ type: 'answer', sdp: c.sdp });
      await this.ajouterIceEnAttente();
    } else if (m.type === 'ice') {
      if (!c.c) return;
      if (this.o.cote === 'c' && c.gen > this.gen) { this.iceEnAttente.push({ gen: c.gen, c: c.c }); return; } // arrivé avant son appel
      if (c.gen !== this.gen) return;
      if (this.pc && this.pc.remoteDescription) { try { await this.pc.addIceCandidate(c.c); } catch (e) {} }
      else this.iceEnAttente.push(c.c);
    } else if (m.type === 'bye') {
      this.fermerPc();
      if (this.o.onConnexion) this.o.onConnexion('fin');
    }
  };

  VisioLien.prototype.ajouterIceEnAttente = async function () {
    const l = this.iceEnAttente; this.iceEnAttente = [];
    for (const c of l) { try { await this.pc.addIceCandidate(c); } catch (e) {} }
  };

  VisioLien.prototype.creerPc = function () {
    this.fermerPc();
    const pc = new RTCPeerConnection({ iceServers: this.o.ice || [] });
    this.pc = pc;
    const gen = this.gen;
    if (this.o.flux) this.o.flux.getTracks().forEach(t => pc.addTrack(t, this.o.flux));
    // Sans caméra ou sans micro de ce côté, on reçoit quand même ceux de l'autre
    if (this.o.cote === 'p') ['audio', 'video'].forEach(k => {
      if (!this.o.flux || !this.o.flux.getTracks().some(t => t.kind === k)) pc.addTransceiver(k, { direction: 'recvonly' });
    });
    pc.onicecandidate = e => { if (e.candidate && gen === this.gen) this.signal('ice', { c: e.candidate.toJSON(), gen }); };
    pc.ontrack = e => { if (this.o.onFlux) this.o.onFlux(e.streams[0] || new MediaStream([e.track])); };
    pc.onconnectionstatechange = () => {
      if (pc !== this.pc) return;
      const s = pc.connectionState;
      this.connecte = s === 'connected';
      if (this.connecte) this.relances = 0;
      this.coupureDepuis = (s === 'disconnected' || s === 'failed') ? (this.coupureDepuis || Date.now()) : 0;
      if (this.o.onConnexion) this.o.onConnexion(s);
    };
    if (this.o.cote === 'p') this.brancherCanal(pc.createDataChannel('seance', { ordered: true }));
    else pc.ondatachannel = e => this.brancherCanal(e.channel);
    return pc;
  };

  VisioLien.prototype.brancherCanal = function (dc) {
    this.dc = dc;
    dc.onopen = () => { const f = this.file; this.file = []; f.forEach(m => this.envoyer(m)); if (this.o.onCanal) this.o.onCanal(true); };
    dc.onclose = () => { if (this.o.onCanal) this.o.onCanal(false); };
    dc.onmessage = e => { try { if (this.o.onMessage) this.o.onMessage(JSON.parse(e.data)); } catch (x) {} };
  };

  /* Côté praticienne : lance (ou relance) l'appel. */
  VisioLien.prototype.appeler = async function () {
    if (this.o.cote !== 'p') return;
    this.gen = Date.now();
    this.iceEnAttente = [];
    this.appelDepuis = Date.now();
    const pc = this.creerPc();
    const offre = await pc.createOffer();
    await pc.setLocalDescription(offre);
    this.signal('offer', { sdp: pc.localDescription.sdp, gen: this.gen });
  };

  /* Coupure de plus de 6 s, ou appel qui n'aboutit pas : la praticienne relance, de moins en moins souvent. */
  VisioLien.prototype.surveiller = function () {
    if (this.o.cote !== 'p' || !this.etat || !this.etat.client_present || !this.etat.admise) return;
    const coupe = this.coupureDepuis && Date.now() - this.coupureDepuis > 6000;
    const bloque = this.pc && !this.connecte && Date.now() - this.appelDepuis > Math.min(40000, 12000 * (1 + (this.relances || 0)));
    if (coupe || bloque) {
      this.coupureDepuis = 0;
      this.relances = (this.relances || 0) + 1;
      if (this.o.onConnexion) this.o.onConnexion('reprise');
      this.appeler();
    }
  };

  VisioLien.prototype.envoyer = function (m) {
    if (this.dc && this.dc.readyState === 'open') { try { this.dc.send(JSON.stringify(m)); return true; } catch (e) {} }
    if (this.file.length < 300) this.file.push(m);
    return false;
  };

  /* Caméra ou micro obtenus (ou rouverts) après l'entrée : l'appel est refait avec eux. */
  VisioLien.prototype.changerFlux = function (flux) {
    this.o.flux = flux;
    if (!this.etat || !this.etat.admise) return;
    if (this.o.cote === 'p') { if (this.etat.client_present) this.appeler(); }
    else this.signal('rappel');
  };

  VisioLien.prototype.fermerPc = function () {
    if (this.pc) { try { this.pc.close(); } catch (e) {} }
    this.pc = null; this.dc = null; this.connecte = false;
  };

  VisioLien.prototype.fermer = function () {
    this.actif = false;
    clearTimeout(this.minuteur);
    this.fermerPc();
    if (this.o.onConnexion) this.o.onConnexion('fin');
  };

  window.VisioLien = VisioLien;
})();
