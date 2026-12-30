@.claude-rules/symcon-module-rules.md
@STATUS.md

# Diese Library: HomePlug AV (HomePlugAV)

- Diese Library bindet Powerline-Adapter mit Qualcomm-Atheros-Chip (HomePlug AV, z. B. TP-Link TL-PA803P) an Symcon an: Firmware, Rolle im Netz, Gegenstellen mit Sende- und Empfangsrate, Erreichbarkeit.
- Die Verwaltungspakete (EtherType `0x88E1`) erzeugt und wertet die Library selbst aus (`libs/HomePlugAV.php`, ohne Abhängigkeit zu Symcon). Fremde Werkzeuge dienen nur als Vorlage und zum Gegenprüfen.
- Auftrag und Rahmen: `docs/auftrag-modul-powerline-20261228T102108-43a7.md` (lokal, nicht im Repo). Paketaufbau: `PROTOKOLL.md`.
- Quelle des Protokolls: `https://github.com/qca/open-plc-utils` (Verzeichnisse `mme` und `plc`). Der Quelltext dient als Beschreibung, es wird kein Code kopiert.

## Grenzen, die nicht verhandelbar sind

- **Nur lesen.** Gesendet werden ausschließlich die Anfragen aus `HomePlugAV\MMType::Allowed` mit den Nutzlasten aus `MMType::AllowedPayloads`. **Einzige freigegebene Ausnahme (Nutzer, 28.12.2026):** die Seitenwahl des eingebauten Switches vor dem Lesen der LAN-Ports (VS_MDIO_COMMAND, Operation 1, PHY `0x18`, Register 0, Daten 0), fest verdrahtet. Sonst wird nichts geschrieben. Das Hilfsprogramm für Windows (`.helper/src/frame.rs`) führt dieselbe Liste noch einmal; ein Unit-Test vergleicht beide. Die Liste wird nur nach Rückfrage beim Nutzer erweitert, und nur um lesende Nachrichten, deren Aufbau belegt ist.
- **Niemals senden:** Nachrichten zum Zurücksetzen, zum Schreiben von Speicher oder Parametern, zum Setzen von Schlüsseln, zum Rücksetzen auf Werkseinstellung oder zum Einspielen von Firmware. Deren Typnummern stehen auch nicht als Konstante im Code (per Unit-Test abgesichert).
- **Sparsam abfragen:** höchstens eine Abfrage je Minute und Adapter, der Abstand ist einstellbar. Nur die IO-Instanz sendet; Netzwerk, Plug und Konfigurator lesen ihr letztes Abbild aus dem Puffer.
- **Nichts am Netz ändern** (Switch, VLAN, Adapter). Tests auf dem Ubuntu-Server führt nur der Nutzer selbst aus.
- **Keine Zugangsdaten** in Code, Protokoll oder Chat. Das Netzwerkkennwort der Adapter wird nicht gebraucht und nicht abgefragt.
- MAC- und IP-Adressen aus dem Netz des Nutzers gehören nicht in Tests, Fixtures oder README (erfundene Adressen verwenden, Mitschnitte vor dem Einchecken anonymisieren).
