/**
 * k6: مسارات API حقيقية (تسجيل + موظفين + لوحة CRM).
 *
 * متعدد المستخدمين (مستحسن لـ 10/50/100 VU دون 429 لكل مستخدم):
 *   QA_SEED_K6_POOL=true php artisan db:seed --class=QaCertificationUsersSeeder
 *   k6 run -e K6_CERT_MODE=1 -e K6_MULTI_USER=1 -e K6_POOL_COUNT=100 -e K6_POOL_PASSWORD=QaSuper_Cert_2026! \
 *     -e BASE_URL=... -e K6_PLATEAU_VUS=100 ...
 *
 * تفادي ازدحام php artisan serve (معالج طلب واحد): عدة عمليات على منافذ مختلفة:
 *   -e K6_BASE_URL_POOL=http://127.0.0.1:8002,http://127.0.0.1:8003,...
 * انظر: deployment/k6/run-cert-multi-worker.ps1
 *
 * تثبيت k6: https://k6.io/docs/get-started/installation/
 */
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Rate } from 'k6/metrics';
import { SharedArray } from 'k6/data';

const loginDuration = new Trend('api_login_duration_ms', true);
const employeesDuration = new Trend('api_employees_duration_ms', true);
const dashboardDuration = new Trend('api_crm_dashboard_duration_ms', true);
const authFailRate = new Rate('api_auth_failures');
const employeesOk = new Rate('api_employees_ok');
const dashboardOk = new Rate('api_dashboard_ok');

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const EMAIL = __ENV.API_EMAIL || '';
const PASSWORD = __ENV.API_PASSWORD || '';

function parseBaseUrlPool() {
  const raw = String(__ENV.K6_BASE_URL_POOL || '').trim();
  if (!raw) {
    return [];
  }
  return raw
    .split(',')
    .map((s) => s.trim().replace(/\/$/, ''))
    .filter(Boolean);
}

const BASE_URL_POOL = parseBaseUrlPool();

/** أول عنوان للـ setup()؛ توزيع حسب __VU في السيناريو الافتراضي */
function defaultBase() {
  if (BASE_URL_POOL.length > 0) {
    return BASE_URL_POOL[0];
  }
  return BASE;
}

function baseForVu() {
  if (BASE_URL_POOL.length > 0) {
    return BASE_URL_POOL[(__VU - 1) % BASE_URL_POOL.length];
  }
  return BASE;
}

const certMode = __ENV.K6_CERT_MODE === '1' || __ENV.K6_CERT_MODE === 'true';
const certLocal = __ENV.K6_CERT_LOCAL === '1' || __ENV.K6_CERT_LOCAL === 'true';
const reuseSetupToken =
  __ENV.K6_REUSE_SETUP_TOKEN === '1' || __ENV.K6_REUSE_SETUP_TOKEN === 'true';
const stressManyVus =
  __ENV.K6_STRESS_MANY_VUS === '1' || __ENV.K6_STRESS_MANY_VUS === 'true';
const plateauVus = Math.max(0, parseInt(__ENV.K6_PLATEAU_VUS || '0', 10) || 0);
const multiUser =
  __ENV.K6_MULTI_USER === '1' || __ENV.K6_MULTI_USER === 'true';

const poolCount = Math.max(0, parseInt(__ENV.K6_POOL_COUNT || '0', 10) || 0);
const poolPassword = __ENV.K6_POOL_PASSWORD || PASSWORD || '';

/** Sanctum API cookie (HttpOnly) when JSON omits accessToken — production default. */
const API_TOKEN_COOKIE = __ENV.API_TOKEN_COOKIE_NAME || 'crm_api_token';

function loginResponseHasSession(r) {
  try {
    const j = r.json();
    if (typeof j?.accessToken === 'string' && j.accessToken.length > 10) {
      return true;
    }
  } catch {
    // ignore
  }
  const c = r.cookies[API_TOKEN_COOKIE];
  return !!(c && c[0] && String(c[0].value || '').length > 10);
}

