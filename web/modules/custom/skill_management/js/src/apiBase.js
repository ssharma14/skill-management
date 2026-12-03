// Drupal exposes drupalSettings.path.baseUrl (e.g. "/" or "/skill-management/web/").
// Prefixing it makes the API calls resolve whether the app is served at the
// domain root or in a subdirectory. baseUrl always ends with a slash.
const base =
  (window.drupalSettings &&
    window.drupalSettings.path &&
    window.drupalSettings.path.baseUrl) ||
  '/';

export function apiUrl(path) {
  return base + path.replace(/^\//, '');
}

// Drupal requires a CSRF token on requests that change data. It is fetched
// from /session/token before each change rather than reused, because an
// anonymous visitor's token changes once their session starts (on the first
// save).
function csrfToken() {
  return fetch(apiUrl('session/token'), { credentials: 'same-origin' }).then((r) => r.text());
}

// POSTs JSON to the API and returns { ok, data }.
export async function apiPost(path, body) {
  const response = await fetch(apiUrl(path), {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': await csrfToken(),
    },
    body: JSON.stringify(body || {}),
  });
  const data = await response.json().catch(() => ({}));
  return { ok: response.ok, data };
}
