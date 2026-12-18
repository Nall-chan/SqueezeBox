/* Kachel der Playlist eines Players. Reiter „Playlist“: Titelliste, ein Klick springt zum Titel, × entfernt ihn, gedrückt
   halten und ziehen verschiebt ihn; dazu Leeren und Speichern. Reiter „Hinzufügen“: Datenbank, Favoriten, Radios und Apps
   des LMS (browser.js); „Abspielen“ ersetzt die Playlist, daneben „Anhängen“ und „Als Nächstes“.
   Wie bei der Mediaplayer-Kachel erscheint die Liste erst mit genug Platz, sonst nur der laufende Titel mit seiner Position.
   Daten: online, count (Anzahl der Titel), rev (Datenbank neu lesen), plrev (Playlist neu lesen), cur (laufender Titel ab 0,
   -1 = keiner), now {t: Titel, s: Interpret}. Die Titel fordert die Kachel seitenweise an (Ansicht playlist). */
(function () {
  'use strict';
  const LMS = window.LMS;
  if (!LMS) return;
  const T = LMS.T, esc = LMS.esc;
  const app = document.getElementById('app');
  // Die Liste hängt nur an der Höhe, damit sie maximiert auch auf dem Handy erscheint (300 px: im Raster ab 3 Zeilen).
  // narrow: nur Reiter und Liste, weil Suche und Schaltflächen nicht mehr nebeneinander passen
  // Der Browser erscheint ab zwei Zeilen Höhe (3x2 im Raster): am Handy sind das rund 245 Punkte, am Rechner über 300
  LMS.stage = (w, h) => (w < 250 || h < 160) ? 'mini' : h >= 240 ? (w < 330 ? 'narrow' : 'full') : 'compact';

  const value = (i, item) => LMS.val(JSON.stringify([i, item.t]));
  const tracks = n => n + ' ' + esc(T(n === 1 ? 'Track' : 'Tracks'));
  // Eigene Ansicht des Browsers: die Playlist
  const playlist = {
    plain: true,
    search: false,
    empty: 'Playlist is empty',
    row: (d, item, i) => {
      const now = i === d.cur, off = d.online ? '' : ' disabled';
      return '<div class="row item' + (now ? ' now' : '') + '" data-pl="' + i + '">' +
        '<button class="open" data-act="TileGoTo" data-value="' + value(i, item) + '"' + off + '>' +
        '<span class="main"><span class="l1">' + esc(item.t) + '</span>' + (item.s ? '<span class="l2">' + esc(item.s) + '</span>' : '') + '</span>' +
        (item.d > 0 ? '<span class="side">' + LMS.time(item.d) + '</span>' : '') + '</button>' +
        '<button class="tool" data-act="TileRemove" data-value="' + value(i, item) + '"' + off + ' title="' + esc(T('Remove from playlist')) + '">' + LMS.icon('xmark') + '</button></div>';
    },
    tools: (d, f) => (f.total === 0 ? '' :
      '<button class="tool" data-on="save"' + (d.online ? '' : ' disabled') + '>' + esc(T('Save')) + '</button>' +
      '<button class="tool" data-act="TileClear" data-confirm="' + esc(T('Clear playlist') + '?') + '"' + (d.online ? '' : ' disabled') + '>' + esc(T('Clear')) + '</button>') +
      // Mischen erst, wenn die Breite dafür reicht
      (app.clientWidth < SHUFFLE ? '' : '<div class="seg shuf" title="' + esc(T('Shuffle')) + '">' + LMS.icon('shuffle') +
        [['Off', 0], ['Tracks', 1], ['Albums', 2]].map(m => '<button data-act="TileShuffle" data-value="' + m[1] + '"' + (d.shuf === m[1] ? ' class="on"' : '') +
          (d.online ? '' : ' disabled') + '>' + esc(T(m[0])) + '</button>').join('') + '</div>'),
    meta: (d, f) => (d.cur >= 0 ? (d.cur + 1) + ' / ' : '') + tracks(f.total),
    // Beim Titelwechsel zum laufenden Titel scrollen, sonst die Scrollposition des Nutzers behalten
    after: (f, el) => {
      const key = f.rows.length > 0 ? LMS.data.cur : null;
      if (key === shown || drag) return;
      shown = key;
      const now = el.querySelector('.row.now');
      if (now) el.scrollTop = Math.max(0, now.offsetTop - el.offsetTop - (el.clientHeight - now.offsetHeight) / 2);
    }
  };
  let shown = null, plrev = null;
  // Ab dieser Breite passt die Auswahl zum Mischen neben Speichern und Leeren
  const SHUFFLE = 600;
  // Die Kachel zeichnet nur beim Wechsel der Größenstufe neu; die Auswahl hängt aber an der Breite (z.B. Handy gedreht)
  let roomy = app.clientWidth >= SHUFFLE;
  new ResizeObserver(() => {
    const now = app.clientWidth >= SHUFFLE;
    if (now === roomy) return;
    roomy = now;
    LMS.draw();
  }).observe(app);

  LMS.browser({
    count: () => T('Tracks'),
    tabs: () => [['playlist', T('Playlist')], ['home', T('Add')]],
    icons: { artist: 'user-music', album: 'record-vinyl', song: 'music', genre: 'guitar', playlist: 'list-music', folder: 'folder', menu: 'music', app: 'grid-2' },
    view: f => f.v === 'playlist' ? playlist : null
  });
  LMS.handlers.save = () => LMS.prompt(T('Save playlist as'), '', name => LMS.act('TileSave', name));

  // Kleine Kacheln zeigen den laufenden Titel, erst die großen den Browser
  const browse = LMS.render, browsed = LMS.afterRender;
  LMS.render = (d, size) => {
    if (d.plrev !== plrev) {
      plrev = d.plrev;
      LMS.refresh('playlist');
    }
    const count = typeof d.count === 'number' ? d.count : 0, now = d.now || {};
    if (size === 'mini') {
      return '<div class="kpi"><div class="big">' + (d.cur >= 0 ? (d.cur + 1) + '<small> / ' + count + '</small>' : count) + '</div>' +
        '<div class="sub">' + esc(d.online ? (d.cur >= 0 && now.t ? now.t : T('Tracks')) : T('LMS unreachable')) + '</div></div>';
    }
    if (size === 'compact') {
      return '<div class="kpi"><div class="info">' + (d.cur >= 0 && now.s ? '<div class="l2">' + esc(now.s) + '</div>' : '') +
        '<div class="l1">' + esc(d.cur >= 0 && now.t ? now.t : T('Nothing is playing')) + '</div></div>' +
        '<div class="sub">' + (d.cur >= 0 ? (d.cur + 1) + ' / ' : '') + tracks(count) + '</div>' +
        (d.online ? '' : '<span class="badge error">' + esc(T('LMS unreachable')) + '</span>') + '</div>';
    }
    return browse(d, size);
  };
  LMS.afterRender = el => {
    if (LMS.size !== 'mini' && LMS.size !== 'compact') browsed(el);
  };

  // Verschieben: Erst nach kurzem Halten wird gezogen, damit Wischen weiter die Liste scrollt
  const HOLD = 500, SLACK = 8, SLACK_TOUCH = 14, EDGE = 36, STEP = 14;
  let hold = null, drag = null, swallow = false;
  const rows = () => Array.from(drag.list.querySelectorAll('.row[data-pl]'));
  function unmark() {
    if (drag && document.contains(drag.list)) rows().forEach(r => r.classList.remove('drop-before', 'drop-after'));
  }
  function stop() {
    if (hold) clearTimeout(hold.timer);
    hold = null;
    if (drag) {
      unmark();
      if (drag.ghost) drag.ghost.remove();
      drag.row.classList.remove('drag');
      drag.list.classList.remove('dragging');
    }
    drag = null;
  }
  // Der gezogene Titel hängt halb durchsichtig am Zeiger
  function follow() {
    if (drag.ghost) drag.ghost.style.transform = 'translate(' + (drag.x - drag.dx) + 'px,' + (drag.y - drag.dy) + 'px)';
  }
  function mark() {
    follow();
    if (!document.contains(drag.list)) {
      // Die Kachel hat inzwischen neu gezeichnet
      stop();
      return;
    }
    unmark();
    const all = rows();
    let target = all.find(r => {
      const b = r.getBoundingClientRect();
      return drag.y < b.top + b.height / 2;
    });
    const after = !target;
    if (after) target = all[all.length - 1];
    // slot = der Titel landet vor diesem Index; LMS erwartet den Index, den er danach hat
    const slot = Number(target.dataset.pl) + (after ? 1 : 0);
    const to = slot > drag.from ? slot - 1 : slot;
    drag.to = to === drag.from ? null : to;
    if (drag.to !== null) target.classList.add(after ? 'drop-after' : 'drop-before');
    const box = drag.list.getBoundingClientRect();
    if (drag.y < box.top + EDGE) drag.list.scrollTop -= STEP;
    else if (drag.y > box.bottom - EDGE) drag.list.scrollTop += STEP;
  }
  // Maus/Stift laufen über Pointer-Ereignisse, Finger über Touch-Ereignisse: Bei Berührung bricht der Browser die
  // Pointer-Ereignisse ab (pointercancel), sobald er eine Geste vermutet, die Touch-Ereignisse laufen weiter.
  function press(target, x, y, slack) {
    stop();
    const row = target && target.closest ? target.closest('.row[data-pl]') : null;
    if (!row || !LMS.data.online || target.closest('.tool')) return;
    const h = hold = { x: x, y: y, slack: slack };
    h.timer = setTimeout(() => {
      if (hold !== h) return;
      hold = null;
      if (!document.contains(row)) return;
      const f = LMS.frame(), from = Number(row.dataset.pl);
      const box = row.getBoundingClientRect(), ghost = row.cloneNode(true);
      drag = { from: from, to: null, x: h.x, y: h.y, dx: h.x - box.left, dy: h.y - box.top, row: row, list: row.parentNode, ghost: ghost, title: f.rows[from] ? f.rows[from].t : '' };
      ghost.classList.add('ghost');
      ghost.removeAttribute('data-pl');
      ghost.style.width = box.width + 'px';
      ghost.style.height = box.height + 'px';
      drag.list.appendChild(ghost);
      follow();
      row.classList.add('drag');
      drag.list.classList.add('dragging');
      // Spürbare Rückmeldung, wo das Gerät sie anbietet
      try { if (navigator.vibrate) navigator.vibrate(15); } catch (x) { /* nicht erlaubt */ }
    }, HOLD);
  }
  function move(x, y) {
    if (hold && Math.hypot(x - hold.x, y - hold.y) > hold.slack) {
      clearTimeout(hold.timer);
      hold = null;
    }
    if (!drag) return false;
    drag.x = x;
    drag.y = y;
    mark();
    return true;
  }
  function release(commit) {
    const d = drag;
    stop();
    if (!d) return false;
    // Der Klick, der auf das Loslassen folgt, darf nicht zum Titel springen
    swallow = true;
    setTimeout(() => { swallow = false; }, 300);
    if (commit && d.to !== null) LMS.act('TileMove', JSON.stringify([d.from, d.to, d.title]));
    return true;
  }
  const finger = e => e.pointerType === 'touch';
  app.addEventListener('pointerdown', e => { if (!finger(e) && !(e.button > 0)) press(e.target, e.clientX, e.clientY, SLACK); });
  app.addEventListener('pointermove', e => { if (!finger(e)) move(e.clientX, e.clientY); });
  app.addEventListener('pointerup', e => { if (!finger(e)) release(true); });
  app.addEventListener('pointercancel', e => { if (!finger(e)) release(false); });
  let touchId = null;
  const touch = e => Array.from(e.changedTouches).find(t => t.identifier === touchId);
  app.addEventListener('touchstart', e => {
    if (e.touches.length !== 1) {
      // Ein zweiter Finger bricht ab
      touchId = null;
      release(false);
      return;
    }
    const t = e.changedTouches[0];
    touchId = t.identifier;
    press(e.target, t.clientX, t.clientY, SLACK_TOUCH);
  }, { passive: true });
  // Beim Ziehen mit dem Finger nicht scrollen
  app.addEventListener('touchmove', e => {
    const t = touch(e);
    if (t && move(t.clientX, t.clientY) && e.cancelable) e.preventDefault();
  }, { passive: false });
  app.addEventListener('touchend', e => {
    if (!touch(e)) return;
    touchId = null;
    // Kein Klick nach dem Ablegen
    if (release(true) && e.cancelable) e.preventDefault();
  }, { passive: false });
  app.addEventListener('touchcancel', e => {
    if (!touch(e)) return;
    touchId = null;
    release(false);
  });
  // Kein Kontextmenü nach langem Drücken
  app.addEventListener('contextmenu', e => { if (drag || e.target.closest('.row[data-pl]')) e.preventDefault(); });
  app.addEventListener('click', e => {
    if (!swallow) return;
    swallow = false;
    e.stopPropagation();
    e.preventDefault();
  }, true);
})();
