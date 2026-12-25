// Mock server API WartaRadar untuk pengujian lokal (tanpa dependensi eksternal).
// Kontrak respons diselaraskan dengan yang dibaca aplikasi Android:
//   - error format WordPress: { code, message, data: { status } }
//   - /app/version mengikuti releases/app-update.json (field: package, version,
//     version_code, apk_url, notes, mandatory)
// Jalankan: node server.js  (port 3000, bisa diubah via env PORT)
const http = require('http');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const PORT = process.env.PORT ? Number(process.env.PORT) : 3000;
const API = '/wp-json/wartaradar/v1';
const MANIFEST_PATH = path.join(__dirname, '..', '..', 'releases', 'app-update.json');

// ---------- Data in-memory ----------
const users = {
  redaksi: {
    password: 'demo123',
    profile: {
      id: 1,
      username: 'redaksi',
      name: 'Redaksi Demo',
      email: 'demo@wartaradar.local',
      role: 'administrator',
      role_label: 'Admin',
      author_name: 'Redaksi Demo',
      jabatan: 'Redaktur',
      id_card: 'WR-001',
      masa_aktif: '31 Desember 2027',
      photo_url: '',
      has_card: true,
      can_publish: true,
      can_upload: true,
      can_manage_podcast: true,
      can_publish_podcast: true
    }
  }
};
const tokens = new Map(); // token -> { username, device, issued }
let idCounter = 100;

const categories = [
  { id: 1, name: 'Nasional' },
  { id: 2, name: 'Hiburan' },
  { id: 3, name: 'Teknologi' },
  { id: 4, name: 'Otomotif' },
  { id: 5, name: 'Foto' }
];

function makePost(id, title, excerpt, content, status, catIds, featuredMedia, dateLabel) {
  const cats = catIds
    .map((cid) => categories.find((c) => c.id === cid))
    .filter(Boolean)
    .map((c) => ({ id: c.id, name: c.name }));
  return {
    id,
    title,
    raw_title: title,
    excerpt,
    raw_excerpt: excerpt,
    content,
    status,
    status_label: status === 'publish' ? 'Terbit' : status === 'pending' ? 'Menunggu Review' : 'Draft',
    date_label: dateLabel,
    author_name: 'Redaksi Demo',
    link: 'https://wartaradar.local/?p=' + id,
    thumbnail: featuredMedia ? 'http://localhost:' + PORT + '/uploads/mock-' + featuredMedia + '.png' : '',
    featured_media: featuredMedia,
    category_ids: catIds.slice(),
    categories: cats,
    can_delete: true
  };
}

const posts = [
  makePost(1, 'Uji Coba Fitur 1', 'Ringkasan berita pertama.', '<p>Konten berita pertama.</p>', 'publish', [1], 0, '25 Des 2026'),
  makePost(2, 'Draft Test Post', 'Draft untuk pengujian.', '<p>Konten draft.</p>', 'draft', [2], 0, '24 Des 2026'),
  makePost(3, 'Menunggu Review', 'Menunggu persetujuan redaksi.', '<p>Konten pending.</p>', 'pending', [3], 0, '23 Des 2026')
];

const suratTugas = [
  { id: 1, title: 'Liput Konferensi Pers', number: 'ST-001/XII/2026', date: '25 Des 2026', destination: 'Jakarta', download_url: '' }
];
suratTugas[0].download_url = '/wp-json/wartaradar/v1/surat-tugas/1/download';

const podcastSeries = [{ id: '1', title: 'Podcast WartaRadar' }];

// ---------- Helpers ----------
function sendJson(res, code, obj) {
  res.writeHead(code, { 'Content-Type': 'application/json; charset=UTF-8', 'Access-Control-Allow-Origin': '*' });
  res.end(JSON.stringify(obj));
}

function wpError(res, status, code, message) {
  sendJson(res, status, { code, message, data: { status } });
}

function readBody(req) {
  return new Promise((resolve) => {
    const chunks = [];
    req.on('data', (c) => chunks.push(c));
    req.on('end', () => {
      const buf = Buffer.concat(chunks);
      if (!buf.length) return resolve({});
      const text = buf.toString('utf8');
      try { return resolve(JSON.parse(text)); } catch { return resolve({ _raw: buf }); }
    });
  });
}

function bearer(req) {
  const h = req.headers['authorization'] || '';
  if (h.startsWith('Bearer ')) return h.slice(7);
  return req.headers['x-wartaradar-token'] || null;
}

function authedUser(req) {
  const t = bearer(req);
  return t ? tokens.get(t) : null;
}

