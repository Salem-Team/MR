<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { onClickOutside, onKeyStroke } from '@vueuse/core'
import { useUserProfileMenu } from '@/composables/useUserProfileMenu'
import { formatClockHMSFromSeconds, formatDate, formatDurationFromSeconds, formatTimeOnlyWithSeconds } from '@/utils/date'
import { secureLogout } from '@/utils/secureLogout'

const page = usePage()
const menuOpen = ref(false)
const logoutDialogOpen = ref(false)
const wrapRef = ref<HTMLElement | null>(null)

onClickOutside(wrapRef, () => {
  if (menuOpen.value)
    menuOpen.value = false
})

onKeyStroke('Escape', (e) => {
  if (!menuOpen.value)
    return
  e.preventDefault()
  menuOpen.value = false
})

// لا نستخدم page.url أبداً — فقط window.location لتفادي "page.url is not a function"
const currentUrl = computed(() => {
  if (typeof window === 'undefined')
    return ''
  const p = window.location?.pathname ?? ''
  const s = window.location?.search ?? ''
  return (p || '/') + (s || '')
})

const { personalItems, logoutItem } = useUserProfileMenu()

const authUser = computed(() => {
  const auth = (page.props.auth as { user?: any })?.user
  const layoutUser = (page.props as any).user
  return auth ?? layoutUser ?? null
})

const hasUser = computed(() => !!authUser.value && (authUser.value.email != null || authUser.value.name != null))

const ROLE_LABELS: Record<string, string> = {
  superadmin: 'مدير النظام',
  admin: 'مدير',
  staff: 'موظف إداري',
  hr: 'موارد بشرية',
  employee: 'موظف',
  client: 'عميل',
  partner: 'شريك',
}

const displayName = computed(() =>
  authUser.value?.name || authUser.value?.first_name || 'مستخدم',
)
const displayRole = computed(() =>
  ROLE_LABELS[authUser.value?.role ?? ''] ?? authUser.value?.role ?? '—',
)
const email = computed(() => authUser.value?.email ?? '')

const profilePicture = computed(() => {
  const raw = authUser.value?.profile_picture
  if (!raw || (typeof raw === 'string' && raw.trim() === ''))
    return null
  if (typeof raw === 'string' && (raw.startsWith('http') || raw.startsWith('data:')))
    return raw
  return typeof raw === 'string' && raw.startsWith('/') ? raw : `/storage/${raw}`
})

const initials = computed(() => {
  const name = displayName.value
  if (!name || name === 'مستخدم')
    return '؟'
  const parts = name.trim().split(/\s+/)
  if (parts.length >= 2)
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()

  return name.slice(0, 2).toUpperCase()
})

function isActive(href: string): boolean {
  try {
    if (!href || href === '#')
      return false
    const cur = currentUrl.value
    if (cur == null || typeof cur !== 'string')
      return false
    const curPath = (String(cur).split('?')[0] || '').trim() || '/'
    let base = String(href).split('?')[0] || ''
    base = (base.replace(/^https?:\/\/[^/]+/, '') || '/').trim()
    if (!base || base === '#')
      return false
    if (curPath === base)
      return true
    // تحقق أن المسار الحالي يبدأ بمسار الرابط (بدون استدعاء startsWith على قيمة قد تكون undefined)
    if (base === '/' || curPath.length < base.length + 1)
      return false
    return curPath.slice(0, base.length) === base && curPath[base.length] === '/'
  }
  catch {
    return false
  }
}

function openLogoutDialog() {
  closeMenu()
  logoutDialogOpen.value = true
}

function confirmLogout() {
  logoutDialogOpen.value = false
  // POST + CSRF only — يمنع logout CSRF عبر روابط GET
  secureLogout()
}

function closeLogoutDialog() {
  logoutDialogOpen.value = false
}

interface AttendanceTodaySnap {
  first_check_in_at?: string | null
  last_check_out_at?: string | null
  total_worked_seconds?: number
  has_open_session?: boolean
  open_session_since?: string | null
}

const attendanceTodaySnapshot = computed((): AttendanceTodaySnap | null => {
  const raw = (page.props as { attendance_today_snapshot?: AttendanceTodaySnap | null }).attendance_today_snapshot
  return raw && typeof raw === 'object' ? raw : null
})

