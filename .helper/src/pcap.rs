//! Zugriff auf Npcap. Die wpcap.dll wird erst zur Laufzeit geladen, damit das Programm auch ohne
//! Npcap startet und den Grund melden kann.

use std::ffi::{c_char, c_int, c_void, CString};
use std::ptr;

#[link(name = "kernel32")]
extern "system" {
    fn GetSystemDirectoryW(buffer: *mut u16, size: u32) -> u32;
    fn LoadLibraryExW(name: *const u16, file: *mut c_void, flags: u32) -> *mut c_void;
    fn GetProcAddress(module: *mut c_void, name: *const u8) -> *mut c_void;
}

const LOAD_WITH_ALTERED_SEARCH_PATH: u32 = 8;
const DLT_EN10MB: c_int = 1;

#[repr(C)]
struct PacketHeader {
    seconds: i32,
    microseconds: i32,
    captured: u32,
    length: u32,
}

#[repr(C)]
struct FilterProgram {
    length: u32,
    instructions: *mut c_void,
}

type Handle = *mut c_void;

struct Api {
    create: unsafe extern "C" fn(*const c_char, *mut c_char) -> Handle,
    set_int: [unsafe extern "C" fn(Handle, c_int) -> c_int; 4],
    activate: unsafe extern "C" fn(Handle) -> c_int,
    datalink: unsafe extern "C" fn(Handle) -> c_int,
    compile: unsafe extern "C" fn(Handle, *mut FilterProgram, *const c_char, c_int, u32) -> c_int,
    setfilter: unsafe extern "C" fn(Handle, *mut FilterProgram) -> c_int,
    freecode: unsafe extern "C" fn(*mut FilterProgram),
    sendpacket: unsafe extern "C" fn(Handle, *const u8, c_int) -> c_int,
    next_ex: unsafe extern "C" fn(Handle, *mut *mut PacketHeader, *mut *const u8) -> c_int,
    close: unsafe extern "C" fn(Handle),
}

/// Fehler mit dem Kennwort, das die PHP-Library auswertet.
pub type Error = &'static str;
pub const NPCAP: Error = "NPCAP";
pub const INTERFACE: Error = "INTERFACE";
pub const OPEN: Error = "OPEN";
pub const SEND: Error = "SEND";
pub const RECEIVE: Error = "RECEIVE";

fn wide(text: &str) -> Vec<u16> {
    text.encode_utf16().chain([0]).collect()
}

impl Api {
    fn load() -> Option<Api> {
        unsafe {
            let mut buffer = [0u16; 260];
            let length = GetSystemDirectoryW(buffer.as_mut_ptr(), buffer.len() as u32) as usize;
            if length == 0 || length >= buffer.len() {
                return None;
            }
            // Fester Pfad: Im Systemverzeichnis selbst kann noch eine alte WinPcap-Fassung liegen
            let path = String::from_utf16_lossy(&buffer[..length]) + "\\Npcap\\wpcap.dll";
            let module = LoadLibraryExW(wide(&path).as_ptr(), ptr::null_mut(), LOAD_WITH_ALTERED_SEARCH_PATH);
            if module.is_null() {
                return None;
            }
            macro_rules! function {
                ($name:literal) => {{
                    let address = GetProcAddress(module, concat!($name, "\0").as_ptr());
                    if address.is_null() {
                        return None;
                    }
                    std::mem::transmute(address)
                }};
            }
            Some(Api {
                create: function!("pcap_create"),
                set_int: [
                    function!("pcap_set_snaplen"),
                    function!("pcap_set_promisc"),
                    function!("pcap_set_timeout"),
                    function!("pcap_set_immediate_mode"),
                ],
                activate: function!("pcap_activate"),
                datalink: function!("pcap_datalink"),
                compile: function!("pcap_compile"),
                setfilter: function!("pcap_setfilter"),
                freecode: function!("pcap_freecode"),
                sendpacket: function!("pcap_sendpacket"),
                next_ex: function!("pcap_next_ex"),
                close: function!("pcap_close"),
            })
        }
    }
}

pub struct Capture {
    api: Api,
    handle: Handle,
}

impl Capture {
    /// Öffnet eine Schnittstelle, `guid` ist ihre Kennung unter Windows mit geschweiften Klammern.
    pub fn open(guid: &str) -> Result<Capture, Error> {
        let valid = guid.len() == 38
            && guid.starts_with('{')
            && guid.ends_with('}')
            && guid[1..37].bytes().all(|b| b.is_ascii_hexdigit() || b == b'-');
        if !valid {
            return Err(INTERFACE);
        }
        let api = Api::load().ok_or(NPCAP)?;
        let device = CString::new(format!("\\Device\\NPF_{guid}")).map_err(|_| INTERFACE)?;
        let mut message = [0 as c_char; 512];
        unsafe {
            let handle = (api.create)(device.as_ptr(), message.as_mut_ptr());
            if handle.is_null() {
                return Err(OPEN);
            }
            let capture = Capture { api, handle };
            // Paketlänge, nicht promiscuous, Lesezeit 10 ms, Pakete sofort liefern
            for (set, value) in capture.api.set_int.iter().zip([1600, 0, 10, 1]) {
                set(handle, value);
            }
            match (capture.api.activate)(handle) {
                // PCAP_ERROR_NO_SUCH_DEVICE, PCAP_ERROR_IFACE_NOT_UP
                -5 | -9 => return Err(INTERFACE),
                code if code < 0 => return Err(OPEN),
                _ => {}
            }
            if (capture.api.datalink)(handle) != DLT_EN10MB {
                return Err(INTERFACE);
            }
            let mut program = FilterProgram { length: 0, instructions: ptr::null_mut() };
            let filter = CString::new("ether proto 0x88e1").map_err(|_| OPEN)?;
            if (capture.api.compile)(handle, &mut program, filter.as_ptr(), 1, u32::MAX) != 0 {
                return Err(OPEN);
            }
            let result = (capture.api.setfilter)(handle, &mut program);
            (capture.api.freecode)(&mut program);
            if result != 0 {
                return Err(OPEN);
            }
            Ok(capture)
        }
    }

    pub fn send(&self, frame: &[u8]) -> Result<(), Error> {
        match unsafe { (self.api.sendpacket)(self.handle, frame.as_ptr(), frame.len() as c_int) } {
            0 => Ok(()),
            _ => Err(SEND),
        }
    }

    /// Nächstes Paket, `None` nach höchstens 10 ms ohne Paket.
    pub fn next(&self) -> Result<Option<Vec<u8>>, Error> {
        let mut header = ptr::null_mut();
        let mut data = ptr::null();
        unsafe {
            match (self.api.next_ex)(self.handle, &mut header, &mut data) {
                1 => Ok(Some(std::slice::from_raw_parts(data, (*header).captured as usize).to_vec())),
                0 => Ok(None),
                _ => Err(RECEIVE),
            }
        }
    }
}

impl Drop for Capture {
    fn drop(&mut self) {
        unsafe { (self.api.close)(self.handle) }
    }
}
