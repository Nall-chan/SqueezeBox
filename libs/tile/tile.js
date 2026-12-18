/* SqueezeBox – gemeinsame Bausteine der Instanz-Kacheln (HTML-SDK), Aufbau wie FritzBox.
   Das Skript des Moduls setzt LMS.render(data, size) und liefert damit das HTML der Kachel; die Kachel wird bei neuen
   Daten und beim Wechsel der Größenstufe neu gezeichnet. Bedient wird über Attribute im HTML:
   data-act="Ident" data-value="JSON"  -> requestAction(Ident, Wert), optional mit data-confirm="Text" (Sicherheitsabfrage)
   data-on="Name"                      -> LMS.handlers[Name](Element, Ereignis) des Modulskripts; zusammen mit data-act erhält
                                         es als drittes Argument eine Funktion, welche die Aktion ausführt
   select[data-limit="Liste"]          -> Anzahl der angezeigten Einträge der Liste (im Browser gemerkt)
   input[data-search="Liste"]          -> Suche in der Liste; Einträge tragen data-text
   Beides wirkt auf die Kinder von [data-list="Liste"] ohne Neuzeichnen. */
(function () {
  'use strict';
  // Workaround Kachel-Visu: Beim Maximieren setzt die Visu die Adresse des vorhandenen iframes neu (anderes margintop).
  // Das erzeugt einen Eintrag im Browserverlauf; „Zurück“ lädt dann nur den alten iframe-Inhalt (Titel überlagert die
  // Kachel) statt den Dialog zu schließen. Ist dieser Inhalt per Zurück geladen und passt nicht mehr zur Adresse des
  // iframes, gleich einen Schritt weiter zurück.
  try {
    const nav = performance.getEntriesByType('navigation')[0];
    const frame = window.frameElement;
    if (nav && nav.type === 'back_forward' && frame && frame.src && new URL(frame.src, location.href).search !== location.search) {
      history.back();
      return;
    }
  } catch (e) { /* ohne Zugriff auf das iframe: nichts tun */ }
  const cfg = window.LMS_CONFIG || { data: {}, texts: {} };
  const app = document.getElementById('app');
  const LMS = window.LMS = {
    cfg: cfg,
    data: cfg.data || {},
    size: 'compact',
    handlers: {},
    stage: null,
    render: () => '',
    afterRender: null,
    onMessage: null
  };

  // Übersetzung in der Sprache des Browsers über translate() der Visu (locale.json des Moduls).
  // Die Texte der Instanz gelten nur ohne Visu (z.B. Vorschau).
  LMS.T = key => {
    if (typeof window.translate === 'function') {
      try {
        const text = window.translate(key);
        if (typeof text === 'string' && text !== '') {
          return text;
        }
      } catch (e) { /* ohne Visu */ }
    }
    return (cfg.texts || {})[key] || key;
  };
  LMS.esc = s => String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Font-Awesome-Symbol (icons.js der Visu), Stil Light
  LMS.icon = name => name ? '<i class="fa-light fa-' + LMS.esc(name) + '" aria-hidden="true"></i>' : '';
  LMS.act = (ident, value) => {
    try { requestAction(ident, value); } catch (e) { /* außerhalb von Symcon */ }
  };
  // Wert als Attribut data-value
  LMS.val = v => LMS.esc(JSON.stringify(v));
  // Dauer in Sekunden als h:mm:ss bzw. m:ss
  LMS.time = s => {
    s = Math.round(Number(s) || 0);
    const p = n => String(n).padStart(2, '0');
    const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60);
    return h > 0 ? h + ':' + p(m) + ':' + p(s % 60) : m + ':' + p(s % 60);
  };
  // Bild vom LMS (id = Kennung des Moduls, leer = kein Bild). Die Kachel fordert ein Bild erst an, wenn es sichtbar ist
  // (TileImage), höchstens zwei gleichzeitig, und behält es, solange sie geöffnet ist. Ein leeres Bild heißt:
  // der LMS liefert keines, es bleibt beim Symbol.
  const IMAGES = 300, PARALLEL = 2, IMAGE_TIMEOUT = 15000;
  const images = new Map(), loading = new Map();
  let wanted = [];
  const coverInner = (data, icon) => data ? '<img alt="" src="' + LMS.esc(data) + '">' : LMS.icon(icon);
  LMS.cover = (id, icon) => {
    const data = id ? images.get(id) : '';
    return '<span class="cover' + (data ? ' loaded' : '') + '"' + (data === undefined ? ' data-img="' + LMS.esc(id) + '"' : '') + '>' + coverInner(data, icon) + '</span>';
  };
  function storeImage(id, data) {
    const value = typeof data === 'string' && data.startsWith('data:image/') ? data : '';
    clearTimeout(loading.get(id));
    loading.delete(id);
    images.delete(id);
    images.set(id, value);
    if (images.size > IMAGES) images.delete(images.keys().next().value);
    if (value !== '') {
      app.querySelectorAll('[data-img]').forEach(el => {
        if (el.dataset.img !== id) return;
        el.removeAttribute('data-img');
        el.classList.add('loaded');
        el.innerHTML = coverInner(value);
      });
    }
    loadImages();
  }
  function loadImages() {
    while (LMS.data.online && loading.size < PARALLEL && wanted.length > 0) {
      const id = wanted.shift();
      if (images.has(id) || loading.has(id)) continue;
      loading.set(id, setTimeout(() => storeImage(id, ''), IMAGE_TIMEOUT));
      LMS.act('TileImage', id);
    }
  }
  const visible = new IntersectionObserver(entries => {
    entries.forEach(e => {
      const id = e.target.dataset.img;
      if (e.isIntersecting && id && !wanted.includes(id)) wanted.push(id);
    });
    loadImages();
  });
  function observeImages() {
    visible.disconnect();
    wanted = [];
    app.querySelectorAll('[data-img]').forEach(el => visible.observe(el));
  }

  // Auswahl-Chips einer Liste: options = [[Wert, Text], …], der leere Wert zeigt alles. Einträge tragen data-group.
  const groupKey = list => 'lms.' + cfg.instance + '.' + list + '.group';
  LMS.group = list => {
    try {
      return localStorage.getItem(groupKey(list)) || '';
    } catch (e) { /* ohne Speicher */ }
    return '';
  };
  LMS.chips = (list, options) => {
    const saved = LMS.group(list), cur = options.some(o => o[0] === saved) ? saved : options[0][0];
    return '<div class="seg" data-chips="' + LMS.esc(list) + '" data-cur="' + LMS.esc(cur) + '">' + options.map(o =>
      '<button data-chip="' + LMS.esc(o[0]) + '"' + (o[0] === cur ? ' class="on"' : '') + '>' + LMS.esc(o[1]) + '</button>').join('') + '</div>';
  };

  // Anzahl der angezeigten Einträge (0 = alle) und Suchtext je Liste
  const limitKey = list => 'lms.' + cfg.instance + '.' + list;
  const query = {};
  LMS.limit = list => {
    try {
      return Number(localStorage.getItem(limitKey(list))) || 0;
    } catch (e) { /* ohne Speicher */ }
    return 0;
  };
  LMS.limitSelect = (list, total) => {
    const cur = LMS.limit(list);
    if (total <= 10 && cur === 0) return '';
    const opts = [10, 25, 50, 100, 0].filter(n => n === 0 || n < total || n === cur);
    return '<label class="limit muted">' + LMS.esc(LMS.T('Entries')) + ' <select data-limit="' + LMS.esc(list) + '">' +
      opts.map(n => '<option value="' + n + '"' + (n === cur ? ' selected' : '') + '>' + (n === 0 ? LMS.esc(LMS.T('All')) : n) + '</option>').join('') +
      '</select></label>';
  };
  LMS.search = list => '<input type="search" data-search="' + LMS.esc(list) + '" placeholder="' + LMS.esc(LMS.T('Search')) + '" value="' + LMS.esc(query[list] || '') + '">';
  // Suchtext setzen, wenn das Modulskript die Ansicht wechselt (die Suche bleibt sonst beim Neuzeichnen erhalten)
  LMS.setSearch = (list, text) => { query[list] = text; };
  // Suche geht über alle Einträge, die Anzahl begrenzt die Treffer. Ohne Suche beginnt der Ausschnitt beim laufenden
  // Eintrag (.now), sonst wäre er bei langen Listen nicht zu sehen.
  function applyFilter() {
    app.querySelectorAll('[data-list]').forEach(el => {
      // Ohne sichtbares Suchfeld bzw. Anzahl-Auswahl (Kachel verkleinert) gelten sie nicht, sie wären weder erkennbar noch zu löschen.
      const list = el.dataset.list, search = app.querySelector('[data-search="' + list + '"]');
      const text = search ? (query[list] || '').trim().toLowerCase() : '', limit = app.querySelector('[data-limit="' + list + '"]') ? LMS.limit(list) : 0;
      // Ebenso gilt die Auswahl der Chips nur, solange sie zu sehen sind.
      const chips = app.querySelector('[data-chips="' + list + '"]'), group = chips ? chips.dataset.cur : '';
      const rows = Array.from(el.children).filter(r => r.dataset.text !== undefined);
      let start = 0;
      if (limit > 0 && text === '' && group === '') {
        start = Math.max(0, Math.min(rows.findIndex(r => r.classList.contains('now')), rows.length - limit));
      }
      let shown = 0;
      rows.forEach((r, i) => {
        const hit = i >= start && (group === '' || r.dataset.group === group) && (text === '' || r.dataset.text.includes(text)) && (limit === 0 || shown < limit);
        r.hidden = !hit;
        if (hit) shown++;
      });
      const none = el.querySelector('[data-none]');
      if (none) none.hidden = shown > 0;
    });
  }

  // Rückfrage in der Kachel: choices = [[Text, Klasse, Funktion], …], davor steht immer „Abbrechen“
  LMS.ask = (text, choices) => {
    const d = document.createElement('div');
    d.className = 'dialog';
    d.innerHTML = '<div><div class="text">' + LMS.esc(text) + '</div><div class="btns"><button class="tool" data-x="-1">' + LMS.esc(LMS.T('Cancel')) + '</button>' +
      choices.map((c, i) => '<button class="tool ' + c[1] + '" data-x="' + i + '">' + LMS.esc(c[0]) + '</button>').join('') + '</div></div>';
    d.addEventListener('click', e => {
      const b = e.target.closest('[data-x]');
      if (!b && e.target !== d) return;
      d.remove();
      if (b && choices[b.dataset.x]) choices[b.dataset.x][2]();
    });
    app.appendChild(d);
  };
  // Sicherheitsabfrage in der Kachel
  LMS.confirm = (text, onOk) => LMS.ask(text, [[LMS.T('OK'), 'danger', onOk]]);
  // Eingabe in der Kachel: onOk erhält den Text, wenn er nicht leer ist
  LMS.prompt = (text, value, onOk) => {
    const d = document.createElement('div');
    d.className = 'dialog';
    d.innerHTML = '<div><div class="text">' + LMS.esc(text) + '</div><input type="text" maxlength="100" value="' + LMS.esc(value) + '">' +
      '<div class="btns"><button class="tool" data-x="0">' + LMS.esc(LMS.T('Cancel')) + '</button><button class="tool primary" data-x="1">' + LMS.esc(LMS.T('OK')) + '</button></div></div>';
    const input = d.querySelector('input');
    const done = ok => {
      const entered = input.value.trim();
      d.remove();
      if (ok && entered !== '') onOk(entered);
    };
    d.addEventListener('click', e => {
      const b = e.target.closest('[data-x]');
      if (b) done(b.dataset.x === '1');
      else if (e.target === d) done(false);
    });
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter') done(true);
      else if (e.key === 'Escape') done(false);
    });
    app.appendChild(d);
    input.focus();
  };
  // Hinweis in der Kachel (fehlende Voraussetzung)
  let noticeTimer = 0;
  LMS.notice = text => {
    let n = app.querySelector('.notice');
    if (!n) {
      n = document.createElement('div');
      n.className = 'notice';
      app.appendChild(n);
    }
    n.textContent = text;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => n.remove(), 6000);
  };

  // Überschrift der Kachel: Die Visu übergibt margintop (mit Titel > 15) und legt den Titel über die Kachel
  try {
    const top = Number(new URLSearchParams(location.search).get('margintop'));
    if (top > 15) {
      document.documentElement.style.setProperty('--title-space', (top - 15) + 'px');
      document.documentElement.style.setProperty('--corner', '0px');
    }
  } catch (e) { /* ohne Angabe: kein Titel */ }

  LMS.draw = () => {
    app.className = 'app size-' + LMS.size;
    // Dialog und Hinweis bleiben beim Neuzeichnen erhalten
    const keep = Array.from(app.querySelectorAll('.dialog, .notice'));
    // Eingabe in einem Dialog: Der Fokus bleibt, wenn währenddessen neue Daten eintreffen
    const typing = document.activeElement && document.activeElement.closest && document.activeElement.closest('.dialog') ? document.activeElement : null;
    // Scrollposition der Listen merken, sonst springt die Kachel bei neuen Daten nach oben
    const SCROLLERS = '.list, .grid, .col';
    const scroll = Array.from(app.querySelectorAll(SCROLLERS)).map(el => [el.scrollTop, el.scrollLeft]);
    // Suchfeld: Fokus und Cursor bleiben, wenn während der Eingabe neue Daten eintreffen
    const focus = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.search : undefined;
    const cursor = focus !== undefined ? document.activeElement.selectionStart : 0;
    let html = '';
    try {
      html = LMS.render(LMS.data, LMS.size);
    } catch (e) {
      html = '<div class="empty">' + LMS.esc(e.message) + '</div>';
    }
    app.innerHTML = html;
    applyFilter();
    // Gleiche Reihenfolge der Bereiche wie vorher (gleiche Ansicht), sonst nicht wiederherstellen
    const scrollers = app.querySelectorAll(SCROLLERS);
    if (scrollers.length === scroll.length) {
      scrollers.forEach((el, i) => {
        el.scrollTop = scroll[i][0];
        el.scrollLeft = scroll[i][1];
      });
    }
    if (focus !== undefined) {
      const input = Array.from(app.querySelectorAll('[data-search]')).find(i => i.dataset.search === focus);
      if (input) {
        input.focus();
        input.setSelectionRange(cursor, cursor);
      }
    }
    keep.forEach(k => app.appendChild(k));
    if (typing) typing.focus();
    applyFlash();
    observeImages();
    if (LMS.afterRender) LMS.afterRender(app);
  };
  // Optisches Feedback: ein bedientes Element (data-act) leuchtet kurz auf, auch wenn die Kachel inzwischen neu gezeichnet hat
  let flashKey = null;
  const actKey = el => el.dataset.act + '|' + (el.dataset.value || '');
  function applyFlash() {
    app.querySelectorAll('[data-act]').forEach(el => el.classList.toggle('busy', flashKey !== null && actKey(el) === flashKey));
  }
  function flash(key) {
    flashKey = key;
    applyFlash();
    setTimeout(() => {
      if (flashKey === key) {
        flashKey = null;
        applyFlash();
      }
    }, 700);
  }

  // Größenstufe nach der Größe der Kachel; neu gezeichnet wird nur beim Wechsel der Stufe.
  // Ein Modul kann eigene Grenzen setzen (LMS.stage).
  const stage = (w, h) => LMS.stage ? LMS.stage(w, h) : (w < 250 || h < 160) ? 'mini' : (w >= 880 && h >= 520) ? 'full' : (w >= 560 && h >= 300) ? 'wide' : 'compact';
  // Erst gezeichnet wird mit den ersten Daten (siehe unten); bis dahin nur die Größenstufe merken
  let ready = false;
  new ResizeObserver(() => {
    const s = stage(window.innerWidth, window.innerHeight);
    if (s !== LMS.size) {
      LMS.size = s;
      if (ready) LMS.draw();
    }
  }).observe(document.documentElement);

  app.addEventListener('click', e => {
    const chip = e.target.closest('[data-chip]');
    if (chip) {
      const seg = chip.parentNode;
      try { localStorage.setItem(groupKey(seg.dataset.chips), chip.dataset.chip); } catch (x) { /* ohne Speicher */ }
      seg.dataset.cur = chip.dataset.chip;
      Array.from(seg.children).forEach(b => b.classList.toggle('on', b === chip));
      applyFilter();
      return;
    }
    const a = e.target.closest('[data-act]');
    if (a && !a.disabled) {
      const key = actKey(a), ident = a.dataset.act, value = a.dataset.value;
      const run = () => {
        flash(key);
        LMS.act(ident, value === undefined ? true : JSON.parse(value));
      };
      // Mit data-on entscheidet das Modulskript, ob und wann die Aktion läuft
      if (a.dataset.on && LMS.handlers[a.dataset.on]) LMS.handlers[a.dataset.on](a, e, run);
      else if (a.dataset.confirm) LMS.confirm(a.dataset.confirm, run);
      else run();
      return;
    }
    const h = e.target.closest('[data-on]');
    if (h && !h.disabled && LMS.handlers[h.dataset.on]) {
      LMS.handlers[h.dataset.on](h, e);
    }
  });
  app.addEventListener('change', e => {
    const s = e.target.closest('select[data-limit]');
    if (!s) return;
    try { localStorage.setItem(limitKey(s.dataset.limit), s.value); } catch (x) { /* ohne Speicher */ }
    applyFilter();
  });
  app.addEventListener('input', e => {
    const i = e.target.closest('input[data-search]');
    if (!i) return;
    query[i.dataset.search] = i.value;
    applyFilter();
  });

  // Nachrichten der Instanz (UpdateVisualizationValue): state = neue Daten, notice = Hinweis, sonst an das Modulskript
  window.handleMessage = raw => {
    let msg;
    try { msg = typeof raw === 'string' ? JSON.parse(raw) : raw; } catch (e) { return; }
    if (!msg) return;
    if (msg.type === 'state') {
      LMS.data = msg.data || {};
      // Fehlende Bilder mit neuen Daten noch einmal versuchen (z.B. der LMS war nicht erreichbar)
      images.forEach((data, id) => { if (data === '') images.delete(id); });
      if (ready) LMS.draw(); else firstDraw();
    } else if (msg.type === 'image') {
      storeImage(msg.id, msg.data);
    } else if (msg.type === 'notice') {
      LMS.notice(msg.text);
    } else if (LMS.onMessage) {
      // Liefert das Modulskript false, hat sich an der Anzeige nichts geändert
      if (LMS.onMessage(msg) !== false && ready) LMS.draw();
    }
  };
  // Erstes Zeichnen: Die Visu übersetzt beim ersten Laden einmal das ganze Dokument (translateHTML), also auch Daten,
  // die zufällig einem Schlüssel der locale.json entsprechen; Daten per UpdateVisualizationValue übersetzt sie nicht.
  // In der Visu daher erst zeichnen, wenn die Daten nachgeschoben sind (TileReload -> PushTile), damit jede Anzeige
  // auf demselben Weg entsteht. Ohne Visu (z.B. Vorschau) bzw. ohne Antwort aus den eingebetteten Daten.
  function firstDraw() {
    if (ready) return;
    ready = true;
    LMS.size = stage(window.innerWidth, window.innerHeight);
    LMS.draw();
  }
  // Kein Zoom in der Kachel: Die Symcon-App vergrößert die Kachel sonst mit zwei Fingern (auch bei unsauberem Wischen)
  // und verschiebt den Ausschnitt unter die Überschrift. Ergänzt viewport (tile.html) und touch-action (tile.css).
  ['touchstart', 'touchmove'].forEach(n => document.addEventListener(n, e => {
    if (e.touches.length > 1 && e.cancelable) e.preventDefault();
  }, { passive: false, capture: true }));
  ['gesturestart', 'gesturechange'].forEach(n => document.addEventListener(n, e => e.preventDefault()));
  // Die Symcon-App zeigt teils nur einen Ausschnitt der Kachel (visualViewport kleiner als das Fenster) und lässt ihn
  // mit dem Finger verschieben; die Überschrift der Visu bleibt dabei stehen. Der Inhalt folgt deshalb dem Ausschnitt.
  if (window.visualViewport) {
    const view = window.visualViewport;
    const follow = () => {
      const x = Math.round(view.offsetLeft), y = Math.round(view.offsetTop);
      document.body.style.transform = (x || y) ? 'translate(' + x + 'px,' + y + 'px)' : '';
    };
    view.addEventListener('scroll', follow);
    view.addEventListener('resize', follow);
  }
  setTimeout(() => {
    if (typeof window.requestAction !== 'function') {
      firstDraw();
      return;
    }
    LMS.act('TileReload', true);
    setTimeout(firstDraw, 2000);
  }, 0);
})();
