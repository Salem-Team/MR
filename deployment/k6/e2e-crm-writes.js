/**
 * k6 — اختبار حمل طرف-لطرف مع كتابة حقيقية (إنشاء مشروع + مهمة + تبديل حالة).
 *
 * ⚠️ ينشئ سجلات حقيقية في قاعدة البيانات. يُفضّل بيئة staging أو حذف دوري للمشاريع باسم k6-e2e-*
 *
 * تشغيل من الـ VPS فقط:
 *   export BASE_URL="https://dar-elkhebra.rootk-eg.com"
 *   export K6_EMAIL="superadmin@admin.com"
 *   export K6_PASSWORD="***"
 *   export K6_VUS=10
 *   export K6_DURATION=90s
 *   k6 run deployment/k6/e2e-crm-writes.js
 *
 * لتكرار سيناريوهات 10 / 25 / 50 / 75 مستخدم: غيّر K6_VUS وK6_DURATION بين التشغيلات واحفظ المخرجات.
 *
 * K6_ITER_PACE_SEC: تباعد بداية كل تكرار (افتراضي 4) — ضروري من نفس IP بسبب ThrottleWeb للزائر (~120 طلب/دقيقة).
 * جدولة سريعة من الـ VPS: انظر deployment/k6/run-e2e-sweeps.sh
 */
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Rate, Counter } from 'k6/metrics';

const tLogin = new Trend('e2e_login_ms');
const tDash = new Trend('e2e_dashboard_ms');
const tNotif = new Trend('e2e_notifications_ms');
const tUpd = new Trend('e2e_dashboard_updates_ms');
const tProjIdx = new Trend('e2e_projects_index_ms');
const tProjCreate = new Trend('e2e_project_create_ms');
const tTaskCreate = new Trend('e2e_task_create_ms');
const tTaskToggle = new Trend('e2e_task_toggle_ms');
const tFinance = new Trend('e2e_finance_get_ms');
const tLogout = new Trend('e2e_logout_ms');

const errRate = new Rate('e2e_errors');
const writesOk = new Counter('e2e_writes_success');
const writesFail = new Counter('e2e_writes_failed');

function baseUrl() {
  return (__ENV.BASE_URL || 'https://dar-elkhebra.rootk-eg.com').replace(/\/$/, '');
}

function xsrfFromResponse(res) {
  const list = res.cookies && res.cookies['MR-XSRF-TOKEN'];
  if (!list || !list[0]) return '';
  try {
    return decodeURIComponent(list[0].value);
  } catch (e) {
    return list[0].value;
  }
}

function htmlHeaders(BASE, xsrf, referer) {
  return {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'text/html,application/xhtml+xml',
    'X-XSRF-TOKEN': xsrf,
    Referer: referer || BASE + '/',
  };
}

function jsonHeaders(BASE, xsrf, referer) {
  return {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
    'X-XSRF-TOKEN': xsrf,
    Referer: referer || BASE + '/dashboard',
  };
}

function postFormHeaders(BASE, xsrf, referer) {
  return {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'text/html,application/xhtml+xml',
    'Content-Type': 'application/x-www-form-urlencoded',
    'X-XSRF-TOKEN': xsrf,
    Referer: referer || BASE + '/',
  };
}

export const options = {
  vus: Number(__ENV.K6_VUS || 10),
  duration: __ENV.K6_DURATION || '90s',
  // بعد النشر + RESILIENCE_WEB_THROTTLE_TRUSTED_IPS يُتوقع rate أقل؛ عتبات صارمة: rate<0.05 يدوياً
  thresholds: {
    http_req_failed: ['rate<0.30'],
    e2e_errors: ['rate<0.25'],
    e2e_login_ms: ['p(95)<15000'],
    e2e_project_create_ms: ['p(95)<20000'],
    e2e_task_create_ms: ['p(95)<20000'],
  },
};

export function setup() {
  if (!__ENV.K6_EMAIL || !__ENV.K6_PASSWORD) {
    throw new Error('Set K6_EMAIL and K6_PASSWORD on the server');
  }
  return { base: baseUrl() };
}

function parseIdFromLocation(loc, re) {
  if (!loc) return null;
  const m = loc.match(re);
  return m ? m[1] : null;
}

