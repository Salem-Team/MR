/**
 * Load testing with k6.
 * Install: https://k6.io/docs/get-started/installation/
 * Run: k6 run scripts/load-test.js
 * With base URL: k6 run -e BASE_URL=http://127.0.0.1:8000 scripts/load-test.js
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  stages: [
    { duration: '30s', target: 100 },
    { duration: '1m', target: 1000 },
    { duration: '30s', target: 0 },
  ],
  thresholds: {
    http_req_duration: ['p(95)<2000'],
    http_req_failed: ['rate<0.01'],
  },
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';

export default function () {
  const r = http.get(`${BASE}/api/health`);
  check(r, { 'status 200': (res) => res.status === 200 });
  sleep(0.5);
}
