/* HomePlug AV – gemeinsame Bausteine der Instanz-Kacheln (HTML-SDK).
   Übernommen aus der Omada-Library desselben Autors (libs/tile/tile.js).
   Das Skript des Moduls setzt HP.render(data, size) und liefert damit das HTML der Kachel; die Kachel wird bei neuen Daten
   und beim Wechsel der Größenstufe neu gezeichnet. Bedient wird über Attribute im HTML:
   data-act="Ident" data-value="JSON"  -> requestAction(Ident, Wert), optional mit data-confirm="Text" (Sicherheitsabfrage)
                                          Statusvariablen nur über HP.vact (Aktion TileVariable, führt die Aktion der Variable aus)
   data-on="Name"                      -> HP.handlers[Name](Element, Ereignis) des Modulskripts */
(function () {
  'use strict';
  // Workaround Kachel-Visu: Beim Maximieren setzt die Visu die Adresse des vorhandenen iframes neu (anderes margintop).
  // Das erzeugt einen Eintrag im Browserverlauf; „Zurück“ lädt dann nur den alten iframe-Inhalt statt den Dialog zu
  // schließen. Ist dieser Inhalt per Zurück geladen und passt nicht mehr zur Adresse des iframes, gleich weiter zurück.
  try {
    const nav = performance.getEntriesByType('navigation')[0];
    const frame = window.frameElement;
    if (nav && nav.type === 'back_forward' && frame && frame.src && new URL(frame.src, location.href).search !== location.search) {
      history.back();
      return;
    }
  } catch (e) { /* ohne Zugriff auf das iframe: nichts tun */ }
  // Symcon-App (Android): Zoomen mit zwei Fingern abfangen, sonst verschiebt die App den Ausschnitt der Kachel.
  const noPinch = e => { if (e.touches && e.touches.length > 1) e.preventDefault(); };
  document.addEventListener('touchstart', noPinch, { passive: false, capture: true });
  document.addEventListener('touchmove', noPinch, { passive: false, capture: true });
  // Die App zeigt teils nur einen verschobenen Ausschnitt der Kachel: Inhalt folgt dem sichtbaren Ausschnitt.
  if (window.visualViewport) {
    const vv = window.visualViewport;
    const follow = () => {
      document.body.style.transform = (vv.offsetLeft || vv.offsetTop) ? 'translate(' + vv.offsetLeft + 'px,' + vv.offsetTop + 'px)' : '';
    };
    vv.addEventListener('scroll', follow);
    vv.addEventListener('resize', follow);
  }
  const cfg = window.HP_CONFIG || { data: {}, texts: {} };
  const app = document.getElementById('app');
  const HP = window.HP = {
    cfg: cfg,
    data: cfg.data || {},
    size: 'compact',
    handlers: {},
    render: () => '',
    afterRender: null
  };

  // Übersetzung über translate() der Visu (locale.json des Moduls); die Texte der Instanz gelten nur ohne Visu (Vorschau).
  HP.T = key => {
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
  // Text mit Platzhaltern %s/%d (der Reihe nach)
  HP.F = (key, ...args) => {
    let i = 0;
    return HP.T(key).replace(/%[sd]/g, () => String(args[i++] ?? ''));
  };
  // Formatierter Wert einer Variable (Werte mit Darstellung sind schon übersetzt)
  HP.vtext = v => v ? HP.T(String(v.text)) : '';
  HP.esc = s => String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Font-Awesome-Symbol (icons.js der Visu), Stil Light
  HP.icon = name => name ? '<i class="fa-light fa-' + HP.esc(name) + '" aria-hidden="true"></i>' : '';
  HP.act = (ident, value) => {
    try { requestAction(ident, value); } catch (e) { /* außerhalb von Symcon */ }
  };
  // Farbe einer Darstellung (RGB als Zahl, -1 = keine) als CSS-Farbe
  HP.color = c => (typeof c === 'number' && c >= 0) ? '#' + c.toString(16).padStart(6, '0') : '';
  HP.textOn = c => {
    if (typeof c !== 'number' || c < 0) return '';
    const r = (c >> 16) & 255, g = (c >> 8) & 255, b = c & 255;
    return (0.299 * r + 0.587 * g + 0.114 * b) > 150 ? 'var(--on-light)' : 'var(--on-dark)';
  };
  HP.val = v => HP.esc(JSON.stringify(v));
  // Bedienung einer Statusvariable: Die Instanz führt die Aktion der Variable aus (eigene Aktion des Nutzers oder
  // Standardaktion), nicht ihre Funktion direkt. v = Beschreibung aus TileVariable der Instanz.
  HP.vact = (v, value) => ' data-act="TileVariable" data-value="' + HP.val(JSON.stringify({ ident: v.ident, value: value })) + '"';
  // Schalter für eine Statusvariable, optional mit Sicherheitsabfrage.
  // Ohne Variable kein Schalter; ohne Aktion abgedunkelt und nicht bedienbar.
  HP.toggle = (v, label, confirm) => {
    if (!v || !v.ident) return '';
    const on = !!v.value;
    const color = on ? HP.color(v.color) : '';
    return '<button class="toggle' + (on ? ' on' : '') + '"' + (v.action ? '' : ' disabled') +
      HP.vact(v, !on) + (confirm ? ' data-confirm="' + HP.esc(confirm) + '"' : '') +
      (color ? ' style="--sw:' + color + '"' : '') +
      ' title="' + HP.esc(v.name) + ': ' + HP.esc(HP.vtext(v)) + '"><span class="knob"></span>' + (v.icon ? HP.icon(v.icon) : '') +
      '<span>' + HP.esc(label === undefined ? v.name : label) + '</span></button>';
  };
  // Zahl mit Nachkommastellen in der Sprache des Browsers
  HP.num = (n, digits) => (typeof n === 'number') ? n.toLocaleString(undefined, { minimumFractionDigits: digits, maximumFractionDigits: digits }) : '';
  // Verbindungsgeschwindigkeit in Mbit/s: lang „2,5 Gbit/s“, kurz „2,5G“ (Frontpanel, Topologie)
  HP.speed = (mbit, short) => {
    if (typeof mbit !== 'number' || mbit <= 0) return '';
    if (mbit < 1000) return mbit + (short ? 'M' : ' Mbit/s');
    const g = mbit / 1000;
    return HP.num(g, g % 1 ? 1 : 0) + (short ? 'G' : ' Gbit/s');
  };
  // Kennzeichen mit dem formatierten Wert einer Statusvariable, Farbe laut Darstellung
  HP.badge = (v, cls) => {
    if (!v) return '';
    const color = HP.color(v.color);
    return '<span class="badge ' + (cls || '') + '"' + (color ? ' style="background:' + color + ';color:' + HP.textOn(v.color) + '"' : '') +
      ' title="' + HP.esc(v.name) + '">' + (v.icon ? HP.icon(v.icon) : '') + HP.esc(HP.vtext(v)) + '</span>';
  };

  // Sicherheitsabfrage in der Kachel
  HP.confirm = (text, onOk) => {
    const d = document.createElement('div');
    d.className = 'dialog';
    d.innerHTML = '<div><div>' + HP.esc(text) + '</div><div class="btns"><button class="tool" data-x="0">' + HP.esc(HP.T('Cancel')) +
      '</button><button class="tool danger" data-x="1">' + HP.esc(HP.T('OK')) + '</button></div></div>';
    d.addEventListener('click', e => {
      const b = e.target.closest('[data-x]');
      if (!b && e.target !== d) return;
      d.remove();
      if (b && b.dataset.x === '1') onOk();
    });
    app.appendChild(d);
  };
  // Fenster mit Details und Aktionen (z.B. Port): schließt bei Klick daneben, auf „Schließen“ oder beim Auslösen einer Aktion
  HP.sheet = html => {
    app.querySelectorAll('.sheet').forEach(s => s.remove());
    const d = document.createElement('div');
    d.className = 'dialog sheet';
    d.innerHTML = '<div>' + html + '<div class="btns"><button class="tool" data-x="0">' + HP.esc(HP.T('Close')) + '</button></div></div>';
    d.addEventListener('click', e => {
      if (e.target === d || e.target.closest('[data-x]')) d.remove();
    });
    app.appendChild(d);
  };
  // Hinweis in der Kachel
  let noticeTimer = 0;
  HP.notice = text => {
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

  // Zustand je Instanz für die Dauer der Sitzung (Suchtext, Scrollposition). Die Visu lädt die Kachel beim
  // Maximieren und Zurück neu, ohne Speicher ginge der Zustand dabei verloren.
  HP.store = {
    key: k => 'homeplugav.' + (cfg.instance || 0) + '.' + k,
    get: (k, def) => {
      try {
        const v = sessionStorage.getItem(HP.store.key(k));
        return v === null ? def : JSON.parse(v);
      } catch (e) { return def; }
    },
    set: (k, v) => {
      try { sessionStorage.setItem(HP.store.key(k), JSON.stringify(v)); } catch (e) { /* ohne Speicher */ }
    }
  };

  // Scrollposition je Größenstufe merken (kompakt und maximiert zeigen unterschiedliche Listen)
  const SCROLLERS = '.list, .scroll';
  let scrollTimer = null;
  app.addEventListener('scroll', () => {
    clearTimeout(scrollTimer);
    scrollTimer = setTimeout(() => {
      HP.store.set('scroll.' + HP.size, Array.from(app.querySelectorAll(SCROLLERS)).map(el => [el.scrollTop, el.scrollLeft]));
    }, 150);
  }, true);

  let drawnSize = null;
  HP.draw = () => {
    app.className = 'app size-' + HP.size;
    const keep = Array.from(app.querySelectorAll('.dialog, .notice'));
    // Scrollposition merken, sonst springt die Kachel bei neuen Daten nach oben; beim ersten Zeichnen bzw.
    // nach einem Wechsel der Größenstufe aus dem Speicher
    const scroll = drawnSize === HP.size ? Array.from(app.querySelectorAll(SCROLLERS)).map(el => [el.scrollTop, el.scrollLeft]) : HP.store.get('scroll.' + HP.size, []);
    drawnSize = HP.size;
    let html = '';
    try {
      html = HP.render(HP.data, HP.size);
    } catch (e) {
      html = '<div class="empty">' + HP.esc(e.message) + '</div>';
    }
    app.innerHTML = html;
    const scrollers = app.querySelectorAll(SCROLLERS);
    if (scrollers.length === scroll.length) {
      scrollers.forEach((el, i) => {
        el.scrollTop = scroll[i][0];
        el.scrollLeft = scroll[i][1];
      });
    }
    keep.forEach(k => app.appendChild(k));
    applyFlash();
    if (HP.afterRender) HP.afterRender(app);
  };
  // Optisches Feedback: ein bedientes Element leuchtet kurz auf
  let flashKey = null;
  const actKey = el => el.dataset.act + '|' + (el.dataset.value || '');
  function applyFlash() {
    app.querySelectorAll('[data-act]').forEach(el => el.classList.toggle('busy', flashKey !== null && actKey(el) === flashKey));
  }
  function flash(el) {
    const key = actKey(el);
    flashKey = key;
    applyFlash();
    setTimeout(() => {
      if (flashKey === key) {
        flashKey = null;
        applyFlash();
      }
    }, 700);
  }

  // Größenstufe nach der Größe der Kachel; neu gezeichnet wird nur beim Wechsel der Stufe
  const stage = (w, h) => (w < (HP.miniWidth || 250) || h < (HP.miniHeight || 160)) ? 'mini' : (w >= 880 && h >= 520) ? 'full' : (w >= 560 && h >= 300) ? 'wide' : 'compact';
  let ready = false;
  new ResizeObserver(() => {
    const s = stage(window.innerWidth, window.innerHeight);
    if (s !== HP.size) {
      HP.size = s;
      if (ready) HP.draw();
    }
  }).observe(document.documentElement);

  app.addEventListener('click', e => {
    const a = e.target.closest('[data-act]');
    if (a && !a.disabled) {
      // Aktion aus einem Detail-Fenster: Fenster schließen, Sicherheitsabfrage folgt
      const sheet = a.closest('.sheet');
      if (sheet) sheet.remove();
      const run = () => {
        flash(a);
        HP.act(a.dataset.act, a.dataset.value === undefined ? true : JSON.parse(a.dataset.value));
      };
      if (a.dataset.confirm) HP.confirm(a.dataset.confirm, run); else run();
      return;
    }
    const h = e.target.closest('[data-on]');
    if (h && !h.disabled && HP.handlers[h.dataset.on]) {
      HP.handlers[h.dataset.on](h, e);
    }
  });

  // Nachrichten der Instanz (UpdateVisualizationValue): state = neue Daten, notice = Hinweis
  window.handleMessage = raw => {
    let msg;
    try { msg = typeof raw === 'string' ? JSON.parse(raw) : raw; } catch (e) { return; }
    if (!msg) return;
    if (msg.type === 'state') {
      HP.data = msg.data || {};
      if (ready) HP.draw(); else firstDraw();
    } else if (msg.type === 'notice') {
      HP.notice(msg.text);
    }
  };
  // Erstes Zeichnen erst mit den nachgeladenen Daten (TileReload -> PushTile), damit translateHTML der Visu
  // nicht einmalig Daten übersetzt. Ohne Visu (Vorschau) bzw. ohne Antwort aus den eingebetteten Daten.
  function firstDraw() {
    if (ready) return;
    ready = true;
    HP.size = stage(window.innerWidth, window.innerHeight);
    HP.draw();
  }
  setTimeout(() => {
    if (typeof window.requestAction !== 'function') {
      firstDraw();
      return;
    }
    HP.act('TileReload', true);
    setTimeout(firstDraw, 2000);
  }, 0);
})();
