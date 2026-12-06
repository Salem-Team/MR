import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter, Rate, Trend } from 'k6/metrics';

const BASE_URL = (__ENV.BASE_URL || 'https://127.0.0.1').replace(/\/$/, '');
const HOST_HEADER = __ENV.HOST_HEADER || 'dar-elkhebra.rootk-eg.com';
/** Public browser origin; must match SANCTUM_STATEFUL_DOMAINS for session + /api/v1/*. */
const ORIGIN_URL = (__ENV.ORIGIN_URL || __ENV.APP_PUBLIC_URL || BASE_URL).replace(/\/$/, '');
const LOGIN_PATH = __ENV.LOGIN_PATH || '/login';
const DASHBOARD_PATH = __ENV.DASHBOARD_PATH || '/dashboard';
const PROJECTS_API = __ENV.PROJECTS_API || '/api/v1/projects';
const CLIENTS_API = __ENV.CLIENTS_API || '/api/v1/clients';
const FINANCIALS_API = __ENV.FINANCIALS_API || '/api/crm/dashboard';
const INCLUDE_CRM = __ENV.INCLUDE_CRM === '1';

const USERS_JSON = __ENV.TEST_USERS_JSON;
if (USERS_JSON === undefined || USERS_JSON === '') {
  throw new Error(
    'Set TEST_USERS_JSON to the JSON array from: php artisan loadtest:provision-users --json-out=storage/app/loadtest-credentials.json'
  );
}

const USERS = JSON.parse(USERS_JSON);
if (!Array.isArray(USERS) || USERS.length === 0) {
  throw new Error('TEST_USERS_JSON must be a non-empty JSON array of {email,password}.');
}

const loginSuccess = new Rate('login_success_rate');
const sessionBreak = new Rate('session_break_rate');
const loginDuration = new Trend('login_duration', true);
const dashboardDuration = new Trend('dashboard_duration', true);
const projectsDuration = new Trend('projects_duration', true);
const clientsDuration = new Trend('clients_duration', true);
const financialsDuration = new Trend('financials_duration', true);
const authFailures = new Counter('auth_failures');

const POOL_SIZE = USERS.length;
const CAP = __ENV.STAGE_MAX_TARGET !== undefined ? Number(__ENV.STAGE_MAX_TARGET) : null;

function capTarget(n) {
  const v = Number(n);
  let t = Math.min(v, POOL_SIZE);
  if (CAP !== null && !Number.isNaN(CAP) && CAP > 0) {
    t = Math.min(t, CAP);
  }
  return t;
}

const STAGES =
  __ENV.COMPACT_HIGH_STAGES === '1'
    ? [
        { duration: '20s', target: capTarget(5) },
        { duration: '30s', target: capTarget(25) },
        { duration: '35s', target: capTarget(50) },
        { duration: '35s', target: capTarget(60) },
        { duration: '35s', target: capTarget(75) },
      ]
    : __ENV.COMPACT_STAGES === '1'
    ? [
        { duration: '20s', target: capTarget(5) },
        { duration: '35s', target: capTarget(10) },
        { duration: '45s', target: capTarget(25) },
        { duration: '45s', target: capTarget(50) },
      ]
    : [
        { duration: '30s', target: capTarget(5) },
        { duration: '1m', target: capTarget(10) },
        { duration: '2m', target: capTarget(25) },
        { duration: '3m', target: capTarget(50) },
        { duration: '5m', target: capTarget(75) },
        { duration: '5m', target: capTarget(100) },
      ];

const thresholds = {};
if (__ENV.SMOKE === '1' && __ENV.RELAX_SMOKE_THRESHOLDS === '1') {
  thresholds.http_req_failed = [{ threshold: 'rate<0.25', abortOnFail: false }];
  thresholds['http_req_failed{flow:critical}'] = ['rate<0.15'];
  thresholds.login_success_rate = ['rate>0.80'];
  thresholds.session_break_rate = ['rate<0.15'];
  thresholds.checks = ['rate>0.75'];
  thresholds.login_duration = ['p(95)<5000'];
  thresholds.dashboard_duration = ['p(95)<5000'];
  thresholds.projects_duration = ['p(95)<8000'];
  thresholds.clients_duration = ['p(95)<8000'];
} else {
  thresholds.http_req_failed = [{ threshold: 'rate<0.25', abortOnFail: false }];
  thresholds['http_req_failed{flow:critical}'] = [{ threshold: 'rate<0.03', abortOnFail: false }];
  thresholds.login_success_rate = [{ threshold: 'rate>0.98', abortOnFail: true, delayAbortEval: '45s' }];
  thresholds.session_break_rate = [{ threshold: 'rate<0.02', abortOnFail: true, delayAbortEval: '45s' }];
  thresholds.checks = ['rate>0.97'];
  thresholds.login_duration = ['p(95)<2500'];
  thresholds.dashboard_duration = ['p(95)<2500'];
  thresholds.projects_duration = ['p(95)<3000'];
  thresholds.clients_duration = ['p(95)<3000'];
}
if (INCLUDE_CRM) {
  thresholds.financials_duration = ['p(95)<3500'];
}

