/* SqueezeBox – Kachel zum Durchsuchen (Datenbank, Favoriten, Radios, Apps). Das Skript des Moduls ruft
   LMS.browser({count, tabs, icons, view}) auf: count() = Text zur Anzahl, tabs() = [[Ansicht, Text], …], icons = Symbol je Art.
   view(Ebene) ist optional und liefert für eine eigene Ansicht {row(d, item, i), tools(d, f), meta(d, f), after(f, el, first),
   plain, search, empty}; alles davon ist optional, fehlendes gilt wie bei den übrigen Ansichten.
   Ebenfalls optional: bar(d) = Zeile unter der Kopfzeile (z.B. Auswahl der Player), value(item) = weitere Angaben zu
   [Art, Kennung] beim Abspielen (z.B. die Player), ready() = false verhindert das Abspielen (das Modul meldet den Grund).
   Felder eines Eintrags: k Art, id, t Name, s Nebenzeile, d Dauer, no Nummer, n Anzahl der Titel, h Überschrift, img Bild,
   i Symbol, x = t wird übersetzt, open Ansicht beim Anklicken (mit to als deren Kennung, sonst id), queue = lässt sich an die
   Playlist anhängen, off = nicht bedienbar, ask = die geöffnete Ebene braucht eine Eingabe (Suche einer App): Sie zeigt ein
   großes Eingabefeld und fragt erst nach Enter bzw. der Schaltfläche an, damit nicht jeder Tippstand als Suche zählt.
   Daten der Instanz: online, count (Anzahl für die kleinste Kachel), rev (ändert sich, wenn die Ansicht neu zu lesen ist).
   Jede Ebene ist ein Eintrag in stack. Die Kachel fordert Seiten an (TileBrowse) und übernimmt nur Antworten (page), die zu
   ihrer offenen Anfrage passen: Nachrichten der Instanz erhalten alle geöffneten Kacheln. */
