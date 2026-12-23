<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import PlatformShell from '@/components/platform/PlatformShell.vue'
import PlanPicker from '@/components/platform/PlanPicker.vue'
import { suggestSlug } from '@/components/platform/slug'
import type { Plan, PlatformTenant } from '@/components/platform/plans'

interface Module { key: string; label: string; hint: string; icon: string; requires: string[] }

const props = defineProps<{ tenant: PlatformTenant | null; modules: Module[]; apex: string; serverIp: string }>()

const isNew = props.tenant === null
const form = useForm({
  name: props.tenant?.name ?? '',
  slug: props.tenant?.slug ?? '',
  domain: props.tenant?.domain ?? '',
  logo: null as File | null,
  primary_color: props.tenant?.primary_color ?? '#1D6FF2',
  secondary_color: props.tenant?.secondary_color ?? '#001A5C',
  accent_color: props.tenant?.accent_color ?? '#3B82F6',
  modules: props.tenant?.modules ?? props.modules.map(m => m.key),
  plan: 'yearly' as Plan,
  months: null as number | null,
  starts_at: new Date().toLocaleDateString('en-CA', {}),
  owner_name: '',
  owner_email: '',
  owner_password: '',
})

// ——— Identity colours ———
const COLOR_FIELDS = [
  { key: 'primary_color', label: 'اللون الأساسي', hint: 'الأزرار والروابط' },
  { key: 'secondary_color', label: 'لون القائمة والعناوين', hint: 'الفاتح يُغمَّق تلقائياً ليظهر النص' },
  { key: 'accent_color', label: 'اللون المميز', hint: 'الرسوم واللمسات' },
] as const
const PALETTES = [
  { name: 'أزرق', colors: ['#1D6FF2', '#001A5C', '#3B82F6'] },
  { name: 'تركواز', colors: ['#0F766E', '#042F2E', '#F59E0B'] },
  { name: 'أخضر', colors: ['#15803D', '#052E16', '#CA8A04'] },
  { name: 'بني', colors: ['#B45309', '#3B1D0A', '#D6A35C'] },
  { name: 'أحمر', colors: ['#B91C1C', '#3F0A0A', '#64748B'] },
  { name: 'بنفسجي', colors: ['#7C3AED', '#2E1065', '#EC4899'] },
  { name: 'أسود', colors: ['#111111', '#000000', '#A16207'] },
]
/** WCAG contrast of white text on the primary colour is below 3:1. */
const lightPrimary = computed(() => {
  if (!/^#[0-9a-f]{6}$/i.test(form.primary_color))
    return false
  const [r, g, b] = [1, 3, 5].map((i) => {
    const v = Number.parseInt(form.primary_color.slice(i, i + 2), 16) / 255
    return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
  })
  return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05) < 3
})

// ——— Logo ———
const fileInput = ref<HTMLInputElement>()
const picked = ref<string | null>(null)
const logoUrl = computed(() => picked.value ?? props.tenant?.logo_url ?? null)
function pickLogo(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file)
    return
  if (picked.value)
    URL.revokeObjectURL(picked.value)
  form.logo = file
  picked.value = URL.createObjectURL(file)
}
onUnmounted(() => picked.value && URL.revokeObjectURL(picked.value))

// ——— Address ———
watch(() => form.slug, (v) => { form.slug = v.toLowerCase().replace(/[^a-z0-9-]/g, '') })
/** Follows the company name until the operator types an address of their own. */
const slugEdited = ref(!isNew)
watch(() => form.name, (name) => {
  if (!slugEdited.value)
    form.slug = suggestSlug(name)
})
const subdomain = computed(() => `${form.slug || 'company'}.${props.apex}`)
const address = computed(() => form.domain.trim() || subdomain.value)

// ——— Modules ———
/** Modules that stay on because a selected one needs them. */
const neededBy = computed(() => {
  const map: Record<string, string> = {}
  for (const m of props.modules) {
    if (form.modules.includes(m.key))
      m.requires.forEach((r) => { map[r] ??= m.label })
  }
  return map
})
function toggle(m: Module) {
  if (!form.modules.includes(m.key))
    form.modules = [...new Set([...form.modules, m.key, ...m.requires])]
  else if (!neededBy.value[m.key])
    form.modules = form.modules.filter(k => k !== m.key)
}

