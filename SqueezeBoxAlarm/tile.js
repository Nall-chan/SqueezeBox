/* Kachel der Wecker eines Players. Kleine Kacheln zeigen die nächste Weckzeit, mittlere dazu die Wecker mit Schalter.
   Große Kacheln zeigen links die allgemeinen Einstellungen und rechts die Wecker; ein Wecker lässt sich aufklappen
   (Zeit, Wochentage, Lautstärke, Wiederholen, Mischen, Weckton, Löschen). Klingelt ein Wecker, erscheinen Schlummern und Stopp.
   Daten: online, all (alle Wecker aktiv), vol, fade, timeout und snooze (Sekunden), max (größte Anzahl), alarms [{i: Index,
   on, time: Sekunden ab Mitternacht, dow: Wochentage des LMS (0 = Sonntag), vol, rep, shuf, url, sound: Name des Wecktons,
   state: 0 aus, 1 schlummert, 2 klingelt}]. Die Wecktöne fordert die Kachel beim ersten Aufklappen an (TileAlarmLists). */
(function () {
  'use strict';
  const LMS = window.LMS;
  if (!LMS) return;
  const T = LMS.T, esc = LMS.esc;
  const app = document.getElementById('app');
  // Die Liste hängt nur an der Höhe (300 px: im Raster ab 3 Zeilen); zwei Spalten erst mit genug Breite
  LMS.stage = (w, h) => (w < 250 || h < 160) ? 'mini' : h >= 300 ? (w >= 620 ? 'full' : 'narrow') : 'compact';

  // Wochentage in der Reihenfolge Montag bis Sonntag, Zählweise des LMS (0 = Sonntag); der 1.1.2023 war ein Sonntag
  const DAYS = [1, 2, 3, 4, 5, 6, 0];
  const dayName = d => new Date(2023, 0, 1 + d).toLocaleDateString(undefined, { weekday: 'short' });
  const pad = n => (n < 10 ? '0' : '') + n;
  const clock = s => pad(Math.floor(s / 3600) % 24) + ':' + pad(Math.floor((s % 3600) / 60));
  const TIMEOUTS = [0, 300, 600, 900, 1800, 2700, 3600], SNOOZES = [60, 180, 300, 540, 600, 900, 1200, 1800];
  // Volle Minuten in Minuten, alle anderen Werte (z.B. am Gerät eingestellt) in Sekunden
  const minutes = s => s === 0 ? T('Never') : s % 60 === 0 ? s / 60 + ' ' + T('min') : s + T(' sec');
  const alarms = d => Array.isArray(d.alarms) ? d.alarms : [];

  // Nächste Weckzeit: der früheste Zeitpunkt aller aktiven Wecker in den nächsten sieben Tagen
  function next(d) {
    if (!d.all) return null;
    const now = new Date();
    let best = null;
    alarms(d).forEach(a => {
      if (!a.on) return;
      for (let k = 0; k < 8; k++) {
        const t = new Date(now.getFullYear(), now.getMonth(), now.getDate() + k, 0, 0, a.time);
        if (t > now && a.dow.includes(t.getDay())) {
          if (!best || t < best) best = t;
          break;
        }
      }
    });
    return best;
  }
  const weekday = t => t.toLocaleDateString(undefined, { weekday: 'short' });
  const days = a => {
    const list = DAYS.filter(x => a.dow.includes(x)).map(dayName).join(' ');
    return list + (a.rep ? '' : (list ? ' · ' : '') + T('once'));
  };

  const open = new Set();
  let lists = null, asked = false;
  LMS.onMessage = msg => {
    if (msg.type !== 'lists') return false;
    lists = Array.isArray(msg.items) ? msg.items : [];
    asked = false;
    return true;
  };
  LMS.handlers.expand = el => {
    const i = Number(el.dataset.i);
    if (open.has(i)) open.delete(i); else open.add(i);
    LMS.draw();
  };

  const value = (i, field, v) => LMS.val(JSON.stringify([i, field, v]));
  const toggle = (on, act, val, off, title) => '<button class="toggle' + (on ? ' on' : '') + '" data-act="' + act + '" data-value="' + val + '"' + off + ' title="' + esc(title) + '"></button>';
  const options = (list, cur, text) => (list.includes(cur) ? list : list.concat([cur]).sort((a, b) => a - b))
    .map(v => '<option value="' + v + '"' + (v === cur ? ' selected' : '') + '>' + esc(text(v)) + '</option>').join('');
  const range = (attr, v, off) => '<div class="ctl"><input type="range" min="0" max="100" step="1" value="' + v + '" ' + attr + off + '><span class="val">' + v + ' %</span></div>';

  // Auswahl des Wecktons, nach Kategorien des LMS gruppiert; bis die Liste da ist, nur der aktuelle Weckton
  function sounds(a, off) {
    const current = a.sound || (a.url === '' ? T('Current playlist') : a.url);
    let html = '';
    if (lists === null) {
      html = '<option selected>' + esc(current) + '</option>';
    } else {
      let group = null;
      const all = lists.some(x => x.u === '') ? lists : [{ c: '', t: T('Current playlist'), u: '' }].concat(lists);
      if (!all.some(x => x.u === a.url)) html += '<option value="' + esc(a.url) + '" selected>' + esc(current) + '</option>';
      all.forEach(x => {
        if (x.c !== group) {
          html += (group ? '</optgroup>' : '') + (x.c ? '<optgroup label="' + esc(x.c) + '">' : '');
          group = x.c;
        }
        html += '<option value="' + esc(x.u) + '"' + (x.u === a.url ? ' selected' : '') + '>' + esc(x.t || T('Current playlist')) + '</option>';
      });
      html += group ? '</optgroup>' : '';
    }
    return '<select data-f="url" data-i="' + a.i + '"' + (lists === null ? ' disabled' : off) + '>' + html + '</select>';
  }

  function alarm(d, a, edit) {
    const off = d.online ? '' : ' disabled', shown = edit && open.has(a.i);
    const info = '<span class="time">' + clock(a.time) + '</span><span class="main"><span class="l1">' + esc(days(a)) + '</span>' +
      (a.sound ? '<span class="l2">' + esc(a.sound) + '</span>' : '') + '</span>';
    const ring = a.state === 2
      ? '<button class="tool" data-act="AlarmState' + a.i + '" data-value="1"' + off + '>' + esc(T('snooze')) + '</button><button class="tool primary" data-act="AlarmState' + a.i + '" data-value="0"' + off + '>' + esc(T('Stop')) + '</button>'
      : a.state === 1 ? '<span class="badge">' + esc(T('snooze')) + '</span><button class="tool primary" data-act="AlarmState' + a.i + '" data-value="0"' + off + '>' + esc(T('Stop')) + '</button>' : '';
    let html = '<div class="alarm' + (a.on && d.all ? '' : ' off') + (a.state > 0 ? ' ring' : '') + '"><div class="head">' +
      (edit ? '<button class="open" data-on="expand" data-i="' + a.i + '">' + info + '<span class="side">' + LMS.icon(shown ? 'chevron-up' : 'chevron-down') + '</span></button>' : '<div class="open">' + info + '</div>') +
      ring + toggle(a.on, 'TileAlarm', value(a.i, 'on', !a.on), off, clock(a.time)) + '</div>';
    if (shown) {
      html += '<div class="form">' +
        '<label>' + esc(T('Time')) + '</label><div class="ctl"><input type="time" value="' + clock(a.time) + '" data-f="time" data-i="' + a.i + '"' + off + '></div>' +
        '<label>' + esc(T('Days')) + '</label><div class="ctl"><div class="seg days">' + DAYS.map(x => {
          const on = a.dow.includes(x);
          return '<button data-act="TileAlarm" data-value="' + value(a.i, 'dow', on ? a.dow.filter(y => y !== x) : a.dow.concat([x])) + '"' + (on ? ' class="on"' : '') + off + '>' + esc(dayName(x)) + '</button>';
        }).join('') + '</div></div>' +
        '<label>' + esc(T('Volume')) + '</label>' + range('data-f="vol" data-i="' + a.i + '"', a.vol, off) +
        '<label>' + esc(T('Repeat')) + '</label><div class="ctl">' + toggle(a.rep, 'TileAlarm', value(a.i, 'rep', !a.rep), off, T('Repeat')) + '</div>' +
        '<label>' + esc(T('Shuffle')) + '</label><div class="ctl"><select data-f="shuf" data-i="' + a.i + '"' + off + '>' +
        [T('Off'), T('Title'), T('Album')].map((t, v) => '<option value="' + v + '"' + (v === a.shuf ? ' selected' : '') + '>' + esc(t) + '</option>').join('') + '</select></div>' +
        '<label>' + esc(T('Alarm sound')) + '</label><div class="ctl">' + sounds(a, off) + '</div>' +
        '<span></span><div class="ctl"><button class="tool danger" data-act="TileAlarm" data-value="' + value(a.i, 'delete', true) + '" data-confirm="' + esc(T('Delete alarm') + ' ' + clock(a.time) + '?') + '"' + off + '>' + esc(T('Delete')) + '</button></div>' +
        '</div>';
    }
    return html + '</div>';
  }

  function settings(d) {
    const off = d.online ? '' : ' disabled';
    // Beschriftung links, Bedienelement rechts; der Regler steht unter seiner Beschriftung
    const line = (text, control, below) => '<div class="srow' + (below ? ' below' : '') + '"><label>' + esc(T(text)) + '</label>' + control + '</div>';
    return '<div class="alarm sets">' +
      line('All alarms active', toggle(d.all, 'EnableAll', LMS.val(!d.all), off, T('All alarms active'))) +
      line('Default alarm volume', range('data-g="DefaultVolume"', d.vol, off), true) +
      line('Fade alarm', toggle(d.fade, 'FadeIn', LMS.val(!d.fade), off, T('Fade alarm'))) +
      line('Automatically stop', '<select data-g="Timeout"' + off + '>' + options(TIMEOUTS, d.timeout, minutes) + '</select>') +
      line('Snoozetime', '<select data-g="SnoozeSeconds"' + off + '>' + options(SNOOZES, d.snooze, minutes) + '</select>') +
      '</div>';
  }

  LMS.render = (d, size) => {
    const list = alarms(d), t = next(d);
    const offline = d.online ? '' : '<span class="badge error">' + esc(T('Player not connected')) + '</span>';
    if (size === 'mini') {
      return '<div class="kpi"><div class="big">' + (t ? clock(t.getHours() * 3600 + t.getMinutes() * 60) : '–') + '</div>' +
        '<div class="sub">' + esc(!d.online ? T('Player not connected') : t ? weekday(t) : T('No alarm set')) + '</div></div>';
    }
    const edit = size !== 'compact';
    if (edit && open.size > 0 && lists === null && !asked && d.online) {
      asked = true;
      LMS.act('TileAlarmLists', true);
    }
    const head = '<div class="ghead"><span class="next">' + esc(T('Next alarm')) + ': ' + esc(t ? weekday(t) + ' ' + clock(t.getHours() * 3600 + t.getMinutes() * 60) : '–') + '</span>' + offline +
      (edit && list.length < (d.max || 10) ? '<button class="tool" data-act="TileAlarmAdd"' + (d.online ? '' : ' disabled') + ' title="' + esc(T('Add alarm')) + '">' + LMS.icon('plus') + (size === 'full' ? ' ' + esc(T('Add alarm')) : '') + '</button>' : '') + '</div>';
    const rows = list.map(a => alarm(d, a, edit)).join('') || '<div class="empty">' + esc(T('No alarms')) + '</div>';
    if (size === 'full') {
      return '<div class="acols"><div class="col settings"><div class="ghead">' + esc(T('Settings')) + '</div>' + settings(d) + '</div>' +
        '<div class="col alarms">' + head + '<div class="list">' + rows + '</div></div></div>';
    }
    return head + '<div class="list">' + rows + (edit ? '<div class="ghead">' + esc(T('Settings')) + '</div>' + settings(d) : '') + '</div>';
  };

  // Während einer Eingabe (Zeit, Regler, Auswahl) nicht neu zeichnen, sonst verliert das Feld den Fokus
  const draw = LMS.draw;
  let waiting = false;
  const editing = () => {
    const el = document.activeElement;
    return !!el && app.contains(el) && !!el.matches && el.matches('input[type=time], input[type=range], select') && !el.closest('.dialog');
  };
  LMS.draw = () => {
    if (editing()) {
      waiting = true;
      return;
    }
    waiting = false;
    draw();
  };
  app.addEventListener('focusout', () => {
    if (waiting) setTimeout(LMS.draw, 0);
  });

  // Die Zeit erst senden, wenn kurz nichts mehr geändert wurde (das Feld meldet jede Stelle einzeln)
  const TYPING = 900, timers = {};
  app.addEventListener('change', e => {
    const el = e.target, set = el.dataset || {};
    if (set.g) {
      LMS.act(set.g, Number(el.value));
      el.blur();
      return;
    }
    if (!set.f) return;
    const i = Number(set.i);
    if (set.f === 'time') {
      const m = /^(\d\d):(\d\d)/.exec(el.value);
      if (!m) return;
      const seconds = Number(m[1]) * 3600 + Number(m[2]) * 60;
      clearTimeout(timers[i]);
      timers[i] = setTimeout(() => LMS.act('TileAlarm', JSON.stringify([i, 'time', seconds])), TYPING);
      return;
    }
    LMS.act('TileAlarm', JSON.stringify([i, set.f, set.f === 'url' ? el.value : Number(el.value)]));
    el.blur();
  });
  // Der Wert neben dem Regler folgt beim Ziehen
  app.addEventListener('input', e => {
    const el = e.target;
    if (el.type === 'range' && el.nextElementSibling) el.nextElementSibling.textContent = el.value + ' %';
  });
  // Die nächste Weckzeit hängt von der Uhrzeit ab
  setInterval(() => { if (app.firstChild) LMS.draw(); }, 60000);
})();