function buildCredentialPool() {
  if (poolCount > 0 && poolPassword) {
    const out = [];
    for (let i = 1; i <= poolCount; i++) {
      const n = String(i).padStart(3, '0');
      out.push({
        email: `qa.k6.${n}@tenant.example.test`,
        password: poolPassword,
      });
    }
    return out;
  }
  if (EMAIL && PASSWORD) {
    return [{ email: EMAIL, password: PASSWORD }];
  }
  return [];
}

const credentialPool = new SharedArray('credentialPool', function () {
  return buildCredentialPool();
});

function sharedTokenSafeStages() {
  return [
    { duration: '20s', target: 1 },
    { duration: '2m20s', target: 1 },
    { duration: '20s', target: 0 },
  ];
}

function useSharedTokenSafeStages() {
  return (
    reuseSetupToken &&
    !multiUser &&
    EMAIL &&
    PASSWORD &&
    certMode &&
    !certLocal &&
    !stressManyVus &&
    plateauVus <= 0
  );
}

function buildStages() {
  if (!certMode) {
    return [
      { duration: '30s', target: 10 },
      { duration: '1m', target: 50 },
      { duration: '1m', target: 100 },
      { duration: '30s', target: 0 },
    ];
  }
  if (plateauVus > 0) {
    const n = Math.min(plateauVus, 500);
    // الإنتاج: throttle مسار تسجيل الدخول غالباً 10 طلبات/دقيقة لكل IP — يجب أن يتسع منتصف المسرع لتوزيع أول تسجيل لكل VU.
    const midSec = Math.max(90, parseInt(__ENV.K6_PLATEAU_MID_SEC || '150', 10) || 150);
    return [
      { duration: '30s', target: n },
      { duration: `${midSec}s`, target: n },
      { duration: '30s', target: 0 },
    ];
  }
  if (certLocal) {
    return [
      { duration: '15s', target: 3 },
      { duration: '45s', target: 3 },
      { duration: '15s', target: 5 },
      { duration: '45s', target: 5 },
      { duration: '15s', target: 0 },
    ];
  }
  if (useSharedTokenSafeStages()) {
    return sharedTokenSafeStages();
  }
  return [
    { duration: '20s', target: 10 },
    { duration: '40s', target: 10 },
    { duration: '30s', target: 50 },
    { duration: '40s', target: 50 },
    { duration: '30s', target: 100 },
    { duration: '40s', target: 100 },
    { duration: '20s', target: 0 },
  ];
}

function postLoginWithCredentials(base, email, password, cookieJar) {
  const url = `${base}/api/v1/auth/login`;
  const body = JSON.stringify({
    email,
    password,
  });
  const params = {
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    tags: { name: 'POST /api/v1/auth/login' },
    responseCallback: http.expectedStatuses(201, 400, 401, 403, 422, 429),
  };
  if (cookieJar) {
    params.jar = cookieJar;
  }
  const res = http.post(url, body, params);
  loginDuration.add(res.timings.duration);
  const ok = check(res, {
    'login 201': (r) => r.status === 201,
    'login has session': (r) => r.status === 201 && loginResponseHasSession(r),
  });
  if (!ok) authFailRate.add(1);
  else authFailRate.add(0);
  let token = '';
  try {
    token = res.json('accessToken') || '';
  } catch {
    token = '';
  }
  if (res.status !== 201) {
    return '';
  }
  if (!loginResponseHasSession(res)) {
    return '';
  }
  if (token) {
    return token;
  }
  // HttpOnly cookie: يجب تمرير نفس الـ jar لطلبات /api/* (لا يُستخدم مع setup() بدون jar).
  return cookieJar ? '__use_cookie__' : '';
}

function postLogin(base, cookieJar) {
  return postLoginWithCredentials(base ?? defaultBase(), EMAIL, PASSWORD, cookieJar);
}

