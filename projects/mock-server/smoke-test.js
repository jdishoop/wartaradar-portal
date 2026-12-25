// Smoke test kontrak mock server terhadap kebutuhan aplikasi Android.
// Jalankan saat server aktif: node projects/mock-server/smoke-test.js
const BASE = process.env.MOCK_BASE || 'http://localhost:3000';
const API = BASE + '/wp-json/wartaradar/v1';

let pass = 0;
let fail = 0;

function check(name, cond, detail) {
  if (cond) {
    pass++;
    console.log('PASS  ' + name);
  } else {
    fail++;
    console.log('FAIL  ' + name + (detail ? ' -> ' + JSON.stringify(detail) : ''));
  }
}

async function req(method, path, { token, body, headers } = {}) {
  const h = Object.assign({ Accept: 'application/json' }, headers || {});
  if (token) {
    h.Authorization = 'Bearer ' + token;
    h['X-WartaRadar-Token'] = token;
  }
  let payload;
  if (body instanceof FormData) {
    payload = body;
  } else if (body !== undefined) {
    h['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }
  const res = await fetch(API + path, { method, headers: h, body: payload });
  let json = null;
  try { json = await res.json(); } catch {}
  return { status: res.status, json };
}

(async () => {
  // health
  const health = await fetch(BASE + '/health').then((r) => r.json()).catch(() => null);
  check('health ok', health && health.ok === true, health);

  // app/version (publik, tanpa token)
  const ver = await req('GET', '/app/version');
  check('GET /app/version 200 tanpa token', ver.status === 200 && ver.json && ver.json.package === 'com.wartaradar.media' && typeof ver.json.version_code === 'number' && typeof ver.json.mandatory === 'boolean', ver);
  check('GET /app/version punya apk_url & notes', ver.json && typeof ver.json.apk_url === 'string' && typeof ver.json.notes === 'string', ver.json);

  // login tanpa kredensial -> format error WP
  const loginEmpty = await req('POST', '/auth/login', { body: {} });
  check('login kosong 400 wartaradar_missing_credentials',
    loginEmpty.status === 400 && loginEmpty.json && loginEmpty.json.code === 'wartaradar_missing_credentials' && loginEmpty.json.data && loginEmpty.json.data.status === 400,
    loginEmpty);

  // login password salah
  const loginBad = await req('POST', '/auth/login', { body: { username: 'redaksi', password: 'salah' } });
  check('login salah 401 + format WP', loginBad.status === 401 && loginBad.json && loginBad.json.code && loginBad.json.data && loginBad.json.data.status === 401, loginBad);

  // endpoint terproteksi tanpa token
  const noAuth = await req('GET', '/posts');
  check('GET /posts tanpa token 401 rest_forbidden', noAuth.status === 401 && noAuth.json && noAuth.json.code === 'rest_forbidden' && noAuth.json.data.status === 401, noAuth);

  // login benar
  const login = await req('POST', '/auth/login', { body: { username: 'redaksi', password: 'demo123', device_name: 'SmokeTest' } });
  const token = login.json && login.json.token;
  check('login benar 200 + token + user', login.status === 200 && typeof token === 'string' && login.json.user && login.json.user.name === 'Redaksi Demo', login);
  check('user punya flag hak akses', login.json && login.json.user && login.json.user.can_publish === true && login.json.user.can_upload === true && login.json.user.role_label === 'Admin', login.json && login.json.user);

  // profile (top-level fields, dipakai SessionManager.updateUser)
  const prof = await req('GET', '/profile', { token });
  check('GET /profile top-level fields', prof.status === 200 && prof.json && prof.json.username === 'redaksi' && prof.json.id_card && prof.json.has_card === true && prof.json.can_publish === true, prof);

  // auth/me
  const me = await req('GET', '/auth/me', { token });
  check('GET /auth/me', me.status === 200 && me.json && me.json.user && me.json.user.username === 'redaksi', me);

  // categories: {items}
  const cats = await req('GET', '/categories', { token });
  check('GET /categories items[]', cats.status === 200 && Array.isArray(cats.json.items) && cats.json.items.length >= 4 && cats.json.items[0].id && cats.json.items[0].name, cats.json);

  // posts: items/page/pages/total
  const list = await req('GET', '/posts?page=1&per_page=20', { token });
  const it = list.json && list.json.items && list.json.items[0];
  check('GET /posts {items,page,pages,total}', list.status === 200 && Array.isArray(list.json.items) && typeof list.json.pages === 'number' && typeof list.json.page === 'number' && typeof list.json.total === 'number', list.json);
  check('list item sesuai Post.fromJson', it && it.id && it.title && it.status && it.status_label && it.date_label && typeof it.can_delete === 'boolean' && Array.isArray(it.categories), it);

  const draft = await req('GET', '/posts?page=1&per_page=20&status=draft', { token });
  check('filter status=draft', draft.status === 200 && draft.json.items.every((x) => x.status === 'draft') && draft.json.items.length === 1, draft.json);

  // post detail top-level fields
  const one = await req('GET', '/posts/1', { token });
  check('GET /posts/1 raw_title/raw_excerpt/category_ids/categories', one.status === 200 && one.json.raw_title && typeof one.json.raw_excerpt === 'string' && Array.isArray(one.json.category_ids) && Array.isArray(one.json.categories) && one.json.author_name, one.json);

  // buat post baru (body sesuai EditorActivity)
  const created = await req('POST', '/posts', {
    token,
    body: { title: 'Artikel Smoke Test', excerpt: 'Ringkasan', content: '<p>Isi</p>', status: 'pending', category_ids: [1, 3], featured_media: 0 }
  });
  const newId = created.json && created.json.id;
  check('POST /posts membuat artikel', created.status === 200 && typeof newId === 'number' && created.json.title === 'Artikel Smoke Test', created.json);

  // edit post
  const edited = await req('POST', '/posts', {
    token,
    body: { id: newId, title: 'Artikel Smoke Test (edit)', excerpt: 'Ringkasan 2', content: '<p>Isi 2</p>', status: 'publish', category_ids: [2], featured_media: 0 }
  });
  check('POST /posts dengan id memperbarui', edited.status === 200 && edited.json.id === newId && edited.json.title === 'Artikel Smoke Test (edit)' && edited.json.status === 'publish', edited.json);

  // hapus
  const deleted = await req('POST', '/posts/' + newId + '/delete', { token, body: {} });
  check('POST /posts/{id}/delete', deleted.status === 200 && deleted.json.deleted === true, deleted.json);

  // media upload multipart -> {id,url} top-level
  const fd = new FormData();
  fd.append('file', new Blob(['fake-image-bytes'], { type: 'image/png' }), 'foto.png');
  const up = await req('POST', '/media', { token, body: fd });
  check('POST /media -> {id,url}', up.status === 200 && up.json && up.json.id > 0 && typeof up.json.url === 'string' && up.json.url.startsWith('http'), up.json);

  // surat tugas
  const st = await req('GET', '/surat-tugas', { token });
  check('GET /surat-tugas {items}', st.status === 200 && Array.isArray(st.json.items) && st.json.items[0].download_url && st.json.items[0].number, st.json);

  // podcast
  const ps = await req('GET', '/podcast/series', { token });
  check('GET /podcast/series {items}', ps.status === 200 && Array.isArray(ps.json.items) && ps.json.items[0].id && ps.json.items[0].title, ps.json);
  const savedPod = await req('POST', '/podcast', {
    token,
    body: { title: 'Episode 1', description: 'Deskripsi', media_url: 'https://example.com/a.mp3', media_type: 'audio', status: 'draft', series_mode: 'existing', series_id: '1' }
  });
  check('POST /podcast', savedPod.status === 200 && savedPod.json.id > 0, savedPod.json);

  // 404 format WP
  const nf = await req('GET', '/tidak-ada', { token });
  check('route tak dikenal 404 rest_no_route', nf.status === 404 && nf.json.code === 'rest_no_route' && nf.json.data.status === 404, nf.json);

  // logout -> token invalid
  const out = await req('POST', '/auth/logout', { token, body: {} });
  check('POST /auth/logout', out.status === 200 && out.json.logged_out === true, out.json);
  const after = await req('GET', '/profile', { token });
  check('token setelah logout 401', after.status === 401 && after.json.code === 'rest_forbidden', after.json);

  console.log('\nHasil: ' + pass + ' PASS, ' + fail + ' FAIL');
  process.exit(fail ? 1 : 0);
})().catch((e) => {
  console.error('Smoke test error:', e);
  process.exit(1);
});
