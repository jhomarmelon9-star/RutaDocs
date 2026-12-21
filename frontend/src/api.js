// One place for all calls to your PHP API.
// ALWAYS use relative paths that start with /api/ so the same code works:
//   - locally   (Vite forwards /api to XAMPP, see vite.config.js)
//   - staging   (https://<you>-dev.aws-deployhost.online/api/...)
//   - production(https://<you>.aws-deployhost.online/api/...)
// Never hard-code http://localhost/... in your React code.

// 
const API_URL = '/api/';

async function request(path, options = {}) {
  const response = await fetch(API_URL + path, {
    headers: {
      'Content-Type': 'application/json',
      ...options.headers,
    },
    ...options,
  });

  const data = await response.json();

  if (!response.ok) {
    throw new Error(data.error || 'Request failed');
  }

  return data;
}

export const api = {
  get: (path) => request(path),

  post: (path, body) =>
    request(path, {
      method: 'POST',
      body: JSON.stringify(body),
    }),

  put: (path, body) =>
    request(path, {
      method: 'PUT',
      body: JSON.stringify(body),
    }),

  del: (path) =>
    request(path, {
      method: 'DELETE',
    }),
};
