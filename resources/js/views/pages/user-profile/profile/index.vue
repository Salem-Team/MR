<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { route } from 'ziggy-js'
import { useDisplay } from 'vuetify'
import About from './About.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useDialog } from '@/composables/useDialog'
import { playInAppTonePreset, resumeNotificationAudio } from '@/utils/exportFeedbackSound'
import { inAppSoundsEnabled } from '@/utils/inAppNotificationSound'
import {
  disableWebPushFromBrowser,
  enableWebPushFromBrowser,
  getWebPushStatus,
  sendWebPushTestNotification,
} from '@/utils/webPush'
import {
  EXPORT_COMPLETE_MUTE_KEY,
  EXPORT_FAILED_MUTE_KEY,
  type InAppSoundPresetId,
  LOGIN_SUCCESS_MUTE_KEY,
  ROADMAP_DEADLINE_MISSED_MUTE_KEY,
  ROADMAP_PHASE_COMPLETED_MUTE_KEY,
  ROADMAP_TASK_COMPLETED_MUTE_KEY,
  muteListFromPrefs,
  nextMuteListForKey,
  soundPresetFromPrefs,
} from '@/utils/notificationPreferences'

const props = defineProps<{
  profileData?: {
    about?: Array<{ property: string; value: string; icon: string }>
    contacts?: Array<{ property: string; value: string; icon: string }>
    overview?: Array<{ property: string; value: string; icon: string }>
  } | null
  user?: {
    name?: string
    email?: string
    phone?: string | null
    notify_project_chat?: boolean
    notification_preferences?: { mute?: string[]; sound?: boolean; sound_preset?: string }
  } | null
  userPermissions?: Array<{ slug: string; name_ar: string }>
}>()

/** تحديث خفيف: بيانات المستخدم والجلسة فقط — بدون إعادة بناء الصفحة بالكامل */
const notifInertiaVisit = {
  preserveScroll: true,
  preserveState: true,
  only: ['user', 'auth', 'flash'] as ('user' | 'auth' | 'flash')[],
}

const SOUND_PRESET_OPTIONS: { id: InAppSoundPresetId; label: string; hint: string }[] = [
  { id: 'soft', label: 'كلاسيك', hint: 'نغمة نظيفة وواضحة بطابع iPhone — الافتراضي' },
  { id: 'chime', label: 'رنّة', hint: 'رنّتان متتاليتان أكثر بروزاً' },
  { id: 'pulse', label: 'دبل تنبيه', hint: 'نبضتان سريعتان ومسموعتان' },
  { id: 'bright', label: 'حادّ', hint: 'الأعلى والأوضح للأماكن المزدحمة' },
  { id: 'minimal', label: 'خفيف', hint: 'قصير لكن أنقى من السابق' },
]

const canEditBasic = computed(() => Boolean(props.user))
const soundPrefSaving = ref(false)
const soundPresetSaving = ref(false)
const webPushLoading = ref(false)
const webPushEnabled = ref(false)
const webPushSupported = ref(true)
const webPushPermission = ref<'default' | 'granted' | 'denied'>('default')
const webPushVapidConfigured = ref(true)
const webPushTestLoading = ref(false)
const webPushDisableLoading = ref(false)
const webPushStatusRefreshing = ref(false)
const display = useDisplay()
const { showAlert } = useDialog()
const permissionsDialog = ref(false)
const permissionSearch = ref('')

const permissionsCount = computed(() => (props.userPermissions?.length ?? 0))

const filteredUserPermissions = computed(() => {
  const list = props.userPermissions ?? []
  const q = permissionSearch.value.trim().toLowerCase()
  if (!q)
    return list
  return list.filter(p =>
    (p.name_ar || '').toLowerCase().includes(q)
    || (p.slug || '').toLowerCase().includes(q),
  )
})

function openPermissionsDialog() {
  permissionSearch.value = ''
  permissionsDialog.value = true
}

const basicForm = useForm({
  name: props.user?.name ?? '',
  phone: props.user?.phone ?? '',
})

const notifForm = useForm({
  notify_project_chat: props.user?.notify_project_chat !== false,
  notification_preferences: {
    mute: muteListFromPrefs(props.user?.notification_preferences),
  },
})

watch(() => props.user, (u) => {
  if (u) {
    basicForm.name = u.name ?? ''
    basicForm.phone = u.phone ?? ''
    notifForm.notify_project_chat = u.notify_project_chat !== false
    notifForm.notification_preferences = { mute: muteListFromPrefs(u.notification_preferences) }
  }
}, { immediate: true, deep: true })

const loginSuccessInAppEnabled = computed(() =>
  !muteListFromPrefs(props.user?.notification_preferences).includes(LOGIN_SUCCESS_MUTE_KEY),
)

const exportCompleteInAppEnabled = computed(() =>
  !muteListFromPrefs(props.user?.notification_preferences).includes(EXPORT_COMPLETE_MUTE_KEY),
)

const roadmapTaskCompletedEnabled = computed(() =>
  !muteListFromPrefs(props.user?.notification_preferences).includes(ROADMAP_TASK_COMPLETED_MUTE_KEY),
)
const roadmapDeadlineMissedEnabled = computed(() =>
  !muteListFromPrefs(props.user?.notification_preferences).includes(ROADMAP_DEADLINE_MISSED_MUTE_KEY),
)
const roadmapPhaseCompletedEnabled = computed(() =>
  !muteListFromPrefs(props.user?.notification_preferences).includes(ROADMAP_PHASE_COMPLETED_MUTE_KEY),
)

const inAppAlertSoundsEnabled = computed(() =>
  inAppSoundsEnabled(props.user?.notification_preferences),
)

