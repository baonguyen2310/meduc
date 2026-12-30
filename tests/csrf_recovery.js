const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const assets = path.join(__dirname, '../templates/app01/assets/meduc-v2');
const csrfScript = fs.readFileSync(path.join(assets, 'csrf.js'), 'utf8');
const themeScript = fs.readFileSync(path.join(assets, 'theme-usage.js'), 'utf8');
const settle = () => new Promise(resolve => setImmediate(resolve));
const csrfRejection = () => new Response(null, {status: 403, headers: {'X-MedUC-CSRF-Rejected': '1'}});

function browser(fetch) {
  let token = 'old';
  const window = {location: new URL('https://meduc.example/'), nhMain: {csrfToken: token}};
  vm.runInNewContext(csrfScript, {
    fetch, window, URL, URLSearchParams,
    document: {documentElement: {getAttribute: () => token, setAttribute: (_name, value) => { token = value; }}},
  });
  return window;
}

(async () => {
  for (const finalStatus of [200, 403]) {
    let refreshes = 0;
    const sends = [];
    const window = browser(async (url, options) => {
      if (url === '/phien/ma-csrf') {
        refreshes++;
        assert.equal(options.cache, 'no-store');
        return Response.json({token: 'current'});
      }
      const token = options.headers['X-CSRF-Token'];
      sends.push([token, options.body.toString()]);
      return token === 'old' || finalStatus === 403 ? csrfRejection() : new Response(null, {status: finalStatus});
    });
    const results = await Promise.all([
      window.meducCsrf.post('/member/ajax-login', 'a=x%26y'),
      window.meducCsrf.post('/uu-dai/online', {visible_seconds: 38}),
    ]);
    assert.equal(refreshes, 1, 'Concurrent rejections share a refresh');
    assert.deepEqual(sends, [['old', 'a=x%26y'], ['old', 'visible_seconds=38'], ['current', 'a=x%26y'], ['current', 'visible_seconds=38']]);
    assert.ok(results.every(response => response.status === finalStatus), 'Retry at most once');
    assert.equal(window.nhMain.csrfToken, 'current', 'Update the legacy request header');
  }

  let calls = 0;
  const blocked = browser(async () => { calls++; return new Response(null, {status: 403}); });
  assert.equal((await blocked.meducCsrf.post('/lesson')).status, 403);
  assert.equal(calls, 1, 'An ordinary permission error must not be replayed');
  await assert.rejects(blocked.meducCsrf.post('https://foreign.example/'), /same-origin/);
  assert.equal(calls, 1, 'Never send the token to another origin');

  let backgroundCalls = 0;
  const leaving = browser(async () => { backgroundCalls++; return csrfRejection(); });
  await leaving.meducCsrf.post('/uu-dai/online', {leaving: 1}, {keepalive: true});
  assert.equal(backgroundCalls, 1, 'A closing tab must not restart tracking while refreshing');

  const window = new EventTarget();
  let themePosts = 0;
  let timers = 0;
  window.meducTheme = {version: '2', customerId: 0};
  window.meducCsrf = {post: async () => { themePosts++; return new Response(null, {status: 403}); }};
  const document = new EventTarget();
  document.documentElement = {dataset: {meducTheme: 'light'}};
  document.getElementById = () => ({});
  vm.runInNewContext(themeScript, {window, document, setTimeout: () => { timers++; }});
  await settle();
  assert.equal(themePosts, 1);
  assert.equal(timers, 0, 'A failed preference sync must not schedule a retry loop');
  window.dispatchEvent(new Event('online'));
  await settle();
  assert.equal(themePosts, 2, 'A connection recovery can trigger a fresh sync');
  console.log('CSRF recovery, bounded retries, and theme sync fixtures passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
