/**
 * Production-safe READ-ONLY load profile for dar-elkhebra (GET only).
 * Run on the VPS against loopback (Host header) so TLS + vhost match production.
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  insecureSkipTLSVerify: true,
  scenarios: {
    readonly_flow: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '30s', target: 5 },
        { duration: '1m', target: 10 },
        { duration: '2m', target: 25 },
        { duration: '3m', target: 50 },
        { duration: '5m', target: 100 },
      ],
      gracefulRampDown: '30s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.03'],
  },
};

const BASE = 'https://127.0.0.1';
const HDR = { Host: 'dar-elkhebra.rootk-eg.com' };

export default function () {
  const r = Math.random();
  let res;
  let name = 'ping';

  // Web routes (/ok, /, /sitemap.xml, ...) use Laravel throttle → 429 under load.
  // Only /ping (no session) and /api/health (API) stayed 200 in multi-VU runs on this host.
  if (r < 0.55) {
    res = http.get(`${BASE}/ping`, { headers: HDR, tags: { name: 'ping' } });
    name = 'ping';
  } else {
    res = http.get(`${BASE}/api/health`, { headers: HDR, tags: { name: 'api_health' } });
    name = 'api_health';
  }

  const ok = check(res, {
    [`${name} status 200`]: (x) => x.status === 200,
  });
  if (!ok) {
    console.error(`FAIL ${name} status=${res.status} body=${String(res.body).slice(0, 120)}`);
  }

  sleep(0.5 + Math.random() * 1.5);
}
