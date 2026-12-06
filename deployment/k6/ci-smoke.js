/**
 * CI/local smoke: low VUs against health + ping (no auth).
 * GitHub Actions: docker run grafana/k6 run deployment/k6/ci-smoke.js -e BASE_URL=http://127.0.0.1:8000
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const base = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const vus = Number(__ENV.K6_CI_VUS || 5);
const duration = __ENV.K6_CI_DURATION || '25s';

export const options = {
  scenarios: {
    ci_smoke: {
      executor: 'constant-vus',
      vus,
      duration,
    },
  },
  thresholds: {
    // Shared runners vary; strict prod gates use deployment/k6/*.js against staging/prod.
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<8000'],
  },
};

export default function () {
  let res = http.get(`${base}/api/health`);
  check(res, { 'health 200': (r) => r.status === 200 });
  res = http.get(`${base}/ping`);
  check(res, { 'ping ok': (r) => r.status === 200 || r.status === 204 });
  sleep(0.15);
}