// ——— Owner ———
function generatePassword() {
  const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'
  form.owner_password = Array.from(crypto.getRandomValues(new Uint32Array(14)), n => alphabet[n % alphabet.length]).join('')
}

function submit() {
  form.post(isNew ? '/tenants' : `/tenants/${props.tenant!.id}`, {
    forceFormData: true,
    onError: () => setTimeout(() => document.querySelector('.v-input--error, .form__error')?.scrollIntoView({ block: 'center', behavior: 'smooth' })),
  })
}
</script>

<template>
  <PlatformShell :title="isNew ? 'مستأجر جديد' : `تعديل ${tenant!.name}`" :icon="isNew ? 'tabler-building-plus' : 'tabler-edit'">
    <form class="form" novalidate @submit.prevent="submit">
      <div class="form__main">
        <VCard tag="section" variant="flat" class="glass-card section">
          <h2>الشركة</h2>
          <AppTextField v-model="form.name" label="اسم الشركة" :error-messages="form.errors.name" />
          <div class="logo">
            <span class="logo__box"><img v-if="logoUrl" :src="logoUrl" alt="اللوجو الحالي"><VIcon v-else icon="tabler-photo" size="28" /></span>
            <div>
              <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" class="d-none" @change="pickLogo">
              <VBtn variant="tonal" prepend-icon="tabler-upload" @click="fileInput?.click()">
                {{ logoUrl ? 'تغيير اللوجو' : 'رفع اللوجو' }}
              </VBtn>
              <p class="note">
                PNG أو JPG أو WebP حتى 2 ميجابايت. الأفضل خلفية شفافة.
              </p>
              <p v-if="form.errors.logo" class="form__error">
                {{ form.errors.logo }}
              </p>
            </div>
          </div>
        </VCard>

        <VCard tag="section" variant="flat" class="glass-card section">
          <div>
            <h2>ألوان الهوية</h2>
            <p class="note">
              اختر مجموعة جاهزة أو حدد كل لون بنفسك. التغيير يظهر عند الشركة فور الحفظ.
            </p>
          </div>
          <div class="palettes">
            <button
              v-for="p in PALETTES" :key="p.name" type="button" class="palette" :aria-pressed="COLOR_FIELDS.every((c, i) => form[c.key].toLowerCase() === p.colors[i].toLowerCase())"
              @click="COLOR_FIELDS.forEach((c, i) => { form[c.key] = p.colors[i] })"
            >
              <span class="palette__colors" aria-hidden="true"><i v-for="c in p.colors" :key="c" :style="{ background: c }" /></span>
              {{ p.name }}
            </button>
          </div>
          <div class="colors">
            <div v-for="c in COLOR_FIELDS" :key="c.key" class="color">
              <input v-model="form[c.key]" type="color" class="color__pick" :aria-label="`اختيار ${c.label}`">
              <AppTextField v-model="form[c.key]" :label="c.label" :hint="c.hint" persistent-hint class="ltr-field" maxlength="7" :error-messages="form.errors[c.key]" />
            </div>
          </div>
          <VAlert v-if="lightPrimary" type="warning" variant="tonal" density="compact">
            اللون الأساسي فاتح، فالكتابة البيضاء على الأزرار ستكون صعبة القراءة. اختر درجة أغمق.
          </VAlert>
        </VCard>

        <VCard tag="section" variant="flat" class="glass-card section">
          <h2>العنوان</h2>
          <AppTextField
            v-model="form.slug" label="العنوان الفرعي" class="ltr-field" :suffix="`.${apex}`" :disabled="!isNew" :hint="isNew ? 'يتولد من اسم الشركة ويمكنك تعديله الآن. لا يتغير بعد الإنشاء.' : 'لا يتغير بعد الإنشاء'"
            persistent-hint :error-messages="form.errors.slug" @update:model-value="slugEdited = Boolean(form.slug)"
          />
          <AppTextField v-model="form.domain" label="دومين خاص (اختياري)" placeholder="company.com" class="ltr-field" :error-messages="form.errors.domain" />
          <VAlert v-if="form.domain.trim()" type="info" variant="tonal" density="compact">
            في إعدادات DNS للدومين أضف سجل A يشير إلى <strong dir="ltr">{{ serverIp || 'IP السيرفر' }}</strong>. حتى يكتمل التوجيه يعمل النظام على <strong dir="ltr">{{ subdomain }}</strong>.
          </VAlert>
        </VCard>

        <VCard tag="section" variant="flat" class="glass-card section">
          <div class="section__head">
            <h2>الموديولات</h2>
            <VBtn variant="text" size="small" @click="form.modules = form.modules.length === modules.length ? [] : modules.map(m => m.key)">
              {{ form.modules.length === modules.length ? 'إلغاء الكل' : 'تحديد الكل' }}
            </VBtn>
          </div>
          <div class="modules">
            <button
              v-for="m in modules" :key="m.key" type="button" role="switch" class="module"
              :aria-checked="form.modules.includes(m.key)" :aria-disabled="Boolean(neededBy[m.key])" @click="toggle(m)"
            >
              <VIcon :icon="m.icon" size="22" class="module__icon" />
              <span class="module__text">
                <strong>{{ m.label }}</strong>
                <small>{{ neededBy[m.key] ? `مطلوب مع «${neededBy[m.key]}»` : m.hint }}</small>
              </span>
              <VIcon :icon="form.modules.includes(m.key) ? 'tabler-circle-check-filled' : 'tabler-circle'" size="22" class="module__check" />
            </button>
          </div>
          <p class="note">
            لوحة التحكم والمستخدمون والصلاحيات والفروع والإعدادات متاحة دائماً.
          </p>
          <p v-if="form.errors.modules" class="form__error">
            {{ form.errors.modules }}
          </p>
        </VCard>

        <template v-if="isNew">
          <VCard tag="section" variant="flat" class="glass-card section">
            <h2>الاشتراك</h2>
            <PlanPicker v-model:plan="form.plan" v-model:months="form.months" :errors="form.errors" />
            <AppTextField v-model="form.starts_at" type="date" label="يبدأ في" class="section__short" :error-messages="form.errors.starts_at" />
          </VCard>

          <VCard tag="section" variant="flat" class="glass-card section">
            <h2>حساب مدير الشركة</h2>
            <AppTextField v-model="form.owner_name" label="الاسم" :error-messages="form.errors.owner_name" />
            <AppTextField v-model="form.owner_email" type="email" label="البريد الإلكتروني" class="ltr-field" autocomplete="off" :error-messages="form.errors.owner_email" />
            <AppTextField
              v-model="form.owner_password" label="كلمة المرور" class="ltr-field" autocomplete="new-password"
              hint="انسخها الآن وأرسلها للعميل. لن تظهر مرة أخرى." persistent-hint :error-messages="form.errors.owner_password"
            />
            <VBtn variant="tonal" class="justify-self-start" prepend-icon="tabler-key" @click="generatePassword">
              توليد كلمة مرور قوية
            </VBtn>
          </VCard>
        </template>

        <div class="form__actions">
          <VBtn type="submit" size="large" :loading="form.processing">
            {{ isNew ? 'إنشاء النظام' : 'حفظ التعديلات' }}
          </VBtn>
          <Link href="/tenants" class="text-decoration-none">
            <VBtn size="large" variant="text" color="default">
              إلغاء
            </VBtn>
          </Link>
        </div>
      </div>

      <aside class="form__side">
        <VCard variant="flat" class="glass-card preview" :style="{ '--p': form.primary_color, '--s': form.secondary_color, '--a': form.accent_color }">
          <div class="preview__bar" dir="ltr">
            <VIcon icon="tabler-lock" size="14" /> {{ address }}
          </div>
          <div class="preview__app" aria-hidden="true">
            <div class="preview__side">
              <span class="preview__logo"><img v-if="logoUrl" :src="logoUrl" alt=""><template v-else>{{ (form.name || 'ش').slice(0, 1) }}</template></span>
              <i class="on" /><i /><i /><i />
            </div>
            <div class="preview__page">
              <strong>{{ form.name || 'اسم الشركة' }}</strong>
              <span class="preview__chart"><i /><i /><i /><i /></span>
              <span class="preview__btn">حفظ</span>
            </div>
          </div>
        </VCard>
      </aside>
    </form>
  </PlatformShell>