function buildThresholds() {
  const strictBiz = {
    http_req_failed: ['rate<0.001'],
    http_req_duration: certLocal
      ? ['p(95)<8000', 'max<20000']
      : ['p(95)<500', 'max<3000'],
    api_employees_ok: ['rate>0.99'],
    api_dashboard_ok: ['rate>0.99'],
    api_auth_failures: ['rate<0.01'],
  };

  if (multiUser && credentialPool.length > 0) {
    // مع K6_BASE_URL_POOL: لا تُحتسب أزمنة تسجيل الدخول (bcrypt + boot) ضمن p95 العام.
    // يُقاس مسار الأعمال فقط: employees + crm dashboard.
    if (BASE_URL_POOL.length > 0) {
      const sqliteRelax =
        __ENV.K6_DB_SQLITE === '1' || __ENV.K6_DB_SQLITE === 'true';
      // SQLite: قفل الملف يفرض تسلسلاً — p95<500ms غير واقعي مع عدة عمليات PHP متزامنة.
      const bizP95 = sqliteRelax ? '5000' : '500';
      const bizMax = sqliteRelax ? '12000' : '2500';
      return {
        http_req_failed: ['rate<0.001'],
        [`http_req_duration{name:GET /api/v1/employees}`]: [
          `p(95)<${bizP95}`,
          `max<${bizMax}`,
        ],
        [`http_req_duration{name:GET /api/v1/crm/dashboard}`]: [
          `p(95)<${bizP95}`,
          `max<${bizMax}`,
        ],
        api_login_duration_ms: certLocal
          ? ['p(95)<15000']
          : ['p(95)<3000', 'max<8000'],
        api_employees_ok: ['rate>0.99'],
        api_dashboard_ok: ['rate>0.99'],
        api_auth_failures: ['rate<0.01'],
      };
    }
    return strictBiz;
  }
  if (reuseSetupToken && EMAIL && PASSWORD && !multiUser) {
    return {
      http_req_failed: ['rate<0.02'],
      http_req_duration: certLocal
        ? ['p(95)<8000', 'max<20000']
        : ['p(95)<500', 'max<3000'],
      api_employees_ok: ['rate>0.99'],
      api_dashboard_ok: ['rate>0.99'],
    };
  }
  if (certMode) {
    if (certLocal) {
      return {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<6000', 'max<15000'],
        api_auth_failures: ['rate<0.02'],
      };
    }
    // Plateau + حساب API واحد (Sanctum): api:user:{id} ≈ 300/د — يجب قياس نجاح employees/dashboard أيضاً.
    if (plateauVus > 0) {
      return {
        http_req_failed: ['rate<0.001'],
        http_req_duration: ['p(95)<500', 'max<2000'],
        api_auth_failures: ['rate<0.001'],
        api_employees_ok: ['rate>0.99'],
        api_dashboard_ok: ['rate>0.99'],
      };
    }
    return {
      http_req_failed: ['rate<0.001'],
      http_req_duration: ['p(95)<500', 'max<2000'],
      api_auth_failures: ['rate<0.001'],
    };
  }
  return {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<5000'],
    api_auth_failures: ['rate<0.1'],
  };
}

export const options = {
  stages: buildStages(),
  thresholds: buildThresholds(),
};

export function setup() {
  if (multiUser || !reuseSetupToken || !EMAIL || !PASSWORD) {
    return {};
  }
  const token = postLogin(defaultBase(), null);
  return { token: token || '' };
}

/** لكل VU — عزل وقت التشغيل في k6 (token واحد لكل VU بعد أول تسجيل) */
let vuToken = '';
/** Cookie jar لمسار الإنتاج: accessToken داخل HttpOnly cookie وليس في JSON */
let vuJar = null;
/** يثبت مع أول iteration — يطابق أحد خوادم الـ pool عند التوازي */
let vuBase = '';