export const options = {
  insecureSkipTLSVerify: true,
  discardResponseBodies: false,
  scenarios: {
    real_user_flow:
      __ENV.SMOKE === '1'
        ? {
            executor: 'per-vu-iterations',
            vus: Number(__ENV.SMOKE_VUS || 1),
            iterations: Number(__ENV.SMOKE_ITERATIONS || 2),
            maxDuration: __ENV.SMOKE_MAX_DURATION || '2m',
          }
        : {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: STAGES,
            gracefulRampDown: '45s',
          },
  },
  thresholds,
};

function headers(extra = {}) {
  const h = {
    'User-Agent': 'k6-real-user-flow/2.0',
    Accept: 'text/html,application/json,*/*',
    ...extra,
  };
  try {
    const host = new URL(BASE_URL).hostname;
    if (host === '127.0.0.1' || host === 'localhost' || host === '::1') {
      h.Host = HOST_HEADER;
    }
  } catch (_) {
    h.Host = HOST_HEADER;
  }
  return h;
}

function think(minSec = 1, maxSec = 3) {
  sleep(minSec + Math.random() * (maxSec - minSec));
}

function shuffle(arr) {
  const a = arr.slice();
  for (let i = a.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [a[i], a[j]] = [a[j], a[i]];
  }
  return a;
}

function parseCsrfToken(body) {
  const fromMeta = body.match(/<meta name="csrf-token" content="([^"]+)"/i);
  if (fromMeta && fromMeta[1]) return fromMeta[1];
  const fromInput = body.match(/name="_token"\s+value="([^"]+)"/i);
  if (fromInput && fromInput[1]) return fromInput[1];
  return null;
}

let isAuthenticated = false;

function loginOnce(user) {
  if (isAuthenticated) return true;

  const loginPageRes = http.get(`${BASE_URL}${LOGIN_PATH}`, {
    headers: headers({
      Origin: ORIGIN_URL,
      Referer: `${ORIGIN_URL}${LOGIN_PATH}`,
    }),
    redirects: 2,
    tags: { name: 'login_page', flow: 'critical' },
  });

  const pageOk = check(loginPageRes, {
    'login page status is 200': (r) => r.status === 200,
    'login page has body': (r) => !!r.body && r.body.length > 0,
  });

  const csrf = parseCsrfToken(loginPageRes.body || '');
  if (!pageOk || !csrf) {
    loginSuccess.add(false);
    authFailures.add(1);
    return false;
  }

  const payload = {
    _token: csrf,
    email: user.email,
    password: user.password,
    remember: 'on',
  };

  const loginRes = http.post(`${BASE_URL}${LOGIN_PATH}`, payload, {
    headers: headers({
      'Content-Type': 'application/x-www-form-urlencoded',
      Origin: ORIGIN_URL,
      Referer: `${ORIGIN_URL}${LOGIN_PATH}`,
    }),
    redirects: 0,
    // 302 is expected here; keep outside strict "critical 2xx" failure budget.
    tags: { name: 'login_submit', flow: 'auth' },
  });

  loginDuration.add(loginRes.timings.duration);

  const loginOk = check(loginRes, {
    'login redirects (302/303)': (r) => r.status === 302 || r.status === 303,
  });
  if (!loginOk) {
    loginSuccess.add(false);
    authFailures.add(1);
    return false;
  }

  const postLoginDashboard = http.get(`${BASE_URL}${DASHBOARD_PATH}`, {
    headers: headers({
      Origin: ORIGIN_URL,
      Referer: `${ORIGIN_URL}${LOGIN_PATH}`,
    }),
    redirects: 1,
    tags: { name: 'post_login_dashboard', flow: 'critical' },
  });
  const authenticated = check(postLoginDashboard, {
    'post-login dashboard 200': (r) => r.status === 200,
  });

  loginSuccess.add(authenticated);
  if (!authenticated) authFailures.add(1);
  isAuthenticated = authenticated;
  if (authenticated) {
    http.get(`${BASE_URL}/sanctum/csrf-cookie`, {
      headers: headers({
        Origin: ORIGIN_URL,
        Referer: `${ORIGIN_URL}${DASHBOARD_PATH}`,
      }),
      tags: { name: 'sanctum_csrf_cookie', flow: 'critical' },
    });
  }
  return authenticated;
}

