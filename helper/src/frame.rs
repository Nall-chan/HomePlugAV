//! Prüfung der Pakete. Das Hilfsprogramm sendet nur, was auch der Encoder der PHP-Library erzeugen kann.

pub const FRAME_LENGTH: usize = 60;

/// Erlaubte Köpfe ab dem EtherType samt Nutzlast; der Rest des Pakets muss 0 sein.
/// Entspricht MMType::Allowed und MMType::AllowedPayloads in libs/HomePlugAV.php.
const ALLOWED: [&[u8]; 7] = [
    // VS_SW_VER, Fassung 0
    &[0x88, 0xE1, 0, 0x00, 0xA0, 0x00, 0xB0, 0x52],
    // VS_NW_INFO, Fassung 0 und 1
    &[0x88, 0xE1, 0, 0x38, 0xA0, 0x00, 0xB0, 0x52],
    &[0x88, 0xE1, 1, 0x38, 0xA0, 0, 0, 0x00, 0xB0, 0x52],
    // VS_MDIO_COMMAND: Zustand der LAN-Ports 1 bis 3 lesen
    &[0x88, 0xE1, 0, 0x9C, 0xA0, 0x00, 0xB0, 0x52, 0, 0x12, 0, 0, 0],
    &[0x88, 0xE1, 0, 0x9C, 0xA0, 0x00, 0xB0, 0x52, 0, 0x12, 2, 0, 0],
    &[0x88, 0xE1, 0, 0x9C, 0xA0, 0x00, 0xB0, 0x52, 0, 0x12, 4, 0, 0],
    // VS_MDIO_COMMAND: Seitenwahl des Switches, einziger Schreibzugriff
    &[0x88, 0xE1, 0, 0x9C, 0xA0, 0x00, 0xB0, 0x52, 1, 0x18, 0, 0, 0],
];

const LOCAL_CAST: [u8; 6] = [0x00, 0xB0, 0x52, 0x00, 0x00, 0x01];

/// Darf dieses Paket gesendet werden?
pub fn allowed(frame: &[u8]) -> bool {
    frame.len() == FRAME_LENGTH
        && ALLOWED.iter().any(|head| {
            let (start, rest) = frame[12..].split_at(head.len());
            start == *head && rest.iter().all(|b| *b == 0)
        })
        // An alle am eigenen Kabel geht nur die Suche (VS_SW_VER), Broadcast und Multicast nie
        && (frame[0..6] == LOCAL_CAST && frame[15..17] == [0x00, 0xA0]
            || frame[0..6] != LOCAL_CAST && frame[0] & 1 == 0)
}

/// Ging die Anfrage an genau einen Adapter? Dann genügt dessen erste Antwort.
pub fn single(request: &[u8]) -> bool {
    request[0..6] != LOCAL_CAST
}

/// Ist das empfangene Paket die Antwort (CNF) auf die Anfrage?
pub fn answers(request: &[u8], frame: &[u8]) -> bool {
    frame.len() >= 17
        && frame[0..6] == request[6..12]
        && frame[12..14] == [0x88, 0xE1]
        && frame[15] == request[15] | 1
        && frame[16] == request[16]
        && (!single(request) || frame[6..12] == request[0..6])
}

pub fn from_hex(text: &str) -> Option<Vec<u8>> {
    if text.len() % 2 != 0 || !text.bytes().all(|b| b.is_ascii_hexdigit()) {
        return None;
    }
    (0..text.len()).step_by(2).map(|i| u8::from_str_radix(&text[i..i + 2], 16).ok()).collect()
}

pub fn to_hex(data: &[u8]) -> String {
    data.iter().map(|b| format!("{b:02x}")).collect()
}

#[cfg(test)]
mod tests {
    use super::*;

    fn frame(destination: [u8; 6], head: &[u8]) -> Vec<u8> {
        let mut f = destination.to_vec();
        f.extend([2, 0, 0, 0, 0, 1]);
        f.extend(head);
        f.resize(FRAME_LENGTH, 0);
        f
    }

    const PLUG: [u8; 6] = [0x00, 0xB0, 0x52, 0, 0, 0xA1];

    #[test]
    fn every_listed_request_passes() {
        for head in ALLOWED {
            assert!(allowed(&frame(PLUG, head)));
        }
        assert!(allowed(&frame(LOCAL_CAST, ALLOWED[0])));
    }

    #[test]
    fn only_search_goes_to_local_cast() {
        for head in &ALLOWED[1..] {
            assert!(!allowed(&frame(LOCAL_CAST, head)));
        }
        assert!(!allowed(&frame([0xFF; 6], ALLOWED[0])));
    }

    #[test]
    fn all_other_types_are_rejected() {
        let mut passed = 0;
        for version in 0..=255u8 {
            for t in 0..=0xFFFFu16 {
                let [low, high] = t.to_le_bytes();
                let v0 = frame(PLUG, &[0x88, 0xE1, version, low, high, 0x00, 0xB0, 0x52]);
                let v1 = frame(PLUG, &[0x88, 0xE1, version, low, high, 0, 0, 0x00, 0xB0, 0x52]);
                passed += allowed(&v0) as u32 + allowed(&v1) as u32;
            }
        }
        assert_eq!(passed, 3);
    }

    #[test]
    fn all_other_register_accesses_are_rejected() {
        let mut passed = 0;
        for op in 0..=255u8 {
            for phy in 0..=255u8 {
                for reg in 0..=255u8 {
                    passed += allowed(&frame(PLUG, &[0x88, 0xE1, 0, 0x9C, 0xA0, 0x00, 0xB0, 0x52, op, phy, reg, 0, 0])) as u32;
                }
            }
        }
        assert_eq!(passed, 4);
        // Daten und Auffüllung müssen 0 sein
        for index in 0..FRAME_LENGTH - 12 {
            let mut f = frame(PLUG, ALLOWED[6]);
            f[12 + index] ^= 0x40;
            assert!(!allowed(&f), "byte {index}");
        }
    }

    #[test]
    fn wrong_length_is_rejected() {
        assert!(!allowed(&[]));
        let mut f = frame(PLUG, ALLOWED[0]);
        f.push(0);
        assert!(!allowed(&f));
    }

    #[test]
    fn answer_must_match() {
        let request = frame(PLUG, ALLOWED[0]);
        let mut answer = frame([2, 0, 0, 0, 0, 1], &[0x88, 0xE1, 0, 0x01, 0xA0, 0x00, 0xB0, 0x52]);
        answer[6..12].copy_from_slice(&PLUG);
        assert!(answers(&request, &answer));
        assert!(!answers(&request, &request));
        answer[11] = 0xB2;
        assert!(!answers(&request, &answer));
        assert!(answers(&frame(LOCAL_CAST, ALLOWED[0]), &answer));
        assert!(!answers(&request, &answer[..10]));
    }

    #[test]
    fn hex() {
        assert_eq!(from_hex("00ffA1"), Some(vec![0, 255, 0xA1]));
        assert_eq!(from_hex("0"), None);
        assert_eq!(from_hex("zz"), None);
        assert_eq!(from_hex("+1"), None);
        assert_eq!(to_hex(&[0, 255]), "00ff");
    }
}