export default function (data) {
  if (!vuBase) {
    vuBase = baseForVu();
  }

  if ((!EMAIL || !PASSWORD) && credentialPool.length === 0) {
    const r = http.get(`${vuBase}/ping`, {
      tags: { name: 'GET /ping' },
      responseCallback: http.expectedStatuses(200),
    });
    check(r, { 'ping 200': (x) => x.status === 200 });
    sleep(0.3);
    return;
  }

  let token = '';

  if (multiUser && credentialPool.length > 0) {
    const cred = credentialPool[(__VU - 1) % credentialPool.length];
    if (!vuToken) {
      if (!vuJar) {
        vuJar = new http.CookieJar();
      }
      // نفس عنوان IP لجميع الـ VU: حدّ Laravel لـ POST login غالباً per-IP (10/دقيقة إن لم يُفعّل LOAD_TEST_RELAX_API_LOGIN).
      // K6_LOGIN_SPACING_SEC=6.5 يبطّئ أول تسجيل لكل VU (مثلاً 100 مستخدم ≈ 10 دقائق توزيع) أو شغّل الاختبار على خادم فيه LOAD_TEST_RELAX_API_LOGIN=true (Staging فقط).
      const spacing = Math.max(0, parseFloat(__ENV.K6_LOGIN_SPACING_SEC || '0') || 0);
      if (spacing > 0) {
        sleep(((__VU - 1) % Math.max(1, credentialPool.length)) * spacing);
      } else {
        sleep((((__VU - 1) % 60) * 0.08) % 4.8);
      }
      vuToken = postLoginWithCredentials(vuBase, cred.email, cred.password, vuJar);
    }
    token = vuToken;
  } else if (reuseSetupToken && data && data.token) {
    token = data.token;
  } else {
    if (!vuJar) {
      vuJar = new http.CookieJar();
    }
    if (!vuToken) {
      const spacing = Math.max(0, parseFloat(__ENV.K6_LOGIN_SPACING_SEC || '0') || 0);
      if (spacing > 0) {
        sleep(((__VU - 1) % 120) * spacing);
      } else {
        sleep((((__VU - 1) % 60) * 0.08) % 4.8);
      }
      vuToken = postLogin(vuBase, vuJar);
    }
    token = vuToken;
  }

  const cookieSession = token === '__use_cookie__';
  const bearer = cookieSession ? '' : token;

  if (!bearer && !cookieSession) {
    sleep(0.5);
    return;
  }

  const authHeaders = {
    Accept: 'application/json',
  };
  if (bearer) {
    authHeaders.Authorization = `Bearer ${bearer}`;
  }

  const empOpts = {
    headers: authHeaders,
    tags: { name: 'GET /api/v1/employees' },
    responseCallback: http.expectedStatuses(200, 401, 403, 429),
  };
  if (vuJar) {
    empOpts.jar = vuJar;
  }

  const emp = http.get(`${vuBase}/api/v1/employees?per_page=5`, empOpts);
  employeesDuration.add(emp.timings.duration);
  check(emp, {
    'employees 200': (r) => r.status === 200,
  });
  employeesOk.add(emp.status === 200 ? 1 : 0);

  const dashOpts = {
    headers: authHeaders,
    tags: { name: 'GET /api/v1/crm/dashboard' },
    responseCallback: http.expectedStatuses(200, 401, 403, 429),
  };
  if (vuJar) {
    dashOpts.jar = vuJar;
  }

  const dash = http.get(`${vuBase}/api/v1/crm/dashboard`, dashOpts);
  dashboardDuration.add(dash.timings.duration);
  check(dash, {
    'crm dashboard 200': (r) => r.status === 200,
  });
  dashboardOk.add(dash.status === 200 ? 1 : 0);

  const iterSleep = parseFloat(__ENV.K6_ITER_SLEEP_SEC || '0.2');
  sleep(Number.isFinite(iterSleep) && iterSleep >= 0 ? iterSleep : 0.2);
}
