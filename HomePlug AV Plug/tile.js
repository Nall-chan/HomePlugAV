/* HomePlug AV – Kachel eines Adapters: Erreichbarkeit und Rolle, Sende- und Empfangsrate je Gegenstelle als Zahlen,
   darunter das Frontpanel mit den LAN-Buchsen. Keine Bedienelemente.
   Daten (GetTileData): mac, known, reachable, time, role (-1 kein Netz, 0 Station, 1 stellv. Koordinator, 2 Koordinator),
   firmware, stations: [{mac, name, tx, rx}] (Mbit/s), ports: [{Port, Link, Speed (Mbit/s), FullDuplex}] oder null.
   Farben der Buchsen nach Bedeutung wie bei Omada: grün = Link, gelb = Link nur mit 10/100 Mbit/s oder Halbduplex, grau = kein Link. */
(function () {
  'use strict';
  const HP = window.HP;
  const ROLES = { '-1': 'No network', 0: 'Station', 1: 'Proxy coordinator', 2: 'Coordinator' };
  // Rate einer Richtung: Beschriftung klein, Zahl groß
  const value = (arrow, label, v) => '<span class="value"><span class="dir">' + arrow + '<span class="txt"> ' + HP.esc(HP.T(label)) + '</span></span>' +
    '<span class="rate"><b>' + HP.esc(v) + '</b><span class="unit"> ' + HP.esc(HP.T('Mbit/s')) + '</span></span></span>';
  const time = t => t ? new Date(t * 1000).toLocaleTimeString() : '';

  function link(s, off) {
    return '<div class="link' + (off ? ' off' : '') + '"><span class="lname">' + HP.esc(s.name || s.mac) + '</span>' +
      value('↑', 'Transmit', s.tx) + value('↓', 'Receive', s.rx) + '</div>';
  }

  function port(p) {
    const slow = p.Link && (p.Speed < 1000 || !p.FullDuplex);
    const speed = p.Link ? HP.speed(p.Speed, true) : '';
    const title = HP.F('LAN %d', p.Port) + ': ' + (p.Link ? HP.speed(p.Speed) + (p.FullDuplex ? '' : ' ' + HP.T('half duplex')) : HP.T('No link'));
    return '<div class="port ' + (p.Link ? (slow ? 'warning' : 'ok') : '') + '" title="' + HP.esc(title) + '"><span class="jack"></span>' +
      '<span class="num">' + p.Port + '</span><span class="pname">' + HP.esc(HP.F('LAN %d', p.Port)) + '</span><span class="pw">' + HP.esc(speed) + '</span></div>';
  }

  HP.render = (d, size) => {
    if (!d.known) {
      return '<div class="empty">' + HP.esc(HP.T('No data yet')) + '</div>';
    }
    const stations = Array.isArray(d.stations) ? d.stations : [];
    if (size === 'mini') {
      if (!d.reachable) {
        return '<div class="kpi alert"><div class="big">–</div><div class="sub">' + HP.esc(HP.T('Not reachable')) + '</div></div>';
      }
      // Schmal (1×1): höchste Rate je Richtung. Breit und niedrig: beschriftete Werte nebeneinander. tile.css wählt nach der Breite.
      const max = key => stations.reduce((m, s) => Math.max(m, s[key]), 0);
      const pair = (tx, rx) => '<span><small>↑</small>' + HP.esc(tx) + '</span><span><small>↓</small>' + HP.esc(rx) + '</span>';
      return '<div class="kpi narrow"><div class="big pair">' + pair(max('tx'), max('rx')) + '</div><div class="sub">' + HP.esc(HP.T('Mbit/s')) + '</div></div>' +
        '<div class="kpis">' + (stations.length === 1 ? value('↑', 'Transmit', stations[0].tx) + value('↓', 'Receive', stations[0].rx)
          : stations.map(s => '<span class="value"><span class="dir">' + HP.esc(s.name || s.mac) + '</span><span class="rate"><b class="pair">' + pair(s.tx, s.rx) + '</b></span></span>').join('')) + '</div>';
    }
    let html = '<div class="head"><span class="badge' + (d.reachable ? '' : ' error') + '"><span class="dot ' + (d.reachable ? 'ok' : 'error') + '"></span>' +
      HP.esc(HP.T(d.reachable ? 'Reachable' : 'Not reachable')) + '</span>' +
      '<span class="badge">' + HP.icon('sitemap') + HP.esc(HP.T(ROLES[d.role] || 'No network')) + '</span>';
    if (size !== 'compact' && d.firmware) {
      html += '<span class="badge" title="' + HP.esc(d.mac) + '">' + HP.icon('microchip') + HP.esc(d.firmware) + '</span>';
    }
    html += '</div><div class="links' + (stations.length === 1 ? ' one' : '') + '">' +
      (stations.length ? stations.map(s => link(s, !d.reachable)).join('') : '<div class="empty">' + HP.esc(HP.T('No remote station')) + '</div>') + '</div>';
    if (Array.isArray(d.ports) && d.ports.length) {
      html += '<div class="panel plug">' + d.ports.map(port).join('') + '</div>';
    }
    if (size !== 'compact' && d.time) {
      html += '<div class="foot">' + HP.esc(HP.F('Last response: %s', time(d.time))) + '</div>';
    }
    return html;
  };
})();
