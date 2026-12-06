/**
 * After baseline capacity is known, step up VUs to find first failure/degradation.
 * Same read-only mix as dar-elkhebra-readonly-rps.js (ping + /api/health only).
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  insecureSkipTLSVerify: true,
  scenarios: {
    stress: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '1m', target: 100 },
        { duration: '2m', target: 150 },
        { duration: '2m', target: 200 },
        { duration: '2m', target: 250 },
        { duration: '2m', target: 300 },
      ],
      gracefulRampDown: '20s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.03'],
    http_req_duration: ['p(95)<500'],
  },
};

const BASE = 'https://127.0.0.1';
const HDR = { Host: 'dar-elkhebra.rootk-eg.com' };

export default function () {
  const r = Math.random();
  let res;
  let name = 'ping';
  if (r < 0.55) {
    res = http.get(`${BASE}/ping`, { headers: HDR, tags: { name: 'ping' } });
    name = 'ping';
  } else {
    res = http.get(`${BASE}/api/health`, { headers: HDR, tags: { name: 'api_health' } });
    name = 'api_health';
  }
  check(res, { [`${name} 200`]: (x) => x.status === 200 });
  sleep(0.5 + Math.random() * 1.5);
}