function refreshSanctumCookie() {
  http.get(`${BASE_URL}/sanctum/csrf-cookie`, {
    headers: headers({
      Origin: ORIGIN_URL,
      Referer: `${ORIGIN_URL}${DASHBOARD_PATH}`,
    }),
    tags: { name: 'sanctum_csrf_refresh', flow: 'critical' },
  });
}

function getJson(user, path, tagName, trendMetric) {
  const opts = {
    headers: headers({
      Accept: 'application/json,text/plain,*/*',
      'X-Requested-With': 'XMLHttpRequest',
      Origin: ORIGIN_URL,
      Referer: `${ORIGIN_URL}${DASHBOARD_PATH}`,
    }),
    tags: { name: tagName, flow: 'critical' },
  };
  let res = http.get(`${BASE_URL}${path}`, opts);

  trendMetric.add(res.timings.duration);

  // Session cookie can expire/rotate. Retry once after refreshing csrf cookie.
  if (res.status === 401 || res.status === 419) {
    refreshSanctumCookie();
    const retry = http.get(`${BASE_URL}${path}`, opts);
    trendMetric.add(retry.timings.duration);
    if (retry.status !== res.status) {
      res = retry;
    }
    if (res.status === 401 || res.status === 419) {
      isAuthenticated = false;
    }
    if ((res.status === 401 || res.status === 419) && loginOnce(user)) {
      const reloginRetry = http.get(`${BASE_URL}${path}`, opts);
      trendMetric.add(reloginRetry.timings.duration);
      res = reloginRetry;
    }
  }

  const statusOk = res.status === 200;
  let hasStructure = false;
  try {
    const parsed = res.json();
    hasStructure = parsed !== null && (Array.isArray(parsed) || typeof parsed === 'object');
  } catch (_) {
    hasStructure = false;
  }

  check(res, {
    [`${tagName} status 200`]: () => statusOk,
    [`${tagName} has JSON`]: () => hasStructure,
  });

  if (__ENV.DEBUG_HTTP === '1' && !statusOk) {
    console.log(`DEBUG ${tagName} status=${res.status} body=${String(res.body).slice(0, 180)}`);
  }

  if (res.status === 401 || res.status === 419) {
    sessionBreak.add(true);
    isAuthenticated = false;
  } else {
    sessionBreak.add(false);
  }
}

export function setup() {
  // Printed once; use for run documentation (pool size caps stage targets).
  console.log(JSON.stringify({ poolSize: POOL_SIZE, stages: STAGES, origin: ORIGIN_URL }));
  return {};
}

export default function () {
  const user = USERS[(__VU - 1) % USERS.length];
  if (!loginOnce(user)) {
    think(1, 2);
    return;
  }

  const dashboardRes = http.get(`${BASE_URL}${DASHBOARD_PATH}`, {
    headers: headers({
      Origin: ORIGIN_URL,
      Referer: `${ORIGIN_URL}${LOGIN_PATH}`,
    }),
    tags: { name: 'dashboard_page', flow: 'critical' },
  });
  dashboardDuration.add(dashboardRes.timings.duration);

  const dashboardOk = check(dashboardRes, {
    'dashboard status 200': (r) => r.status === 200,
    'dashboard not redirected to login': (r) => !(r.status === 302 && String(r.headers.Location || '').includes('/login')),
  });

  if (
    dashboardRes.status === 401 ||
    dashboardRes.status === 419 ||
    (dashboardRes.status === 302 && String(dashboardRes.headers.Location || '').includes('/login'))
  ) {
    sessionBreak.add(true);
    isAuthenticated = false;
  } else {
    sessionBreak.add(false);
  }

  think(1, 3);

  const steps = shuffle([
    () => getJson(user, PROJECTS_API, 'api_projects', projectsDuration),
    () => getJson(user, CLIENTS_API, 'api_clients', clientsDuration),
  ]);
  steps.forEach((fn) => {
    fn();
    think(1, 3);
  });

  if (INCLUDE_CRM) {
    getJson(user, FINANCIALS_API, 'api_financials', financialsDuration);
    think(1, 3);
  }
}