(function () {
  'use strict';
  const LMS = window.LMS;
  if (!LMS) return;
  const T = LMS.T, esc = LMS.esc;
  // Seite, größte Anfrage beim Neulesen, Abstand zum Listenende für die nächste Seite (der LMS braucht bei großen Datenbanken
  // mehrere Sekunden je Seite), Pause vor der Suche, Wartezeit auf eine Antwort
  const PAGE = 50, MAX = 500, AHEAD = 1500, TYPING = 700, TIMEOUT = 30000, FLASH = 700;
  let mod = null, stack = [], rev = null, drawn = null, typing = 0, keeping = 0;
  const tabKey = () => 'lms.' + LMS.cfg.instance + '.browse.tab';
  const frame = () => stack[stack.length - 1];
  const custom = f => (mod.view && mod.view(f)) || {};
  const name = item => item.x ? T(item.t) : item.t;
  const open = (v, id, title, ask) => ({ v: v, id: id, title: title, ask: ask === true, q: '', rows: [], total: 0, scroll: 0, stale: true, pending: null, error: false, reload: 0 });
  // Die Ebene wartet auf eine Eingabe
  const waiting = f => f.ask && f.q === '';
  // Suchfeld oben rechts: nicht in Ebenen mit eigener Eingabe und nicht in den Menüs der Radios und Apps (dort würde
  // jeder Tippstand als Suche an die App gehen)
  const searchable = (f, own) => own.search !== false && !f.ask && f.v !== 'menu';

  LMS.browser = options => {
    mod = options;
    let tab = '';
    try { tab = localStorage.getItem(tabKey()) || ''; } catch (e) { /* ohne Speicher */ }
    const tabs = mod.tabs().map(t => t[0]);
    stack = [open(tabs.includes(tab) ? tab : tabs[0], '', '')];
    // Die Visualisierung lädt die Kachel beim Wechsel der Größe (z.B. maximieren und zurück) neu: geöffnete Ebenen wiederherstellen
    try {
      const saved = JSON.parse(sessionStorage.getItem(pathKey()) || '[]');
      const valid = Array.isArray(saved) && saved.length > 0 && saved.length <= 30 && tabs.includes(saved[0].v) &&
        saved.every(x => x && typeof x.v === 'string' && typeof x.id === 'string' && typeof x.title === 'string');
      if (valid) {
        stack = saved.map(x => Object.assign(open(x.v, x.id, x.title, x.ask === true), {
          q: typeof x.q === 'string' ? x.q : '', scroll: Number(x.scroll) || 0, want: Math.min(MAX, Number(x.n) || 0), restore: true
        }));
      }
    } catch (e) { /* ohne Speicher */ }
  };
  // Geöffnete Ebenen merken (je Browser-Tab, nicht dauerhaft)
  function keep() {
    try {
      sessionStorage.setItem(pathKey(), JSON.stringify(stack.map(x => ({ v: x.v, id: x.id, title: x.title, ask: x.ask, q: x.q, scroll: Math.round(x.scroll), n: x.rows.length || x.want || 0 }))));
    } catch (e) { /* ohne Speicher */ }
  }
  const pathKey = () => 'lms.' + LMS.cfg.instance + '.browse.path';
  // Offene Ebenen einer Ansicht neu lesen (z.B. die Playlist hat sich geändert)
  LMS.refresh = v => stack.forEach(f => {
    if (f.v !== v) return;
    drop(f);
    f.stale = true;
    f.error = false;
  });
  LMS.frame = () => frame();

  function drop(f) {
    if (f.pending) clearTimeout(f.pending.timer);
    f.pending = null;
  }
  function request(f, s, n) {
    const p = f.pending = { s: s, n: n, q: f.q };
    p.timer = setTimeout(() => {
      if (f.pending !== p) return;
      f.pending = null;
      f.stale = false;
      f.error = true;
      LMS.draw();
    }, TIMEOUT);
    LMS.act('TileBrowse', JSON.stringify({ v: f.v, id: f.id, q: f.q, s: s, n: n }));
  }
  // Fehlt der offenen Ebene etwas, anfordern
  function sync() {
    const f = frame();
    if (!LMS.data.online || LMS.size === 'mini' || f.pending || waiting(f)) return false;
    if (f.stale) {
      request(f, 0, Math.min(MAX, Math.max(PAGE, f.rows.length, f.want || 0)));
      return true;
    }
    const list = document.querySelector('.list');
    if (!f.error && f.rows.length < f.total && list && list.scrollHeight - list.scrollTop - list.clientHeight < AHEAD) {
      request(f, f.rows.length, PAGE);
      return true;
    }
    return false;
  }

  LMS.onMessage = msg => {
    if (msg.type !== 'page') return false;
    const f = stack.find(x => x.pending && x.v === msg.v && x.id === msg.id && x.pending.q === msg.q && x.pending.s === msg.s && x.pending.n === msg.n);
    if (!f) return false;
    drop(f);
    f.stale = false;
    f.error = msg.error === true;
    f.want = 0;
    if (f.restore) {
      // Erst jetzt sind die Zeilen da: die gemerkte Scrollposition beim nächsten Zeichnen setzen
      f.restore = false;
      if (f === frame()) drawn = null;
    }
    if (msg.gone) {
      // Das Modul kennt den Ordner nicht mehr: zurück zur obersten Ebene
      stack = [stack[0]];
      if (f === stack[0]) f.error = true; else stack[0].stale = true;
    } else if (!f.error) {
      f.rows = msg.s === 0 ? msg.items : f.rows.concat(msg.items);
      f.total = msg.items.length === 0 ? f.rows.length : msg.total;
    }
    return f === frame() || msg.gone === true;
  };

  LMS.handlers.tab = el => {
    if (stack.length === 1 && frame().v === el.dataset.v) return;
    stack.forEach(drop);
    stack = [open(el.dataset.v, '', '')];
    try { localStorage.setItem(tabKey(), el.dataset.v); } catch (e) { /* ohne Speicher */ }
    LMS.draw();
  };
  LMS.handlers.open = el => {
    const item = frame().rows[Number(el.dataset.i)];
    if (!item) return;
    stack.push(open(item.open, item.to !== undefined ? item.to : item.id, name(item), item.ask));
    LMS.draw();
  };
  // Eingabe einer Ebene mit ask übernehmen (Enter oder Schaltfläche)
  function submit() {
    const f = frame(), input = app.querySelector('[data-search="ask"]');
    if (!f.ask || !input) return;
    const q = input.value.trim();
    if (q === '' || q === f.q) return;
    drop(f);
    Object.assign(f, { q: q, rows: [], total: 0, scroll: 0, stale: true, error: false });
    LMS.draw();
  }
  LMS.handlers.ask = submit;
  // Abspielen ersetzt die Playlist des Players, deshalb vorher fragen
  LMS.handlers.queue = (el, e, run) => {
    if (!mod.ready || mod.ready()) run();
  };
  LMS.handlers.play = (el, e, run) => {
    const item = frame().rows[Number(el.dataset.i)];
    if (!item || (mod.ready && !mod.ready())) return;
    const queue = el.parentNode.querySelector('[data-act="TileQueue"]'), value = JSON.parse(el.dataset.value);
    const choices = [[T('Play'), 'primary', run]];
    if (queue) {
      choices.unshift([T('Play next'), '', () => LMS.act('TileNext', value)]);
      choices.unshift([T('Append'), '', () => LMS.act('TileQueue', value)]);
    }
    LMS.ask(name(item), choices);
  };
  LMS.handlers.back = () => {
    if (stack.length < 2) return;
    drop(stack.pop());
    LMS.draw();
  };
  // Klick auf einen Teil des Pfads
  LMS.handlers.level = el => {
    const depth = Number(el.dataset.i) + 1;
    if (!(depth >= 1 && depth < stack.length)) return;
    stack.splice(depth).forEach(drop);
    LMS.draw();
  };
  LMS.handlers.reload = () => {
    const f = frame();
    drop(f);
    f.stale = true;
    f.error = false;
    // Das Symbol leuchtet mindestens kurz auf, auch wenn die Antwort sofort kommt
    f.reload = Date.now() + FLASH;
    setTimeout(LMS.draw, FLASH + 20);
    LMS.draw();
  };
  const app = document.getElementById('app');
  app.addEventListener('input', e => {
    if (!e.target.closest('[data-search="browse"]')) return;
    const f = frame(), q = e.target.value;
    clearTimeout(typing);
    typing = setTimeout(() => {
      if (f !== frame() || f.q === q.trim()) return;
      drop(f);
      Object.assign(f, { q: q.trim(), rows: [], total: 0, scroll: 0, stale: true, error: false });
      LMS.draw();
    }, TYPING);
  });
  app.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || !e.target.closest('[data-search="ask"]')) return;
    e.preventDefault();
    submit();
  });
  // scroll steigt nicht auf, daher in der Capture-Phase
  app.addEventListener('scroll', e => {
    if (!e.target.classList || !e.target.classList.contains('list') || !stack.length) return;
    frame().scroll = e.target.scrollTop;
    clearTimeout(keeping);
    keeping = setTimeout(keep, 300);
    sync();
  }, true);

  function row(d, item, i) {
    const info = [item.s || '', item.n > 0 ? item.n + ' ' + T(item.n === 1 ? 'Track' : 'Tracks') : ''].filter(s => s !== '').join(' · ');
    const value = LMS.val(JSON.stringify([item.k, item.id].concat(mod.value ? mod.value(item) : [])));
    const off = d.online && !item.off ? '' : ' disabled';
    return '<div class="row item"><button class="open" ' + (item.open ? 'data-on="open" data-i="' + i + '"' : 'data-on="play" data-act="TileStart" data-i="' + i + '" data-value="' + value + '"') + off + '>' +
      (item.no > 0 ? '<span class="num">' + item.no + '</span>' : '') + LMS.cover(item.img, item.i || mod.icons[item.k]) +
      '<span class="main"><span class="l1">' + esc(name(item)) + '</span>' + (info ? '<span class="l2">' + esc(info) + '</span>' : '') + '</span>' +
      (item.d > 0 ? '<span class="side">' + LMS.time(item.d) + '</span>' : item.open ? '<span class="side">' + LMS.icon('chevron-right') + '</span>' : '') + '</button>' +
      (item.queue ? '<button class="tool" data-on="queue" data-act="TileQueue" data-value="' + value + '" title="' + esc(T('Add to playlist')) + '"' + off + '>' + LMS.icon('plus') + '</button>' : '') + '</div>';
  }
  function list(d, f) {
    let head = '';
    const own = custom(f);
    const rows = f.rows.map((item, i) => {
      const h = item.h && item.h !== head ? '<div class="ghead">' + esc(T(item.h)) + '</div>' : '';
      head = item.h || head;
      return h + (own.row ? own.row(d, item, i) : row(d, item, i));
    }).join('');
    // Ebene mit Eingabe: ohne Eingabe steht das Feld groß in der Mitte, danach über den Treffern
    const ask = !f.ask ? '' : '<div class="askbox' + (waiting(f) ? ' center' : '') + '">' + LMS.search('ask') +
      '<button class="tool primary" data-on="ask"' + (d.online ? '' : ' disabled') + ' title="' + esc(T('Search')) + '">' + LMS.icon('magnifying-glass') + '</button></div>';
    if (waiting(f)) return ask;
    const loading = d.online && (f.stale || f.pending) && (f.rows.length === 0 || (f.pending && f.pending.s > 0));
    const text = f.error ? T('Could not be loaded') : loading ? T('Loading …') : f.rows.length > 0 || !d.online ? '' : f.q ? T('No matches') : T(own.empty || 'No entries');
    return ask + '<div class="list' + (own.plain ? ' plain' : '') + (d.online ? '' : ' offline') + '">' + rows + (text ? '<div class="empty">' + esc(text) + '</div>' : '') + '</div>';
  }

  // Pfad: Ansicht › geöffnete Ebenen, alle bis auf die letzte lassen sich anklicken
  function path() {
    const view = mod.tabs().find(t => t[0] === stack[0].v), last = stack.length - 1;
    return '<span class="crumb">' + stack.map((x, i) => {
      const title = esc(i === 0 ? view[1] : x.title);
      return i === last ? '<span class="here" title="' + title + '">' + title + '</span>' : '<button data-on="level" data-i="' + i + '" title="' + title + '">' + title + '</button><span class="sep">›</span>';
    }).join('') + '</span>';
  }

  LMS.render = (d, size) => {
    const offline = d.online ? '' : '<span class="badge error">' + esc(T('LMS unreachable')) + '</span>';
    if (size === 'mini') {
      return '<div class="kpi"><div class="big">' + (typeof d.count === 'number' ? d.count : '–') + '</div><div class="sub">' + esc(d.online ? mod.count() : T('LMS unreachable')) + '</div></div>';
    }
    if (d.rev !== rev) {
      rev = d.rev;
      stack.forEach(x => {
        drop(x);
        x.stale = true;
        x.error = false;
      });
    }
    const f = frame(), wide = size !== 'compact' && size !== 'narrow', own = custom(f);
    if ((!wide || !searchable(f, own)) && f.q !== '' && !f.ask) {
      // Ohne sichtbares Suchfeld wäre die Suche weder erkennbar noch zu löschen
      drop(f);
      Object.assign(f, { q: '', rows: [], total: 0, stale: true });
    }
    if (drawn !== f) {
      LMS.setSearch('browse', f.ask ? '' : f.q);
      LMS.setSearch('ask', f.ask ? f.q : '');
    }
    keep();
    const left = stack.length > 1
      ? '<button class="tool" data-on="back" title="' + esc(T('Back')) + '">' + LMS.icon('arrow-left') + '</button>' + path()
      : '<div class="seg">' + mod.tabs().map(t => '<button data-on="tab" data-v="' + t[0] + '"' + (t[0] === f.v ? ' class="on"' : '') + '>' + esc(t[1]) + '</button>').join('') + '</div>';
    const busy = Date.now() < f.reload || (f.reload > 0 && (f.stale || f.pending !== null));
    if (!busy) f.reload = 0;
    const right = !wide ? '' : (searchable(f, own) ? LMS.search('browse') : '') + (own.tools ? own.tools(d, f) : '') + '<button class="tool' + (busy ? ' busy' : '') + '" data-on="reload"' + (d.online ? '' : ' disabled') + ' title="' + esc(T('Reload')) + '">' + LMS.icon('arrows-rotate') + '</button>';
    // Die Zeile des Moduls (z.B. Auswahl der Player) steht oben, Pfad und Suche gehören zur Liste darunter
    return (mod.bar ? mod.bar(d) : '') + '<div class="ghead browse">' + left + right + '</div>' + (wide ? '' : offline) + list(d, f) +
      (wide ? '<div class="meta"><span>' + (own.meta ? own.meta(d, f) : f.total > 0 ? f.total + ' ' + esc(T(f.total === 1 ? 'Entry' : 'Entries')) : '&nbsp;') + '</span>' + offline + '</div>' : '');
  };

  LMS.afterRender = () => {
    if (LMS.size === 'mini') return;
    const f = frame(), el = app.querySelector('.list');
    const first = drawn !== f;
    if (first && el) el.scrollTop = f.scroll;
    drawn = f;
    const own = custom(f);
    // Die Ebene wartet auf eine Eingabe: das Feld gleich bereitstellen
    if (first && waiting(f)) {
      const input = app.querySelector('[data-search="ask"]');
      if (input) input.focus();
    }
    if (own.after && el) own.after(f, el, first);
    const empty = f.rows.length > 0 && !f.stale;
    // Beim Nachladen einer Seite erscheint der Hinweis am Listenende
    if (sync() && empty && el && !el.querySelector('.empty')) el.insertAdjacentHTML('beforeend', '<div class="empty">' + esc(T('Loading …')) + '</div>');
  };
})();
