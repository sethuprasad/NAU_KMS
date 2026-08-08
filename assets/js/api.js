/**
 * api.js — thin fetch() wrapper that attaches the CSRF token and
 * normalizes the { success, data, message, errors, meta } response envelope.
 */
const API = {
  _csrfToken: () => document.querySelector('meta[name="csrf-token"]')?.content ?? '',

  async request(method, url, data = null) {
    const opts = {
      method,
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': this._csrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
    };
    if (data && method !== 'GET') {
      opts.body = JSON.stringify(data);
    }

    const res = await fetch(url, opts);
    let json;
    try {
      json = await res.json();
    } catch (e) {
      throw new Error('Unexpected response from server');
    }

    if (!json.success) {
      throw new Error(json.message ?? 'Request failed');
    }
    return json;
  },

  get: (url) => API.request('GET', url),
  post: (url, data) => API.request('POST', url, data),
  put: (url, data) => API.request('PUT', url, data),
  delete: (url) => API.request('DELETE', url),
};