function listItem(p) {
  return {
    id: p.id,
    title: p.title,
    excerpt: p.excerpt,
    status: p.status,
    status_label: p.status_label,
    date_label: p.date_label,
    link: p.link,
    author_name: p.author_name,
    thumbnail: p.thumbnail,
    featured_media: p.featured_media,
    can_delete: p.can_delete,
    categories: p.categories
  };
}

function readVersionInfo() {
  try {
    const raw = fs.readFileSync(MANIFEST_PATH, 'utf8');
    const m = JSON.parse(raw);
    return {
      package: m.package || 'com.wartaradar.media',
      version: m.version || '1.2.0',
      version_code: Number(m.version_code) || 12,
      apk_url: m.apk_url || '',
      notes: m.notes || '',
      mandatory: Boolean(m.mandatory)
    };
  } catch {
    return {
      package: 'com.wartaradar.media',
      version: '1.2.0',
      version_code: 12,
      apk_url: 'https://wartaradar.com/wp-content/uploads/wartaradar-app/WartaRadar-Media-v1.2.0.apk',
      notes: '',
      mandatory: false
    };
  }
}

// PNG 1x1 transparan untuk balasan unggahan gambar
const TINY_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64'
);
const TINY_PDF = Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n', 'utf8');

// ---------- Handler ----------
const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, 'http://localhost:' + PORT);
  const p = url.pathname;
  const method = req.method;

  if (method === 'OPTIONS') {
    res.writeHead(204, {
      'Access-Control-Allow-Origin': '*',
      'Access-Control-Allow-Methods': 'GET,POST,OPTIONS',
      'Access-Control-Allow-Headers': 'Content-Type, Authorization, X-WartaRadar-Token'
    });
    return res.end();
  }

  if (p === '/health') {
    return sendJson(res, 200, { ok: true, service: 'wartaradar-mock', version: readVersionInfo().version });
  }

  if (p.startsWith('/uploads/')) {
    res.writeHead(200, { 'Content-Type': 'image/png', 'Cache-Control': 'no-store' });
    return res.end(TINY_PNG);
  }

  if (p === '/' || p === '') {
    res.writeHead(200, { 'Content-Type': 'text/plain; charset=UTF-8' });
    return res.end('WartaRadar Mock Server aktif. API: ' + API + ' | health: /health\n');
  }

  if (!p.startsWith(API)) {
    return wpError(res, 404, 'rest_no_route', 'Tidak ada rute yang cocok dengan URL dan metode permintaan.');
  }

  const rest = p.slice(API.length) || '/';

  try {
    // ===== PUBLIC =====
    if (rest === '/app/version' && method === 'GET') {
      return sendJson(res, 200, readVersionInfo());
    }

    if (rest === '/auth/login' && method === 'POST') {
      const b = await readBody(req);
      const username = String(b.username || '').trim();
      const password = String(b.password || '');
      if (!username || !password) {
        return wpError(res, 400, 'wartaradar_missing_credentials', 'Username dan password wajib diisi.');
      }
      const user = users[username];
      if (!user || user.password !== password) {
        return wpError(res, 401, 'wartaradar_invalid_credentials', 'Username atau password salah.');
      }
      const token = crypto.randomBytes(24).toString('hex');
      tokens.set(token, { username, device: b.device_name || 'unknown', issued: Date.now() });
      console.log('[login] user=' + username + ' device=' + (b.device_name || 'unknown'));
      return sendJson(res, 200, { token, expires_in: 90 * 24 * 3600, user: user.profile });
    }

    if (rest === '/auth/logout' && method === 'POST') {
      const t = bearer(req);
      if (t) tokens.delete(t);
      return sendJson(res, 200, { logged_out: true });
    }

    // ===== PROTECTED =====
    const auth = authedUser(req);
    if (!auth) {
      return wpError(res, 401, 'rest_forbidden', 'Maaf, Anda tak dizinkan melakukannya.');
    }
    const profile = users[auth.username].profile;

    if (rest === '/auth/me' && method === 'GET') {
      return sendJson(res, 200, { user: profile });
    }

    if (rest === '/profile' && method === 'GET') {
      return sendJson(res, 200, profile);
    }

    if (rest === '/profile/id-card' && method === 'GET') {
      res.writeHead(200, { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename="kartu-' + profile.id_card + '.pdf"' });
      return res.end(TINY_PDF);
    }

    if (rest === '/categories' && method === 'GET') {
      return sendJson(res, 200, { items: categories });
    }

    if (rest === '/posts' && method === 'GET') {
      const status = url.searchParams.get('status') || '';
      const search = (url.searchParams.get('search') || '').toLowerCase();
      const page = Math.max(1, Number(url.searchParams.get('page') || 1));
      const perPage = Math.max(1, Number(url.searchParams.get('per_page') || 20));
      let list = posts.slice();
      if (status && status !== 'all') list = list.filter((x) => x.status === status);
      if (search) {
        list = list.filter((x) => (x.title + ' ' + x.excerpt).toLowerCase().includes(search));
      }
      const total = list.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      const start = (page - 1) * perPage;
      return sendJson(res, 200, {
        items: list.slice(start, start + perPage).map(listItem),
        page,
        pages,
        total,
        per_page: perPage
      });
    }

    if (rest === '/posts' && method === 'POST') {
      const b = await readBody(req);
      if (typeof b.title !== 'string' || !b.title.trim()) {
        return wpError(res, 400, 'wartaradar_missing_title', 'Judul berita wajib diisi.');
      }
      const status = ['publish', 'pending', 'draft'].includes(b.status) ? b.status : 'draft';
      const catIds = Array.isArray(b.category_ids) ? b.category_ids.map(Number).filter((n) => n > 0) : [];
      const featured = Number(b.featured_media) || 0;
      const excerpt = typeof b.excerpt === 'string' ? b.excerpt : '';
      const content = typeof b.content === 'string' ? b.content : '';
      const existingIdx = Number(b.id) > 0 ? posts.findIndex((x) => x.id === Number(b.id)) : -1;
      const id = existingIdx >= 0 ? posts[existingIdx].id : ++idCounter;
      const saved = makePost(id, b.title.trim(), excerpt, content, status, catIds, featured, '25 Des 2026');
      if (existingIdx >= 0) posts[existingIdx] = saved; else posts.push(saved);
      console.log('[post] id=' + id + ' status=' + status + ' title=' + saved.title);
      return sendJson(res, 200, saved);
    }

    const postMatch = rest.match(/^\/posts\/(\d+)$/);
    if (postMatch && method === 'GET') {
      const post = posts.find((x) => x.id === Number(postMatch[1]));
      if (!post) return wpError(res, 404, 'wartaradar_post_not_found', 'Berita tidak ditemukan.');
      return sendJson(res, 200, post);
    }

    const delMatch = rest.match(/^\/posts\/(\d+)\/delete$/);
    if (delMatch && method === 'POST') {
      const idx = posts.findIndex((x) => x.id === Number(delMatch[1]));
      if (idx < 0) return wpError(res, 404, 'wartaradar_post_not_found', 'Berita tidak ditemukan.');
      posts.splice(idx, 1);
      console.log('[delete] id=' + delMatch[1]);
      return sendJson(res, 200, { deleted: true, id: Number(delMatch[1]) });
    }

    if (rest === '/media' && method === 'POST') {
      await readBody(req); // buang payload multipart (mock tidak menyimpan file)
      const id = ++idCounter;
      const url = 'http://' + (req.headers.host || ('localhost:' + PORT)) + '/uploads/mock-' + id + '.png';
      console.log('[media] upload id=' + id);
      return sendJson(res, 200, { id, url });
    }

    if (rest === '/surat-tugas' && method === 'GET') {
      return sendJson(res, 200, { items: suratTugas });
    }

    const stMatch = rest.match(/^\/surat-tugas\/(\d+)\/download$/);
    if (stMatch && method === 'GET') {
      res.writeHead(200, { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename="surat-tugas-' + stMatch[1] + '.pdf"' });
      return res.end(TINY_PDF);
    }

    if (rest === '/podcast/series' && method === 'GET') {
      return sendJson(res, 200, { items: podcastSeries });
    }

    if (rest === '/podcast' && method === 'POST') {
      const b = await readBody(req);
      if (!b.title || !b.media_url) {
        return wpError(res, 400, 'wartaradar_missing_fields', 'Judul dan URL media wajib diisi.');
      }
      const id = ++idCounter;
      console.log('[podcast] id=' + id + ' title=' + b.title);
      return sendJson(res, 200, { id, title: b.title, media_url: b.media_url, media_type: b.media_type || 'audio', status: b.status || 'draft' });
    }

    return wpError(res, 404, 'rest_no_route', 'Tidak ada rute yang cocok dengan URL dan metode permintaan.');
  } catch (e) {
    console.error(e);
    return wpError(res, 500, 'internal_server_error', 'Terjadi kesalahan pada server.');
  }
});

server.listen(PORT, '0.0.0.0', () => {
  console.log('WartaRadar Mock Server: http://localhost:' + PORT + ' (API: ' + API + ')');
  console.log('User demo: redaksi / demo123');
});