const exportFailedInAppEnabled = computed(() =>
  !muteListFromPrefs(props.user?.notification_preferences).includes(EXPORT_FAILED_MUTE_KEY),
)

const activeSoundPreset = computed(() => soundPresetFromPrefs(props.user?.notification_preferences))

const activeSoundPresetHint = computed(() => {
  const o = SOUND_PRESET_OPTIONS.find(x => x.id === activeSoundPreset.value)
  return o?.hint ?? ''
})

function patchInAppMuteKey(key: string, enabled: boolean | null) {
  if (enabled === null)
    return
  notifForm.notification_preferences = {
    mute: nextMuteListForKey(props.user?.notification_preferences, key, enabled),
  }
  notifForm.patch(route('user-profile.update-notification-preferences'), notifInertiaVisit)
}

function submitBasic() {
  basicForm.put(route('user-profile.update-basic'), { preserveScroll: true })
}

function onNotifyProjectChatChange(value: boolean | null) {
  if (value === null)
    return
  notifForm.notify_project_chat = value
  notifForm.patch(route('user-profile.update-notification-preferences'), notifInertiaVisit)
}

function onLoginSuccessInAppChange(value: boolean | null) {
  patchInAppMuteKey(LOGIN_SUCCESS_MUTE_KEY, value)
}

function onExportCompleteInAppChange(value: boolean | null) {
  patchInAppMuteKey(EXPORT_COMPLETE_MUTE_KEY, value)
}

function onExportFailedInAppChange(value: boolean | null) {
  patchInAppMuteKey(EXPORT_FAILED_MUTE_KEY, value)
}

const notifSwitchDisabled = computed(() =>
  notifForm.processing || soundPrefSaving.value || soundPresetSaving.value
  || webPushLoading.value || webPushTestLoading.value || webPushDisableLoading.value,
)

const webPushPermissionLabel = computed(() => {
  switch (webPushPermission.value) {
    case 'granted':
      return 'إذن الإشعارات: ممنوح'
    case 'denied':
      return 'إذن الإشعارات: مرفوض'
    default:
      return 'إذن الإشعارات: لم يُطلب بعد'
  }
})

const webPushPermissionChipColor = computed(() => {
  switch (webPushPermission.value) {
    case 'granted':
      return 'success'
    case 'denied':
      return 'error'
    default:
      return 'warning'
  }
})

const webPushEnabledUi = computed(() => {
  return webPushEnabled.value
})

const webPushStatusText = computed(() => {
  if (!webPushSupported.value)
    return 'الحالة: غير مدعوم في هذا المتصفح'
  if (!webPushVapidConfigured.value)
    return 'الحالة: غير مهيّأ على الخادم (VAPID)'
  if (webPushEnabledUi.value)
    return 'الحالة: مفعّل'
  if (webPushPermission.value === 'denied')
    return 'الحالة: مرفوض من إعدادات المتصفح'
  return 'الحالة: غير مفعّل'
})

const webPushStatusClass = computed(() => {
  if (webPushEnabledUi.value)
    return 'text-success font-weight-bold'
  return 'text-warning font-weight-bold'
})

async function browserHasPushSubscription(): Promise<boolean> {
  try {
    if (!('serviceWorker' in navigator) || !('PushManager' in window))
      return false
    const allRegs = await navigator.serviceWorker.getRegistrations()
    for (const reg of allRegs) {
      try {
        if (await reg.pushManager.getSubscription())
          return true
      }
      catch { /* ignore */ }
    }
    return false
  }
  catch {
    return false
  }
}

async function refreshWebPushStatus() {
  webPushStatusRefreshing.value = true
  try {
    webPushSupported.value = typeof window !== 'undefined'
      && 'serviceWorker' in navigator
      && 'PushManager' in window
      && typeof Notification !== 'undefined'
    webPushPermission.value = typeof Notification !== 'undefined' ? Notification.permission : 'default'

    const status = await getWebPushStatus()
    webPushVapidConfigured.value = !!status.vapid_public_key
    if (status.enabled) {
      webPushEnabled.value = true
      return
    }
    // fallback: browser subscription may already exist while server status API is momentarily behind
    webPushEnabled.value = await browserHasPushSubscription()
  }
  catch {
    // avoid false negative on transient API failures
    webPushEnabled.value = await browserHasPushSubscription()
  }
  finally {
    webPushStatusRefreshing.value = false
  }
}

async function enableBrowserPushNotifications() {
  webPushLoading.value = true
  try {
    if (!webPushSupported.value) {
      showAlert('هذا المتصفح لا يدعم إشعارات Web Push.', 'error')
      return
    }
    if (!webPushVapidConfigured.value) {
      showAlert('إعدادات Web Push غير مكتملة على الخادم (VAPID). اطلب من المسؤول تشغيل: php artisan webpush:generate-vapid-keys', 'error')
      return
    }
    await enableWebPushFromBrowser()
    // optimistic instant UI update; then confirm from server
    webPushEnabled.value = true
    await refreshWebPushStatus()
    showAlert('تم تفعيل إشعارات المتصفح بنجاح. ستصلك حتى عند إغلاق الموقع.', 'success')
  }
  catch (e: any) {
    showAlert(e?.message || 'تعذر تفعيل إشعارات المتصفح. تحقق من الإذن وإعدادات المتصفح.', 'error')
  }
  finally {
    webPushLoading.value = false
  }
}

