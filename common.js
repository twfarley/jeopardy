// Shared helpers for every page.
const G = (new URLSearchParams(location.search).get('g') || '').toUpperCase();
const clock = { off: 0, best: 1e9 };
function hostSession() { try { return JSON.parse(sessionStorage.getItem('jg_host') || 'null'); } catch (e) { return null; } }
const HOST = hostSession();

async function post(url, body) {
  const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  try { return await r.json(); } catch (e) { return { error: 'Server error' }; }
}
const api = body => post('api.php', Object.assign({ g: G }, body));                                   // game actions (players, board)
const H = body => api(Object.assign({ t: HOST ? HOST.token : '' }, body)).then(r => { if (window.onHostAct) window.onHostAct(); return r; });                              // game actions as host
const HA = body => post('host_api.php', Object.assign({ h: HOST ? HOST.slug : '', t: HOST ? HOST.token : '' }, body)); // account / wizard actions

// Clue pictures: an https link, or "up:<file>" for a photo uploaded to this game.
function imgSrc(ref) { return !ref ? '' : ref.indexOf('up:') === 0 ? 'img.php?g=' + G + '&f=' + ref.slice(3) : ref; }
// Shrinks a chosen photo to a ~900px JPEG in the browser (phone photos are huge) and returns a data URL.
function shrinkPhoto(file, max) {
  return new Promise((res, rej) => {
    const im = new Image(), u = URL.createObjectURL(file);
    im.onload = () => {
      const k = Math.min(1, (max || 900) / Math.max(im.width, im.height)), cv = document.createElement('canvas');
      cv.width = Math.round(im.width * k); cv.height = Math.round(im.height * k);
      const x = cv.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.drawImage(im, 0, 0, cv.width, cv.height);
      URL.revokeObjectURL(u); res(cv.toDataURL('image/jpeg', 0.82));
    };
    im.onerror = () => { URL.revokeObjectURL(u); rej(new Error('Could not read that photo.')); };
    im.src = u;
  });
}

function snow() { return Date.now() / 1000 + clock.off; }

// How long to wait before the next poll: fast while a clue is live, slow when nothing is happening (saves the web host's I/O).
function pollMs(S, role) {
  if (document.hidden) return 3000;
  if (!S || !S.round) return 2000;
  if (S.final) return 700;
  const c = S.cur;
  if (!c) return 1000;
  if (c.stage === 'revealed') return 700;
  return c.stage === 'open' || c.stage === 'answering' ? 350 : 450;
}
async function fetchState(asHost) {
  const t0 = Date.now() / 1000;
  const j = await api(asHost && HOST ? { a: 'state', t: HOST.token } : { a: 'state' });
  const t1 = Date.now() / 1000;
  if (j && j.now) {
    const rtt = t1 - t0;
    if (rtt <= clock.best + 0.005) { clock.best = rtt; clock.off = j.now - (t0 + t1) / 2; }
    clock.best += 0.0004;
  }
  return j;
}
async function initialSync(n) {
  for (let i = 0; i < (n || 8); i++) {
    const t0 = Date.now() / 1000;
    const j = await api({ a: 'time' });
    const t1 = Date.now() / 1000;
    const rtt = t1 - t0;
    if (rtt < clock.best) { clock.best = rtt; clock.off = j.now - (t0 + t1) / 2; }
  }
}
function el(tag, cls, text) {
  const e = document.createElement(tag);
  if (cls) e.className = cls;
  if (text !== undefined) e.textContent = text;
  return e;
}
function esc(s) { return String(s || '').replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch])); }

let _ac = null;
function beep(freq, dur, type) {
  try {
    _ac = _ac || new (window.AudioContext || window.webkitAudioContext)();
    const o = _ac.createOscillator(), g = _ac.createGain();
    o.type = type || 'square'; o.frequency.value = freq;
    g.gain.setValueAtTime(0.15, _ac.currentTime);
    g.gain.exponentialRampToValueAtTime(0.001, _ac.currentTime + dur);
    o.connect(g); g.connect(_ac.destination); o.start(); o.stop(_ac.currentTime + dur);
  } catch (e) {}
}
document.addEventListener('click', () => { try { _ac = _ac || new (window.AudioContext || window.webkitAudioContext)(); _ac.resume(); } catch (e) {} }, { once: true });