export default function (data) {
  const BASE = data.base;
  const email = __ENV.K6_EMAIL;
  const password = __ENV.K6_PASSWORD;
  const vu = __VU;
  const it = __ITER;
  const suffix = `k6-e2e-v${vu}-i${it}-${Date.now()}`;

  // تباعد جلسات جديدة من نفس IP: ThrottleWeb للزائر ~120 طلب/دقيقة/IP
  const pace = Number(__ENV.K6_ITER_PACE_SEC || 4);
  sleep(pace * 0.15 * (vu - 1) + Math.random() * pace);

  // ——— Login ———
  let t0 = Date.now();
  let res = http.get(`${BASE}/login`, { tags: { step: 'login_page' } });
  if (!check(res, { 'login page 200': (r) => r.status === 200 })) {
    errRate.add(1);
    const ra = res.headers['Retry-After'] || res.headers['retry-after'];
    const wait = res.status === 429 ? Number(ra || 65) + 2 + Math.random() * 5 : 8 + Math.random() * 7;
    sleep(wait);
    return;
  }
  let xsrf = xsrfFromResponse(res);
  const loginBody = `email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}&remember=1`;
  res = http.post(`${BASE}/login`, loginBody, {
    headers: postFormHeaders(BASE, xsrf, `${BASE}/login`),
    redirects: 5,
    tags: { step: 'login_post' },
  });
  tLogin.add(Date.now() - t0);
  if (
    !check(res, {
      'login ok': (r) => r.status === 200 || r.status === 302 || r.status === 409,
      'not 419': (r) => r.status !== 419,
    })
  ) {
    errRate.add(1);
    return;
  }

  sleep(0.3 + Math.random() * 0.7);

  // ——— Dashboard ———
  t0 = Date.now();
  res = http.get(`${BASE}/dashboard`, {
    headers: htmlHeaders(BASE, xsrfFromResponse(res), `${BASE}/login`),
    redirects: 5,
    tags: { step: 'dashboard' },
  });
  tDash.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;
  check(res, { dashboard: (r) => r.status === 200 }) || errRate.add(1);

  sleep(0.2 + Math.random() * 0.4);

  // ——— Notifications JSON ———
  t0 = Date.now();
  res = http.get(`${BASE}/notifications?per_page=20`, {
    headers: jsonHeaders(BASE, xsrf, `${BASE}/dashboard`),
    tags: { step: 'notifications' },
  });
  tNotif.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;
  check(res, { notifications: (r) => r.status === 200 }) || errRate.add(1);

  t0 = Date.now();
  res = http.get(`${BASE}/dashboard/updates`, {
    headers: jsonHeaders(BASE, xsrf, `${BASE}/dashboard`),
    tags: { step: 'dashboard_updates' },
  });
  tUpd.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;
  check(res, { 'dash updates': (r) => r.status === 200 }) || errRate.add(1);

  // ——— Projects index ———
  t0 = Date.now();
  res = http.get(`${BASE}/work/projects`, {
    headers: htmlHeaders(BASE, xsrf, `${BASE}/dashboard`),
    redirects: 5,
    tags: { step: 'projects_index' },
  });
  tProjIdx.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;
  check(res, { projects_index: (r) => r.status === 200 }) || errRate.add(1);

  sleep(0.2 + Math.random() * 0.3);

  // تحديث XSRF قبل الكتابة
  res = http.get(`${BASE}/work/projects/create`, {
    headers: htmlHeaders(BASE, xsrf, `${BASE}/work/projects`),
    redirects: 5,
    tags: { step: 'projects_create_prefetch' },
  });
  xsrf = xsrfFromResponse(res) || xsrf;

  const today = new Date().toISOString().slice(0, 10);
  const projectBody =
    `name=${encodeURIComponent('LoadTest ' + suffix)}` +
    `&status=planning` +
    `&start_date=${today}` +
    `&description=${encodeURIComponent('k6 e2e write load')}`;

  t0 = Date.now();
  res = http.post(`${BASE}/work/projects`, projectBody, {
    headers: postFormHeaders(BASE, xsrf, `${BASE}/work/projects/create`),
    redirects: 0,
    tags: { step: 'project_store' },
  });
  tProjCreate.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;

  let projectId = null;
  if (res.status === 302 || res.status === 303) {
    const loc = res.headers.Location || '';
    projectId = parseIdFromLocation(loc, /\/work\/projects\/(\d+)/);
  }
  const projOk = check(res, {
    'project create redirect': (r) => r.status === 302 || r.status === 303,
    'project id parsed': () => projectId != null,
  });
  if (!projOk) {
    errRate.add(1);
    writesFail.add(1);
    return;
  }
  writesOk.add(1);

  // متابعة إعادة التوجيه (تحديث الجلسة)
  if (res.headers.Location) {
    res = http.get(res.headers.Location.startsWith('http') ? res.headers.Location : BASE + res.headers.Location, {
      headers: htmlHeaders(BASE, xsrf, `${BASE}/work/projects`),
      redirects: 5,
      tags: { step: 'project_show_follow' },
    });
    xsrf = xsrfFromResponse(res) || xsrf;
  }

  sleep(0.2 + Math.random() * 0.3);

  res = http.get(`${BASE}/work/tasks/create`, {
    headers: htmlHeaders(BASE, xsrf, `${BASE}/work/projects/${projectId}`),
    redirects: 5,
    tags: { step: 'tasks_create_prefetch' },
  });
  xsrf = xsrfFromResponse(res) || xsrf;

  const taskBody =
    `name=${encodeURIComponent('Task ' + suffix)}` +
    `&project_id=${projectId}` +
    `&priority=medium` +
    `&status=todo`;

  t0 = Date.now();
  res = http.post(`${BASE}/work/tasks`, taskBody, {
    headers: postFormHeaders(BASE, xsrf, `${BASE}/work/tasks/create`),
    redirects: 0,
    tags: { step: 'task_store' },
  });
  tTaskCreate.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;

  let taskId = null;
  if (res.status === 302 || res.status === 303) {
    const loc = res.headers.Location || '';
    taskId = parseIdFromLocation(loc, /\/work\/tasks\/(\d+)/);
  }
  const taskOk = check(res, {
    'task create redirect': (r) => r.status === 302 || r.status === 303,
    'task id parsed': () => taskId != null,
  });
  if (!taskOk) {
    errRate.add(1);
    writesFail.add(1);
    return;
  }
  writesOk.add(1);

  if (res.headers.Location) {
    res = http.get(res.headers.Location.startsWith('http') ? res.headers.Location : BASE + res.headers.Location, {
      headers: htmlHeaders(BASE, xsrf, `${BASE}/work/projects`),
      redirects: 5,
      tags: { step: 'task_show_follow' },
    });
    xsrf = xsrfFromResponse(res) || xsrf;
  }

  sleep(0.15 + Math.random() * 0.25);

  res = http.get(`${BASE}/dashboard`, {
    headers: htmlHeaders(BASE, xsrf, `${BASE}/work/tasks/${taskId}`),
    redirects: 5,
    tags: { step: 'xsrf_refresh_toggle' },
  });
  xsrf = xsrfFromResponse(res) || xsrf;

  t0 = Date.now();
  res = http.post(
    `${BASE}/api/tasks/${taskId}/toggle-completion`,
    '',
    {
      headers: postFormHeaders(BASE, xsrf, `${BASE}/work/tasks/${taskId}`),
      redirects: 0,
      tags: { step: 'task_toggle' },
    },
  );
  tTaskToggle.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;
  const toggleOk = check(res, {
    'task toggle redirect or ok': (r) => r.status === 302 || r.status === 303 || r.status === 200,
  });
  if (!toggleOk) {
    errRate.add(1);
    writesFail.add(1);
  } else {
    writesOk.add(1);
  }

  sleep(0.2 + Math.random() * 0.3);

  // ——— Finance (قراءة فقط لتقليل المخاطر) ———
  t0 = Date.now();
  res = http.get(`${BASE}/finance`, {
    headers: htmlHeaders(BASE, xsrf, `${BASE}/dashboard`),
    redirects: 5,
    tags: { step: 'finance_get' },
  });
  tFinance.add(Date.now() - t0);
  xsrf = xsrfFromResponse(res) || xsrf;
  check(res, {
    'finance reachable': (r) => r.status === 200 || r.status === 302 || r.status === 403,
  }) || errRate.add(1);

  sleep(0.15 + Math.random() * 0.2);

  // Route::match(['get','post'], '/logout') — GET يكفي مع الكوكيز
  t0 = Date.now();
  res = http.get(`${BASE}/logout`, {
    headers: htmlHeaders(BASE, xsrf, `${BASE}/finance`),
    redirects: 0,
    tags: { step: 'logout' },
  });
  tLogout.add(Date.now() - t0);
  check(res, { logout: (r) => r.status === 302 }) || errRate.add(1);

  // يمنع تصادف كل الـ VUs على /login بعد انتهاء الجولة (حد الزائر لكل IP)
  sleep((__VU % 20) * 0.35 + Math.random() * 2.5 + 0.5);
}

