/**
 * Post-login / API bottleneck sweep — does NOT hit web login (Fortify).
 *
 * Auth: prefer dynamic login in setup() using LOAD_TEST_EMAIL + LOAD_TEST_PASSWORD
 * and header X-API-Client: machine (requires API_MACHINE_CLIENT_BEARER=true on server).
 * Falls back to API_TOKEN if set (legacy). Never log tokens.
 *
 * Stages: warm-up then 200 → 500 → 1000 VU (hold at each tier).
 *
 *   BASE_URL=http://127.0.0.1:8000 k6 run deployment/k6/post-login-bottleneck-ramp.js
 */
import http from 'k6/http';
import { check, sleep } from 'k6';
import { fail } from 'k6';

const BASE = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');

function parseJsonSafe(body) {
  try {
    return JSON.parse(body);
  } catch {
    return null;
  }
}

function loginBearer() {
  const email = __ENV.LOAD_TEST_EMAIL || '';
  const password = __ENV.LOAD_TEST_PASSWORD || '';
  if (!email || !password) {
    return '';
  }
  const res = http.post(
    `${BASE}/api/v1/auth/login`,
    JSON.stringify({ email, password }),
    {
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-API-Client': 'machine',
      },
      tags: { name: 'api_login' },
    }
  );
  if (res.status !== 200 && res.status !== 201) {
    return '';
  }
  const body = parseJsonSafe(res.body);
  if (!body || typeof body.accessToken !== 'string' || body.accessToken.length < 10) {
    return '';
  }
  return body.accessToken;
}

export function setup() {
  const fromEnv = (__ENV.API_TOKEN || '').trim();
  if (fromEnv) {
    return { token: fromEnv, mode: 'static_env' };
  }
  const token = loginBearer();
  if (!token) {
    fail(
      'Login failed: set LOAD_TEST_EMAIL and LOAD_TEST_PASSWORD (and on production enable API_MACHINE_CLIENT_BEARER=true + API_REFRESH_TOKENS_ENABLED as needed), or set API_TOKEN for legacy runs.'
    );
  }
  return { token, mode: 'setup_login' };
}

export const options = {
  scenarios: {
    ramp: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '30s', target: 50 },
        { duration: '30s', target: 100 },
        { duration: '30s', target: 200 },
        { duration: '45s', target: 200 },
        { duration: '30s', target: 500 },
        { duration: '60s', target: 500 },
        { duration: '45s', target: 500 },
        { duration: '30s', target: 1000 },
        { duration: '60s', target: 1000 },
        { duration: '45s', target: 1000 },
        { duration: '30s', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<10000', 'p(99)<15000'],
  },
};

export default function (data) {
  const TOKEN = data.token;
  const jsonHeaders = { Accept: 'application/json' };
  let r = http.get(`${BASE}/api/health`, { tags: { name: 'api_health' }, headers: jsonHeaders });
  check(r, { 'api_health 200': (x) => x.status === 200 });

  if (TOKEN) {
    const auth = {
      Authorization: `Bearer ${TOKEN}`,
      Accept: 'application/json',
    };
    r = http.get(`${BASE}/api/v1/crm/dashboard`, { tags: { name: 'api_crm_dashboard' }, headers: auth });
    check(r, { 'crm_dashboard 2xx': (x) => x.status >= 200 && x.status < 300 });
    r = http.get(`${BASE}/api/v1/employees?per_page=5`, { tags: { name: 'api_employees' }, headers: auth });
    check(r, { 'employees 2xx': (x) => x.status >= 200 && x.status < 300 });
  } else {
    r = http.get(`${BASE}/ping`, { tags: { name: 'ping' } });
    check(r, { 'ping ok': (x) => x.status === 200 || x.status === 204 });
  }

  sleep(0.15 + Math.random() * 0.35);
}
