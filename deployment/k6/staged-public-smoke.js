/**
 * Staged load: 10 → 50 → 100 concurrent VUs against public endpoints only.
 * Realistic authenticated / per-user flows: use scripts/load-test-api-v1.js with K6_MULTI_USER + K6_POOL_COUNT.
 *
 * Run:
 *   k6 run deployment/k6/staged-public-smoke.js -e BASE_URL=https://staging.example.com
 * Optional bearer (still one shared token — not a user pool):
 *   k6 run ... -e API_TOKEN=...
 *
 * Strict enterprise targets (often fails on small instances / shared runners):
 *   k6 run ... -e K6_STRICT=1
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const base = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const token = __ENV.API_TOKEN || '';
const strict = __ENV.K6_STRICT === '1' || __ENV.K6_STRICT === 'true';

const headers = token ? { Authorization: `Bearer ${token}` } : {};

export const options = {
  scenarios: {
    stage_10: {
      executor: 'constant-vus',
      startTime: '0s',
      vus: 10,
      duration: '30s',
      gracefulStop: '15s',
    },
    stage_50: {
      executor: 'constant-vus',
      startTime: '40s',
      vus: 50,
      duration: '45s',
      gracefulStop: '20s',
    },
    stage_100: {
      executor: 'constant-vus',
      startTime: '95s',
      vus: 100,
      duration: '60s',
      gracefulStop: '30s',
    },
  },
  thresholds: strict
    ? {
        http_req_failed: ['rate==0'],
        http_req_duration: ['p(95)<500'],
      }
    : {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<3000'],
      },
};

export default function () {
  let res = http.get(`${base}/api/health`, { headers });
  check(res, { 'health 200': (r) => r.status === 200 });
  res = http.get(`${base}/ping`, { headers });
  check(res, { 'ping ok': (r) => r.status === 200 || r.status === 204 });
  sleep(0.2);
}
