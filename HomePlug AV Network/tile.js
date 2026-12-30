/* HomePlug AV – Kachel eines Powerline-Netzes als Topologie: in der Mitte der Koordinator, die übrigen Adapter als Stern
   darum. An jeder Linie steht die Rate in beide Richtungen, der Pfeil zeigt die Richtung. Keine Bedienelemente.
   Daten (GetTileData): known, time, adapters: [{mac, name, reachable, role}],
   links: [{from, to, fromName, toName, tx (from -> to), rx (to -> from)}] (Mbit/s).
   Bei zwei Adaptern stehen beide nebeneinander in fester Reihenfolge (die Rolle des Koordinators wechselt im Betrieb),
   drei bilden ein Dreieck mit dem Koordinator oben und allen Raten.
   Ein Powerline-Netz ist voll vermascht: Beim Stern sind Strecken, die nicht über die Mitte laufen, gestrichelt und ohne Rate;
   maximiert stehen alle Strecken zusätzlich in einer Liste.
   Abweichung vom Zwei-Spalten-Aufbau: Das Bild braucht die ganze Breite, die Kennzahlen stehen in der Kopfzeile. */
(function () {
  'use strict';
  const HP = window.HP;
  const ROLES = { '-1': 'No network', 0: 'Station', 1: 'Proxy coordinator', 2: 'Coordinator' };
  // Pfeile im Uhrzeigersinn, beginnend mit „nach rechts“ (y zeigt nach unten)
  const ARROWS = ['→', '↘', '↓', '↙', '←', '↖', '↑', '↗'];
  const rate = v => HP.esc(v + ' ' + HP.T('Mbit/s'));
  // Rate einer Richtung: Beschriftung klein, Zahl groß
  const value = (label, v) => '<span class="value"><span class="dir">' + HP.esc(label) + '</span><span class="rate"><b>' + HP.esc(v) + '</b> ' + HP.esc(HP.T('Mbit/s')) + '</span></span>';
  const time = t => t ? new Date(t * 1000).toLocaleTimeString() : '';

  // Positionen in Prozent der Zeichenfläche: Map mac -> {x, y, up}, dazu die MAC in der Mitte (nur beim Stern).
  // up = Beschriftung über dem Symbol, damit sie nicht auf der Linie nach unten steht
  function layout(adapters, links) {
    const pos = new Map();
    if (adapters.length < 3) {
      adapters.forEach((a, i) => pos.set(a.mac, { x: adapters.length === 1 ? 50 : (i ? 80 : 20), y: 44 }));
      return { pos: pos, center: null };
    }
    const count = mac => links.filter(l => l.from === mac || l.to === mac).length;
    // Ohne bekannten Koordinator der Adapter mit den meisten Strecken
    const center = adapters.find(a => a.reachable && a.role === 2) || adapters.reduce((m, a) => count(a.mac) > count(m.mac) ? a : m);
    const others = adapters.filter(a => a !== center);
    if (others.length === 2) {
      pos.set(center.mac, { x: 50, y: 25, up: true });
      others.forEach((a, i) => pos.set(a.mac, { x: i ? 82 : 18, y: 76 }));
      return { pos: pos, center: null };
    }
    pos.set(center.mac, { x: 50, y: 47 });
    others.forEach((a, i) => {
      const w = -Math.PI / 2 + i * 2 * Math.PI / others.length;
      const y = 47 + 32 * Math.sin(w);
      pos.set(a.mac, { x: 50 + 39 * Math.cos(w), y: y, up: y < 40 });
    });
    return { pos: pos, center: center.mac };
  }

  function node(a, p) {
    const sub = a.reachable ? HP.T(ROLES[a.role] || 'No network') : HP.T('Not reachable');
    return '<div class="node ' + (a.reachable ? 'ok' : 'error') + (p.up ? ' up' : '') + '" style="left:' + p.x + '%;top:' + p.y + '%" title="' + HP.esc(a.name + ' (' + a.mac + ') – ' + sub) + '">' +
      '<span class="nicon">' + HP.icon(a.role === 2 ? 'sitemap' : 'plug') + '</span>' +
      '<span class="nname">' + HP.esc(a.name || a.mac) + '</span><span class="nsub">' + HP.esc(sub) + '</span></div>';
  }

  function diagram(adapters, links, size) {
    const l = layout(adapters, links);
    const up = new Set(adapters.filter(a => a.reachable).map(a => a.mac));
    // In kleinen Kacheln ist beim Stern kein Platz für die Raten, ab dem siebten Adapter auch nicht für die Namen
    const labeled = size !== 'compact' || l.center === null;
    const bare = size === 'compact' && adapters.length > 6;
    let lines = '', cross = '', labels = '';
    links.forEach(k => {
      const a = l.pos.get(k.from), b = l.pos.get(k.to);
      if (!a || !b) return;
      const main = l.center === null || k.from === l.center || k.to === l.center;
      const off = !up.has(k.from) || !up.has(k.to);
      const path = '<path d="M' + a.x + ' ' + a.y + ' L' + b.x + ' ' + b.y + '" class="' + (main ? '' : 'cross') + (off ? ' off' : '') + '"/>';
      if (!main) {
        cross += path;
        return;
      }
      lines += path;
      if (!labeled || off) return;
      // Beim Stern etwas nach außen gerückt: Unter dem Symbol in der Mitte steht der Name des Koordinators
      const outer = k.from === l.center ? b : a, inner = k.from === l.center ? a : b;
      const f = l.center === null ? 0.5 : 0.56;
      const turn = Math.round(Math.atan2(b.y - a.y, b.x - a.x) / (Math.PI / 4)) + 8;
      const line = (dir, v, from, to) => '<span title="' + HP.esc(from + ' → ' + to) + '"><b>' + ARROWS[dir % 8] + '</b> ' + (size === 'compact' ? HP.esc(v) : rate(v)) + '</span>';
      labels += '<div class="elabel" style="left:' + (inner.x + (outer.x - inner.x) * f) + '%;top:' + (inner.y + (outer.y - inner.y) * f) + '%">' +
        line(turn, k.tx, k.fromName, k.toName) + line(turn + 4, k.rx, k.toName, k.fromName) + '</div>';
    });
    // Wenige Adapter werden größer gezeichnet (tile.css)
    const few = adapters.length < 5 ? ' n' + adapters.length : '';
    return '<div class="topo' + few + (bare ? ' bare' : '') + '" style="--cols:' + (adapters.length < 6 ? 3 : 5) + '"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">' + cross + lines + '</svg>' +
      labels + adapters.map(a => node(a, l.pos.get(a.mac))).join('') + '</div>';
  }

  function link(l) {
    return '<div class="link"><span class="lname">' + HP.esc(l.fromName) + ' ⇄ ' + HP.esc(l.toName) + '</span>' +
      value('→ ' + l.toName, l.tx) + value('→ ' + l.fromName, l.rx) + '</div>';
  }

  HP.render = (d, size) => {
    if (!d.known) {
      return '<div class="empty">' + HP.esc(HP.T('No data yet')) + '</div>';
    }
    const adapters = Array.isArray(d.adapters) ? d.adapters : [];
    const links = Array.isArray(d.links) ? d.links : [];
    const up = adapters.filter(a => a.reachable).length;
    if (size === 'mini') {
      // Schmal (1×1): erreichbare Adapter. Breit und niedrig: dazu die Raten der einzigen Strecke bzw. die niedrigste Rate.
      const alert = up < adapters.length ? ' alert' : '';
      const count = up + '/' + adapters.length;
      const rates = links.length === 1 ? value('→ ' + links[0].toName, links[0].tx) + value('→ ' + links[0].fromName, links[0].rx)
        : (links.length ? value(HP.T('Lowest rate'), links.reduce((m, l) => Math.min(m, l.tx, l.rx), Infinity)) : '');
      return '<div class="kpi narrow' + alert + '"><div class="big">' + count + '</div><div class="sub">' + HP.esc(HP.T('Adapters')) + '</div></div>' +
        '<div class="kpis"><span class="value' + alert + '"><span class="dir">' + HP.esc(HP.T('Adapters')) + '</span><span class="rate"><b>' + count + '</b></span></span>' + rates + '</div>';
    }
    let html = '<div class="head"><span class="badge' + (up < adapters.length ? ' error' : '') + '">' + up + '/' + adapters.length + ' ' + HP.esc(HP.T('Adapters')) + '</span>';
    if (size !== 'compact' && d.time) {
      html += '<span class="badge">' + HP.esc(HP.F('Last response: %s', time(d.time))) + '</span>';
    }
    html += '</div>';
    const picture = diagram(adapters, links, size);
    if (size !== 'full' || links.length < 2) {
      return html + picture;
    }
    return html + '<div class="cols"><div class="col main">' + picture + '</div><div class="col side"><div class="group grow"><div class="ghead"><span>' + HP.esc(HP.T('Links')) +
      '</span></div><div class="links scroll">' + links.map(link).join('') + '</div></div></div></div>';
  };
})();
