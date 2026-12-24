<script setup lang="ts">
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import PlatformShell from '@/components/platform/PlatformShell.vue'
import PlanPicker from '@/components/platform/PlanPicker.vue'
import ModulePicker, { type Module } from '@/components/platform/ModulePicker.vue'
import type { Plan } from '@/components/platform/plans'

interface Settings {
  grace_days: number
  warn_days: number
  notify_tenants: boolean
  support_phone: string | null
  support_email: string | null
  expired_message: string | null
  suspended_message: string | null
  default_plan: Plan
  default_months: number | null
  default_modules: string[]
}

const props = defineProps<{ settings: Settings; modules: Module[]; endDates: { name: string; days_left: number }[] }>()

const form = useForm({ ...props.settings })

/** Companies whose access changes the moment a new grace period is saved. */
const graceEffect = computed(() => {
  const open = (days: number, grace: number) => days + grace > 0
  const next = Number(form.grace_days) || 0
  const names = (from: number, to: number) => props.endDates.filter(t => open(t.days_left, to) && !open(t.days_left, from)).map(t => t.name)
  return { opens: names(props.settings.grace_days, next), closes: names(next, props.settings.grace_days) }
})

const contact = computed(() => {
  const parts = [form.support_phone, form.support_email].filter(Boolean)
  return parts.length ? `للتواصل: ${parts.join(' أو ')}` : 'تواصل مع روتك سيستمز.'
})
const closedPages = computed(() => [
  { title: 'انتهى الاشتراك', text: form.expired_message || 'انتهت مدة اشتراك النظام. بياناتك محفوظة بالكامل وتعود فور التجديد.' },
  { title: 'الحساب موقوف', text: form.suspended_message || 'تم إيقاف هذا الحساب مؤقتاً. بياناتك محفوظة.' },
])

function submit() {
  form.put('/settings', {
    preserveScroll: true,
    onSuccess: () => {
      form.defaults({ ...props.settings })
      form.reset()
    },
    onError: () => setTimeout(() => document.querySelector('.v-input--error, .form__error')?.scrollIntoView({ block: 'center', behavior: 'smooth' })),
  })
}
</script>

<template>
  <PlatformShell title="إعدادات المستأجرين" subtitle="قواعد عامة تسري على كل الشركات فور الحفظ" icon="tabler-settings">
    <form class="settings" novalidate @submit.prevent="submit">
      <VCard tag="section" variant="flat" class="glass-card section">
        <div>
          <h2>انتهاء الاشتراك</h2>
          <p class="note">
            لا تؤثر على اشتراكات مدى الحياة.
          </p>
        </div>
        <div class="pair">
          <AppTextField
            v-model.number="form.grace_days" type="number" min="0" max="60" label="فترة السماح (أيام)" persistent-hint
            hint="يظل النظام مفتوحاً هذه المدة بعد الانتهاء. 0 = يقفل فوراً." :error-messages="form.errors.grace_days"
          />
          <AppTextField
            v-model.number="form.warn_days" type="number" min="1" max="90" label="التنبيه قبل الانتهاء (أيام)" persistent-hint
            hint="متى يظهر المستأجر ضمن «ينتهي قريباً»." :error-messages="form.errors.warn_days"
          />
        </div>
        <VAlert v-if="graceEffect.closes.length" type="warning" variant="tonal" density="compact">
          الحفظ سيقفل النظام الآن عند: {{ graceEffect.closes.join('، ') }}.
        </VAlert>
        <VAlert v-if="graceEffect.opens.length" type="info" variant="tonal" density="compact">
          الحفظ سيعيد فتح النظام الآن عند: {{ graceEffect.opens.join('، ') }}.
        </VAlert>
        <VSwitch
          v-model="form.notify_tenants" color="primary" inset persistent-hint label="إظهار تنبيه داخل نظام المستأجر"
          hint="شريط يراه مديرو الشركة فقط، قبل الانتهاء وخلال فترة السماح." :error-messages="form.errors.notify_tenants"
        />
      </VCard>

      <VCard tag="section" variant="flat" class="glass-card section">
        <div>
          <h2>التواصل والرسائل</h2>
          <p class="note">
            تظهر للمستأجر عند انتهاء الاشتراك أو الإيقاف. اترك الرسالة فارغة لاستخدام النص الأصلي.
          </p>
        </div>
        <div class="pair">
          <AppTextField v-model="form.support_phone" type="tel" label="هاتف الدعم" placeholder="+201000000000" class="ltr-field" :error-messages="form.errors.support_phone" />
          <AppTextField v-model="form.support_email" type="email" label="بريد الدعم" placeholder="support@company.com" class="ltr-field" :error-messages="form.errors.support_email" />
        </div>
        <div class="pair">
          <AppTextarea v-model="form.expired_message" label="رسالة انتهاء الاشتراك" rows="3" counter="300" :error-messages="form.errors.expired_message" />
          <AppTextarea v-model="form.suspended_message" label="رسالة الإيقاف" rows="3" counter="300" :error-messages="form.errors.suspended_message" />
        </div>
        <div class="pair" aria-label="معاينة ما يراه المستأجر">
          <div v-for="p in closedPages" :key="p.title" class="closed">
            <small>معاينة</small>
            <strong>{{ p.title }}</strong>
            <p>{{ p.text }}</p>
            <p>{{ contact }}</p>
          </div>
        </div>
      </VCard>

      <VCard tag="section" variant="flat" class="glass-card section">
        <div>
          <h2>المستأجر الجديد</h2>
          <p class="note">
            اختيارات تظهر جاهزة عند إضافة شركة، ويمكن تغييرها وقتها. لا تغيّر الشركات الحالية.
          </p>
        </div>
        <PlanPicker v-model:plan="form.default_plan" v-model:months="form.default_months" :errors="{ months: form.errors.default_months ?? '' }" />
        <ModulePicker v-model="form.default_modules" :modules="modules" title="الموديولات المفتوحة" />
        <p v-if="form.errors.default_modules" class="form__error">
          {{ form.errors.default_modules }}
        </p>
      </VCard>

      <div class="actions">
        <VBtn type="submit" size="large" :loading="form.processing" :disabled="!form.isDirty">
          حفظ الإعدادات
        </VBtn>
        <VBtn v-if="form.isDirty" size="large" variant="text" color="default" @click="form.reset(); form.clearErrors()">
          تراجع
        </VBtn>
      </div>
    </form>
  </PlatformShell>
</template>

<style scoped lang="scss">
.ltr-field :deep(.v-field) { direction: ltr; }
.settings { display: grid; gap: 20px; max-inline-size: 960px; }
.section { display: grid; gap: 20px; padding: 24px; }
.section h2 { font-size: 1.125rem; font-weight: 700; }
.note { margin: 6px 0 0; color: var(--pf-soft); font-size: 0.875rem; }
.pair { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
.form__error { margin: 0; color: rgb(var(--v-theme-error)); font-size: 0.8125rem; }
.actions { display: flex; gap: 8px; }

.closed { display: grid; align-content: start; gap: 6px; padding: 16px; border: 1px dashed var(--pf-line); border-radius: 10px; overflow-wrap: anywhere; }
.closed small { color: var(--pf-soft); }
.closed p { margin: 0; font-size: 0.875rem; }

@media (max-width: 599px) {
  .section { padding: 16px; }
  .pair { grid-template-columns: minmax(0, 1fr); }
}
</style>