</template>

<style scoped lang="scss">
.ltr-field :deep(.v-field) { direction: ltr; }
.form { display: grid; grid-template-columns: minmax(0, 1fr) 300px; align-items: start; gap: 24px; }
.form__side { position: sticky; inset-block-start: 24px; }
.form__main { display: grid; gap: 20px; }
.form__actions { display: flex; gap: 8px; }
.form__error { margin: 0; color: rgb(var(--v-theme-error)); font-size: 0.8125rem; }
.note { margin: 6px 0 0; color: var(--pf-soft); font-size: 0.875rem; }

.section { display: grid; gap: 18px; padding: 24px; }
.section h2 { font-size: 1.125rem; font-weight: 700; }
.section__head { display: flex; align-items: center; justify-content: space-between; }
.section__short { max-inline-size: 240px; }
.justify-self-start { justify-self: start; }

.logo { display: flex; align-items: center; gap: 16px; }
.logo__box { display: grid; flex: none; place-items: center; overflow: hidden; inline-size: 84px; block-size: 84px; border: 1px dashed rgba(var(--v-theme-on-surface), 0.25); border-radius: 12px; color: var(--pf-soft); }
.logo__box img { inline-size: 100%; block-size: 100%; object-fit: contain; padding: 6px; background: #fff; }

.palettes { display: flex; flex-wrap: wrap; gap: 8px; }
.palette { display: flex; align-items: center; gap: 8px; min-block-size: 40px; padding-inline: 12px; border: 1px solid var(--pf-line); border-radius: 10px; font-size: 0.875rem; }
.palette:hover { border-color: rgba(var(--v-theme-primary), 0.5); }
.palette[aria-pressed="true"] { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), 0.06); }
.palette__colors { display: flex; overflow: hidden; border-radius: 5px; }
.palette__colors i { inline-size: 14px; block-size: 20px; }
.colors { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.color { display: flex; align-items: flex-start; gap: 8px; }
.color > :last-child { flex: 1; min-inline-size: 0; }
.color__pick { flex: none; margin-block-start: 26px; inline-size: 40px; block-size: 40px; cursor: pointer; }

.modules { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.module { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid var(--pf-line); border-radius: 10px; text-align: start; transition: border-color 0.15s, background-color 0.15s; }
.module:hover { border-color: rgba(var(--v-theme-primary), 0.5); }
.module:focus-visible, .palette:focus-visible { outline: 2px solid rgb(var(--v-theme-primary)); outline-offset: 2px; }
.module[aria-checked="true"] { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), 0.06); }
.module[aria-checked="true"] .module__icon, .module[aria-checked="true"] .module__check { color: rgb(var(--v-theme-primary)); }
.module[aria-disabled="true"] { cursor: default; }
.module__text { display: grid; flex: 1; min-inline-size: 0; }
.module__text small { color: var(--pf-soft); font-size: 0.8125rem; line-height: 1.5; }
.module__check { opacity: 0.7; }