const showAttendanceInLogoutDialog = computed(() => {
  const s = attendanceTodaySnapshot.value
  if (!s)
    return false
  const sec = Number(s.total_worked_seconds ?? 0)
  return sec > 0 || Boolean(s.first_check_in_at) || Boolean(s.has_open_session)
})

const logoutDialogMaxWidth = computed(() => (showAttendanceInLogoutDialog.value ? 480 : 400))

function closeMenu() {
  menuOpen.value = false
}
</script>

<template>
  <!-- قائمة بدون VMenu/VOverlay — لا تُرسَل إلى .v-overlay-container -->
  <div
    v-if="hasUser"
    ref="wrapRef"
    class="user-profile-wrap"
  >
    <VBadge
      dot
      bordered
      location="bottom end"
      offset-x="2"
      offset-y="2"
      :color="authUser?.status === 'active' ? 'success' : 'secondary'"
      class="user-profile-badge"
    >
      <VAvatar
        size="40"
        class="user-profile-avatar"
        color="primary"
        variant="tonal"
        :aria-label="`قائمة المستخدم: ${displayName}`"
        :aria-expanded="menuOpen"
        aria-haspopup="menu"
        role="button"
        tabindex="0"
        @click="menuOpen = !menuOpen"
        @keydown.enter.prevent="menuOpen = true"
        @keydown.space.prevent="menuOpen = !menuOpen"
      >
        <VImg
          v-if="profilePicture"
          :src="profilePicture"
          cover
          alt=""
        />
        <span v-else class="text-body-1 font-weight-bold">{{ initials }}</span>
      </VAvatar>
    </VBadge>

    <Transition name="user-profile-dd">
      <div
        v-if="menuOpen"
        class="user-profile-dropdown user-profile-menu enterprise-profile-menu"
        role="menu"
        aria-label="قائمة الملف الشخصي"
      >
        <VCard
          min-width="0"
          max-width="min(320px, calc(100vw - 20px))"
          class="user-profile-card"
          dir="rtl"
          elevation="8"
        >
          <VCardText class="pa-0">
            <!-- User header: avatar, name, email -->
            <div class="user-profile-header">
              <div class="d-flex align-center gap-3">
                <VAvatar
                  size="52"
                  color="primary"
                  variant="tonal"
                  class="flex-shrink-0 user-profile-header-avatar"
                  aria-hidden="true"
                >
                  <VImg
                    v-if="profilePicture"
                    :src="profilePicture"
                    cover
                    alt=""
                  />
                  <span v-else class="text-h6 font-weight-bold">{{ initials }}</span>
                </VAvatar>
                <div class="flex-grow-1 min-w-0">
                  <div class="text-body-1 font-weight-semibold text-high-emphasis truncate">
                    {{ displayName }}
                  </div>
                  <div class="text-caption text-medium-emphasis truncate mt-0">
                    {{ email }}
                  </div>
                  <VChip
                    size="x-small"
                    color="primary"
                    variant="tonal"
                    class="mt-2 user-profile-role-chip"
                  >
                    {{ displayRole }}
                  </VChip>
                </div>
              </div>
            </div>

            <VDivider class="my-0" />

            <!-- Menu: الملف الشخصي، إعدادات الحساب (حسب الصلاحيات) -->
            <VList
              v-if="personalItems.length > 0"
              class="user-profile-list py-2"
              density="comfortable"
              role="none"
            >
              <template v-for="item in personalItems" :key="item.id">
                <Link
                  :href="item.href"
                  class="user-profile-nav-link text-decoration-none"
                  role="menuitem"
                  @click="closeMenu"
                >
                  <VListItem
                    :prepend-icon="item.icon"
                    :title="item.title"
                    class="user-profile-nav-item" :class="[
                      { 'user-profile-nav-item-active': isActive(item.href) },
                    ]"
                    rounded="lg"
                  />
                </Link>
              </template>
            </VList>

            <VDivider class="my-0" />

            <!-- Logout -->
            <div class="user-profile-logout-wrap">
              <VBtn
                v-if="logoutItem"
                block
                size="small"
                color="error"
                variant="tonal"
                :prepend-icon="logoutItem.icon"
                class="font-weight-medium user-profile-logout-btn"
                role="menuitem"
                aria-label="تسجيل الخروج"
                @click="openLogoutDialog"
              >
                {{ logoutItem.title }}
              </VBtn>
            </div>
          </VCardText>
        </VCard>
      </div>
    </Transition>
  </div>
  <VAvatar
    v-else
    size="40"
    color="primary"
    variant="tonal"
    class="user-profile-avatar-placeholder"
  >
    <VIcon icon="tabler-user" size="20" />
  </VAvatar>

  <!-- Logout confirmation dialog: عرض ثابت على الموبايل، لا يملأ الشاشة -->
  <VDialog
    v-model="logoutDialogOpen"
    :max-width="logoutDialogMaxWidth"
    width="auto"
    persistent
    content-class="user-profile-logout-dialog"
    transition="dialog-transition"
    @keydown.esc="closeLogoutDialog"
  >
    <VCard dir="rtl" class="user-profile-logout-card rounded-lg">
      <VCardText class="pt-6 pb-2 px-5">
        <div
          v-if="showAttendanceInLogoutDialog && attendanceTodaySnapshot"
          class="logout-attendance-celebration mb-5 pa-4 rounded-xl"
        >
          <div class="d-flex align-center justify-center mb-3">
            <VIcon icon="tabler-mood-happy" size="40" class="logout-attendance-celebration__emoji" />
          </div>
          <p class="text-body-2 text-center font-weight-medium mb-3">
            عمل رائع اليوم!
          </p>
          <div class="logout-attendance-celebration__clock text-center mb-3">
            {{ formatClockHMSFromSeconds(attendanceTodaySnapshot.total_worked_seconds ?? 0) }}
          </div>
          <p class="text-caption text-center text-medium-emphasis mb-3">
            {{ formatDurationFromSeconds(attendanceTodaySnapshot.total_worked_seconds ?? 0) }} من جلسات الحضور
            <template v-if="attendanceTodaySnapshot.has_open_session">
              — <span class="text-warning">جلسة مفتوحة (يُنصح بتسجيل الانصراف من صفحة الحضور)</span>
            </template>
          </p>
          <div class="logout-attendance-celebration__grid text-caption">
            <div>
              <span class="text-medium-emphasis d-block mb-1">أول حضور</span>
              <strong>{{ attendanceTodaySnapshot.first_check_in_at ? formatTimeOnlyWithSeconds(attendanceTodaySnapshot.first_check_in_at) : '—' }}</strong>
            </div>
            <div>
              <span class="text-medium-emphasis d-block mb-1">آخر انصراف</span>
              <strong>{{ attendanceTodaySnapshot.last_check_out_at ? formatTimeOnlyWithSeconds(attendanceTodaySnapshot.last_check_out_at) : '—' }}</strong>
            </div>
          </div>
          <p class="text-caption text-center text-medium-emphasis mt-3 mb-0">
            {{ formatDate(new Date()) }}
          </p>
        </div>

        <div class="d-flex align-center gap-3 mb-2">
          <VAvatar color="error" variant="tonal" size="48" class="flex-shrink-0">
            <VIcon icon="tabler-logout" size="24" />
          </VAvatar>
          <div class="min-w-0">
            <h3 class="text-h6 mb-1">
              تسجيل الخروج
            </h3>
            <p class="text-body-2 text-medium-emphasis mb-0">
              هل أنت متأكد من تسجيل الخروج؟
            </p>
          </div>
        </div>
      </VCardText>
      <VCardActions class="pt-0 pb-6 px-5">
        <VSpacer />
        <VBtn variant="tonal" color="secondary" size="small" class="px-3" @click="closeLogoutDialog">
          إلغاء
        </VBtn>
        <VBtn color="error" size="small" class="px-3" @click="confirmLogout">
          تسجيل الخروج
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style lang="scss" scoped>
.user-profile-wrap {
  position: relative;
  display: inline-flex;
  align-items: center;
  flex-shrink: 0;
}

