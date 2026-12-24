<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import PlatformShell from '@/components/platform/PlatformShell.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PlanPicker from '@/components/platform/PlanPicker.vue'
import { type Plan, type PlatformTenant, planLabel } from '@/components/platform/plans'

const props = defineProps<{ tenants: PlatformTenant[]; moduleCount: number; warnDays: number; graceDays: number }>()

const STATES = {
  active: { label: 'نشط', color: 'success' },
  grace: { label: 'فترة سماح', color: 'warning' },
  expired: { label: 'منتهي', color: 'error' },
  suspended: { label: 'موقوف', color: 'secondary' },
  provisioning: { label: 'جارٍ التجهيز', color: 'info' },
  failed: { label: 'فشل التجهيز', color: 'error' },
}

const headers = [
  { title: 'الشركة', key: 'name' },
  { title: 'الألوان', key: 'colors', sortable: false },
  { title: 'الاشتراك', key: 'plan', sortable: false },
  { title: 'الموديولات', key: 'modules', sortable: false },
  { title: 'الحالة', key: 'state' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref('')
const expiringSoon = (t: PlatformTenant) => t.state === 'grace' || (t.state === 'active' && t.days_left !== null && t.days_left <= props.warnDays)

const stats = computed(() => [
  { label: 'كل المستأجرين', icon: 'tabler-building-community', color: 'primary', value: props.tenants.length },
  { label: 'نشط', icon: 'tabler-circle-check', color: 'success', value: props.tenants.filter(t => t.state === 'active').length },
  { label: `ينتهي خلال ${props.warnDays} يوم`, icon: 'tabler-clock', color: 'warning', value: props.tenants.filter(expiringSoon).length },
  { label: 'منتهي أو موقوف', icon: 'tabler-circle-x', color: 'error', value: props.tenants.filter(t => ['expired', 'suspended'].includes(t.state)).length },
])

const rows = computed(() => {
  const q = search.value.trim().toLowerCase()
  return q ? props.tenants.filter(t => `${t.name} ${t.host} ${t.slug} ${t.owner_email}`.toLowerCase().includes(q)) : props.tenants
})

// Poll only while something is being set up.
let timer: ReturnType<typeof setInterval> | undefined
watch(() => props.tenants.some(t => t.state === 'provisioning'), (busy) => {
  clearInterval(timer)
  if (busy)
    timer = setInterval(() => router.reload({ only: ['tenants'] }), 4000)
}, { immediate: true })
onUnmounted(() => clearInterval(timer))

const renewing = ref<PlatformTenant | null>(null)
const renewForm = useForm<{ plan: Plan; months: number | null }>({ plan: 'monthly', months: null })
function openRenew(t: PlatformTenant) {
  renewForm.clearErrors()
  renewForm.plan = t.plan
  renewForm.months = t.months
  renewing.value = t
}
function renew() {
  renewForm.post(`/tenants/${renewing.value!.id}/renew`, { preserveScroll: true, onSuccess: () => { renewing.value = null } })
}

const suspending = ref<PlatformTenant | null>(null)
function setStatus(t: PlatformTenant, status: 'active' | 'suspended') {
  router.post(`/tenants/${t.id}/status`, { status }, { preserveScroll: true, onFinish: () => { suspending.value = null } })
}

function actionsFor(t: PlatformTenant) {
  return [
    { label: 'تعديل', icon: 'tabler-edit', color: 'warning', run: () => router.visit(`/tenants/${t.id}/edit`) },
    { label: 'تجديد الاشتراك', icon: 'tabler-refresh', color: 'info', run: () => openRenew(t) },
    ...(t.state === 'suspended' ? [{ label: 'تفعيل', icon: 'tabler-player-play', color: 'success', run: () => setStatus(t, 'active') }] : []),
    ...(['active', 'grace', 'expired'].includes(t.state) ? [{ label: 'إيقاف', icon: 'tabler-player-pause', color: 'error', run: () => { suspending.value = t } }] : []),
    ...(t.state === 'failed' ? [{ label: 'إعادة المحاولة', icon: 'tabler-reload', color: 'primary', run: () => router.post(`/tenants/${t.id}/retry`, {}, { preserveScroll: true }) }] : []),
  ]
}

function endText(t: PlatformTenant) {
  if (t.ends_at === null)
    return 'بلا انتهاء'
  if (t.state === 'grace')
    return `انتهى ${t.ends_at} (يقفل بعد ${t.days_left! + props.graceDays} يوم)`
  return t.days_left! > 0 ? `حتى ${t.ends_at} (باقي ${t.days_left} يوم)` : `انتهى ${t.ends_at}`
}
</script>

<template>
  <PlatformShell title="المستأجرون" subtitle="كل شركة لها نظام وقاعدة بيانات مستقلة، والتحديثات تصل للجميع" icon="tabler-building-community">
    <template #actions>
      <VBtn color="white" size="large" prepend-icon="tabler-plus" class="header-btn primary-btn-light" @click="router.visit('/tenants/create')">
        مستأجر جديد
      </VBtn>
    </template>

    <VRow class="mb-6">
      <VCol v-for="s in stats" :key="s.label" cols="6" md="3">
        <VCard class="glass-card stat-card h-100" variant="flat">
          <VCardText class="stat">
            <div class="stat-icon-wrap" :class="`stat-icon-${s.color}`">
              <VIcon :icon="s.icon" />
            </div>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ s.value }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                {{ s.label }}
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="glass-card table-card overflow-hidden" variant="flat">
      <div v-if="tenants.length" class="table-toolbar border-b">
        <VTextField
          v-model="search" class="search-field" density="comfortable" prepend-inner-icon="tabler-search" placeholder="البحث بالاسم أو الدومين أو البريد..."
          aria-label="بحث" hide-details clearable @click:clear="search = ''"
        />
      </div>

      <VDataTable v-mobile-cards :headers="headers" :items="rows" :items-per-page="25" item-value="id" class="custom-data-table" hover>
        <template #item.name="{ item: t }">
          <div class="tenant">
            <span class="tenant__logo" :style="{ '--tenant': t.primary_color }">
              <img v-if="t.logo_url" :src="t.logo_url" alt="">
              <template v-else>{{ t.name.slice(0, 1) }}</template>
            </span>
            <div class="tenant__names">
              <strong>{{ t.name }}</strong>
              <a :href="t.url" target="_blank" rel="noopener" dir="ltr">{{ t.host }}</a>
              <small v-if="t.error" class="text-error" dir="ltr">{{ t.error.slice(0, 160) }}</small>
            </div>
          </div>
        </template>
        <template #item.colors="{ item: t }">
          <span class="swatches" role="img" aria-label="ألوان الهوية">
            <i v-for="c in [t.primary_color, t.secondary_color, t.accent_color]" :key="c" :style="{ background: c }" />
          </span>
        </template>
        <template #item.plan="{ item: t }">
          <div>
            <div>{{ planLabel(t) }}</div>
            <small :class="t.state === 'expired' ? 'text-error' : expiringSoon(t) ? 'text-warning' : 'text-medium-emphasis'">{{ endText(t) }}</small>
          </div>
        </template>
        <template #item.modules="{ item: t }">
          <VChip size="small" color="primary" variant="tonal">
            {{ t.modules.length }} من {{ moduleCount }}
          </VChip>
        </template>
        <template #item.state="{ item: t }">
          <VChip :color="STATES[t.state].color" size="small" variant="tonal" class="px-4">
            <VProgressCircular v-if="t.state === 'provisioning'" indeterminate size="12" width="2" class="me-2" />
            {{ STATES[t.state].label }}
          </VChip>
        </template>
        <template #item.actions="{ item: t }">
          <div class="d-flex gap-2">
            <VBtn v-for="a in actionsFor(t)" :key="a.label" icon size="small" variant="tonal" :color="a.color" :aria-label="`${a.label} ${t.name}`" @click="a.run">
              <VIcon size="18" :icon="a.icon" />
              <VTooltip activator="parent" location="top">
                {{ a.label }}
              </VTooltip>
            </VBtn>
          </div>
        </template>
        <template #no-data>
          <DsEmptyState v-if="tenants.length" compact title="لا توجد نتائج" description="جرّب اسماً أو دوميناً آخر" icon="tabler-search-off" />
          <DsEmptyState v-else title="لا يوجد مستأجرون بعد" description="أضف أول شركة: اللوجو والألوان والموديولات والاشتراك، ويجهز نظامها خلال دقيقتين." icon="tabler-building-community">
            <VBtn prepend-icon="tabler-plus" @click="router.visit('/tenants/create')">
              مستأجر جديد
            </VBtn>
          </DsEmptyState>
        </template>
        <template v-if="rows.length <= 25" #bottom />
      </VDataTable>
    </VCard>

    <VDialog :model-value="renewing !== null" max-width="520" @update:model-value="renewing = null">
      <VCard v-if="renewing" :title="`تجديد ${renewing.name}`">
        <VCardText>
          <p class="mb-4">
            {{ (renewing.days_left ?? 0) > 0 || renewing.state === 'grace' ? `المدة الجديدة تبدأ بعد انتهاء الحالية في ${renewing.ends_at}.` : 'المدة الجديدة تبدأ من اليوم.' }}
          </p>
          <PlanPicker v-model:plan="renewForm.plan" v-model:months="renewForm.months" :errors="renewForm.errors" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" color="default" @click="renewing = null">
            إلغاء
          </VBtn>
          <VBtn variant="flat" :loading="renewForm.processing" @click="renew">
            تجديد
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog :model-value="suspending !== null" max-width="440" @update:model-value="suspending = null">
      <VCard v-if="suspending" :title="`إيقاف ${suspending.name}؟`">
        <VCardText>لن يستطيع أي مستخدم في الشركة الدخول حتى تعيد التفعيل. البيانات تبقى كما هي.</VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" color="default" @click="suspending = null">
            إلغاء
          </VBtn>
          <VBtn variant="flat" color="error" @click="setStatus(suspending, 'suspended')">
            إيقاف
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </PlatformShell>
</template>

<style scoped lang="scss">
.stat { display: flex; align-items: center; gap: 16px; padding: 20px; }

.tenant { display: flex; align-items: center; gap: 12px; padding-block: 10px; min-inline-size: 0; }
.tenant__logo { display: grid; flex: none; place-items: center; overflow: hidden; inline-size: 44px; block-size: 44px; border-radius: 10px; background: var(--tenant); color: #fff; font-weight: 700; }
.tenant__logo:has(img) { background: #fff; border: 1px solid var(--pf-line); }
.tenant__logo img { inline-size: 100%; block-size: 100%; object-fit: contain; padding: 4px; }
.tenant__names { display: grid; min-inline-size: 0; justify-items: start; overflow-wrap: anywhere; }
.tenant__names a { font-size: 0.875rem; }

.swatches { display: inline-flex; }
.swatches i { inline-size: 20px; block-size: 20px; border: 2px solid rgb(var(--v-theme-surface)); border-radius: 50%; box-shadow: 0 0 0 1px var(--pf-line); }
.swatches i + i { margin-inline-start: -6px; }

@media (max-width: 599px) {
  .stat { flex-direction: column; align-items: flex-start; gap: 10px; padding: 16px; }
}
</style>