.preview { overflow: hidden; }
.preview__bar { overflow: hidden; padding: 10px 14px; border-block-end: 1px solid var(--pf-line); color: var(--pf-soft); font-size: 0.8125rem; text-overflow: ellipsis; white-space: nowrap; }
.preview__app { display: grid; grid-template-columns: 76px 1fr; min-block-size: 210px; }
.preview__side { display: grid; align-content: start; gap: 10px; padding: 14px 10px; background: var(--s); }
.preview__side > i { block-size: 8px; border-radius: 4px; background: rgba(255, 255, 255, 0.22); }
.preview__side > i.on { background: var(--p); outline: 1px solid rgba(255, 255, 255, 0.35); }
.preview__logo { display: grid; place-items: center; overflow: hidden; inline-size: 40px; block-size: 40px; margin: 0 auto 6px; border-radius: 9px; background: var(--p); color: #fff; font-weight: 700; }
.preview__logo:has(img) { background: #fff; }
.preview__logo img { inline-size: 100%; block-size: 100%; object-fit: contain; padding: 4px; }
.preview__page { display: grid; align-content: space-between; gap: 14px; padding: 14px; min-inline-size: 0; overflow-wrap: anywhere; }
.preview__chart { display: flex; align-items: flex-end; gap: 6px; block-size: 72px; }
.preview__chart i { flex: 1; block-size: 45%; border-radius: 4px 4px 0 0; background: var(--p); }
.preview__chart i:nth-child(even) { block-size: 85%; background: var(--a); }
.preview__btn { padding: 8px; border-radius: 8px; background: var(--p); color: #fff; font-size: 0.875rem; text-align: center; }

@media (max-width: 899px) {
  .form { grid-template-columns: minmax(0, 1fr); }
  .form__side { position: static; }
}
@media (max-width: 599px) {
  .section { padding: 16px; }
  .modules, .colors { grid-template-columns: minmax(0, 1fr); }
}
</style>
