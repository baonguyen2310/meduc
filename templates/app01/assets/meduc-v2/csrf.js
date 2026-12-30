(() => {
  'use strict';

  const root = document.documentElement;
  const currentToken = () => root.getAttribute('csrf-token') || '';
  let refreshInFlight;

  function refresh(rejectedToken) {
    const current = currentToken();
    if (current && current !== rejectedToken) return Promise.resolve(current);
    if (!refreshInFlight) {
      refreshInFlight = fetch('/phien/ma-csrf', {
        mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
      }).then(async response => {
        if (!response.ok) throw new Error('Could not refresh CSRF token');
        const {token} = await response.json();
        if (typeof token !== 'string' || !token) throw new Error('Missing CSRF token');
        root.setAttribute('csrf-token', token);
        if (window.nhMain) window.nhMain.csrfToken = token;
        return token;
      }).finally(() => { refreshInFlight = null; });
    }
    return refreshInFlight;
  }

  async function post(path, fields, {keepalive = false} = {}) {
    const url = new URL(path, window.location.href);
    if (url.origin !== window.location.origin) throw new TypeError('Expected a same-origin URL');

    const body = fields === undefined ? undefined : new URLSearchParams(fields);
    const send = token => fetch(url.href, {
      method: 'POST', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error', keepalive,
      headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': token},
      body,
    });
    const token = currentToken();
    const response = await send(token);
    if (keepalive || response.status !== 403 || response.headers.get('X-MedUC-CSRF-Rejected') !== '1') return response;

    // The server confirmed that the first request did not reach the action.
    const renewed = await refresh(token).catch(() => null);
    return renewed ? send(renewed) : response;
  }

  window.meducCsrf = {post};
})();