.user-profile-dropdown {
  position: absolute;
  top: calc(100% + 8px);
  inset-inline-end: 0;
  z-index: 5001;
  width: min(320px, calc(100vw - 24px));
  max-width: calc(100vw - 24px);
  max-height: min(70vh, 560px);
  overflow-x: hidden;
  overflow-y: auto;
  overscroll-behavior: contain;
  scrollbar-gutter: stable;
}

.user-profile-dd-enter-active,
.user-profile-dd-leave-active {
  transition:
    opacity 0.15s ease,
    transform 0.15s ease;
}

.user-profile-dd-enter-from,
.user-profile-dd-leave-to {
  opacity: 0;
  transform: scale(0.98);
}

.logout-attendance-celebration {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.12) 0%,
    rgba(var(--v-theme-success), 0.1) 100%
  );
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  animation: logout-attendance-fade-in 0.45s ease-out both;
}
@keyframes logout-attendance-fade-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
.logout-attendance-celebration__emoji {
  color: rgb(var(--v-theme-warning));
  animation: logout-attendance-bounce 1s ease-in-out infinite;
}
@keyframes logout-attendance-bounce {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-4px);
  }
}
.logout-attendance-celebration__clock {
  font-size: 1.75rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: rgb(var(--v-theme-primary));
  letter-spacing: 0.06em;
}
.logout-attendance-celebration__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
  text-align: center;
}