async function sendBrowserPushTest() {
  webPushTestLoading.value = true
  try {
    await sendWebPushTestNotification()
    showAlert('تم إرسال إشعار تجريبي. اقفل الصفحة للتأكد أنه يصلك خارج الموقع.', 'success')
  }
  catch (e: any) {
    showAlert(e?.message || 'تعذر إرسال إشعار تجريبي الآن.', 'error')
  }
  finally {
    webPushTestLoading.value = false
  }
}

async function disableBrowserPushNotifications() {
  webPushDisableLoading.value = true
  try {
    await disableWebPushFromBrowser()
    webPushEnabled.value = false
    await refreshWebPushStatus()
    showAlert('تم إيقاف إشعارات المتصفح على هذا الجهاز.', 'success')
  }
  catch (e: any) {
    showAlert(e?.message || 'تعذر إيقاف الإشعارات. حدّث الصفحة ثم أعد المحاولة.', 'error')
  }
  finally {
    webPushDisableLoading.value = false
  }
}

function onInAppAlertSoundChange(value: boolean | null) {
  if (value === null)
    return
  soundPrefSaving.value = true
  router.patch(
    route('user-profile.update-notification-preferences'),
    {
      notify_project_chat: notifForm.notify_project_chat,
      notification_preferences: { sound: value },
    },
    {
      ...notifInertiaVisit,
      onFinish: () => {
        soundPrefSaving.value = false
      },
    },
  )
}

function selectSoundPreset(id: InAppSoundPresetId) {
  if (id === activeSoundPreset.value) {
    previewNotificationSound()
    return
  }
  soundPresetSaving.value = true
  router.patch(
    route('user-profile.update-notification-preferences'),
    {
      notify_project_chat: notifForm.notify_project_chat,
      notification_preferences: { sound_preset: id },
    },
    {
      ...notifInertiaVisit,
      onFinish: () => {
        soundPresetSaving.value = false
      },
    },
  )
}

function previewNotificationSound() {
  resumeNotificationAudio()
  playInAppTonePreset(activeSoundPreset.value)
}

let webPushStatusTimer: ReturnType<typeof setInterval> | null = null
function onWindowFocus() { void refreshWebPushStatus() }
function onVisibilityChange() {
  if (document.visibilityState === 'visible')
    void refreshWebPushStatus()
}

function startWebPushStatusRefreshLoop() {
  if (webPushStatusTimer)
    return
  webPushStatusTimer = setInterval(() => {
    void refreshWebPushStatus()
  }, 15000)
}

function stopWebPushStatusRefreshLoop() {
  if (!webPushStatusTimer)
    return
  clearInterval(webPushStatusTimer)
  webPushStatusTimer = null
}

onMounted(() => {
  void refreshWebPushStatus()
  startWebPushStatusRefreshLoop()
  if (typeof window !== 'undefined')
    window.addEventListener('focus', onWindowFocus)
  if (typeof document !== 'undefined')
    document.addEventListener('visibilitychange', onVisibilityChange)
})

onUnmounted(() => {
  stopWebPushStatusRefreshLoop()
  if (typeof window !== 'undefined')
    window.removeEventListener('focus', onWindowFocus)
  if (typeof document !== 'undefined')
    document.removeEventListener('visibilitychange', onVisibilityChange)
})
</script>

