/* Kachel des Lyrion Music Servers: Datenbank, Playlisten, Favoriten, Radios und Apps durchsuchen (browser.js) und auf den
   gewählten Playern abspielen. Die Player wählt man in der Zeile unter der Kopfzeile; mehrere gewählte Player werden beim
   Abspielen synchronisiert, der zuerst gewählte wird Master. Die Auswahl merkt sich der Browser je Instanz.
   Kleine Kacheln zeigen die Anzahl der verbundenen Player; eine mittlere Stufe gibt es nicht.
   Daten: online, count (verbundene Player), rev (Datenbank neu lesen), players [{id: Adresse, n: Name, on: verbunden}]. */
(function () {
  'use strict';
  const LMS = window.LMS;
  if (!LMS) return;
  const T = LMS.T, esc = LMS.esc;
  // Der Browser hängt nur an der Höhe, damit er maximiert auch auf dem Handy erscheint. Er erscheint ab zwei Zeilen
  // Höhe (3x2 im Raster): am Handy sind das rund 245 Punkte, am Rechner über 300. Darunter nur die Anzahl der Player.
  // narrow: nur Reiter, Player und Liste, weil Suche und Schaltflächen nicht mehr nebeneinander passen
  LMS.stage = (w, h) => (w < 250 || h < 240) ? 'mini' : (w < 330 ? 'narrow' : 'full');

  const key = () => 'lms.' + LMS.cfg.instance + '.players';
  const players = () => Array.isArray(LMS.data.players) ? LMS.data.players : [];
  const label = p => p.n || p.id;
  let chosen = null;
  // Gewählte Player in der Reihenfolge der Auswahl; Player, die der LMS nicht mehr kennt, zählen nicht
  function selected() {
    if (chosen === null) {
      chosen = [];
      try {
        const saved = JSON.parse(localStorage.getItem(key()) || '[]');
        if (Array.isArray(saved)) chosen = saved.filter(x => typeof x === 'string');
      } catch (e) { /* ohne Speicher */ }
    }
    const known = players().map(p => p.id);
    return chosen.filter(id => known.includes(id));
  }

  LMS.browser({
    count: () => T('Players'),
    tabs: () => [['home', T('Library')], ['playlists', T('Playlists')]],
    icons: { artist: 'user-music', album: 'record-vinyl', song: 'music', genre: 'guitar', playlist: 'list-music', folder: 'folder', menu: 'music', app: 'grid-2' },
    bar: d => {
      const list = players(), sel = selected();
      return '<div class="pbar"><span class="muted">' + esc(T('Player')) + '</span>' + (list.length === 0
        ? '<span class="muted">' + esc(T(d.online ? 'No players' : 'LMS unreachable')) + '</span>'
        : '<div class="seg">' + list.map(p => '<button data-on="player" data-id="' + esc(p.id) + '" class="' + (sel.includes(p.id) ? 'on' : '') + (p.on ? '' : ' off') + '"' +
          ' title="' + esc(p.on ? label(p) : label(p) + ' (' + T('not connected') + ')') + '">' + esc(label(p)) + '</button>').join('') + '</div>') + '</div>';
    },
    value: () => [selected()],
    ready: () => {
      if (selected().length > 0) return true;
      LMS.notice(T('No Player selected'));
      return false;
    }
  });
  LMS.handlers.player = el => {
    const id = el.dataset.id, sel = selected();
    chosen = sel.includes(id) ? sel.filter(x => x !== id) : sel.concat([id]);
    try { localStorage.setItem(key(), JSON.stringify(chosen)); } catch (e) { /* ohne Speicher */ }
    LMS.draw();
  };
})();
