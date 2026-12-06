/**
 * Variable-VU health probe for production smoke / load checks.
 * Usage on server: BASE_URL=https://example.com VUS=100 k6 run deployment/k6/prod-health-vus.js
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const base = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const vus = Number(__ENV.VUS || 10);
const duration = __ENV.DURATION || '35s';

export const options = {
  vus,
  duration,
  thresholds: {
    http_req_failed: ['rate<0.15'],
    http_req_duration: ['p(95)<5000'],
  },
};

export default function () {
  const r = http.get(`${base}/api/health`);
  check(r, { 'health 200': (res) => res.status === 200 });
  sleep(0.12);
}
