/**
 * KHQR (QR code) and shelf-label barcodes (Code 128-B).
 * The QR generator is loaded on demand from cdnjs; the barcode is drawn here as SVG.
 */
let qrLib;

function loadQr() {
  return (qrLib ||= new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = 'https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js';
    s.onload = () => resolve(window.qrcode);
    s.onerror = () => { qrLib = null; reject(new Error('Could not load the QR code generator. Check the internet connection.')); };
    document.head.append(s);
  }));
}

/** draw a QR code for text into an <img> element */
export async function drawQr(img, text) {
  const qrcode = await loadQr();
  const qr = qrcode(0, 'M');
  qr.addData(text);
  qr.make();
  img.src = qr.createDataURL(6, 2);
  img.alt = 'KHQR payment code';
}

/* Code 128 patterns (bar/space widths) for values 0..106 */
const C128 = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112'.split(' ');

/** Code 128-B barcode as an SVG string */
export function barcodeSvg(text) {
  const chars = [...String(text)].filter((c) => c.charCodeAt(0) >= 32 && c.charCodeAt(0) < 127);
  const codes = [104, ...chars.map((c) => c.charCodeAt(0) - 32)];
  const check = codes.reduce((sum, c, i) => sum + c * (i || 1), 0) % 103;
  const all = [...codes, check, 106];
  let x = 10;
  let bars = '';
  for (const c of all) {
    const p = C128[c];
    for (let i = 0; i < p.length; i++) {
      const w = Number(p[i]);
      if (i % 2 === 0) bars += `<rect x="${x}" y="0" width="${w}" height="50"/>`;
      x += w;
    }
  }
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${x + 10} 50" preserveAspectRatio="none" role="img" aria-label="Barcode ${text}"><rect width="${x + 10}" height="50" fill="#fff"/><g fill="#000">${bars}</g></svg>`;
}
