/**
 * اختبار حمل على الإنتاج بدون تكرار تسجيل الدخول (يتجنب throttle bcrypt).
 * يحصل على التوكن مرة واحدة عبر setup() ثم يضرب employees + crm dashboard.
 *
 *   export API_TOKEN="$(curl -s -X POST "$BASE_URL/api/v1/auth/login" -H "Content-Type: application/json" -d '{"email":"...","password":"..."}' | jq -r .accessToken)"
 *   BASE_URL=https://example.com API_TOKEN=... k6 run deployment/k6/prod-api-authed.js
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = (__ENV.BASE_URL || '').replace(/\/$/, '');
const TOKEN = __ENV.API_TOKEN || '';

export const options = {
  scenarios: {
    authed_api: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '20s', target: 10 },
        { duration: '45s', target: 10 },
        { duration: '20s', target: 50 },
        { duration: '45s', target: 50 },
        { duration: '20s', target: 100 },
        { duration: '45s', target: 100 },
        { duration: '15s', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<500', 'max<2000'],
  },
};

export function setup() {
  if (!BASE || !TOKEN) {
    throw new Error('Set BASE_URL and API_TOKEN (Bearer from one successful login).');
  }
  return { ok: true };
}

export default function () {
  const headers = {
    Authorization: `Bearer ${TOKEN}`,
    Accept: 'application/json',
  };
  const e = http.get(`${BASE}/api/v1/employees?per_page=5`, {
    headers,
    tags: { name: 'GET /api/v1/employees' },
  });
  check(e, { 'employees 200': (r) => r.status === 200 });

  const d = http.get(`${BASE}/api/v1/crm/dashboard`, {
    headers,
    tags: { name: 'GET /api/v1/crm/dashboard' },
  });
  check(d, { 'crm dashboard 200': (r) => r.status === 200 });

  sleep(0.15);
}