<template>
  <VRow class="profile-tab-row">
    <VCol cols="12">
      <div class="profile-quick-actions profile-quick-actions--bar d-flex flex-column flex-sm-row flex-wrap align-stretch align-sm-center gap-2 gap-sm-3 mb-4">
        <VBtn
          color="primary"
          variant="flat"
          size="large"
          class="profile-quick-actions__btn"
          prepend-icon="tabler-shield-check"
          :disabled="!userPermissions || userPermissions.length === 0"
          @click="openPermissionsDialog"
        >
          صلاحياتي
          <VChip
            v-if="permissionsCount"
            size="small"
            class="ms-2"
            color="surface"
            variant="flat"
          >
            {{ permissionsCount }}
          </VChip>
        </VBtn>
        <Link :href="route('notifications.history')" class="text-decoration-none d-flex">
          <VBtn
            variant="tonal"
            color="primary"
            size="large"
            class="profile-quick-actions__btn flex-grow-1"
            prepend-icon="tabler-bell-ringing"
          >
            سجل الإشعارات
          </VBtn>
        </Link>
      </div>
    </VCol>
    <VCol cols="12" md="6" lg="5">
      <!-- تعديل البيانات الأساسية (الاسم + الهاتف) للمستخدم الحالي -->
      <VCard v-if="canEditBasic" class="profile-edit-card mb-4" elevation="0">
        <VCardTitle class="d-flex align-center gap-2">
          <VIcon icon="tabler-edit" size="22" />
          تعديل البيانات الأساسية
        </VCardTitle>
        <VCardText>
          <VForm @submit.prevent="submitBasic">
            <FormFeedbackSummary :inertia-form="basicForm" />
            <VRow dense>
              <VCol cols="12">
                <AppTextField
                  v-model="basicForm.name"
                  label="الاسم"
                  :error-messages="basicForm.errors.name"
                  density="comfortable"
                />
              </VCol>
              <VCol cols="12">
                <AppTextField
                  v-model="basicForm.phone"
                  label="رقم الهاتف"
                  :error-messages="basicForm.errors.phone"
                  density="comfortable"
                  dir="ltr"
                />
              </VCol>
              <VCol cols="12" class="d-flex gap-2">
                <VBtn
                  type="submit"
                  color="primary"
                  :loading="basicForm.processing"
                  :disabled="basicForm.processing"
                >
                  حفظ
                </VBtn>
                <VBtn
                  type="button"
                  variant="tonal"
                  color="secondary"
                  :disabled="basicForm.processing"
                  @click="basicForm.reset()"
                >
                  إلغاء
                </VBtn>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>

      <VCard v-if="canEditBasic" class="profile-edit-card profile-notif-card mb-4" elevation="0">
        <VCardTitle class="d-flex align-center gap-2 flex-wrap">
          <VIcon icon="tabler-bell" size="22" />
          الإشعارات والجرس
        </VCardTitle>
        <VCardText class="pt-0 pb-2 px-4">
          <FormFeedbackSummary :inertia-form="notifForm" />
          <p class="text-body-2 text-medium-emphasis mb-3">
            من هنا تضبط كل ما يخص <strong>إشعارات التطبيق</strong> (الجرس في الشريط العلوي)، بما فيها الأصوات، محادثات المشاريع، التصدير، وخارطة المشروع.
            سجلّك الكامل مع تصفية وترقيم الصفحات من زر <strong>سجل الإشعارات</strong> أعلاه.
          </p>
          <VCard
            class="webpush-feature-card mb-4"
            variant="outlined"
            rounded="xl"
            elevation="0"
          >
            <VCardText class="webpush-feature-card__body pa-4 pa-md-5">
              <div class="webpush-feature-card__top" dir="rtl">
                <div class="d-flex flex-column flex-sm-row align-start gap-3 gap-sm-4 w-100">
                  <VAvatar
                    size="52"
                    rounded="lg"
                    color="primary"
                    variant="tonal"
                    class="webpush-feature-card__avatar flex-shrink-0"
                  >
                    <VIcon icon="tabler-bell-ringing" size="28" />
                  </VAvatar>
                  <div class="flex-grow-1 min-width-0 webpush-feature-card__intro text-start">
                    <h3 class="text-h6 font-weight-bold mb-1">
                      إشعارات خارج الموقع (Web Push)
                    </h3>
                    <p class="text-body-2 text-medium-emphasis mb-0">
                      تنبيهات على الجهاز حتى بعد إغلاق تبويب النظام، وفق إعدادات المتصفح ونظام التشغيل.
                    </p>
                  </div>
                </div>

                <div class="webpush-feature-card__chips mt-4">
                  <VChip
                    size="small"
                    variant="tonal"
                    :color="webPushSupported ? 'success' : 'error'"
                  >
                    {{ webPushSupported ? 'المتصفح يدعم الإرسال' : 'المتصفح لا يدعم الإرسال' }}
                  </VChip>
                  <VChip
                    size="small"
                    variant="tonal"
                    :color="webPushVapidConfigured ? 'success' : 'warning'"
                  >
                    {{ webPushVapidConfigured ? 'خادم VAPID جاهز' : 'خادم VAPID غير مهيّأ' }}
                  </VChip>
                  <VChip
                    size="small"
                    variant="tonal"
                    :color="webPushPermissionChipColor"
                  >
                    {{ webPushPermissionLabel }}
                  </VChip>
                  <VChip
                    size="small"
                    variant="tonal"
                    :color="webPushEnabledUi ? 'success' : 'secondary'"
                  >
                    {{ webPushEnabledUi ? 'الاشتراك نشط' : 'الاشتراك غير نشط' }}
                  </VChip>
                  <span
                    v-if="webPushStatusRefreshing"
                    class="text-caption text-medium-emphasis webpush-feature-card__sync-hint"
                  >
                    جارٍ التحقق من الخادم…
                  </span>
                </div>
              </div>

              <VDivider class="my-5" />

              <div class="webpush-feature-card__main" dir="rtl">
                <div class="webpush-feature-card__copy text-body-2 text-start">
                  <p class="mb-2">
                    <span :class="webPushStatusClass">{{ webPushStatusText }}</span>
                  </p>
                  <VAlert
                    v-if="!webPushVapidConfigured"
                    type="warning"
                    variant="tonal"
                    density="comfortable"
                    border="start"
                    class="mb-0"
                  >
                    لا يمكن التفعيل حتى يُهيّأ الخادم بمفاتيح <strong>VAPID</strong>. الأسهل على السيرفر:
                    <code class="text-caption d-block my-2">php artisan webpush:generate-vapid-keys</code>
                    (يُنشئ <code class="text-caption">storage/app/private/webpush_vapid.json</code> تلقائياً).
                    أو أضف في <code class="text-caption">.env</code>:
                    <code class="text-caption">VAPID_PUBLIC_KEY</code>،
                    <code class="text-caption">VAPID_PRIVATE_KEY</code>،
                    <code class="text-caption">VAPID_SUBJECT</code>
                    ثم <code class="text-caption">php artisan config:clear</code>.
                  </VAlert>
                  <VAlert
                    v-else-if="webPushPermission === 'denied'"
                    type="error"
                    variant="tonal"
                    density="comfortable"
                    border="start"
                    class="mb-0"
                  >
                    تم حظر الإشعارات من المتصفح. افتح إعدادات الموقع واسمح بالإشعارات ثم اضغط «إعادة التحقق».
                  </VAlert>
                </div>

                <div class="webpush-feature-card__actions-column">
                  <div class="webpush-feature-card__primary-action">
                    <VBtn
                      v-if="!webPushEnabledUi"
                      color="primary"
                      variant="flat"
                      size="large"
                      block
                      rounded="lg"
                      min-height="48"
                      prepend-icon="tabler-bell-ringing-2"
                      class="text-none"
                      :loading="webPushLoading"
                      :disabled="!webPushSupported || !webPushVapidConfigured || webPushPermission === 'denied' || notifSwitchDisabled"
                      @click="enableBrowserPushNotifications"
                    >
                      تفعيل إشعارات المتصفح
                    </VBtn>
                    <div
                      v-else
                      class="d-flex flex-column flex-sm-row align-stretch align-sm-center gap-2 webpush-feature-card__enabled-row"
                    >
                      <VChip
                        color="success"
                        variant="flat"
                        size="large"
                        prepend-icon="tabler-circle-check"
                        class="webpush-feature-card__enabled-chip flex-grow-1 justify-center py-4"
                      >
                        الإشعارات البارزة مفعّلة
                      </VChip>
                      <VBtn
                        color="error"
                        variant="tonal"
                        rounded="lg"
                        min-height="48"
                        class="text-none"
                        :loading="webPushDisableLoading"
                        :disabled="notifSwitchDisabled"
                        prepend-icon="tabler-bell-off"
                        @click="disableBrowserPushNotifications"
                      >
                        إيقاف
                      </VBtn>
                    </div>
                  </div>

                  <div class="webpush-feature-card__secondary-actions">
                    <VBtn
                      color="primary"
                      variant="tonal"
                      rounded="lg"
                      min-height="44"
                      class="text-none webpush-feature-card__secondary-btn"
                      prepend-icon="tabler-refresh"
                      :loading="webPushStatusRefreshing"
                      :disabled="notifSwitchDisabled"
                      @click="refreshWebPushStatus"
                    >
                      إعادة التحقق
                    </VBtn>
                    <VBtn
                      color="secondary"
                      variant="tonal"
                      rounded="lg"
                      min-height="44"
                      class="text-none webpush-feature-card__secondary-btn"
                      prepend-icon="tabler-send"
                      :loading="webPushTestLoading"
                      :disabled="!webPushEnabledUi || notifSwitchDisabled"
                      @click="sendBrowserPushTest"
                    >
                      إشعار تجريبي
                    </VBtn>
                  </div>
                </div>
              </div>
            </VCardText>
          </VCard>
          <VAlert
            type="info"
            variant="tonal"
            density="comfortable"
            border="start"
            class="text-start mb-4"
          >
            <span class="text-body-2">
              <strong>الأمان وكلمة المرور</strong> لا يُضبطان هنا — استخدم
              <a :href="route('account.settings')" class="text-primary font-weight-medium">إعدادات الحساب والأمان</a>
              لمراجعة نشاط الدخول وتغيير كلمة السر.
            </span>
          </VAlert>
          <!-- أصوات الجرس -->
          <VCard
            class="notif-sound-card mb-5"
            elevation="0"
            rounded="xl"
          >
            <!-- Header: أيقونة + عنوان + switch -->
            <div class="notif-sound-card__header d-flex align-center justify-space-between gap-3 px-4 py-3">
              <div class="d-flex align-center gap-3 flex-grow-1 min-width-0">
                <VAvatar
                  size="40"
                  color="primary"
                  variant="tonal"
                  rounded="lg"
                  class="flex-shrink-0"
                >
                  <VIcon icon="tabler-music" size="20" />
                </VAvatar>
                <div class="min-width-0">
                  <p class="text-body-2 font-weight-bold mb-0 notif-sound-card__title">
                    أصوات تنبيهات الجرس
                  </p>
                  <p class="text-caption text-medium-emphasis mb-0 mt-0 notif-sound-card__subtitle">
                    نغمة قصيرة عند وصول كل إشعار جديد
                  </p>
                </div>
              </div>
              <div class="d-flex align-center gap-1 flex-shrink-0">
                <VFadeTransition>
                  <span
                    :key="inAppAlertSoundsEnabled ? 'on' : 'off'"
                    class="text-caption font-weight-semibold notif-sound-card__state-label"
                    :class="inAppAlertSoundsEnabled ? 'text-success' : 'text-disabled'"
                  >{{ inAppAlertSoundsEnabled ? 'مفعّل' : 'معطّل' }}</span>
                </VFadeTransition>
                <VSwitch
                  :model-value="inAppAlertSoundsEnabled"
                  color="success"
                  hide-details
                  inset
                  density="compact"
                  class="notif-sound-card__switch"
                  :disabled="notifSwitchDisabled"
                  @update:model-value="onInAppAlertSoundChange"
                />
              </div>
            </div>

            <VDivider />

            <!-- Body: preset tiles + preview -->
            <div
              class="notif-sound-card__body px-4 py-4"
              :class="{ 'notif-sound-card__body--disabled': !inAppAlertSoundsEnabled }"
            >
              <p class="text-caption text-medium-emphasis mb-3 notif-sound-card__label">
                اختر نغمة النظام
              </p>

              <!-- Preset tiles -->
              <div class="notif-sound-presets d-flex flex-wrap gap-2 mb-4">
                <button
                  v-for="opt in SOUND_PRESET_OPTIONS"
                  :key="opt.id"
                  type="button"
                  :disabled="notifSwitchDisabled || !inAppAlertSoundsEnabled"
                  class="notif-preset-tile"
                  :class="{
                    'notif-preset-tile--active': activeSoundPreset === opt.id,
                    'notif-preset-tile--disabled': notifSwitchDisabled || !inAppAlertSoundsEnabled,
                  }"
                  :aria-pressed="activeSoundPreset === opt.id"
                  @click="selectSoundPreset(opt.id)"
                >
                  <VIcon
                    :icon="activeSoundPreset === opt.id ? 'tabler-check' : 'tabler-music-note'"
                    size="14"
                    class="notif-preset-tile__icon"
                  />
                  <span class="notif-preset-tile__label">{{ opt.label }}</span>
                </button>
              </div>

              <!-- Hint + preview row -->
              <div class="d-flex align-center gap-3">
                <VBtn
                  icon
                  variant="tonal"
                  color="primary"
                  size="small"
                  :disabled="notifSwitchDisabled || !inAppAlertSoundsEnabled"
                  class="notif-sound-preview-icon-btn flex-shrink-0"
                  @click="previewNotificationSound"
                >
                  <VIcon icon="tabler-player-play-filled" size="16" />
                </VBtn>
                <div class="min-width-0">
                  <p class="text-caption font-weight-semibold mb-0 text-high-emphasis">
                    {{ activeSoundPresetHint || 'معاينة النغمة' }}
                  </p>
                  <p class="text-caption text-medium-emphasis mb-0">
                    انقر لسماع المعاينة، أو اختر نغمة مرة أخرى لتشغيلها
                  </p>
                </div>
              </div>
            </div>
          </VCard>

          <p class="text-overline text-medium-emphasis mt-6 mb-3 notif-section-label">
            المحادثات والجلسة
          </p>
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4 notif-pref-row">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                إشعارات رسائل مشاريع العمل
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                عند التعطيل لن تصلك إشعارات داخل النظام عند وصول رسائل جديدة في محادثة المشروع (يظل بث المحادثة الفوري كما هو إن كان مفعّلاً).
              </p>
              <p v-if="notifForm.errors.notify_project_chat" class="text-error text-caption mt-2 mb-0">
                {{ notifForm.errors.notify_project_chat }}
              </p>
            </div>
            <VSwitch
              :model-value="notifForm.notify_project_chat"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="onNotifyProjectChatChange"
            />
          </div>
          <VDivider class="mb-4" />
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 notif-pref-row">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                إشعار تسجيل الدخول الناجح
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                يظهر داخل النظام بعد كل دخول ناجح إن كان الخادم يفعّل هذه الميزة. يمكنك إيقافه من هنا.
              </p>
            </div>
            <VSwitch
              :model-value="loginSuccessInAppEnabled"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="onLoginSuccessInAppChange"
            />
          </div>
          <VDivider class="my-4" />
          <p class="text-overline text-medium-emphasis mb-3 notif-section-label">
            التصدير والتقارير
          </p>
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 notif-pref-row">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                إشعار اكتمال تصدير التقرير
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                عند التعطيل لن يُرسل إشعار جاهزية ملف التصدير داخل النظام.
              </p>
            </div>
            <VSwitch
              :model-value="exportCompleteInAppEnabled"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="onExportCompleteInAppChange"
            />
          </div>
          <VDivider class="my-4" />
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 notif-pref-row">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                إشعار فشل التصدير أو عدم وجود بيانات
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                عند التعطيل لن يُحفظ إشعار في الجرس ولن يُشغَّل التنبيه الصوتي؛ يبقى الحوار التوضيحي عند المزامنة الفورية.
              </p>
            </div>
            <VSwitch
              :model-value="exportFailedInAppEnabled"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="onExportFailedInAppChange"
            />
          </div>
          <VDivider class="my-4" />
          <p class="text-overline text-medium-emphasis mb-3 notif-section-label">
            خارطة المشروع
          </p>
          <p class="text-body-2 text-medium-emphasis mb-3">
            إشعارات تخص تحديثات خارطة الطريق للمشروع (إكمال مهمة، موعد متجاوز، إكمال مرحلة).
          </p>
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-3">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                إكمال مهمة
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                إشعار عند اكتمال مهمة في الخارطة.
              </p>
            </div>
            <VSwitch
              :model-value="roadmapTaskCompletedEnabled"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="(v: boolean | null) => patchInAppMuteKey(ROADMAP_TASK_COMPLETED_MUTE_KEY, v)"
            />
          </div>
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-3 notif-pref-row">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                تجاوز موعد مهمة
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                عند تحديث مهمة متأخرة وغير مكتملة.
              </p>
            </div>
            <VSwitch
              :model-value="roadmapDeadlineMissedEnabled"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="(v: boolean | null) => patchInAppMuteKey(ROADMAP_DEADLINE_MISSED_MUTE_KEY, v)"
            />
          </div>
          <div class="d-flex flex-wrap align-center justify-space-between gap-3 notif-pref-row">
            <div class="flex-grow-1 ds-pref-text">
              <p class="text-body-1 font-weight-medium mb-1">
                إكمال مرحلة
              </p>
              <p class="text-body-2 text-medium-emphasis mb-0">
                لمنشئ المشروع عند اكتمال مرحلة.
              </p>
            </div>
            <VSwitch
              :model-value="roadmapPhaseCompletedEnabled"
              color="primary"
              hide-details
              inset
              class="notif-pref-switch"
              :disabled="notifSwitchDisabled"
              @update:model-value="(v: boolean | null) => patchInAppMuteKey(ROADMAP_PHASE_COMPLETED_MUTE_KEY, v)"
            />
          </div>
        </VCardText>
      </VCard>

      <About v-if="profileData" :data="profileData" />
      <VCard v-else class="profile-empty-card pa-5" elevation="0">
        <div class="text-center py-2">
          <VIcon icon="tabler-user-off" size="48" color="medium-emphasis" class="mb-3" />
          <p class="text-body-2 text-medium-emphasis mb-0">
            لا توجد بيانات إضافية للعرض.
          </p>
        </div>
      </VCard>
    </VCol>
    <VCol cols="12" md="6" lg="7">
      <VCard class="profile-permissions-teaser profile-permissions-card mb-4" elevation="0">
        <VCardText class="d-flex flex-column flex-sm-row align-stretch align-sm-center gap-4 py-5">
          <div class="flex-grow-1 min-width-0">
            <p class="text-subtitle-1 font-weight-bold mb-1 d-flex align-center gap-2">
              <VIcon icon="tabler-shield-check" size="24" color="primary" />
              صلاحياتي في النظام
            </p>
            <p class="text-body-2 text-medium-emphasis mb-0">
              قائمة بكل الصلاحيات الممنوحة لحسابك حسب دورك. افتح النافذة للبحث والنسخ على الموبايل والكمبيوتر.
            </p>
            <p v-if="permissionsCount" class="text-caption text-primary font-weight-medium mt-2 mb-0">
              {{ permissionsCount }} صلاحية مسجّلة
            </p>
            <p v-else class="text-caption text-medium-emphasis mt-2 mb-0">
              لا توجد صلاحيات للعرض (تحقق من الدور أو تواصل مع المسؤول).
            </p>
          </div>
          <VBtn
            color="primary"
            size="large"
            variant="flat"
            class="align-self-stretch align-sm-center flex-shrink-0"
            prepend-icon="tabler-layout-sidebar-right-expand"
            :disabled="!permissionsCount"
            @click="openPermissionsDialog"
          >
            عرض في نافذة
          </VBtn>
        </VCardText>
      </VCard>

      <VCard class="profile-overview-card" elevation="0">
        <VCardTitle class="profile-overview-title d-flex align-center gap-2">
          <VIcon icon="tabler-info-circle" size="24" color="primary" />
          نظرة عامة
        </VCardTitle>
        <VDivider class="mx-4" />
        <VCardText class="pt-3">
          <p class="text-body-2 text-medium-emphasis mb-0 profile-overview-text">
            من هذا التبويب تعدّل بياناتك الأساسية، وتضبط بالتفصيل إشعارات الجرس والأصوات، وتطلع على صلاحياتك.
            الأمان وكلمة المرور وسجل الدخول من صفحة إعدادات الحساب والأمان.
          </p>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>

  <VDialog
    v-model="permissionsDialog"
    :fullscreen="display.smAndDown.value"
    max-width="520"
    scrollable
    class="permissions-dialog"
  >
    <VCard class="permissions-dialog-card">
      <VCardTitle class="d-flex align-center justify-space-between gap-2 flex-wrap pa-4 pb-2">
        <span class="d-flex align-center gap-2 text-h6 font-weight-bold">
          <VIcon icon="tabler-shield-check" color="primary" />
          صلاحياتي
        </span>
        <VBtn icon variant="text" aria-label="إغلاق" @click="permissionsDialog = false">
          <VIcon icon="tabler-x" />
        </VBtn>
      </VCardTitle>
      <VCardSubtitle class="px-4 pt-0 pb-2 text-wrap">
        {{ permissionsCount ? `إجمالي ${permissionsCount} صلاحية` : 'لا توجد صلاحيات' }}
      </VCardSubtitle>
      <VDivider />
      <VCardText class="pa-4 pt-4">
        <AppTextField
          v-model="permissionSearch"
          density="comfortable"
          variant="outlined"
          clearable
          hide-details
          label="بحث في الصلاحيات"
          placeholder="اسم عربي أو معرّف slug"
          prepend-inner-icon="tabler-search"
          class="mb-4"
        />
        <div class="permissions-dialog-list">
          <template v-if="filteredUserPermissions.length">
            <VList density="comfortable" class="pa-0 bg-transparent">
              <VListItem
                v-for="perm in filteredUserPermissions"
                :key="perm.slug"
                rounded="lg"
                class="permissions-dialog-item mb-1 px-3"
              >
                <template #prepend>
                  <VAvatar size="36" color="primary" variant="tonal">
                    <VIcon icon="tabler-check" size="20" />
                  </VAvatar>
                </template>
                <VListItemTitle class="text-body-1 font-weight-medium text-wrap">
                  {{ perm.name_ar }}
                </VListItemTitle>
                <VListItemSubtitle class="text-caption font-mono text-medium-emphasis mt-1" dir="ltr">
                  {{ perm.slug }}
                </VListItemSubtitle>
              </VListItem>
            </VList>
          </template>
          <div v-else class="text-center py-8 text-medium-emphasis text-body-2">
            لا توجد نتائج مطابقة للبحث.
          </div>
        </div>
      </VCardText>
      <VDivider />
      <VCardActions class="pa-4 justify-end">
        <VBtn variant="flat" color="primary" @click="permissionsDialog = false">
          إغلاق
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style lang="scss" scoped>
.profile-tab-row {
  --v-row-gutter: 24px;
}

