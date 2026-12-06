/**
 * Smoke: concurrent GET /api/health + light API load.
 * Run:  k6 run deployment/k6/stress-login-health.js -e BASE_URL=https://your-domain.com
 * Optional auth token: -e API_TOKEN=...
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const base = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const token = __ENV.API_TOKEN || '';

export const options = {
  scenarios: {
    health_burst: {
      executor: 'constant-vus',
      vus: 50,
      duration: '45s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<3000'],
  },
};

export default function () {
  const h = token ? { Authorization: `Bearer ${token}` } : {};
  let res = http.get(`${base}/api/health`, { headers: h });
  check(res, { 'health 200': (r) => r.status === 200 });
  res = http.get(`${base}/ping`, { headers: h });
  check(res, { 'ping ok': (r) => r.status === 200 || r.status === 204 });
  sleep(0.2);
}
