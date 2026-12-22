/**
 * k6: محاكاة مستخدم CRM حقيقي (جلسة ويب + Laravel CSRF عبر XSRF-TOKEN).
 *
 * التشغيل من الـ VPS (إلزامي للإنتاج):
 *   export BASE_URL="https://dar-elkhebra.rootk-eg.com"
 *   export K6_EMAIL="superadmin@admin.com"
 *   export K6_PASSWORD="***"
 *
 * ملاحظة: مستخدم «admin» قد لا يملك نفس صلاحية JSON لـ /dashboard/updates حسب بيانات الإنتاج؛
 * للاختبار الموثوق استخدم حساب superadmin أو حساباً يملك dashboard.view بشكل كامل.
 *   k6 run deployment/k6/real-user-crm.js
 *
 * متغيرات اختيارية:
 *   K6_VUS=50 K6_DURATION=2m
 *
 * لا تضع كلمات مرور في المستودع — استخدم متغيرات بيئة على الخادم فقط.
 */
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Rate } from 'k6/metrics';

const loginDuration = new Trend('crm_login_duration');
const dashDuration = new Trend('crm_dashboard_duration');
const notifDuration = new Trend('crm_notifications_json_duration');
const projectsDuration = new Trend('crm_projects_duration');
const updatesDuration = new Trend('crm_dashboard_updates_duration');
const errorRate = new Rate('crm_errors');

function baseUrl() {
  const b = __ENV.BASE_URL || 'https://dar-elkhebra.rootk-eg.com';
  return b.replace(/\/$/, '');
}

function xsrfFromResponse(res) {
  const list = res.cookies && res.cookies['MR-XSRF-TOKEN'];
  if (!list || !list[0]) {
    return '';
  }
  const raw = list[0].value || '';
  try {
    return decodeURIComponent(raw);
  } catch (e) {
    return raw;
  }
}

function mustEnv(name) {
  const v = __ENV[name];
  if (!v || String(v).trim() === '') {
    throw new Error(`Missing env ${name} (set ${name} on the server before k6 run)`);
  }
  return v;
}

const smoke = __ENV.K6_SMOKE === '1';

export const options = smoke
  ? {
      vus: Number(__ENV.K6_SMOKE_VUS || 2),
      duration: __ENV.K6_SMOKE_DURATION || '25s',
      thresholds: {
        http_req_failed: ['rate<1'],
      },
    }
  : {
      scenarios: {
        crm_real_users: {
          executor: 'ramping-vus',
          startVUs: 0,
          stages: [
            { duration: '45s', target: Number(__ENV.K6_RAMP_TO || 25) },
            { duration: __ENV.K6_DURATION || '2m', target: Number(__ENV.K6_VUS || 50) },
            { duration: '30s', target: 0 },
          ],
          gracefulRampDown: '30s',
        },
      },
      thresholds: {
        http_req_failed: ['rate<0.15'],
        crm_errors: ['rate<0.20'],
        crm_login_duration: ['p(95)<8000'],
        crm_dashboard_duration: ['p(99)<30000'],
        crm_notifications_json_duration: ['p(95)<5000'],
        crm_projects_duration: ['p(95)<20000'],
      },
    };

export function setup() {
  mustEnv('K6_EMAIL');
  mustEnv('K6_PASSWORD');
  return { base: baseUrl() };
}

export default function (data) {
  const BASE = data.base;
  const email = __ENV.K6_EMAIL;
  const password = __ENV.K6_PASSWORD;

  // 1) صفحة الدخول + كوكي الجلسة + XSRF (جرة كوكيز منفصلة لكل VU في k6)
  const t0 = Date.now();
  let res = http.get(`${BASE}/login`, {
    tags: { name: 'LoginPage' },
  });
  const loginPageOk = check(res, {
    'login page 200': (r) => r.status === 200,
  });
  if (!loginPageOk) {
    errorRate.add(1);
    return;
  }

  const xsrf = xsrfFromResponse(res);
  const headers = {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'text/html,application/xhtml+xml',
    'Content-Type': 'application/x-www-form-urlencoded',
    'X-XSRF-TOKEN': xsrf,
    Referer: `${BASE}/login`,
  };

  // 2) تسجيل الدخول (Fortify) — body كـ form-urlencoded
  const loginBody = `email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}&remember=1`;
  res = http.post(`${BASE}/login`, loginBody, {
    headers,
    redirects: 5,
    tags: { name: 'LoginPost' },
  });
  loginDuration.add(Date.now() - t0);
  const loginOk = check(res, {
    'login post ok': (r) => r.status === 200 || r.status === 302 || r.status === 409,
    'not 419 csrf': (r) => r.status !== 419,
  });
  if (!loginOk || res.status === 419) {
    errorRate.add(1);
    return;
  }

  sleep(Number(__ENV.K6_THINK || 1) + Math.random() * 2);

  // 3) لوحة التحكم
  const t1 = Date.now();
  res = http.get(`${BASE}/dashboard`, {
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      Accept: 'text/html,application/xhtml+xml',
    },
    redirects: 5,
    tags: { name: 'Dashboard' },
  });
  dashDuration.add(Date.now() - t1);
  check(res, { 'dashboard 200': (r) => r.status === 200 }) || errorRate.add(1);

  sleep(0.5 + Math.random() * 1.5);

  // 4) إشعارات JSON (كالواجهة)
  const t2 = Date.now();
  res = http.get(`${BASE}/notifications?per_page=20`, {
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      Referer: `${BASE}/dashboard`,
    },
    tags: { name: 'NotificationsJSON' },
  });
  notifDuration.add(Date.now() - t2);
  check(res, {
    'notifications 200': (r) => r.status === 200,
  }) || errorRate.add(1);

  sleep(0.3 + Math.random());

  // 5) تحديثات لوحة (خفيف)
  const t3 = Date.now();
  res = http.get(`${BASE}/dashboard/updates`, {
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      Referer: `${BASE}/dashboard`,
    },
    tags: { name: 'DashboardUpdates' },
  });
  updatesDuration.add(Date.now() - t3);
  check(res, {
    'dashboard updates 200': (r) => r.status === 200,
  }) || errorRate.add(1);

  sleep(0.5 + Math.random());

  // 6) صفحة المشاريع
  const t4 = Date.now();
  res = http.get(`${BASE}/work/projects`, {
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      Accept: 'text/html,application/xhtml+xml',
      Referer: `${BASE}/dashboard`,
    },
    redirects: 5,
    tags: { name: 'WorkProjects' },
  });
  projectsDuration.add(Date.now() - t4);
  check(res, {
    'projects 200': (r) => r.status === 200,
  }) || errorRate.add(1);

  sleep(1 + Math.random() * 2);
}