.profile-quick-actions--bar {
  padding: 12px 14px;
  border-radius: 14px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.06) 0%,
    rgba(var(--v-theme-surface), 0.98) 55%,
    rgba(var(--v-theme-surface), 1) 100%
  );
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
}

.profile-quick-actions--bar :deep(.v-btn) {
  border-radius: 12px;
  min-height: 48px;
}

.profile-empty-card {
  border: 1px dashed rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 12px;
}

.profile-overview-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  border-radius: 12px;
  transition: box-shadow 0.2s ease;
  &:hover {
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
  }
}

.profile-overview-title {
  padding-block: 1rem 0.5rem;
  font-size: 1rem;
}

.profile-overview-text {
  line-height: 1.65;
}

.profile-edit-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 16px;
  box-shadow: 0 4px 24px rgba(0, 0, 0, 0.05);
  padding-inline: max(0px, env(safe-area-inset-left, 0px)) max(0px, env(safe-area-inset-right, 0px));
  padding-bottom: max(0px, env(safe-area-inset-bottom, 0px));
}

.profile-edit-card :deep(.v-card-title) {
  font-size: 1.05rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  padding-top: 1.1rem;
}

.profile-permissions-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  border-radius: 12px;
}

.profile-permissions-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.profile-permission-chip {
  font-size: 0.8125rem;
}

