/**
 * Error types and metadata for professional error pages.
 * Phase 2–5: titles, descriptions, steps, actions, icons.
 */
export const ERROR_TYPES = {
  NETWORK_CONNECTION_LOST: 'network_connection_lost',
  SERVER_UNAVAILABLE: 'server_unavailable',
  API_REQUEST_FAILURE: 'api_request_failure',
  UNAUTHORIZED: 'unauthorized',
  PERMISSION_DENIED: 'permission_denied',
  RESOURCE_NOT_FOUND: 'resource_not_found',
  UNEXPECTED_SYSTEM_ERROR: 'unexpected_system_error',
  OFFLINE_MODE: 'offline_mode',
} as const

export type ErrorType = (typeof ERROR_TYPES)[keyof typeof ERROR_TYPES]

export interface ErrorStep {
  text: string
  order: number
}

export interface ErrorAction {
  label: string
  action: 'retry' | 'reload' | 'dashboard' | 'status' | 'back' | 'login'
  primary?: boolean
}

export interface ErrorTypeMeta {
  title: string
  description: string
  icon: string
  steps: ErrorStep[]
  actions: ErrorAction[]
}

const STEPS = {
  checkConnection: { text: 'تحقق من اتصال الإنترنت لديك', order: 1 },
  retryOperation: { text: 'حاول تنفيذ العملية مرة أخرى', order: 2 },
  refreshPage: { text: 'حدّث الصفحة (F5 أو زر التحديث)', order: 3 },
  contactAdmin: { text: 'إن استمر الخطأ، تواصل مع مسؤول النظام', order: 4 },
  waitForSync: { text: 'انتظر اكتمال المزامنة عند عودة الاتصال', order: 5 },
  checkPermissions: { text: 'تأكد من صلاحياتك مع مسؤول النظام', order: 6 },
  useCorrectUrl: { text: 'تأكد من الرابط أو ارجع للوحة التحكم', order: 7 },
}

export const ERROR_TYPE_META: Record<ErrorType, ErrorTypeMeta> = {
  [ERROR_TYPES.NETWORK_CONNECTION_LOST]: {
    title: 'فقدان الاتصال بالشبكة',
    description: 'تعذر الاتصال بالخادم. تحقق من اتصال الإنترنت وحاول مرة أخرى.',
    icon: 'tabler-wifi-off',
    steps: [STEPS.checkConnection, STEPS.retryOperation, STEPS.refreshPage, STEPS.contactAdmin].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'إعادة المحاولة', action: 'retry', primary: true },
      { label: 'تحديث الصفحة', action: 'reload' },
      { label: 'لوحة التحكم', action: 'dashboard' },
    ],
  },
  [ERROR_TYPES.SERVER_UNAVAILABLE]: {
    title: 'الخادم غير متاح مؤقتاً',
    description: 'الخدمة متوقفة مؤقتاً للصيانة أو بسبب ضغط، أو لا يمكن الاتصال بقاعدة البيانات. حاول بعد قليل.',
    icon: 'tabler-server-off',
    steps: [
      { text: 'على بيئة التطوير: تأكد أن خادم MySQL يعمل وأن قيم DB_HOST وDB_PORT وDB_DATABASE في ملف .env صحيحة', order: 1 },
      { text: 'جرّب إعادة المحاولة أو تحديث الصفحة بعد دقيقة', order: 2 },
      { text: 'بعد استعادة الاتصال، إن ظهرت أخطاء عن جداول ناقصة نفّذ php artisan migrate', order: 3 },
      { text: STEPS.contactAdmin.text, order: 4 },
    ],
    actions: [
      { label: 'إعادة المحاولة', action: 'retry', primary: true },
      { label: 'تحديث الصفحة', action: 'reload' },
      { label: 'لوحة التحكم', action: 'dashboard' },
    ],
  },
  [ERROR_TYPES.API_REQUEST_FAILURE]: {
    title: 'فشل في تنفيذ الطلب',
    description: 'لم نتمكن من إكمال العملية. تم تسجيل الخطأ وسنحاول إصلاحه.',
    icon: 'tabler-api-off',
    steps: [STEPS.retryOperation, STEPS.refreshPage, STEPS.contactAdmin].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'إعادة المحاولة', action: 'retry', primary: true },
      { label: 'تحديث الصفحة', action: 'reload' },
      { label: 'لوحة التحكم', action: 'dashboard' },
    ],
  },
  [ERROR_TYPES.UNAUTHORIZED]: {
    title: 'انتهت الجلسة أو تحتاج لتسجيل الدخول',
    description: 'يجب تسجيل الدخول للوصول إلى هذه الصفحة.',
    icon: 'tabler-login',
    steps: [STEPS.retryOperation].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'تسجيل الدخول', action: 'login', primary: true },
      { label: 'الصفحة الرئيسية', action: 'dashboard' },
    ],
  },
  [ERROR_TYPES.PERMISSION_DENIED]: {
    title: 'لا تملك صلاحية الوصول',
    description: 'هذه الصفحة أو العملية غير متاحة لحسابك. إذا كنت تحتاجها لأداء عملك، تواصل مع مدير النظام لتفعيل الصلاحية.',
    icon: 'tabler-lock-off',
    steps: [STEPS.checkPermissions, STEPS.contactAdmin].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'لوحة التحكم', action: 'dashboard', primary: true },
      { label: 'العودة', action: 'back' },
    ],
  },
  [ERROR_TYPES.RESOURCE_NOT_FOUND]: {
    title: 'الصفحة أو المورد غير موجود',
    description: 'الرابط الذي طلبته غير صحيح أو تم نقل المورد.',
    icon: 'tabler-file-off',
    steps: [STEPS.useCorrectUrl].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'لوحة التحكم', action: 'dashboard', primary: true },
      { label: 'العودة', action: 'back' },
    ],
  },
  [ERROR_TYPES.UNEXPECTED_SYSTEM_ERROR]: {
    title: 'حدث خطأ غير متوقع',
    description: 'حدث عطل تقني. تم تسجيل التفاصيل. نعتذر عن الإزعاج.',
    icon: 'tabler-alert-triangle',
    steps: [STEPS.refreshPage, STEPS.contactAdmin].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'تحديث الصفحة', action: 'reload', primary: true },
      { label: 'لوحة التحكم', action: 'dashboard' },
    ],
  },
  [ERROR_TYPES.OFFLINE_MODE]: {
    title: 'أنت تعمل دون اتصال',
    description: 'النظام يعمل في وضع عدم الاتصال. التغييرات ستُحفظ وتُزامن تلقائياً عند عودة الاتصال.',
    icon: 'tabler-cloud-off',
    steps: [STEPS.checkConnection, STEPS.waitForSync].map((s, i) => ({ ...s, order: i + 1 })),
    actions: [
      { label: 'تحديث الصفحة', action: 'reload', primary: true },
      { label: 'لوحة التحكم', action: 'dashboard' },
    ],
  },
}

export function getErrorMeta(type: ErrorType): ErrorTypeMeta {
  return ERROR_TYPE_META[type] ?? ERROR_TYPE_META[ERROR_TYPES.UNEXPECTED_SYSTEM_ERROR]
}