export function handleSummary(data) {
  return {
    stdout: textSummary(data, { indent: ' ', enableColors: false }),
  };
}

function textSummary(data, opts) {
  const indent = opts.indent || '';
  let out = '\n' + indent + '=== k6 E2E CRM (writes) summary ===\n';
  const m = data.metrics;
  if (m.http_reqs) {
    out += `${indent}http_reqs: ${m.http_reqs.values.count}\n`;
  }
  if (m.http_req_failed) {
    const r = m.http_req_failed.values.rate;
    out += `${indent}http_req_failed rate: ${(r * 100).toFixed(2)}%\n`;
  }
  if (m.http_req_duration) {
    const d = m.http_req_duration.values;
    out += `${indent}http_req_duration avg: ${d.avg?.toFixed(2)}ms p(95): ${d['p(95)']?.toFixed(2)}ms p(99): ${d['p(99)']?.toFixed(2)}ms\n`;
  }
  ['e2e_login_ms', 'e2e_project_create_ms', 'e2e_task_create_ms', 'e2e_task_toggle_ms'].forEach((k) => {
    if (m[k] && m[k].values) {
      const v = m[k].values;
      out += `${indent}${k} p(95): ${v['p(95)']?.toFixed(2)}ms avg: ${v.avg?.toFixed(2)}ms\n`;
    }
  });
  if (m.e2e_writes_success) {
    out += `${indent}e2e_writes_success: ${m.e2e_writes_success.values.count}\n`;
  }
  if (m.e2e_writes_failed) {
    out += `${indent}e2e_writes_failed: ${m.e2e_writes_failed.values.count}\n`;
  }
  return out;
}