.profile-notif-card :deep(.v-card-title) {
  padding-bottom: 0.25rem;
}

/* Web Push: عمود واحد حتى 1400px ثم صفّان (نص | أزرار) لتفادي ضيق RTL */
.webpush-feature-card {
  width: 100%;
  border-color: rgba(var(--v-theme-on-surface), 0.12) !important;
  background: rgb(var(--v-theme-surface));
}

.webpush-feature-card__body {
  width: 100%;
  box-sizing: border-box;
}

.webpush-feature-card__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: center;
}

.webpush-feature-card__sync-hint {
  width: 100%;
  flex-basis: 100%;
}

@media (min-width: 600px) {
  .webpush-feature-card__sync-hint {
    width: auto;
    flex-basis: auto;
  }
}

.webpush-feature-card__main {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 1.5rem;
  width: 100%;
}

.webpush-feature-card__copy {
  flex: 1 1 auto;
  min-width: 0;
  line-height: 1.65;
  word-break: normal;
  overflow-wrap: break-word;
}

.webpush-feature-card__actions-column {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  width: 100%;
}

.webpush-feature-card__secondary-actions {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  width: 100%;
}

.webpush-feature-card__secondary-btn {
  width: 100%;
  justify-content: center;
}

.webpush-feature-card__enabled-row {
  width: 100%;
}

