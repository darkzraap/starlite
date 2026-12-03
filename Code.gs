const SPREADSHEET_ID = '1dfbhCNZnUwYWuYssXSBMEB72Zer_ERDuK9iyVoNEqEc';
const MAIN_FOLDER_ID = '1e8BLN-VMMYHtTKPzRMmpzbWjMeGXNR-h';
const LOGO_FILE_ID   = '1uhCJGvX8gNfJ7yZpVr2bfCbElsmx_n33';

function doGet() {
  return HtmlService.createTemplateFromFile('Index')
    .evaluate()
    .setTitle('Starlite Time Management')
    .addMetaTag('viewport', 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no')
    .setXFrameOptionsMode(HtmlService.XFrameOptionsMode.ALLOWALL);
}

/**
 * Helper untuk include file HTML/CSS/JS di Google Apps Script (tanpa folder).
 */
function include(filename) {
  const cleanName = String(filename || '').replace(/\.html$/, '');
  return HtmlService.createHtmlOutputFromFile(cleanName).getContent();
}

/**
 * Deteksi Otomatis Zona Waktu berdasarkan Provinsi Sales:
 * - Jawa Barat, Jawa Tengah, Jawa Timur, Sumatera, Kalbar, Kalteng -> WIB (Asia/Jakarta)
 * - Bali, NTB, NTT, Kalsel, Kaltim, Kaltara, Sulawesi -> WITA (Asia/Makassar)
 * - Maluku, Papua -> WIT (Asia/Jayapura)
 */
function getTimezoneByProvinsi_(provinsi) {
  const p = String(provinsi || '').toLowerCase();
  const witList = ['maluku', 'papua', 'ambon', 'jayapura', 'sorong', 'merauke', 'timika', 'ternate'];
  const witaList = [
    'bali', 'nusa tenggara', 'ntb', 'ntt', 'kalimantan selatan', 'kalsel', 
    'kalimantan timur', 'kaltim', 'kalimantan utara', 'kaltara', 'sulawesi', 
    'sulsel', 'sulut', 'sulteng', 'sultra', 'sulbar', 'gorontalo', 'makassar', 
    'manado', 'denpasar', 'balikpapan', 'samarinda', 'banjarmasin', 'lombok', 'kupang'
  ];

  for (let i = 0; i < witList.length; i++) {
    if (p.indexOf(witList[i]) !== -1) return { tz: 'Asia/Jayapura', label: 'WIT' };
  }
  for (let j = 0; j < witaList.length; j++) {
    if (p.indexOf(witaList[j]) !== -1) return { tz: 'Asia/Makassar', label: 'WITA' };
  }
  // Default seluruh Pulau Jawa (Jabar, Jateng, Jatim), Sumatera, Kalbar, Kalteng adalah WIB
  return { tz: 'Asia/Jakarta', label: 'WIB' };
}

function setupDatabase() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  
  let userSheet = ss.getSheetByName('USERS');
  if (!userSheet) {
    userSheet = ss.insertSheet('USERS');
    userSheet.appendRow(['ID_User', 'Username', 'Password', 'Role', 'Nama_Sales', 'Status', 'Provinsi', 'Stasiun']);
    userSheet.appendRow(['USR-001', 'admin', 'admin123', 'Admin', 'Administrator', 'Inhouse', 'Jawa Barat', 'HQ Bandung']);
    userSheet.appendRow(['USR-002', 'sales1', '123456', 'Sales', 'Budi Santoso', 'Inhouse', 'Jawa Barat', 'Stasiun Bandung']);
    userSheet.getRange('A1:H1').setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }
  
  let absenSheet = ss.getSheetByName('ABSENSI');
  if (!absenSheet) {
    absenSheet = ss.insertSheet('ABSENSI');
    absenSheet.appendRow([
      'ID_Absen', 'Tanggal', 'Username', 'Nama_Sales', 'Status_Sales', 'Provinsi', 'Stasiun',
      'Jam_In', 'Status_In', 'Koordinat_In', 'Maps_In', 'Foto_In',
      'Jam_Out', 'Status_Out', 'Koordinat_Out', 'Maps_Out', 'Foto_Out',
      'Stasiun_In', 'Target_Visit', 'Visit_Kemana_In', 'Target_Closing_HC',
      'Stasiun_Out', 'Visit_Kemana_Out', 'Aktual_WO', 'Aktual_HC', 'Pending_WO', 'CID_List'
    ]);
    absenSheet.getRange('A1:AA1').setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }

  let settingSheet = ss.getSheetByName('SETTINGS');
  if (!settingSheet) {
    settingSheet = ss.insertSheet('SETTINGS');
    settingSheet.appendRow(['Key', 'Value', 'Updated_At']);
    settingSheet.appendRow(['MAX_CLOCK_IN', '09:00', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    settingSheet.appendRow(['MIN_CLOCK_OUT', '18:00', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    settingSheet.getRange('A1:C1').setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }

  let stasiunSheet = ss.getSheetByName('STASIUN');
  if (!stasiunSheet) {
    stasiunSheet = ss.insertSheet('STASIUN');
    stasiunSheet.appendRow(['ID_Stasiun', 'Kota', 'Nama_Stasiun', 'Updated_At']);
    stasiunSheet.appendRow(['STN-001', 'Bandung', 'Stasiun Bandung', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    stasiunSheet.appendRow(['STN-002', 'Bandung', 'Stasiun Kiaracondong', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    stasiunSheet.appendRow(['STN-003', 'Jakarta', 'Stasiun Gambir', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    stasiunSheet.appendRow(['STN-004', 'Jakarta', 'Stasiun Pasar Senen', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    stasiunSheet.appendRow(['STN-005', 'Surabaya', 'Stasiun Gubeng', Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss')]);
    stasiunSheet.getRange('A1:D1').setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }

  const sheet1 = ss.getSheetByName('Sheet1');
  if (sheet1 && ss.getSheets().length > 1) {
    ss.deleteSheet(sheet1);
  }

  upgradeAbsensiSheetHeaders_();
  upgradeUsersSheetHeaders_();
  setupGpsTracksSheet_();

  try {
    DriveApp.getFolderById(MAIN_FOLDER_ID).getName();
  } catch (e) {}

  return "Setup Database Berhasil!";
}

function upgradeUsersSheetHeaders_() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('USERS');
  if (!sheet) return;
  const lastCol = sheet.getLastColumn();
  const requiredHeaders = ['ID_User', 'Username', 'Password', 'Role', 'Nama_Sales', 'Status', 'Provinsi', 'Stasiun', 'PIC', 'Tanggal_Masuk'];
  if (lastCol < requiredHeaders.length) {
    const missingHeaders = requiredHeaders.slice(lastCol);
    sheet.getRange(1, lastCol + 1, 1, missingHeaders.length).setValues([missingHeaders]);
    sheet.getRange(1, 1, 1, requiredHeaders.length).setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }
}

function upgradeAbsensiSheetHeaders_() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('ABSENSI');
  if (!sheet) return;
  const lastCol = sheet.getLastColumn();
  const requiredHeaders = [
    'ID_Absen', 'Tanggal', 'Username', 'Nama_Sales', 'Status_Sales', 'Provinsi', 'Stasiun',
    'Jam_In', 'Status_In', 'Koordinat_In', 'Maps_In', 'Foto_In',
    'Jam_Out', 'Status_Out', 'Koordinat_Out', 'Maps_Out', 'Foto_Out',
    'Stasiun_In', 'Target_Visit', 'Visit_Kemana_In', 'Target_Closing_HC',
    'Stasiun_Out', 'Visit_Kemana_Out', 'Aktual_WO', 'Aktual_HC', 'Pending_WO', 'CID_List'
  ];
  if (lastCol < requiredHeaders.length) {
    const missingHeaders = requiredHeaders.slice(lastCol);
    sheet.getRange(1, lastCol + 1, 1, missingHeaders.length).setValues([missingHeaders]);
    sheet.getRange(1, 1, 1, requiredHeaders.length).setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }
}

function setupGpsTracksSheet_() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  let trackSheet = ss.getSheetByName('GPS_TRACKS');
  if (!trackSheet) {
    trackSheet = ss.insertSheet('GPS_TRACKS');
    trackSheet.appendRow([
      'ID_Absen', 'Tanggal', 'Username', 'Nama_Sales',
      'Status_Koneksi', 'Last_Sync', 'Total_Titik', 'Total_Jarak_KM', 'Waypoints_JSON'
    ]);
    trackSheet.getRange('A1:I1').setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
  }
}

function setupCheck_() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  if (!ss.getSheetByName('USERS') || !ss.getSheetByName('ABSENSI') || !ss.getSheetByName('SETTINGS') || !ss.getSheetByName('STASIUN')) {
    setupDatabase();
  } else {
    upgradeUsersSheetHeaders_();
    upgradeAbsensiSheetHeaders_();
    setupGpsTracksSheet_();
  }
  setupIzinSheet_();
}

// ================= SISTEM IZIN (SHEET BARU, TIDAK MENGUBAH SHEET LAMA) =================
const IZIN_SHEET_NAME = 'IZIN';
const IZIN_HEADERS = [
  'ID_Izin', 'Diajukan_Pada', 'Username', 'Nama_Sales', 'PIC', 'Stasiun', 'Provinsi',
  'Tanggal_Izin', 'Jumlah_Hari', 'Jenis_Izin', 'Keterangan', 'Status',
  'Diproses_Oleh', 'Diproses_Pada', 'Catatan', 'Riwayat'
];
const IZIN_JENIS_LIST = ['Izin Pribadi', 'Sakit', 'Cuti', 'Keperluan Keluarga', 'Lainnya'];
const IZIN_COL = {
  ID: 1, CREATED: 2, USERNAME: 3, NAMA: 4, PIC: 5, STASIUN: 6, PROVINSI: 7,
  DATES: 8, JUMLAH: 9, JENIS: 10, KET: 11, STATUS: 12,
  BY: 13, AT: 14, CATATAN: 15, RIWAYAT: 16
};

/** Membuat sheet IZIN jika belum ada (hanya menambah sheet baru). */
function setupIzinSheet_() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  let sh = ss.getSheetByName(IZIN_SHEET_NAME);
  if (!sh) {
    sh = ss.insertSheet(IZIN_SHEET_NAME);
    sh.appendRow(IZIN_HEADERS);
    sh.getRange(1, 1, 1, IZIN_HEADERS.length).setFontWeight('bold').setBackground('#1c2434').setFontColor('#ffffff');
    sh.setFrozenRows(1);
  }
  return sh;
}

function nowJakarta_() {
  return Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss');
}

function formatDateTimeCell_(val) {
  if (!val) return '';
  if (Object.prototype.toString.call(val) === '[object Date]') {
    return Utilities.formatDate(val, 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss');
  }
  return String(val).replace(/^'/, '').trim();
}

function normPic_(s) {
  return String(s || '').trim().toLowerCase().replace(/\s+/g, ' ');
}

/** Memecah nilai PIC (mis. "Arya / David") menjadi daftar nama PIC tunggal. */
function splitPicNames_(s) {
  return String(s || '')
    .split(/[\/,;&]+/)
    .map(x => x.trim())
    .filter(x => x && x !== '-');
}

function hasPicValue_(s) {
  return splitPicNames_(s).length > 0;
}

/** True jika nilai PIC milik sales cocok dengan nama PIC tertentu. */
function picMatches_(salesPicValue, picName) {
  const target = normPic_(picName);
  if (!target) return false;
  if (normPic_(salesPicValue) === target) return true;
  return splitPicNames_(salesPicValue).some(p => normPic_(p) === target);
}

/** Cari data akun di Sheet USERS (+ID opsional). BUKAN untuk otorisasi: gunakan getSessionUser_. */
function getUserRecord_(ss, username, userId) {
  if (!username) return null;
  const sheet = ss.getSheetByName('USERS');
  if (!sheet) return null;
  const data = sheet.getDataRange().getValues();
  const un = String(username).trim().toLowerCase();
  for (let i = 1; i < data.length; i++) {
    if (String(data[i][1]).trim().toLowerCase() !== un) continue;
    if (userId && String(data[i][0]).trim() !== String(userId).trim()) continue;
    return userRowToRecord_(data[i], i + 1);
  }
  return null;
}

function userRowToRecord_(row, rowNum) {
  const role = String(row[3]).trim();
  const nama = String(row[4]).trim();
  const pic = String(row[8] || '').trim();
  return {
    rowNum: rowNum,
    id: String(row[0]).trim(),
    username: String(row[1]).trim(),
    role: role,
    roleLower: role.toLowerCase(),
    nama: nama,
    status: String(row[5]).trim(),
    provinsi: String(row[6]).trim(),
    stasiun: String(row[7]).trim(),
    pic: pic,
    tanggalMasuk: formatRowDate_(row[9]),
    // Untuk akun ber-role PIC: nama PIC yang diwakili (kolom PIC, fallback ke Nama)
    picName: (pic && pic !== '-') ? pic : nama
  };
}

function izinRowToObj_(r) {
  const rawDates = String(r[IZIN_COL.DATES - 1] || '').replace(/^'/, '');
  const dates = rawDates.split(',')
    .map(s => formatRowDate_(s.trim()))
    .filter(Boolean)
    .sort();
  return {
    id: String(r[IZIN_COL.ID - 1]).trim(),
    createdAt: formatDateTimeCell_(r[IZIN_COL.CREATED - 1]),
    username: String(r[IZIN_COL.USERNAME - 1] || '').trim(),
    nama: String(r[IZIN_COL.NAMA - 1] || '').trim(),
    pic: String(r[IZIN_COL.PIC - 1] || '').trim(),
    stasiun: String(r[IZIN_COL.STASIUN - 1] || '').trim(),
    provinsi: String(r[IZIN_COL.PROVINSI - 1] || '').trim(),
    dates: dates,
    datesStr: dates.join(', '),
    jumlahHari: dates.length,
    jenis: String(r[IZIN_COL.JENIS - 1] || 'Izin Pribadi').trim(),
    keterangan: String(r[IZIN_COL.KET - 1] || '').trim(),
    status: String(r[IZIN_COL.STATUS - 1] || 'Pending').trim() || 'Pending',
    processedBy: String(r[IZIN_COL.BY - 1] || '').trim(),
    processedAt: formatDateTimeCell_(r[IZIN_COL.AT - 1]),
    catatan: String(r[IZIN_COL.CATATAN - 1] || '').trim(),
    riwayat: String(r[IZIN_COL.RIWAYAT - 1] || '').trim()
  };
}

function readIzinRows_(ss) {
  const sh = ss.getSheetByName(IZIN_SHEET_NAME);
  if (!sh) return [];
  const data = sh.getDataRange().getValues();
  const list = [];
  for (let i = 1; i < data.length; i++) {
    if (!data[i][0]) continue;
    list.push(izinRowToObj_(data[i]));
  }
  return list;
}

function findIzinRow_(sh, izinId) {
  const data = sh.getDataRange().getValues();
  for (let i = 1; i < data.length; i++) {
    if (String(data[i][0]).trim() === String(izinId).trim()) {
      return { rowNum: i + 1, values: data[i], obj: izinRowToObj_(data[i]) };
    }
  }
  return null;
}

function appendRiwayat_(oldVal, line) {
  const prev = String(oldVal || '').trim();
  const entry = `[${nowJakarta_()}] ${line}`;
  return prev ? prev + '\n' + entry : entry;
}

/** Peta PIC terkini per sales (key: username|nama dan username). */
function buildSalesPicMap_(ss) {
  const data = ss.getSheetByName('USERS').getDataRange().getValues();
  const map = {};
  for (let i = 1; i < data.length; i++) {
    const un = String(data[i][1]).trim().toLowerCase();
    const nm = String(data[i][4]).trim().toLowerCase();
    const p = String(data[i][8] || '').trim();
    map[un + '|' + nm] = p;
    if (map[un] === undefined) map[un] = p;
  }
  return map;
}

function izinVisibleToPic_(z, picName, salesPicMap) {
  if (picMatches_(z.pic, picName)) return true;
  const key = z.username.toLowerCase() + '|' + z.nama.toLowerCase();
  const curPic = salesPicMap[key] !== undefined ? salesPicMap[key] : salesPicMap[z.username.toLowerCase()];
  return picMatches_(curPic || '', picName);
}

// ================= HITUNG GAJI: TANGGAL MASUK (KOLOM USERS.Tanggal_Masuk) =================
// Kolom ke-10 (J) di sheet USERS. Dipakai untuk menentukan target HC sales yang join di tengah bulan.
const USERS_COL_TANGGAL_MASUK = 10;

/** Admin: set / kosongkan Tanggal_Masuk satu akun. dateStr kosong = kosongkan. */
function saveJoinDateOverride(targetUsername, targetNama, dateStr, token) {
  return saveUserJoinDates([{ username: targetUsername, nama: targetNama, tanggalMasuk: dateStr }], token);
}

/** Admin: set Tanggal_Masuk untuk banyak akun sekaligus. items: [{username, nama, tanggalMasuk}] */
function saveUserJoinDates(items, token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me || me.roleLower !== 'admin') {
      return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat mengubah tanggal masuk.' };
    }
    const sheet = ss.getSheetByName('USERS');
    const data = sheet.getDataRange().getValues();
    let updated = 0;
    (items || []).forEach(it => {
      const d = String(it.tanggalMasuk || '').trim();
      if (d && !/^\d{4}-\d{2}-\d{2}$/.test(d)) return;
      const un = String(it.username || '').trim().toLowerCase();
      const nm = String(it.nama || '').trim().toLowerCase();
      for (let i = 1; i < data.length; i++) {
        if (String(data[i][1]).trim().toLowerCase() === un && String(data[i][4]).trim().toLowerCase() === nm) {
          sheet.getRange(i + 1, USERS_COL_TANGGAL_MASUK).setValue(d ? "'" + d : '');
          updated++;
          break;
        }
      }
    });
    if (!updated) return { success: false, message: 'Akun tidak ditemukan.' };
    return { success: true, updated: updated, message: updated === 1 ? 'Tanggal masuk berhasil disimpan ke Database Akun.' : `${updated} tanggal masuk berhasil disimpan ke Database Akun.` };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/** Data izin milik sales yang sedang login. */
function getSalesIzinData(token) {
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const me = getSessionUser_(ss, token);
  if (!me) {
    return sessionExpired_();
  }
  const tzInfo = getTimezoneByProvinsi_(me.provinsi);
  const todayStr = Utilities.formatDate(new Date(), tzInfo.tz, 'yyyy-MM-dd');
  const un = me.username.toLowerCase();
  const nm = me.nama.toLowerCase();

  const requests = readIzinRows_(ss)
    .filter(z => z.username.toLowerCase() === un && z.nama.toLowerCase() === nm)
    .sort((a, b) => (a.createdAt < b.createdAt ? 1 : -1));

  const todayIzin = requests.find(z => z.status === 'Approved' && z.dates.indexOf(todayStr) !== -1) || null;
  const todayPending = requests.find(z => z.status === 'Pending' && z.dates.indexOf(todayStr) !== -1) || null;

  return {
    success: true,
    today: todayStr,
    pic: me.pic,
    hasPic: hasPicValue_(me.pic),
    jenisList: IZIN_JENIS_LIST,
    requests: requests,
    todayIzin: todayIzin,
    todayPending: todayPending
  };
}

/** Sales mengajukan izin untuk satu atau beberapa tanggal. */
function submitIzinRequest(payload) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, payload && payload.token);
    if (!me) {
      return sessionExpired_();
    }
    if (me.roleLower !== 'sales') {
      return { success: false, message: 'Pengajuan izin hanya untuk akun Sales.' };
    }
    if (!hasPicValue_(me.pic)) {
      return { success: false, message: 'Anda belum memiliki PIC. Hubungi Admin untuk menetapkan PIC sebelum mengajukan izin.' };
    }

    const jenis = IZIN_JENIS_LIST.indexOf(String(payload.jenis || '').trim()) !== -1 ? String(payload.jenis).trim() : 'Izin Pribadi';
    const keterangan = String(payload.keterangan || '').trim();
    if (keterangan.length < 5) {
      return { success: false, message: 'Keterangan izin wajib diisi (minimal 5 karakter).' };
    }
    if (keterangan.length > 500) {
      return { success: false, message: 'Keterangan terlalu panjang (maksimal 500 karakter).' };
    }

    const rawDates = Array.isArray(payload.dates) ? payload.dates : [];
    const dateSet = {};
    rawDates.forEach(d => {
      const s = String(d || '').trim();
      if (/^\d{4}-\d{2}-\d{2}$/.test(s)) dateSet[s] = true;
    });
    const dates = Object.keys(dateSet).sort();
    if (dates.length === 0) {
      return { success: false, message: 'Pilih minimal 1 tanggal izin.' };
    }
    if (dates.length > 31) {
      return { success: false, message: 'Maksimal 31 hari dalam satu pengajuan izin.' };
    }

    // Batas rentang tanggal: 7 hari ke belakang s/d 90 hari ke depan (zona waktu lokal sales)
    const tzInfo = getTimezoneByProvinsi_(me.provinsi);
    const nowMs = new Date().getTime();
    const minStr = Utilities.formatDate(new Date(nowMs - 7 * 86400000), tzInfo.tz, 'yyyy-MM-dd');
    const maxStr = Utilities.formatDate(new Date(nowMs + 90 * 86400000), tzInfo.tz, 'yyyy-MM-dd');
    const outOfRange = dates.filter(d => d < minStr || d > maxStr);
    if (outOfRange.length) {
      return { success: false, message: `Tanggal di luar rentang yang diizinkan (${minStr} s/d ${maxStr}): ${outOfRange.join(', ')}` };
    }

    const un = me.username.toLowerCase();
    const nm = me.nama.toLowerCase();

    // Cegah tanggal ganda dengan pengajuan lain yang masih Pending / sudah Disetujui
    const existing = readIzinRows_(ss).filter(z =>
      z.username.toLowerCase() === un && z.nama.toLowerCase() === nm &&
      (z.status === 'Pending' || z.status === 'Approved'));
    const clash = [];
    existing.forEach(z => z.dates.forEach(d => { if (dateSet[d]) clash.push(d); }));
    if (clash.length) {
      return { success: false, message: `Tanggal berikut sudah ada di pengajuan izin lain (menunggu/disetujui): ${Array.from(new Set(clash)).sort().join(', ')}` };
    }

    // Cegah izin di tanggal yang sudah ada Clock-In
    const absenData = ss.getSheetByName('ABSENSI').getDataRange().getValues();
    const attended = [];
    for (let i = 1; i < absenData.length; i++) {
      if (String(absenData[i][2]).trim().toLowerCase() !== un) continue;
      if (String(absenData[i][3]).trim().toLowerCase() !== nm) continue;
      const d = formatRowDate_(absenData[i][1]);
      if (dateSet[d]) attended.push(d);
    }
    if (attended.length) {
      return { success: false, message: `Anda sudah melakukan Clock-In pada tanggal: ${Array.from(new Set(attended)).sort().join(', ')}. Hapus tanggal tersebut dari pengajuan.` };
    }

    const sh = setupIzinSheet_();
    const newId = 'IZN-' + Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyMMddHHmmss') + '-' + Math.floor(Math.random() * 900 + 100);
    sh.appendRow([
      newId,
      "'" + nowJakarta_(),
      me.username,
      me.nama,
      me.pic,
      me.stasiun,
      me.provinsi,
      "'" + dates.join(', '),
      dates.length,
      jenis,
      keterangan,
      'Pending',
      '', '', '',
      `[${nowJakarta_()}] Diajukan oleh ${me.nama} (${dates.length} hari) → menunggu persetujuan PIC ${me.pic}`
    ]);

    return {
      success: true,
      message: `Pengajuan izin ${dates.length} hari berhasil dikirim ke PIC ${me.pic}. Tunggu persetujuan ya.`
    };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/** Sales membatalkan pengajuan izinnya sendiri yang masih Pending. */
function cancelIzinRequest(izinId, token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me) return sessionExpired_();
    const sh = setupIzinSheet_();
    const found = findIzinRow_(sh, izinId);
    if (!found) return { success: false, message: 'Data izin tidak ditemukan.' };
    const z = found.obj;
    if (z.username.toLowerCase() !== me.username.toLowerCase() || z.nama.toLowerCase() !== me.nama.toLowerCase()) {
      return { success: false, message: 'Anda tidak berhak membatalkan izin ini.' };
    }
    if (z.status !== 'Pending') {
      return { success: false, message: 'Hanya pengajuan yang masih menunggu yang bisa dibatalkan.' };
    }
    sh.getRange(found.rowNum, IZIN_COL.STATUS).setValue('Cancelled');
    sh.getRange(found.rowNum, IZIN_COL.RIWAYAT).setValue(appendRiwayat_(found.values[IZIN_COL.RIWAYAT - 1], `Dibatalkan oleh ${me.nama}`));
    return { success: true, message: 'Pengajuan izin dibatalkan.' };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/** PIC menyetujui / menolak izin dari sales di bawahnya. */
function processIzinByPic(izinId, decision, catatan, token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me || me.roleLower !== 'pic') {
      return { success: false, message: 'Akses Ditolak: Hanya akun PIC yang dapat memproses izin di menu ini.' };
    }
    const newStatus = decision === 'Approved' ? 'Approved' : decision === 'Rejected' ? 'Rejected' : '';
    if (!newStatus) return { success: false, message: 'Keputusan tidak valid.' };

    const sh = setupIzinSheet_();
    const found = findIzinRow_(sh, izinId);
    if (!found) return { success: false, message: 'Data izin tidak ditemukan.' };
    const z = found.obj;
    if (!izinVisibleToPic_(z, me.picName, buildSalesPicMap_(ss))) {
      return { success: false, message: 'Izin ini bukan milik sales di bawah PIC Anda.' };
    }
    if (z.status !== 'Pending') {
      return { success: false, message: 'Izin ini sudah diproses sebelumnya. Hubungi Admin jika perlu diubah.' };
    }
    const note = String(catatan || '').trim().slice(0, 300);
    const label = newStatus === 'Approved' ? 'DISETUJUI' : 'DITOLAK';
    sh.getRange(found.rowNum, IZIN_COL.STATUS, 1, 4).setValues([[
      newStatus, `PIC ${me.nama}`, "'" + nowJakarta_(), note
    ]]);
    sh.getRange(found.rowNum, IZIN_COL.RIWAYAT).setValue(
      appendRiwayat_(found.values[IZIN_COL.RIWAYAT - 1], `${label} oleh PIC ${me.nama}${note ? ' — Catatan: ' + note : ''}`)
    );
    return { success: true, message: `Izin ${z.nama} (${z.jumlahHari} hari) telah ${label.toLowerCase()}.` };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/** Admin mengubah status izin (Approved / Rejected) atau reset ke Pending. */
function adminSetIzinStatus(izinId, newStatus, catatan, token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me || me.roleLower !== 'admin') {
      return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat mengubah atau mereset status izin.' };
    }
    if (['Pending', 'Approved', 'Rejected'].indexOf(newStatus) === -1) {
      return { success: false, message: 'Status tidak valid.' };
    }
    const sh = setupIzinSheet_();
    const found = findIzinRow_(sh, izinId);
    if (!found) return { success: false, message: 'Data izin tidak ditemukan.' };
    const note = String(catatan || '').trim().slice(0, 300);
    const oldRiwayat = found.values[IZIN_COL.RIWAYAT - 1];

    if (newStatus === 'Pending') {
      sh.getRange(found.rowNum, IZIN_COL.STATUS, 1, 4).setValues([['Pending', '', '', '']]);
      sh.getRange(found.rowNum, IZIN_COL.RIWAYAT).setValue(
        appendRiwayat_(oldRiwayat, `DIRESET ke Menunggu oleh Admin ${me.nama} (status sebelumnya: ${found.obj.status})${note ? ' — ' + note : ''}`)
      );
      return { success: true, message: 'Status izin direset ke Menunggu. PIC dapat memprosesnya kembali.' };
    }

    const label = newStatus === 'Approved' ? 'DISETUJUI' : 'DITOLAK';
    sh.getRange(found.rowNum, IZIN_COL.STATUS, 1, 4).setValues([[
      newStatus, `Admin ${me.nama}`, "'" + nowJakarta_(), note
    ]]);
    sh.getRange(found.rowNum, IZIN_COL.RIWAYAT).setValue(
      appendRiwayat_(oldRiwayat, `Diubah menjadi ${label} oleh Admin ${me.nama} (sebelumnya: ${found.obj.status})${note ? ' — Catatan: ' + note : ''}`)
    );
    return { success: true, message: `Status izin diubah menjadi ${label.toLowerCase()}.` };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/** Admin menghapus permanen satu data izin. */
function adminDeleteIzin(izinId, token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me || me.roleLower !== 'admin') {
      return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat menghapus data izin.' };
    }
    const sh = setupIzinSheet_();
    const found = findIzinRow_(sh, izinId);
    if (!found) return { success: false, message: 'Data izin tidak ditemukan.' };
    sh.deleteRow(found.rowNum);
    return { success: true, message: `Data izin ${found.obj.nama} dihapus.` };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/**
 * Admin: buat otomatis akun login untuk setiap nama PIC yang ada di kolom PIC sales
 * namun belum memiliki akun ber-role "PIC". Akun disimpan sebagai baris baru di USERS
 * (kolom tetap sama: ID_User, Username, Password, Role, Nama_Sales, Status, Provinsi, Stasiun, PIC).
 */
function generatePicAccounts(token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me || me.roleLower !== 'admin') {
      return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat membuat akun PIC.' };
    }
    const sheet = ss.getSheetByName('USERS');
    const data = sheet.getDataRange().getValues();

    const usedUsernames = {};
    const existingPicNames = {};
    const picInfo = {}; // normName -> { name, provinsi, stasiun }

    for (let i = 1; i < data.length; i++) {
      const un = String(data[i][1]).trim().toLowerCase();
      if (un) usedUsernames[un] = true;
      const role = String(data[i][3]).trim().toLowerCase();
      const nama = String(data[i][4]).trim();
      const pic = String(data[i][8] || '').trim();
      if (role === 'pic') {
        existingPicNames[normPic_((pic && pic !== '-') ? pic : nama)] = true;
      } else if (role === 'sales') {
        splitPicNames_(pic).forEach(p => {
          const k = normPic_(p);
          if (!picInfo[k]) picInfo[k] = { name: p, provinsi: String(data[i][6]).trim(), stasiun: String(data[i][7]).trim() };
        });
      }
    }

    const created = [];
    const stamp = Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyMMddHHmmss');
    let seq = 0;
    Object.keys(picInfo).sort().forEach(k => {
      if (existingPicNames[k]) return;
      const info = picInfo[k];
      let base = 'pic.' + (info.name.toLowerCase().replace(/[^a-z0-9]+/g, '') || 'leader');
      let uname = base;
      let n = 2;
      while (usedUsernames[uname]) { uname = base + n; n++; }
      usedUsernames[uname] = true;
      const pwd = String(Math.floor(100000 + Math.random() * 900000));
      seq++;
      const newId = 'USR-' + stamp + String(seq).padStart(2, '0');
      sheet.appendRow([newId, uname, pwd, 'PIC', info.name, 'Inhouse', info.provinsi || '-', info.stasiun || '-', info.name]);
      created.push({ id: newId, nama: info.name, username: uname, password: pwd });
    });

    return {
      success: true,
      created: created,
      message: created.length
        ? `${created.length} akun PIC baru berhasil dibuat.`
        : 'Semua PIC sudah memiliki akun. Tidak ada akun baru yang dibuat.'
    };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

/** Admin: ambil password akun PIC, hanya saat tombol "Salin ID & Password" ditekan. */
function getPicCredentials(token) {
  if (!isAdminSession_(token)) {
    return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat melihat akun PIC.' };
  }
  const data = SpreadsheetApp.openById(SPREADSHEET_ID).getSheetByName('USERS').getDataRange().getValues();
  const accounts = data.slice(1)
    .filter(r => String(r[3]).trim().toLowerCase() === 'pic')
    .map(r => ({ id: String(r[0]), password: String(r[2]) }));
  return { success: true, accounts: accounts };
}

function getWorkTimeSettings() {
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('SETTINGS');
  const data = sheet.getDataRange().getValues();
  let config = { maxClockIn: '09:00', minClockOut: '18:00' };

  for (let i = 1; i < data.length; i++) {
    const key = String(data[i][0]).trim();
    const val = formatHHMM_(data[i][1]);
    if (key === 'MAX_CLOCK_IN' && val) config.maxClockIn = val;
    if (key === 'MIN_CLOCK_OUT' && val) config.minClockOut = val;
  }
  return config;
}

function saveWorkTimeSettings(maxClockIn, minClockOut, token) {
  if (!isAdminSession_(token)) {
    return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat mengubah aturan jam kerja & sistem.' };
  }
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('SETTINGS');
  const nowStr = Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss');

  sheet.clearContents();
  sheet.appendRow(['Key', 'Value', 'Updated_At']);
  sheet.appendRow(['MAX_CLOCK_IN', "'" + String(maxClockIn).trim(), nowStr]);
  sheet.appendRow(['MIN_CLOCK_OUT', "'" + String(minClockOut).trim(), nowStr]);

  return {
    success: true,
    message: `Aturan jam kerja diperbarui (Batas Clock-In: ${maxClockIn}, Minimal Clock-Out: ${minClockOut}).`,
    settings: { maxClockIn: String(maxClockIn).trim(), minClockOut: String(minClockOut).trim() }
  };
}

function getLogoUrl() {
  try {
    const file = DriveApp.getFileById(LOGO_FILE_ID);
    const base64 = Utilities.base64Encode(file.getBlob().getBytes());
    return 'data:' + file.getMimeType() + ';base64,' + base64;
  } catch (e) {
    return '';
  }
}

// ================= SESI LOGIN (TOKEN) =================
// Token ditandatangani server (HMAC-SHA256) dan terikat ke password akun:
// tidak bisa dipalsukan browser, dan otomatis hangus jika password diganti / akun dihapus.
// Masa berlaku diperpanjang setiap kali aplikasi dibuka, sehingga pengguna aktif tidak perlu login ulang.
const SESSION_MAX_AGE_MS = 90 * 24 * 60 * 60 * 1000;
const SESSION_SECRET_KEY = 'SESSION_SECRET';

function getSessionSecret_(createIfMissing) {
  const cache = CacheService.getScriptCache();
  let secret = cache.get(SESSION_SECRET_KEY);
  if (secret) return secret;
  const props = PropertiesService.getScriptProperties();
  secret = props.getProperty(SESSION_SECRET_KEY);
  if (!secret && createIfMissing) {
    const lock = LockService.getScriptLock();
    lock.waitLock(15000);
    try {
      secret = props.getProperty(SESSION_SECRET_KEY);
      if (!secret) {
        secret = Utilities.getUuid() + Utilities.getUuid() + Utilities.getUuid();
        props.setProperty(SESSION_SECRET_KEY, secret);
      }
    } finally {
      lock.releaseLock();
    }
  }
  if (secret) cache.put(SESSION_SECRET_KEY, secret, 21600);
  return secret || '';
}

function signSession_(secret, id, username, issuedAt, password) {
  const raw = JSON.stringify([id, username, String(issuedAt), password]);
  return Utilities.base64EncodeWebSafe(
    Utilities.computeHmacSha256Signature(raw, secret, Utilities.Charset.UTF_8)
  );
}

/** Membuat token untuk satu baris USERS. */
function createSessionToken_(row) {
  const id = String(row[0]).trim();
  const username = String(row[1]).trim().toLowerCase();
  const issuedAt = new Date().getTime();
  const sig = signSession_(getSessionSecret_(true), id, username, issuedAt, String(row[2]).trim());
  const head = Utilities.base64EncodeWebSafe(JSON.stringify([id, username]), Utilities.Charset.UTF_8);
  return head + '.' + issuedAt + '.' + sig;
}

/** Mengembalikan index baris USERS pemilik token, atau -1 jika token tidak sah / kedaluwarsa. */
function findSessionRow_(usersData, token) {
  try {
    const parts = String(token || '').split('.');
    if (parts.length !== 3) return -1;
    const issuedAt = Number(parts[1]);
    if (!issuedAt || new Date().getTime() - issuedAt > SESSION_MAX_AGE_MS) return -1;
    const secret = getSessionSecret_(false);
    if (!secret) return -1;
    const head = JSON.parse(Utilities.newBlob(Utilities.base64DecodeWebSafe(parts[0])).getDataAsString('UTF-8'));
    for (let i = 1; i < usersData.length; i++) {
      if (String(usersData[i][0]).trim() !== head[0]) continue;
      if (String(usersData[i][1]).trim().toLowerCase() !== head[1]) continue;
      if (signSession_(secret, head[0], head[1], parts[1], String(usersData[i][2]).trim()) === parts[2]) return i;
    }
  } catch (e) {}
  return -1;
}

/** Akun yang sedang login menurut SERVER. Identitas & role tidak pernah diambil dari kiriman browser. */
function getSessionUser_(ss, token) {
  if (!token) return null;
  const sheet = ss.getSheetByName('USERS');
  if (!sheet) return null;
  const data = sheet.getDataRange().getValues();
  const i = findSessionRow_(data, token);
  return i === -1 ? null : userRowToRecord_(data[i], i + 1);
}

function isAdminSession_(token) {
  const me = getSessionUser_(SpreadsheetApp.openById(SPREADSHEET_ID), token);
  return !!me && me.roleLower === 'admin';
}

function canViewDashboard_(me) {
  return ['admin', 'site manager', 'pic'].indexOf(me.roleLower) !== -1;
}

function sessionExpired_() {
  return {
    success: false,
    valid: false,
    userNotFound: true,
    message: 'Sesi Anda sudah tidak berlaku. Muat ulang halaman lalu login kembali.'
  };
}

/** Membuang karakter HTML dari teks isian pengguna agar tidak bisa menyisipkan script ke halaman admin. */
function cleanText_(v) {
  return String(v === undefined || v === null ? '' : v).replace(/[<>"`\\]/g, '').replace(/'/g, '’');
}

function cleanNumber_(v) {
  return (v === undefined || v === null || String(v).trim() === '' || isNaN(Number(v))) ? '' : Number(v);
}

// ================= AUTHENTICATION =================
function loginUser(username, password) {
  if (!String(username || '').trim() || !String(password || '').trim()) {
    return { success: false, message: 'Username dan Password wajib diisi.' };
  }
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const data = ss.getSheetByName('USERS').getDataRange().getValues();
  const settings = getWorkTimeSettings();
  
  for (let i = 1; i < data.length; i++) {
    if (String(data[i][1]).trim().toLowerCase() === String(username).trim().toLowerCase() && 
        String(data[i][2]).trim() === String(password).trim()) {
      return {
        success: true,
        settings: settings,
        user: {
          id: String(data[i][0]),
          username: String(data[i][1]),
          role: String(data[i][3]),
          nama: String(data[i][4]),
          status: String(data[i][5]),
          provinsi: String(data[i][6]),
          stasiun: String(data[i][7]),
          pic: String(data[i][8] || '').trim(),
          token: createSessionToken_(data[i])
        }
      };
    }
  }
  return { success: false, message: 'Username atau Password salah.' };
}

/**
 * Otomatis memverifikasi apakah akun pengguna masih ada dan aktif di Sheet USERS.
 * Dipanggil ketika web dibuka atau di-refresh agar jika admin menghapus akun,
 * sesi sales langsung terdeteksi tidak valid dan otomatis logout.
 */
function verifyUserSession(token) {
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const data = ss.getSheetByName('USERS').getDataRange().getValues();
  const i = findSessionRow_(data, token);
  if (i === -1) return sessionExpired_();
  return {
    valid: true,
    settings: getWorkTimeSettings(),
    user: {
      id: String(data[i][0]).trim(),
      username: String(data[i][1]),
      role: String(data[i][3]),
      nama: String(data[i][4]),
      status: String(data[i][5]),
      provinsi: String(data[i][6]),
      stasiun: String(data[i][7]),
      pic: String(data[i][8] || '').trim(),
      token: createSessionToken_(data[i]) // perpanjang masa berlaku
    }
  };
}

// ================= SALES ATTENDANCE LOGIC =================
function getSalesTodayStatus(token) {
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const absenSheet = ss.getSheetByName('ABSENSI');

  const me = getSessionUser_(ss, token);
  if (!me) return sessionExpired_();
  const username = me.username;
  const nama = me.nama;
  const tzInfo = getTimezoneByProvinsi_(me.provinsi);

  const data = absenSheet.getDataRange().getValues();
  const todayStr = Utilities.formatDate(new Date(), tzInfo.tz, 'yyyy-MM-dd');
  const nowTime  = Utilities.formatDate(new Date(), tzInfo.tz, 'HH:mm:ss');
  const settings = getWorkTimeSettings();

  let record = null;
  for (let i = data.length - 1; i >= 1; i--) {
    let rowDate = formatRowDate_(data[i][1]);
    let rowUname = String(data[i][2]).trim().toLowerCase();
    let rowNama = String(data[i][3]).trim().toLowerCase();
    if (rowDate === todayStr && rowUname === String(username).toLowerCase() && (!nama || rowNama === String(nama).toLowerCase())) {
      record = {
        idAbsen: String(data[i][0] || ''),
        tanggal: rowDate,
        jamIn: formatRowTime_(data[i][7]),
        statusIn: String(data[i][8] || ''),
        jamOut: formatRowTime_(data[i][12]),
        statusOut: String(data[i][13] || ''),
        stasiunIn: String(data[i][17] || ''),
        targetVisit: formatNumberOrBlank_(data[i][18]),
        visitKemanaIn: String(data[i][19] || ''),
        targetClosingHc: formatNumberOrBlank_(data[i][20]),
        stasiunOut: String(data[i][21] || ''),
        visitKemanaOut: String(data[i][22] || ''),
        aktualWo: formatNumberOrBlank_(data[i][23]),
        aktualHc: formatNumberOrBlank_(data[i][24]),
        pendingWo: formatNumberOrBlank_(data[i][25]),
        cidList: String(data[i][26] || '')
      };
      break;
    }
  }

  let history = [];
  for (let i = data.length - 1; i >= 1; i--) {
    let rowUname = String(data[i][2]).trim().toLowerCase();
    let rowNama = String(data[i][3]).trim().toLowerCase();
    if (rowUname === String(username).toLowerCase() && (!nama || rowNama === String(nama).toLowerCase())) {
      history.push({
        idAbsen: String(data[i][0] || ''),
        tanggal: formatRowDate_(data[i][1]),
        jamIn: formatRowTime_(data[i][7]),
        statusIn: String(data[i][8] || ''),
        koordinatIn: String(data[i][9] || ''),
        mapsIn: String(data[i][10] || ''),
        fotoIn: String(data[i][11] || ''),
        jamOut: formatRowTime_(data[i][12]),
        statusOut: String(data[i][13] || ''),
        koordinatOut: String(data[i][14] || ''),
        mapsOut: String(data[i][15] || ''),
        fotoOut: String(data[i][16] || ''),
        stasiunIn: String(data[i][17] || ''),
        targetVisit: formatNumberOrBlank_(data[i][18]),
        visitKemanaIn: String(data[i][19] || ''),
        targetClosingHc: formatNumberOrBlank_(data[i][20]),
        stasiunOut: String(data[i][21] || ''),
        visitKemanaOut: String(data[i][22] || ''),
        aktualWo: formatNumberOrBlank_(data[i][23]),
        aktualHc: formatNumberOrBlank_(data[i][24]),
        pendingWo: formatNumberOrBlank_(data[i][25]),
        cidList: String(data[i][26] || '')
      });
    }
  }

  return {
    serverDate: todayStr,
    serverTime: nowTime,
    timezoneLabel: tzInfo.label,
    settings: settings,
    todayRecord: record,
    history: history,
    stations: getStationsData_()
  };
}

function submitAttendance(payload) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);

    // Identitas diambil dari sesi server, bukan dari kiriman browser
    const me = getSessionUser_(ss, payload && payload.token);
    if (!me) return sessionExpired_();
    payload.username = me.username;
    payload.nama = me.nama;
    payload.status = me.status;
    payload.provinsi = me.provinsi;
    payload.stasiun = me.stasiun;
    payload.lat = cleanNumber_(payload.lat);
    payload.lng = cleanNumber_(payload.lng);

    const sheet = ss.getSheetByName('ABSENSI');
    const data = sheet.getDataRange().getValues();
    const settings = getWorkTimeSettings();
    
    // Gunakan Zona Waktu sesuai Provinsi Sales (WIB / WITA / WIT)
    const tzInfo = getTimezoneByProvinsi_(payload.provinsi);
    const now = new Date();
    const todayStr = Utilities.formatDate(now, tzInfo.tz, 'yyyy-MM-dd');
    const timeStr  = Utilities.formatDate(now, tzInfo.tz, 'HH:mm:ss');
    const hourNum  = parseInt(Utilities.formatDate(now, tzInfo.tz, 'HH'), 10);
    const minNum   = parseInt(Utilities.formatDate(now, tzInfo.tz, 'mm'), 10);
    const secNum   = parseInt(Utilities.formatDate(now, tzInfo.tz, 'ss'), 10);
    const nowTotalSeconds = (hourNum * 3600) + (minNum * 60) + secNum;

    const [maxInH, maxInM] = settings.maxClockIn.split(':').map(Number);
    const maxInSeconds = (maxInH * 3600) + ((maxInM || 0) * 60);

    const [minOutH, minOutM] = settings.minClockOut.split(':').map(Number);
    const minOutSeconds = (minOutH * 3600) + ((minOutM || 0) * 60);

    let existingRowIndex = -1;
    for (let i = data.length - 1; i >= 1; i--) {
      let rowDate = formatRowDate_(data[i][1]);
      let rowUname = String(data[i][2]).trim().toLowerCase();
      let rowNama = String(data[i][3]).trim().toLowerCase();
      if (rowDate === todayStr && rowUname === String(payload.username).toLowerCase() && (!payload.nama || rowNama === String(payload.nama).toLowerCase())) {
        existingRowIndex = i + 1;
        break;
      }
    }

    if (payload.type === 'IN' && existingRowIndex !== -1) {
      return { success: false, message: `Anda sudah melakukan Clock-In pada hari ini (${todayStr}).` };
    }

    if (payload.type === 'OUT') {
      if (existingRowIndex === -1) {
        return { success: false, message: `Ditolak! Anda belum melakukan Clock-In pada hari ini (${todayStr}).` };
      }
      const existingOut = sheet.getRange(existingRowIndex, 13).getValue();
      if (existingOut !== '') {
        return { success: false, message: 'Anda sudah melakukan Clock-Out hari ini.' };
      }
      if (nowTotalSeconds < minOutSeconds) {
        return { 
          success: false, 
          message: `Clock-Out belum bisa dilakukan. Minimal pukul ${settings.minClockOut} ${tzInfo.label} (Waktu lokal provinsi ${payload.provinsi} saat ini: ${timeStr} ${tzInfo.label}).` 
        };
      }
    }

    const photoUrl = savePhotoToDrive_(payload.imageBase64, payload.nama, todayStr, payload.type, timeStr);
    const mapsUrl  = `https://www.google.com/maps?q=${payload.lat},${payload.lng}`;
    const coordStr = `${payload.lat}, ${payload.lng}`;

    if (payload.type === 'IN') {
      const isLate = nowTotalSeconds > maxInSeconds;
      const statusIn = isLate ? 'Late' : 'On Time';
      const idAbsen = 'ABS-' + Utilities.formatDate(now, tzInfo.tz, 'yyyyMMddHHmmss');

      const stasiunInStr = cleanText_(Array.isArray(payload.stasiunIn)
        ? payload.stasiunIn.join(', ')
        : (payload.stasiunIn || payload.stasiun || ''));
      const targetVisit = cleanNumber_(payload.targetVisit);
      const visitKemanaIn = cleanText_(payload.visitKemanaIn);
      const targetClosingHc = cleanNumber_(payload.targetClosingHc);

      sheet.appendRow([
        idAbsen,
        "'" + todayStr,
        payload.username,
        payload.nama,
        payload.status,
        payload.provinsi,
        payload.stasiun,
        "'" + timeStr,
        statusIn,
        coordStr,
        mapsUrl,
        photoUrl,
        '', '', '', '', '', // Jam_Out, Status_Out, Koordinat_Out, Maps_Out, Foto_Out
        stasiunInStr,
        targetVisit,
        visitKemanaIn,
        targetClosingHc,
        '', '', '', '', '', '' // Stasiun_Out, Visit_Kemana_Out, Aktual_WO, Aktual_HC, Pending_WO, CID_List
      ]);

      return { 
        success: true, 
        idAbsen: idAbsen,
        message: `Clock-In berhasil pukul ${timeStr} ${tzInfo.label} (${statusIn}).` 
      };

    } else if (payload.type === 'OUT') {
      const statusOut = 'Completed';

      const stasiunOutStr = cleanText_(Array.isArray(payload.stasiunOut)
        ? payload.stasiunOut.join(', ')
        : (payload.stasiunOut || payload.stasiun || ''));
      const visitKemanaOut = cleanText_(payload.visitKemanaOut);
      const aktualWo = cleanNumber_(payload.aktualWo);
      const aktualHc = cleanNumber_(payload.aktualHc);
      const pendingWo = cleanNumber_(payload.pendingWo);
      const cidListStr = cleanText_(Array.isArray(payload.cidList)
        ? payload.cidList.filter(c => String(c).trim() !== '').join(', ')
        : payload.cidList);

      sheet.getRange(existingRowIndex, 13, 1, 5).setValues([[
        "'" + timeStr,
        statusOut,
        coordStr,
        mapsUrl,
        photoUrl
      ]]);

      sheet.getRange(existingRowIndex, 22, 1, 6).setValues([[
        stasiunOutStr,
        visitKemanaOut,
        aktualWo,
        aktualHc,
        pendingWo,
        cidListStr
      ]]);

      // Update status tracking GPS menjadi COMPLETED jika ada
      try {
        const targetIdAbsen = String(data[existingRowIndex - 1][0]);
        const trackSheet = ss.getSheetByName('GPS_TRACKS');
        if (trackSheet) {
          const tData = trackSheet.getDataRange().getValues();
          for (let t = 1; t < tData.length; t++) {
            if (String(tData[t][0]) === targetIdAbsen) {
              trackSheet.getRange(t + 1, 5).setValue('COMPLETED');
              break;
            }
          }
        }
      } catch (errTrack) {}

      return { 
        success: true, 
        message: `Clock-Out berhasil pukul ${timeStr} ${tzInfo.label}. Kehadiran hari ini lengkap!` 
      };
    }

  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

// ================= ABSEN MANUAL OLEH ADMIN (SALES TERKENDALA HP) =================
// Tidak menambah kolom: penanda manual + alasan disimpan di kolom Koordinat_In / Koordinat_Out
// dengan awalan "MANUAL", foto & link maps dikosongkan.
const MANUAL_PREFIX = 'MANUAL';

function adminManualAttendance(payload, token) {
  const lock = LockService.getScriptLock();
  lock.waitLock(15000);
  try {
    setupCheck_();
    const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
    const me = getSessionUser_(ss, token);
    if (!me || me.roleLower !== 'admin') {
      return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat menginput absen manual.' };
    }
    const p = payload || {};
    const type = p.type === 'OUT' ? 'OUT' : 'IN';
    const dateStr = String(p.tanggal || '').trim();
    const timeRaw = String(p.jam || '').trim();
    const alasan = String(p.alasan || '').trim().slice(0, 200);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return { success: false, message: 'Tanggal wajib diisi.' };
    if (!/^\d{2}:\d{2}(:\d{2})?$/.test(timeRaw)) return { success: false, message: 'Jam wajib diisi (format HH:MM).' };
    if (alasan.length < 3) return { success: false, message: 'Alasan input manual wajib diisi.' };
    const timeStr = timeRaw.length === 5 ? timeRaw + ':00' : timeRaw;

    const sales = getUserRecord_(ss, p.username, p.userId);
    if (!sales || sales.roleLower !== 'sales') return { success: false, message: 'Akun sales tidak ditemukan.' };

    const todayStr = Utilities.formatDate(new Date(), getTimezoneByProvinsi_(sales.provinsi).tz, 'yyyy-MM-dd');
    if (dateStr > todayStr) return { success: false, message: 'Tidak bisa input absen untuk tanggal yang belum terjadi.' };

    const sheet = ss.getSheetByName('ABSENSI');
    const data = sheet.getDataRange().getValues();
    const un = sales.username.toLowerCase();
    const nm = sales.nama.toLowerCase();
    let rowIdx = -1;
    for (let i = data.length - 1; i >= 1; i--) {
      if (formatRowDate_(data[i][1]) === dateStr &&
          String(data[i][2]).trim().toLowerCase() === un &&
          String(data[i][3]).trim().toLowerCase() === nm) { rowIdx = i + 1; break; }
    }
    const mark = `${MANUAL_PREFIX} oleh Admin ${me.nama} (${nowJakarta_()}): ${alasan}`;
    const num = v => (v !== undefined && v !== null && String(v).trim() !== '' && !isNaN(Number(v))) ? Number(v) : '';
    const settings = getWorkTimeSettings();

    if (type === 'IN') {
      if (rowIdx !== -1) return { success: false, message: `${sales.nama} sudah memiliki data Clock-In pada ${dateStr}.` };
      const [h, m] = timeStr.split(':').map(Number);
      const [mh, mm] = settings.maxClockIn.split(':').map(Number);
      const statusIn = (h * 60 + m) > (mh * 60 + (mm || 0)) ? 'Late' : 'On Time';
      const stasiunIn = String(p.stasiun || sales.stasiun || '').trim();
      const idAbsen = 'ABS-' + dateStr.replace(/-/g, '') + timeStr.replace(/:/g, '') + 'M';
      sheet.appendRow([
        idAbsen, "'" + dateStr, sales.username, sales.nama, sales.status, sales.provinsi, sales.stasiun,
        "'" + timeStr, statusIn, mark, '', '',
        '', '', '', '', '',
        stasiunIn, num(p.targetVisit), String(p.visitKemana || '').trim(), num(p.targetClosingHc),
        '', '', '', '', '', ''
      ]);
      return { success: true, message: `Clock-In manual ${sales.nama} tersimpan: ${dateStr} ${timeStr.slice(0, 5)} (${statusIn === 'Late' ? 'Terlambat' : 'Tepat Waktu'}).` };
    }

    // CLOCK-OUT
    if (rowIdx === -1) return { success: false, message: `${sales.nama} belum Clock-In pada ${dateStr}. Input Clock-In manual terlebih dahulu.` };
    const existingOut = formatRowTime_(data[rowIdx - 1][12]);
    if (existingOut) return { success: false, message: `${sales.nama} sudah Clock-Out pada ${dateStr} pukul ${existingOut}.` };
    const jamIn = formatRowTime_(data[rowIdx - 1][7]);
    if (jamIn && timeStr <= jamIn) return { success: false, message: `Jam Clock-Out harus setelah jam Clock-In (${jamIn}).` };
    const cids = String(p.cidList || '').split(/[,\n]/).map(c => c.trim()).filter(Boolean).join(', ');
    sheet.getRange(rowIdx, 13, 1, 5).setValues([["'" + timeStr, 'Completed', mark, '', '']]);
    sheet.getRange(rowIdx, 22, 1, 6).setValues([[
      String(p.stasiun || data[rowIdx - 1][17] || '').trim(),
      String(p.visitKemana || '').trim(),
      num(p.aktualWo), num(p.aktualHc), num(p.pendingWo), cids
    ]]);
    try {
      const idAbsen = String(data[rowIdx - 1][0]);
      const trackSheet = ss.getSheetByName('GPS_TRACKS');
      if (trackSheet) {
        const tData = trackSheet.getDataRange().getValues();
        for (let t = 1; t < tData.length; t++) {
          if (String(tData[t][0]) === idAbsen) { trackSheet.getRange(t + 1, 5).setValue('COMPLETED'); break; }
        }
      }
    } catch (e) {}
    return { success: true, message: `Clock-Out manual ${sales.nama} tersimpan: ${dateStr} ${timeStr.slice(0, 5)} • HC ${num(p.aktualHc) === '' ? 0 : num(p.aktualHc)}.` };
  } catch (err) {
    return { success: false, message: 'Kesalahan sistem: ' + err.toString() };
  } finally {
    lock.releaseLock();
  }
}

function savePhotoToDrive_(base64Data, salesName, dateStr, type, timeStr) {
  let mainFolder;
  try {
    mainFolder = DriveApp.getFolderById(MAIN_FOLDER_ID);
    mainFolder.getFoldersByName(salesName);
  } catch (err) {
    const fallbackFolders = DriveApp.getFoldersByName('STARLITE_FOTO_ABSENSI');
    mainFolder = fallbackFolders.hasNext() ? fallbackFolders.next() : DriveApp.createFolder('STARLITE_FOTO_ABSENSI');
  }
  
  let userFolder;
  try {
    const userFolders = mainFolder.getFoldersByName(salesName);
    userFolder = userFolders.hasNext() ? userFolders.next() : mainFolder.createFolder(salesName);
  } catch (err) {
    const fallbackFolders = DriveApp.getFoldersByName('STARLITE_FOTO_ABSENSI');
    mainFolder = fallbackFolders.hasNext() ? fallbackFolders.next() : DriveApp.createFolder('STARLITE_FOTO_ABSENSI');
    const userFolders = mainFolder.getFoldersByName(salesName);
    userFolder = userFolders.hasNext() ? userFolders.next() : mainFolder.createFolder(salesName);
  }

  const dateFolders = userFolder.getFoldersByName(dateStr);
  const dateFolder = dateFolders.hasNext() ? dateFolders.next() : userFolder.createFolder(dateStr);

  const splitBase64 = base64Data.split(',');
  const contentType = splitBase64[0].match(/:(.*?);/)[1];
  const byteCharacters = Utilities.base64Decode(splitBase64[1]);
  const cleanTime = timeStr.replace(/:/g, '-');
  const fileName = `CLOCK_${type}_${salesName}_${cleanTime}.jpg`;
  const blob = Utilities.newBlob(byteCharacters, contentType, fileName);
  
  const file = dateFolder.createFile(blob);
  try {
    file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
  } catch (e) {}
  
  return file.getUrl();
}

// Helper untuk mengekstrak File ID dari URL Google Drive dan memindahkannya ke Trash (Sampah)
function trashDriveFileByUrl_(fileUrl) {
  if (!fileUrl) return false;
  try {
    const match = String(fileUrl).match(/[-\w]{25,}/);
    if (match && match[0]) {
      DriveApp.getFileById(match[0]).setTrashed(true);
      return true;
    }
  } catch (e) {
    // Abaikan jika file sudah terhapus sebelumnya
  }
  return false;
}

// Helper untuk menghapus seluruh Folder milik Sales di Google Drive
function trashSalesFolderInDrive_(salesName) {
  if (!salesName) return 0;
  let count = 0;

  // 1. Cek di dalam MAIN_FOLDER_ID
  try {
    const mainFolder = DriveApp.getFolderById(MAIN_FOLDER_ID);
    const subFolders = mainFolder.getFoldersByName(salesName);
    while (subFolders.hasNext()) {
      subFolders.next().setTrashed(true);
      count++;
    }
  } catch (e) {}

  // 2. Cek juga di dalam folder fallback STARLITE_FOTO_ABSENSI jika ada
  try {
    const fbIter = DriveApp.getFoldersByName('STARLITE_FOTO_ABSENSI');
    while (fbIter.hasNext()) {
      const fbFolder = fbIter.next();
      const userFolders = fbFolder.getFoldersByName(salesName);
      while (userFolders.hasNext()) {
        userFolders.next().setTrashed(true);
        count++;
      }
    }
  } catch (e) {}

  return count;
}

// ================= ADMIN CRUD & DASHBOARD LOGIC =================
function getAdminDashboardData(filterDate, token) {
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const userSheet = ss.getSheetByName('USERS');
  const absenSheet = ss.getSheetByName('ABSENSI');
  const settings = getWorkTimeSettings();

  // Jika yang membuka adalah akun PIC, seluruh data dibatasi hanya untuk sales di bawah PIC tersebut
  const viewer = getSessionUser_(ss, token);
  if (!viewer) return sessionExpired_();
  if (!canViewDashboard_(viewer)) return { success: false, message: 'Akses Ditolak: Akun Anda tidak memiliki akses dashboard.' };
  const viewerRole = viewer.role;
  const scopePicName = viewer.roleLower === 'pic' ? (viewer.picName || '-') : '';
  
  const todayStr = filterDate || Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd');
  
  const usersData = userSheet.getDataRange().getValues();
  const absenData = absenSheet.getDataRange().getValues();

  const trackSheet = ss.getSheetByName('GPS_TRACKS');
  const trackMap = {};
  if (trackSheet) {
    const tData = trackSheet.getDataRange().getValues();
    for (let t = 1; t < tData.length; t++) {
      const tId = String(tData[t][0]).trim();
      const tUname = String(tData[t][2]).trim().toLowerCase();
      const tTgl = formatRowDate_(tData[t][1]);
      const statusKon = String(tData[t][4] || '');
      const dist = Number(tData[t][7] || 0);
      const ptsCount = Number(tData[t][6] || 0);
      const tObj = { statusKoneksi: statusKon, totalJarakKm: dist, totalTitik: ptsCount };
      if (tId) trackMap[tId] = tObj;
      trackMap[tUname + '_' + tTgl] = tObj;
    }
  }

  let usersList = [];
  let salesOnlyList = [];
  let validUsernamesSet = {};
  const userPicMap = {};
  const userRoleMap = {};

  for (let i = 1; i < usersData.length; i++) {
    if (!usersData[i][0]) continue;
    let uname = String(usersData[i][1]).trim();
    let role = String(usersData[i][3]).trim();
    let pic = String(usersData[i][8] || '').trim();
    let u = {
      id: String(usersData[i][0]),
      username: uname,
      role: role,
      nama: String(usersData[i][4]).trim(),
      status: String(usersData[i][5]).trim(),
      provinsi: String(usersData[i][6]).trim(),
      stasiun: String(usersData[i][7]).trim(),
      pic: pic,
      tanggalMasuk: formatRowDate_(usersData[i][9])
    };
    if (scopePicName && !(role.toLowerCase() === 'sales' && picMatches_(pic, scopePicName))) continue;
    usersList.push(u);
    validUsernamesSet[uname.toLowerCase()] = true;
    const uKey = uname.toLowerCase() + '|' + u.nama.toLowerCase();
    userPicMap[uKey] = pic;
    if (!userPicMap[uname.toLowerCase()]) userPicMap[uname.toLowerCase()] = pic;
    userRoleMap[uKey] = role;
    if (!userRoleMap[uname.toLowerCase()]) userRoleMap[uname.toLowerCase()] = role;

    if (role.toLowerCase() === 'sales') {
      salesOnlyList.push(u);
    }
  }

  let allLogs = [];
  let todayLogs = [];

  for (let i = absenData.length - 1; i >= 1; i--) {
    if (!absenData[i][0]) continue;
    let unameKey = String(absenData[i][2]).toLowerCase();
    
    if (!validUsernamesSet[unameKey]) continue;

    let rowDate = formatRowDate_(absenData[i][1]);
    let jamInStr = formatRowTime_(absenData[i][7]);
    let jamOutStr = formatRowTime_(absenData[i][12]);
    const uCompKey = unameKey + '|' + String(absenData[i][3]).toLowerCase().trim();
    const logPic = userPicMap[uCompKey] || userPicMap[unameKey] || '-';
    const logRole = userRoleMap[uCompKey] || userRoleMap[unameKey] || 'Sales';

    let logItem = {
      id: String(absenData[i][0]),
      tanggal: rowDate,
      username: String(absenData[i][2]),
      nama: String(absenData[i][3]),
      statusSales: String(absenData[i][4]),
      provinsi: String(absenData[i][5]),
      stasiun: String(absenData[i][6]),
      pic: logPic,
      role: logRole,
      jamIn: jamInStr,
      statusIn: String(absenData[i][8] || ''),
      koordinatIn: String(absenData[i][9] || ''),
      mapsIn: String(absenData[i][10] || ''),
      fotoIn: String(absenData[i][11] || ''),
      jamOut: jamOutStr,
      statusOut: jamOutStr ? 'Completed' : 'Belum Clock-Out',
      koordinatOut: String(absenData[i][14] || ''),
      mapsOut: String(absenData[i][15] || ''),
      fotoOut: String(absenData[i][16] || ''),
      stasiunIn: String(absenData[i][17] || ''),
      targetVisit: formatNumberOrBlank_(absenData[i][18]),
      visitKemanaIn: String(absenData[i][19] || ''),
      targetClosingHc: formatNumberOrBlank_(absenData[i][20]),
      stasiunOut: String(absenData[i][21] || ''),
      visitKemanaOut: String(absenData[i][22] || ''),
      aktualWo: formatNumberOrBlank_(absenData[i][23]),
      aktualHc: formatNumberOrBlank_(absenData[i][24]),
      pendingWo: formatNumberOrBlank_(absenData[i][25]),
      cidList: String(absenData[i][26] || '')
    };

    const tInfo = trackMap[logItem.id] || trackMap[unameKey + '_' + rowDate] || null;
    logItem.trackingStatus = tInfo ? tInfo.statusKoneksi : (jamOutStr ? 'COMPLETED' : (jamInStr ? 'CONNECTED' : 'NO_DATA'));
    logItem.totalJarakKm = tInfo ? tInfo.totalJarakKm : 0;
    logItem.totalTitik = tInfo ? tInfo.totalTitik : 0;

    allLogs.push(logItem);
    if (rowDate === todayStr) {
      todayLogs.push(logItem);
    }
  }

  // Evaluasi kehadiran per individu sales hari ini menggunakan composite key (username + nama)
  const attendedSalesSet = new Set(todayLogs.map(l => (String(l.username || '').trim().toLowerCase() + '|' + String(l.nama || '').trim().toLowerCase())));
  const belumAbsenList = salesOnlyList.filter(s => !attendedSalesSet.has(s.username.toLowerCase() + '|' + s.nama.toLowerCase()));
  const stationsList = getStationsData_();

  // Data izin (dibatasi per PIC jika viewer adalah PIC)
  const salesPicMap = buildSalesPicMap_(ss);
  let izinList = readIzinRows_(ss);
  if (scopePicName) {
    izinList = izinList.filter(z => izinVisibleToPic_(z, scopePicName, salesPicMap));
  }
  izinList.forEach(z => {
    const k = z.username.toLowerCase() + '|' + z.nama.toLowerCase();
    const cur = salesPicMap[k] !== undefined ? salesPicMap[k] : salesPicMap[z.username.toLowerCase()];
    z.currentPic = (cur !== undefined && cur !== '') ? cur : z.pic;
  });

  return {
    selectedDate: todayStr,
    settings: settings,
    users: usersList,
    salesOnly: salesOnlyList,
    todayLogs: todayLogs,
    allLogs: allLogs,
    belumAbsen: belumAbsenList,
    stations: stationsList,
    izin: izinList,
    viewer: { role: viewerRole, picName: scopePicName }
  };
}

// ================= GPS TRACKING (LIVE ROUTE RECORDING) =================
function calculateTotalDistanceKm_(pts) {
  if (!pts || pts.length < 2) return 0;
  let totalKm = 0;
  let lastLat = null, lastLng = null;
  for (let i = 0; i < pts.length; i++) {
    const p = pts[i];
    if (p && typeof p.lat === 'number' && typeof p.lng === 'number') {
      if (lastLat !== null && lastLng !== null) {
        const dLat = (p.lat - lastLat) * Math.PI / 180;
        const dLon = (p.lng - lastLng) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lastLat * Math.PI / 180) * Math.cos(p.lat * Math.PI / 180) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        const d = 6371 * c; // KM
        if (d < 50) { // filter GPS anomaly teleport (> 50 km jumping)
          totalKm += d;
        }
      }
      lastLat = p.lat;
      lastLng = p.lng;
    }
  }
  return Math.round(totalKm * 100) / 100;
}

function syncGpsTracking(payload) {
  if (!payload || !payload.idAbsen) {
    return { success: false, message: 'ID Absen tidak valid' };
  }
  setupCheck_();
  setupGpsTracksSheet_();

  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const me = getSessionUser_(ss, payload.token);
  if (!me) return sessionExpired_();
  const trackSheet = ss.getSheetByName('GPS_TRACKS');
  const data = trackSheet.getDataRange().getValues();

  const idAbsen = cleanText_(payload.idAbsen).trim();
  const tanggal = cleanText_(payload.tanggal).trim();
  const username = me.username;
  const nama = me.nama;
  const statusKoneksi = cleanText_(payload.statusKoneksi || 'CONNECTED');
  const newPoints = (Array.isArray(payload.points) ? payload.points : []).filter(Boolean).map(p => ({
    type: cleanText_(p.type),
    lat: Number(p.lat) || 0,
    lng: Number(p.lng) || 0,
    time: cleanText_(p.time),
    acc: Number(p.acc) || 0,
    note: cleanText_(p.note)
  }));
  const nowStr = Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss');

  let existingRowIndex = -1;
  let existingWaypoints = [];

  for (let i = 1; i < data.length; i++) {
    if (String(data[i][0]).trim() === idAbsen &&
        String(data[i][2]).trim().toLowerCase() === username.toLowerCase()) {
      existingRowIndex = i + 1;
      try {
        existingWaypoints = JSON.parse(String(data[i][8] || '[]'));
      } catch (e) {
        existingWaypoints = [];
      }
      break;
    }
  }

  let mergedWaypoints = existingWaypoints.slice();
  if (newPoints.length > 0) {
    for (let p of newPoints) {
      const last = mergedWaypoints[mergedWaypoints.length - 1];
      if (!last || last.time !== p.time || p.type === 'DISCONNECTED' || p.type === 'RECONNECTED' || p.type === 'CLOCK_OUT') {
        mergedWaypoints.push(p);
      }
    }
  }

  const totalDistKm = calculateTotalDistanceKm_(mergedWaypoints);
  const pointsJson = JSON.stringify(mergedWaypoints);

  if (existingRowIndex > 0) {
    trackSheet.getRange(existingRowIndex, 5, 1, 5).setValues([[
      statusKoneksi,
      nowStr,
      mergedWaypoints.length,
      totalDistKm,
      pointsJson
    ]]);
  } else {
    trackSheet.appendRow([
      idAbsen,
      tanggal,
      username,
      nama,
      statusKoneksi,
      nowStr,
      mergedWaypoints.length,
      totalDistKm,
      pointsJson
    ]);
  }

  return {
    success: true,
    totalTitik: mergedWaypoints.length,
    totalJarakKm: totalDistKm,
    statusKoneksi: statusKoneksi
  };
}

function getGpsTrackingData(idAbsen, username, tanggal, token) {
  setupCheck_();
  setupGpsTracksSheet_();

  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const viewer = getSessionUser_(ss, token);
  if (!viewer) return sessionExpired_();
  const trackSheet = ss.getSheetByName('GPS_TRACKS');
  const absenSheet = ss.getSheetByName('ABSENSI');

  let trackRecord = null;
  const trackData = trackSheet.getDataRange().getValues();
  for (let i = 1; i < trackData.length; i++) {
    const rowId = String(trackData[i][0]).trim();
    const rowUname = String(trackData[i][2]).trim().toLowerCase();
    const rowTgl = formatRowDate_(trackData[i][1]);

    if ((idAbsen && rowId === String(idAbsen).trim()) || 
        (username && tanggal && rowUname === String(username).toLowerCase() && rowTgl === String(tanggal))) {
      let pts = [];
      try {
        pts = JSON.parse(String(trackData[i][8] || '[]'));
      } catch (e) {
        pts = [];
      }
      trackRecord = {
        idAbsen: rowId,
        tanggal: rowTgl,
        username: String(trackData[i][2]),
        nama: String(trackData[i][3]),
        statusKoneksi: String(trackData[i][4] || 'CONNECTED'),
        lastSync: String(trackData[i][5] || ''),
        totalTitik: Number(trackData[i][6] || pts.length),
        totalJarakKm: Number(trackData[i][7] || 0),
        waypoints: pts
      };
      break;
    }
  }

  let absenDetail = null;
  const absenData = absenSheet.getDataRange().getValues();
  for (let j = 1; j < absenData.length; j++) {
    const aId = String(absenData[j][0]).trim();
    const aUname = String(absenData[j][2]).trim().toLowerCase();
    const aTgl = formatRowDate_(absenData[j][1]);

    if ((idAbsen && aId === String(idAbsen).trim()) ||
        (username && tanggal && aUname === String(username).toLowerCase() && aTgl === String(tanggal))) {
      absenDetail = {
        idAbsen: aId,
        tanggal: aTgl,
        username: String(absenData[j][2]),
        nama: String(absenData[j][3]),
        statusSales: String(absenData[j][4]),
        provinsi: String(absenData[j][5]),
        stasiun: String(absenData[j][6]),
        jamIn: formatRowTime_(absenData[j][7]),
        statusIn: String(absenData[j][8] || ''),
        koordinatIn: String(absenData[j][9] || ''),
        mapsIn: String(absenData[j][10] || ''),
        fotoIn: String(absenData[j][11] || ''),
        jamOut: formatRowTime_(absenData[j][12]),
        statusOut: String(absenData[j][13] || ''),
        koordinatOut: String(absenData[j][14] || ''),
        mapsOut: String(absenData[j][15] || ''),
        fotoOut: String(absenData[j][16] || ''),
        stasiunIn: String(absenData[j][17] || ''),
        targetVisit: formatNumberOrBlank_(absenData[j][18]),
        visitKemanaIn: String(absenData[j][19] || ''),
        targetClosingHc: formatNumberOrBlank_(absenData[j][20]),
        stasiunOut: String(absenData[j][21] || ''),
        visitKemanaOut: String(absenData[j][22] || ''),
        aktualWo: formatNumberOrBlank_(absenData[j][23]),
        aktualHc: formatNumberOrBlank_(absenData[j][24]),
        pendingWo: formatNumberOrBlank_(absenData[j][25]),
        cidList: String(absenData[j][26] || '')
      };
      break;
    }
  }

  // Graceful fallback synthesis jika data belum punya log titik rute terinci
  if (!trackRecord && absenDetail) {
    let syntheticPts = [];
    if (absenDetail.koordinatIn && absenDetail.koordinatIn.includes(',')) {
      const parts = absenDetail.koordinatIn.split(',').map(s => parseFloat(s.trim()));
      if (!isNaN(parts[0]) && !isNaN(parts[1])) {
        syntheticPts.push({
          type: 'CLOCK_IN',
          lat: parts[0],
          lng: parts[1],
          time: absenDetail.jamIn || '08:00',
          acc: 15,
          note: 'Titik Clock-In'
        });
      }
    }
    if (absenDetail.koordinatOut && absenDetail.koordinatOut.includes(',')) {
      const parts = absenDetail.koordinatOut.split(',').map(s => parseFloat(s.trim()));
      if (!isNaN(parts[0]) && !isNaN(parts[1])) {
        syntheticPts.push({
          type: 'CLOCK_OUT',
          lat: parts[0],
          lng: parts[1],
          time: absenDetail.jamOut || '18:00',
          acc: 15,
          note: 'Titik Clock-Out'
        });
      }
    }
    trackRecord = {
      idAbsen: absenDetail.idAbsen,
      tanggal: absenDetail.tanggal,
      username: absenDetail.username,
      nama: absenDetail.nama,
      statusKoneksi: absenDetail.jamOut ? 'COMPLETED' : 'CONNECTED',
      lastSync: absenDetail.jamOut ? absenDetail.jamOut : absenDetail.jamIn,
      totalTitik: syntheticPts.length,
      totalJarakKm: calculateTotalDistanceKm_(syntheticPts),
      waypoints: syntheticPts
    };
  }

  // Admin & Site Manager: semua. PIC: hanya timnya. Lainnya: hanya miliknya sendiri.
  if (viewer.roleLower !== 'admin' && viewer.roleLower !== 'site manager') {
    const picMap = viewer.roleLower === 'pic' ? buildSalesPicMap_(ss) : {};
    const allowed = [trackRecord, absenDetail].filter(Boolean).every(r => {
      const un = r.username.trim().toLowerCase();
      const nm = r.nama.trim().toLowerCase();
      if (viewer.roleLower === 'pic') {
        const p = picMap[un + '|' + nm] !== undefined ? picMap[un + '|' + nm] : picMap[un];
        return picMatches_(p, viewer.picName);
      }
      return un === viewer.username.toLowerCase() && nm === viewer.nama.toLowerCase();
    });
    if (!allowed) return { success: false, message: 'Akses Ditolak: Data rute ini di luar akses Anda.' };
  }

  return {
    success: true,
    tracking: trackRecord,
    absenDetail: absenDetail
  };
}

function getAllSalesTrackingData(dateStr, token) {
  setupCheck_();
  setupGpsTracksSheet_();

  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const viewer = getSessionUser_(ss, token);
  if (!viewer) return sessionExpired_();
  if (!canViewDashboard_(viewer)) return { success: false, message: 'Akses Ditolak: Akun Anda tidak memiliki akses peta tim.' };
  const scopePicName = viewer.roleLower === 'pic' ? (viewer.picName || '-') : '';
  const trackSheet = ss.getSheetByName('GPS_TRACKS');
  const absenSheet = ss.getSheetByName('ABSENSI');
  const userSheet = ss.getSheetByName('USERS');

  const todayStr = dateStr || Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd');

  const trackData = trackSheet ? trackSheet.getDataRange().getValues() : [];
  const absenData = absenSheet.getDataRange().getValues();
  const uData = userSheet ? userSheet.getDataRange().getValues() : [];
  const uPicMap = {};
  for (let u = 1; u < uData.length; u++) {
    const un = String(uData[u][1]).trim().toLowerCase();
    const nm = String(uData[u][4]).trim().toLowerCase();
    const p = String(uData[u][8] || '').trim();
    uPicMap[un + '|' + nm] = p;
    if (!uPicMap[un]) uPicMap[un] = p;
  }

  // Kumpulkan seluruh data absen hari ini
  const todayAbsenList = [];
  const absenMapById = {};
  const absenMapByUserKey = {};

  for (let j = 1; j < absenData.length; j++) {
    const aId = String(absenData[j][0]).trim();
    const aTgl = formatRowDate_(absenData[j][1]);
    const aUname = String(absenData[j][2]).trim().toLowerCase();
    const aNama = String(absenData[j][3]).trim().toLowerCase();

    if (aTgl === todayStr && aId) {
      const aObj = {
        idAbsen: aId,
        tanggal: aTgl,
        username: String(absenData[j][2]),
        nama: String(absenData[j][3]),
        statusSales: String(absenData[j][4]),
        provinsi: String(absenData[j][5]),
        stasiun: String(absenData[j][6]),
        jamIn: formatRowTime_(absenData[j][7]),
        statusIn: String(absenData[j][8] || ''),
        koordinatIn: String(absenData[j][9] || ''),
        fotoIn: String(absenData[j][11] || ''),
        jamOut: formatRowTime_(absenData[j][12]),
        statusOut: String(absenData[j][13] || ''),
        koordinatOut: String(absenData[j][14] || ''),
        fotoOut: String(absenData[j][16] || ''),
        stasiunIn: String(absenData[j][17] || ''),
        targetVisit: formatNumberOrBlank_(absenData[j][18]),
        visitKemanaIn: String(absenData[j][19] || ''),
        targetClosingHc: formatNumberOrBlank_(absenData[j][20]),
        stasiunOut: String(absenData[j][21] || ''),
        visitKemanaOut: String(absenData[j][22] || ''),
        aktualWo: formatNumberOrBlank_(absenData[j][23]),
        aktualHc: formatNumberOrBlank_(absenData[j][24]),
        pendingWo: formatNumberOrBlank_(absenData[j][25])
      };
      todayAbsenList.push(aObj);
      absenMapById[aId] = aObj;
      absenMapByUserKey[aUname + '|' + aNama] = aObj;
      if (!absenMapByUserKey[aUname]) absenMapByUserKey[aUname] = aObj;
    }
  }

  const salesTracks = [];
  const trackedUserKeys = {};

  for (let i = 1; i < trackData.length; i++) {
    const rowTgl = formatRowDate_(trackData[i][1]);
    if (rowTgl === todayStr) {
      const rId = String(trackData[i][0]).trim();
      const rUname = String(trackData[i][2]).trim().toLowerCase();
      const rNama = String(trackData[i][3]).trim().toLowerCase();
      const userKey = rUname + '|' + rNama;
      let pts = [];
      try {
        pts = JSON.parse(String(trackData[i][8] || '[]'));
      } catch (e) {
        pts = [];
      }

      const absenInfo = absenMapById[rId] || absenMapByUserKey[userKey] || absenMapByUserKey[rUname] || {};
      trackedUserKeys[userKey] = true;
      if (rId) trackedUserKeys[rId] = true;

      // Graceful fallback jika pts kosong di GPS_TRACKS namun absen memiliki koordinat
      if (pts.length === 0) {
        if (absenInfo.koordinatIn && absenInfo.koordinatIn.includes(',')) {
          const parts = absenInfo.koordinatIn.split(',').map(s => parseFloat(s.trim()));
          if (!isNaN(parts[0]) && !isNaN(parts[1])) {
            pts.push({ type: 'CLOCK_IN', lat: parts[0], lng: parts[1], time: absenInfo.jamIn || '08:00', acc: 15, note: 'Titik Clock-In' });
          }
        }
        if (absenInfo.koordinatOut && absenInfo.koordinatOut.includes(',')) {
          const parts = absenInfo.koordinatOut.split(',').map(s => parseFloat(s.trim()));
          if (!isNaN(parts[0]) && !isNaN(parts[1])) {
            pts.push({ type: 'CLOCK_OUT', lat: parts[0], lng: parts[1], time: absenInfo.jamOut || '18:00', acc: 15, note: 'Titik Clock-Out' });
          }
        }
      }

      salesTracks.push({
        idAbsen: rId,
        tanggal: rowTgl,
        username: String(trackData[i][2]),
        nama: String(trackData[i][3]) || absenInfo.nama || rUname,
        pic: uPicMap[rUname + '|' + rNama] || uPicMap[rUname] || absenInfo.pic || '-',
        statusKoneksi: String(trackData[i][4] || (absenInfo.jamOut ? 'COMPLETED' : 'CONNECTED')),
        lastSync: String(trackData[i][5] || ''),
        totalTitik: Number(trackData[i][6] || pts.length),
        totalJarakKm: Number(trackData[i][7] || calculateTotalDistanceKm_(pts)),
        waypoints: pts,
        absen: absenInfo
      });
    }
  }

  // Graceful synthesis untuk seluruh data absen hari ini yang belum tercatat di GPS_TRACKS
  todayAbsenList.forEach(a => {
    const uKey = a.username.toLowerCase() + '|' + a.nama.toLowerCase();
    if (!trackedUserKeys[uKey] && (!a.idAbsen || !trackedUserKeys[a.idAbsen])) {
      trackedUserKeys[uKey] = true;
      if (a.idAbsen) trackedUserKeys[a.idAbsen] = true;

      let synPts = [];
      if (a.koordinatIn && a.koordinatIn.includes(',')) {
        const parts = a.koordinatIn.split(',').map(s => parseFloat(s.trim()));
        if (!isNaN(parts[0]) && !isNaN(parts[1])) {
          synPts.push({ type: 'CLOCK_IN', lat: parts[0], lng: parts[1], time: a.jamIn || '08:00', acc: 15, note: 'Titik Clock-In' });
        }
      }
      if (a.koordinatOut && a.koordinatOut.includes(',')) {
        const parts = a.koordinatOut.split(',').map(s => parseFloat(s.trim()));
        if (!isNaN(parts[0]) && !isNaN(parts[1])) {
          synPts.push({ type: 'CLOCK_OUT', lat: parts[0], lng: parts[1], time: a.jamOut || '18:00', acc: 15, note: 'Titik Clock-Out' });
        }
      }
      salesTracks.push({
        idAbsen: a.idAbsen,
        tanggal: a.tanggal,
        username: a.username,
        nama: a.nama,
        pic: uPicMap[a.username.toLowerCase() + '|' + a.nama.toLowerCase()] || uPicMap[a.username.toLowerCase()] || a.pic || '-',
        statusKoneksi: a.jamOut ? 'COMPLETED' : 'CONNECTED',
        lastSync: a.jamOut || a.jamIn,
        totalTitik: synPts.length,
        totalJarakKm: calculateTotalDistanceKm_(synPts),
        waypoints: synPts,
        absen: a
      });
    }
  });

  return {
    success: true,
    date: todayStr,
    tracks: scopePicName ? salesTracks.filter(t => picMatches_(t.pic, scopePicName)) : salesTracks
  };
}

function getStationsData() {
  setupCheck_();
  return getStationsData_();
}

function getStationsData_() {
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const stasiunSheet = ss.getSheetByName('STASIUN');
  if (!stasiunSheet) return [];
  const stData = stasiunSheet.getDataRange().getValues();
  let stationsList = [];
  for (let s = 1; s < stData.length; s++) {
    if (!stData[s][0]) continue;
    stationsList.push({
      id: String(stData[s][0]),
      kota: String(stData[s][1]),
      namaStasiun: String(stData[s][2]),
      updatedAt: stData[s][3] ? formatRowDate_(stData[s][3]) : ''
    });
  }
  return stationsList;
}

function saveStationAdmin(stationObj, token) {
  if (!isAdminSession_(token)) {
    return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat mengelola database stasiun.' };
  }
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('STASIUN');
  if (!sheet) {
    return { success: false, message: 'Sheet STASIUN tidak ditemukan.' };
  }

  const kota = String(stationObj.kota || '').trim();
  const namaStasiun = String(stationObj.namaStasiun || '').trim();
  if (!kota || !namaStasiun) {
    return { success: false, message: 'Kota dan Nama Stasiun wajib diisi.' };
  }

  const data = sheet.getDataRange().getValues();
  const nowStr = Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd HH:mm:ss');

  if (stationObj.id) {
    for (let i = 1; i < data.length; i++) {
      if (String(data[i][0]) === String(stationObj.id)) {
        sheet.getRange(i + 1, 2, 1, 3).setValues([[kota, namaStasiun, nowStr]]);
        return { 
          success: true, 
          message: `Data stasiun "${namaStasiun}" berhasil diperbarui.`,
          stations: getStationsData_()
        };
      }
    }
    return { success: false, message: 'Data stasiun tidak ditemukan.' };
  } else {
    for (let i = 1; i < data.length; i++) {
      if (String(data[i][2]).toLowerCase().trim() === namaStasiun.toLowerCase()) {
        return { success: false, message: `Stasiun "${namaStasiun}" sudah ada di database.` };
      }
    }
    const newId = 'STN-' + Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyMMddHHmmss');
    sheet.appendRow([newId, kota, namaStasiun, nowStr]);
    return { 
      success: true, 
      message: `Stasiun "${namaStasiun}" (${kota}) berhasil ditambahkan.`,
      stations: getStationsData_()
    };
  }
}

function deleteStationAdmin(stationId, token) {
  if (!isAdminSession_(token)) {
    return { success: false, message: 'Akses Ditolak: Hanya Admin yang dapat menghapus stasiun.' };
  }
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('STASIUN');
  if (!sheet) {
    return { success: false, message: 'Sheet STASIUN tidak ditemukan.' };
  }
  const data = sheet.getDataRange().getValues();
  for (let i = 1; i < data.length; i++) {
    if (String(data[i][0]) === String(stationId)) {
      const stnName = String(data[i][2]);
      sheet.deleteRow(i + 1);
      return { 
        success: true, 
        message: `Stasiun "${stnName}" berhasil dihapus.`,
        stations: getStationsData_()
      };
    }
  }
  return { success: false, message: 'Data stasiun tidak ditemukan.' };
}

function saveUserAdmin(userObj, token) {
  if (!isAdminSession_(token)) {
    return { success: false, message: 'Akses Ditolak: Hanya Admin yang diizinkan menambah atau mengubah akun.' };
  }
  setupCheck_();
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const sheet = ss.getSheetByName('USERS');
  const absenSheet = ss.getSheetByName('ABSENSI');
  const data = sheet.getDataRange().getValues();
  const newPassword = String(userObj.password || '').trim();

  if (userObj.id) {
    for (let i = 1; i < data.length; i++) {
      if (String(data[i][0]) === String(userObj.id)) {
        const oldUsername = String(data[i][1]);
        const oldNama = String(data[i][4]);
        // Password kosong = tidak diubah (kolom C tidak disentuh)
        sheet.getRange(i + 1, 2).setValue(userObj.username);
        if (newPassword) sheet.getRange(i + 1, 3).setValue("'" + newPassword);
        sheet.getRange(i + 1, 4, 1, 6).setValues([[
          userObj.role,
          userObj.nama,
          userObj.status,
          userObj.provinsi,
          userObj.stasiun,
          userObj.pic || ''
        ]]);
        // Kolom Tanggal_Masuk (J): hanya ditulis jika dikirim dari form (undefined = biarkan nilai lama)
        if (userObj.tanggalMasuk !== undefined) {
          const tm = String(userObj.tanggalMasuk || '').trim();
          sheet.getRange(i + 1, USERS_COL_TANGGAL_MASUK).setValue(/^\d{4}-\d{2}-\d{2}$/.test(tm) ? "'" + tm : '');
        }

        // Jika Nama Sales diubah, ubah juga nama foldernya di Google Drive agar tetap rapi
        // Akun PIC tidak punya folder foto; jangan ganti nama folder Drive (bisa bentrok dengan nama sales)
        const isPicAccount = String(data[i][3]).trim().toLowerCase() === 'pic' || String(userObj.role || '').trim().toLowerCase() === 'pic';
        if (oldNama !== userObj.nama && !isPicAccount) {
          try {
            const mainFolder = DriveApp.getFolderById(MAIN_FOLDER_ID);
            const folders = mainFolder.getFoldersByName(oldNama);
            while (folders.hasNext()) {
              folders.next().setName(userObj.nama);
            }
          } catch (e) {}
        }

        const absenData = absenSheet.getDataRange().getValues();
        for (let j = 1; j < absenData.length; j++) {
          if (String(absenData[j][2]).toLowerCase() === oldUsername.toLowerCase()) {
            absenSheet.getRange(j + 1, 3, 1, 5).setValues([[
              userObj.username,
              userObj.nama,
              userObj.status,
              userObj.provinsi,
              userObj.stasiun
            ]]);
          }
        }
        return { success: true, message: 'Data akun & riwayat berhasil diperbarui.' };
      }
    }
  } else {
    if (!newPassword) return { success: false, message: 'Password wajib diisi untuk akun baru.' };
    for (let i = 1; i < data.length; i++) {
      if (String(data[i][1]).toLowerCase() === String(userObj.username).toLowerCase()) {
        return { success: false, message: 'Username sudah terdaftar. Gunakan username lain.' };
      }
    }
    const newId = 'USR-' + Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyMMddHHmmss');
    sheet.appendRow([
      newId,
      userObj.username,
      "'" + newPassword,
      userObj.role,
      userObj.nama,
      userObj.status,
      userObj.provinsi,
      userObj.stasiun,
      userObj.pic || '',
      /^\d{4}-\d{2}-\d{2}$/.test(String(userObj.tanggalMasuk || '').trim()) ? "'" + String(userObj.tanggalMasuk).trim() : ''
    ]);
    return { success: true, message: 'Akun baru berhasil ditambahkan.' };
  }
}

/**
 * FULL CASCADE DELETE:
 * 1. Hapus akun di Sheet USERS
 * 2. Hapus semua file foto Clock-In & Clock-Out milik user di Google Drive
 * 3. Hapus Folder Nama Sales beserta sub-folder tanggalnya di Google Drive
 * 4. Hapus semua baris riwayat absensi milik user di Sheet ABSENSI
 */
function deleteUserAdmin(userId, token) {
  if (!isAdminSession_(token)) {
    return { success: false, message: 'Akses Ditolak: Hanya Admin yang diizinkan menghapus akun.' };
  }
  const ss = SpreadsheetApp.openById(SPREADSHEET_ID);
  const userSheet = ss.getSheetByName('USERS');
  const absenSheet = ss.getSheetByName('ABSENSI');
  const userData = userSheet.getDataRange().getValues();

  let targetUsername = null;
  let targetSalesName = null;
  let targetRole = '';

  for (let i = 1; i < userData.length; i++) {
    if (String(userData[i][0]) === String(userId)) {
      targetUsername = String(userData[i][1]).trim().toLowerCase();
      targetSalesName = String(userData[i][4]).trim();
      targetRole = String(userData[i][3]).trim().toLowerCase();
      userSheet.deleteRow(i + 1);
      break;
    }
  }

  if (!targetUsername) {
    return { success: false, message: 'Akun tidak ditemukan.' };
  }

  // Akun PIC tidak memiliki absensi/foto. Jangan sentuh folder Drive
  // (nama PIC bisa sama dengan nama folder milik sales).
  if (targetRole === 'pic') {
    return { success: true, message: `Akun PIC "${targetSalesName}" berhasil dihapus. Riwayat izin yang sudah diproses tetap tersimpan.` };
  }

  // Hapus semua baris milik username di Sheet ABSENSI + hapus file fotonya satu per satu
  const absenData = absenSheet.getDataRange().getValues();
  let deletedLogs = 0;
  let deletedPhotos = 0;

  for (let j = absenData.length - 1; j >= 1; j--) {
    if (String(absenData[j][2]).trim().toLowerCase() === targetUsername) {
      const fotoInUrl  = absenData[j][11]; // Kolom L (Foto_In)
      const fotoOutUrl = absenData[j][16]; // Kolom Q (Foto_Out)

      if (trashDriveFileByUrl_(fotoInUrl)) deletedPhotos++;
      if (trashDriveFileByUrl_(fotoOutUrl)) deletedPhotos++;

      absenSheet.deleteRow(j + 1);
      deletedLogs++;
    }
  }

  // Hapus juga Folder Induk milik Sales tersebut di Google Drive
  trashSalesFolderInDrive_(targetSalesName);

  // Hapus semua data pelacakan rute milik user di Sheet GPS_TRACKS
  try {
    const trackSheet = ss.getSheetByName('GPS_TRACKS');
    if (trackSheet) {
      const tData = trackSheet.getDataRange().getValues();
      for (let k = tData.length - 1; k >= 1; k--) {
        if (String(tData[k][2]).trim().toLowerCase() === targetUsername) {
          trackSheet.deleteRow(k + 1);
        }
      }
    }
  } catch (eTrack) {}

  return { 
    success: true, 
    message: `Akun "${targetSalesName}" dihapus beserta ${deletedLogs} data absensi, rekaman GPS track, dan seluruh file fotonya di Google Drive.` 
  };
}

function formatRowDate_(val) {
  if (!val) return '';
  if (Object.prototype.toString.call(val) === '[object Date]') {
    return Utilities.formatDate(val, 'Asia/Jakarta', 'yyyy-MM-dd');
  }
  let s = String(val).replace(/^'/, '').trim();
  if (!s) return '';
  if (s.includes('T')) s = s.split('T')[0];
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;

  // Format DD/MM/YYYY atau DD-MM-YYYY
  let m = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
  if (m) {
    let p1 = parseInt(m[1], 10);
    let p2 = parseInt(m[2], 10);
    let yr = m[3];
    let day = p1;
    let month = p2;
    if (p2 > 12) {
      day = p2;
      month = p1;
    }
    const pad = function(n) { return String(n).padStart(2, '0'); };
    return yr + '-' + pad(month) + '-' + pad(day);
  }

  // Format YYYY/MM/DD
  m = s.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/);
  if (m) {
    const pad = function(n) { return String(n).padStart(2, '0'); };
    return m[1] + '-' + pad(m[2]) + '-' + pad(m[3]);
  }

  const d = new Date(s);
  if (!isNaN(d.getTime())) {
    return Utilities.formatDate(d, 'Asia/Jakarta', 'yyyy-MM-dd');
  }
  return s;
}

function formatRowTime_(val) {
  if (!val) return '';
  if (Object.prototype.toString.call(val) === '[object Date]') {
    return Utilities.formatDate(val, 'Asia/Jakarta', 'HH:mm:ss');
  }
  return String(val).replace(/^'/, '').trim();
}

function formatHHMM_(val) {
  if (!val) return '';
  if (Object.prototype.toString.call(val) === '[object Date]') {
    return Utilities.formatDate(val, 'Asia/Jakarta', 'HH:mm');
  }
  let s = String(val).replace(/^'/, '').trim();
  let parts = s.split(':');
  if (parts.length >= 2) {
    return parts[0].padStart(2, '0') + ':' + parts[1].padStart(2, '0');
  }
  return s;
}

function formatNumberOrBlank_(val) {
  if (val === '' || val === null || val === undefined) return '';
  const n = Number(val);
  return isNaN(n) ? String(val) : n;
}
