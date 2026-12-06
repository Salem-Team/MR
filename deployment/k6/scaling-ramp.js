/**
 * Ramp load for horizontal-scale validation (run against staging or production with approval).
 *
 * Usage:
 *   BASE_URL=https://staging.example.com k6 run deployment/k6/scaling-ramp.js
 *
 * Targets: public endpoints only by default (health + home). Extend scenarios for authenticated API with tokens from env.
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const base = (__ENV.BASE_URL || 'http://localhost:8000').replace(/\/$/, '');

export const options = {
  stages: [
    { duration: '1m', target: 100 },
    { duration: '2m', target: 100 },
    { duration: '1m', target: 500 },
    { duration: '2m', target: 500 },
    { duration: '1m', target: 1000 },
    { duration: '2m', target: 1000 },
    { duration: '1m', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<5000'],
  },
};

export default function () {
  const r1 = http.get(`${base}/api/health`, { tags: { name: 'health' } });
  check(r1, {
    'health 200': (r) => r.status === 200,
    'health ok': (r) => {
      try {
        const j = r.json();
        return j && (j.status === 'ok' || j.status === 'degraded');
      } catch {
        return false;
      }
    },
  });

  const r2 = http.get(`${base}/`, { tags: { name: 'home' } });
  check(r2, {
    'home 2xx': (r) => r.status >= 200 && r.status < 400,
  });

  sleep(1);
}