.user-profile-nav-link {
  color: rgba(var(--v-theme-on-surface), 0.92);
  display: block;
  max-width: 100%;
  min-width: 0;
}

.user-profile-badge :deep(.v-badge__badge) {
  border-width: 2px;
}

.user-profile-avatar {
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  &:hover {
    transform: scale(1.05);
    box-shadow: 0 6px 16px rgba(var(--v-theme-primary), 0.28);
  }
  &:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
  }
}

.user-profile-avatar-placeholder {
  opacity: 0.7;
  cursor: default;
}

.user-profile-card {
  box-shadow: 0 12px 32px rgba(0, 0, 0, 0.1), 0 0 0 1px rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  overflow: hidden;
  border-radius: 12px;
  width: 100%;
  max-width: min(320px, calc(100vw - 20px)) !important;
  min-width: 0 !important;
  box-sizing: border-box;
}

.user-profile-header {
  padding: 16px;
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.06) 0%,
    rgba(var(--v-theme-primary), 0.02) 100%
  );
}

.user-profile-logout-wrap {
  padding: 12px 16px 16px;
}

.user-profile-header-avatar {
  border: 2px solid rgba(var(--v-theme-primary), 0.2);
}

.user-profile-role-chip {
  font-weight: 500;
}

.user-profile-list {
  --v-list-item-padding-start: 12px;
  --v-list-item-padding-end: 12px;
  max-width: 100%;
}

.user-profile-list :deep(.v-list-item-title) {
  overflow-wrap: anywhere;
  word-break: break-word;
  white-space: normal;
  line-height: 1.35;
}

.user-profile-nav-item {
  margin-inline: 4px;
  transition: background-color 0.2s ease, color 0.2s ease;
  :deep(.v-list-item__prepend .v-icon) {
    opacity: 0.9;
  }
  &:hover {
    background: rgba(var(--v-theme-primary), 0.08);
  }
  &:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: -2px;
  }
}

.user-profile-nav-item-active {
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  :deep(.v-list-item__prepend .v-icon) {
    color: rgb(var(--v-theme-primary));
  }
}

.user-profile-logout-btn {
  border-radius: 8px;
  text-transform: none;
}

.truncate {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

@media (max-width: 600px) {
  .user-profile-card {
    width: min(320px, calc(100vw - 16px));
    max-width: min(320px, calc(100vw - 16px)) !important;
  }
}
</style>

<style lang="scss">
/* بوبب تسجيل الخروج: لا يملأ الشاشة على الموبايل، شكل أنظف */
.user-profile-logout-dialog {
  margin: 16px;
  max-width: min(400px, calc(100vw - 32px));
  align-self: center;
  box-shadow: 0 24px 48px rgba(0, 0, 0, 0.18), 0 0 0 1px rgba(0, 0, 0, 0.04);
  border-radius: 12px;
}

.user-profile-logout-card {
  box-shadow: none;
  overflow: hidden;
}
</style>