@media (min-width: 600px) {
  .webpush-feature-card__secondary-actions {
    flex-direction: row;
    flex-wrap: wrap;
  }

  .webpush-feature-card__secondary-btn {
    flex: 1 1 auto;
    min-width: 140px;
  }

  .webpush-feature-card__enabled-row {
    flex-direction: row;
  }
}

@media (min-width: 1400px) {
  .webpush-feature-card__main {
    flex-direction: row;
    align-items: flex-start;
    gap: 2rem;
  }

  .webpush-feature-card__copy {
    flex: 1 1 0;
  }

  .webpush-feature-card__actions-column {
    flex: 0 0 min(420px, 42%);
    max-width: 100%;
  }
}

.notif-sound-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1);
  overflow: hidden;
}

.notif-sound-card__header {
  background: rgba(var(--v-theme-surface-variant), 0.4);
}

.v-theme--dark .notif-sound-card__header {
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.notif-sound-card__title {
  font-size: 0.9rem;
  letter-spacing: -0.01em;
}

.notif-sound-card__subtitle {
  line-height: 1.4;
}

.notif-sound-card__state-label {
  min-width: 2.8rem;
  text-align: end;
  transition: color 0.2s ease;
}

.notif-sound-card__switch :deep(.v-switch__track) {
  opacity: 1;
}

.notif-sound-card__switch {
  flex: 0 0 auto;
}

.notif-sound-card__body {
  transition: opacity 0.2s ease;
}

.notif-sound-card__body--disabled {
  opacity: 0.45;
  pointer-events: none;
}

.notif-sound-card__label {
  letter-spacing: 0.04em;
  text-transform: uppercase;
  font-size: 0.68rem;
}

/* Preset tiles */
.notif-preset-tile {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 12px;
  border-radius: 8px;
  border: 1.5px solid rgba(var(--v-theme-on-surface), 0.16);
  background: transparent;
  color: rgba(var(--v-theme-on-surface), 0.75);
  font-size: 0.8125rem;
  font-weight: 500;
  font-family: inherit;
  cursor: pointer;
  transition:
    border-color 0.18s ease,
    background 0.18s ease,
    color 0.18s ease,
    box-shadow 0.18s ease;
  outline: none;
  white-space: nowrap;
  user-select: none;
  min-height: 34px;
}

.notif-preset-tile:hover:not(.notif-preset-tile--disabled):not(.notif-preset-tile--active) {
  border-color: rgba(var(--v-theme-primary), 0.5);
  background: rgba(var(--v-theme-primary), 0.06);
  color: rgb(var(--v-theme-primary));
}

.notif-preset-tile--active {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.12);
  color: rgb(var(--v-theme-primary));
  font-weight: 700;
  box-shadow: 0 0 0 3px rgba(var(--v-theme-primary), 0.14);
}

.notif-preset-tile--disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.notif-preset-tile__icon {
  opacity: 0.85;
  flex-shrink: 0;
}

.notif-preset-tile__label {
  line-height: 1;
}

.notif-sound-preview-icon-btn {
  min-width: 36px !important;
  width: 36px !important;
  height: 36px !important;
}

.notif-pref-row {
  padding-block: 0.25rem;
  align-items: flex-start;
}

@media (max-width: 599px) {
  .notif-pref-row {
    flex-direction: column;
    align-items: stretch;
  }

  .notif-pref-row .notif-pref-switch {
    align-self: flex-end;
    margin-top: 0.25rem;
  }
}

.notif-pref-switch :deep(.v-selection-control) {
  min-height: 48px;
}

.ds-pref-text {
  min-width: 0;
  flex: 1 1 0%;
}

.notif-section-label {
  letter-spacing: 0.06em;
}

.profile-quick-actions__btn {
  min-height: 48px;
}

.profile-permissions-teaser {
  border-radius: 12px;
}

.permissions-dialog-list {
  max-height: min(400px, 58dvh);
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
}

.permissions-dialog-item {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.permissions-dialog-card {
  border-radius: 16px;
}
</style>
