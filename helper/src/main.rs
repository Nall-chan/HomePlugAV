//! HomePlug AV Hilfsprogramm für Windows (Symcon-Library HomePlugAV).
//!
//! PHP kann unter Windows keine rohen Ethernet-Pakete senden. Dieses Programm übernimmt nur das Senden
//! und Empfangen über Npcap; Pakete erzeugt und wertet die Library aus.
//!
//! Aufruf: homeplugav-helper.exe {GUID der Schnittstelle}
//! Beim Start eine Zeile: `READY` oder `ERROR <Kennwort>` (dann beendet es sich).
//! Danach je Eingabezeile eine Anfrage: `<Wartezeit in ms> <Paket als Hex-Text>`.
//! Ausgabe: je Antwort eine Zeile Hex-Text, am Ende `.`, oder `ERROR <Kennwort>`.
//! Es endet, sobald die Eingabe geschlossen wird.

mod frame;
mod pcap;

use std::io::{self, BufRead, Write};
use std::time::{Duration, Instant};

const DENIED: pcap::Error = "DENIED";
const MAX_TIMEOUT: u64 = 5000;

fn exchange(capture: &pcap::Capture, line: &str) -> Result<Vec<Vec<u8>>, pcap::Error> {
    let (timeout, hex) = line.trim().split_once(' ').ok_or(DENIED)?;
    let timeout: u64 = timeout.parse().map_err(|_| DENIED)?;
    let request = frame::from_hex(hex).ok_or(DENIED)?;
    if !frame::allowed(&request) {
        return Err(DENIED);
    }
    // Reste früherer Abfragen verwerfen, begrenzt, falls laufend fremde Pakete eintreffen
    for _ in 0..256 {
        if capture.next()?.is_none() {
            break;
        }
    }
    capture.send(&request)?;
    let end = Instant::now() + Duration::from_millis(timeout.min(MAX_TIMEOUT));
    let mut result = Vec::new();
    while Instant::now() < end {
        if let Some(received) = capture.next()? {
            if frame::answers(&request, &received) {
                result.push(received);
                if frame::single(&request) {
                    break;
                }
            }
        }
    }
    Ok(result)
}

fn run() -> io::Result<()> {
    let mut out = io::stdout().lock();
    let capture = match pcap::Capture::open(&std::env::args().nth(1).unwrap_or_default()) {
        Ok(capture) => capture,
        Err(error) => {
            writeln!(out, "ERROR {error}")?;
            return out.flush();
        }
    };
    writeln!(out, "READY")?;
    out.flush()?;
    for line in io::stdin().lock().lines() {
        match exchange(&capture, &line?) {
            Ok(frames) => {
                for frame in frames {
                    writeln!(out, "{}", frame::to_hex(&frame))?;
                }
                writeln!(out, ".")?;
            }
            Err(error) => writeln!(out, "ERROR {error}")?,
        }
        out.flush()?;
    }
    Ok(())
}

fn main() {
    // Ein Fehler hier heißt nur, dass die Gegenseite die Verbindung geschlossen hat
    let _ = run();
}
