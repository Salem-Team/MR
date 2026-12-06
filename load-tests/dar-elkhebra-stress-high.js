import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  insecureSkipTLSVerify: true,
  scenarios: {
    stress: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '1m', target: 300 },
        { duration: '2m', target: 400 },
        { duration: '2m', target: 500 },
        { duration: '2m', target: 600 },
      ],
      gracefulRampDown: '20s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.03'],
    http_req_duration: ['p(95)<800'],
  },
};

const BASE = 'https://127.0.0.1';
const HDR = { Host: 'dar-elkhebra.rootk-eg.com' };

export default function () {
  const r = Math.random();
  const res =
    r < 0.55
      ? http.get(`${BASE}/ping`, { headers: HDR })
      : http.get(`${BASE}/api/health`, { headers: HDR });
  check(res, { 'status 200': (x) => x.status === 200 });
  sleep(0.5 + Math.random() * 1.5);
}
