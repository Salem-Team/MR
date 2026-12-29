<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import OfferSectionsEditor from '@/components/finance/OfferSectionsEditor.vue'
import PriceQuoteLineEditor, { type PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'

// عقد 3D: الفورم هو المستند نفسه (price-quote-offer3d.blade.php بوضع التعديل) داخل iframe من نفس الأصل.
// النصوص تُقرأ وتُكتب كنص خام فقط (innerText/textContent)، وعناصر التحكم تُنقل إليه بـ Teleport.
defineProps<{
  title: string
  documentHtml: string
  submitLabel: string
  clients?: Array<{ id: number; name: string }>
  sectionPerms: { add: boolean; edit: boolean; delete: boolean }
}>()

const emit = defineEmits<{ submit: [preview: boolean]; back: [] }>()
const form = defineModel<any>('form', { required: true })
const sectionDefs = defineModel<Array<{ key: string; title: string; default_lines: string }>>('sectionDefs', { required: true })

const frame = ref<HTMLIFrameElement>()
const slots = shallowRef<Record<string, HTMLElement>>()
const height = ref(1100)
const advanced = ref(false)
let observer: ResizeObserver | undefined

const columns = computed<PQColumn[]>(() => form.value.columns ?? [])
const amountKey = computed(() => columns.value.find(c => c.role === 'line_total')?.key ?? 'amount')

const total = computed(() => {
  const taxKey = columns.value.find(c => c.role === 'line_tax')?.key
  let sum = 0
  let lineTax = 0
  for (const r of form.value.items) {
    const line = Number(r[amountKey.value]) || 0
    sum += line
    lineTax += taxKey ? line * (Number(r[taxKey]) || 0) / 100 : 0
  }
  if (!form.value.tax_enabled || form.value.tax_mode === 'none')
    return sum
  return sum + (form.value.tax_mode === 'document' ? sum * (Number(form.value.document_tax_rate) || 0) / 100 : lineTax)
})

const money = (n: number) => `${n.toLocaleString('en-US', { maximumFractionDigits: 2 })} ${form.value.currency === 'EGP' ? 'ج.م' : form.value.currency}`

function setCell(row: Record<string, unknown>, key: string, value: string, isText: boolean) {
  row[key] = isText ? value : Number(value) || 0
  const qty = columns.value.find(c => c.role === 'qty')?.key
  const rate = columns.value.find(c => c.role === 'unit_price')?.key
  if (qty && rate)
    row[amountKey.value] = Math.round(Number(row[qty] ?? 0) * Number(row[rate] ?? 0) * 100) / 100
}

function addRow() {
  form.value.items.push(Object.fromEntries(columns.value.map(c => [c.key, c.kind === 'text' ? '' : 0])))
}

const read = (path: string): string => String(path.split('.').reduce((o: any, k) => o?.[k], form.value) ?? '')

function write(path: string, value: string) {
  const keys = path.split('.')
  const last = keys.pop()!
  keys.reduce((o: any, k) => (o[k] ??= {}), form.value)[last] = value
}

function textOf(el: HTMLElement) {
  return el.dataset.kind === 'list'
    ? el.innerText.split('\n').filter(l => l.trim()).join('\n')
    : el.innerText.replace(/\n+$/, '')
}

function fill(el: HTMLElement) {
  const value = read(el.dataset.f!)
  if (el.dataset.kind === 'list') {
    el.replaceChildren(...value.split('\n').map((line) => {
      const li = el.ownerDocument.createElement('li')
      if (line)
        li.textContent = line
      else li.append(el.ownerDocument.createElement('br'))
      return li
    }))
  }
  else {
    el.textContent = value
  }
}

function sync() {
  const doc = frame.value?.contentDocument
  if (!doc || !slots.value)
    return
  for (const el of doc.querySelectorAll<HTMLElement>('[data-f]')) {
    if (el !== doc.activeElement && (!el.hasChildNodes() || textOf(el) !== read(el.dataset.f!)))
      fill(el)
  }
  doc.querySelector('[data-total]')!.textContent = money(total.value)
  const area = Number.parseFloat(form.value.offer.area) || 0
  doc.querySelector('[data-permeter]')!.textContent = area > 0 ? `، وتم تقديرها طبقاً لسعر المتر ${money(total.value / area)}.` : '.'
}

watch([form, sectionDefs, total], sync, { deep: true, flush: 'post' })

const field = (e: Event) => (e.target as HTMLElement).closest?.<HTMLElement>('[data-f]')

async function onLoad() {
  const doc = frame.value!.contentDocument!
  if (!doc.body?.querySelector('[data-slot]'))
    return

  doc.addEventListener('input', (e) => {
    const el = field(e)
    if (el)
      write(el.dataset.f!, textOf(el))
  })
  doc.addEventListener('focusout', (e) => {
    const el = field(e)
    if (el)
      fill(el)
  })
  doc.addEventListener('keydown', (e) => {
    const el = field(e)
    if (el && !el.dataset.kind && e.key === 'Enter')
      e.preventDefault()
  })
  doc.addEventListener('paste', (e) => {
    const el = field(e)
    if (!el)
      return
    e.preventDefault()
    const text = e.clipboardData?.getData('text/plain') ?? ''
    doc.execCommand('insertText', false, el.dataset.kind ? text : text.replace(/\s*\n\s*/g, ' '))
  })
  doc.addEventListener('drop', e => e.preventDefault())

  slots.value = Object.fromEntries([...doc.querySelectorAll<HTMLElement>('[data-slot]')].map(el => [el.dataset.slot!, el]))
  observer?.disconnect()
  observer = new ResizeObserver(() => { height.value = doc.body.offsetHeight + 8 })
  observer.observe(doc.body)
  await nextTick()
  sync()
}

onBeforeUnmount(() => observer?.disconnect())

function saveDraft() {
  form.value.status = 'draft'
  emit('submit', false)
}
</script>

<template>
  <div class="premium-page-container" dir="rtl">
    <AppPageHeader :title="title" icon="tabler-cube">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="emit('back')">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <FormFeedbackSummary :inertia-form="form" />

    <!-- ليست VCard: داخل الحوار على الموبايل تأخذ كل .v-card ارتفاع الشاشة -->
    <VSheet class="mb-4 pa-4 border rounded d-flex flex-wrap align-end ga-3">
        <AppSelect
          v-model="form.status"
          :items="[{ title: 'مسودة', value: 'draft' }, { title: 'مرسلة', value: 'sent' }]"
          label="الحالة"
          style="inline-size: 140px;"
        />
        <AppTextField v-model="form.currency" label="العملة *" style="inline-size: 100px;" />
        <VBtn variant="tonal" size="small" prepend-icon="tabler-table-options" @click="advanced = true">
          أعمدة البنود والضريبة
        </VBtn>
        <OfferSectionsEditor v-model="form.offer.sections" v-model:defs="sectionDefs" :perms="sectionPerms" manage-only />
    </VSheet>

    <iframe
      ref="frame"
      :srcdoc="documentHtml"
      title="مستند العقد — اكتب داخله مباشرة"
      class="d-block w-100 border rounded bg-white"
      :style="{ blockSize: `${height}px` }"
      @load="onLoad"
    />

    <template v-if="slots">
      <Teleport :to="slots.date">
        <input v-model="form.quote_date" type="date" aria-label="تاريخ العرض">
        <label class="edit-only"> صالح حتى <input v-model="form.expiry_date" type="date"></label>
      </Teleport>

      <Teleport :to="slots.client">
        <select v-model="form.client_id" aria-label="العميل">
          <option :value="null" disabled>
            اختر العميل *
          </option>
          <option v-for="c in clients" :key="c.id" :value="c.id">
            {{ c.name }}
          </option>
        </select>
      </Teleport>

      <Teleport :to="slots.sections">
        <li v-for="d in sectionDefs" :key="d.key">
          {{ d.title }}
          <ul :data-f="`offer.sections.${d.key}`" data-kind="list" data-ph="كل سطر بند" :aria-label="d.title" role="textbox" contenteditable="true" />
        </li>
      </Teleport>

      <Teleport :to="slots.items">
        <div class="items">
          <table>
            <thead>
              <tr>
                <th v-for="c in columns" :key="c.key">
                  {{ c.label }}
                </th>
                <th aria-label="حذف" />
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, i) in form.items" :key="i">
                <td v-for="c in columns" :key="c.key" :class="{ wide: c.key === 'description' }">
                  <b v-if="c.role === 'line_total'">{{ Number(row[c.key] ?? 0).toLocaleString('en-US') }}</b>
                  <input
                    v-else
                    :type="c.kind === 'text' ? 'text' : 'number'"
                    step="any"
                    min="0"
                    :aria-label="c.label"
                    :value="row[c.key]"
                    @input="setCell(row, c.key, ($event.target as HTMLInputElement).value, c.kind === 'text')"
                  >
                </td>
                <td>
                  <button type="button" :disabled="form.items.length === 1" aria-label="حذف البند" @click="form.items.splice(i, 1)">
                    ×
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
          <button type="button" @click="addRow">
            + إضافة بند
          </button>
          <span class="edit-only"> جدول البنود للحساب فقط؛ المطبوع يعرض الإجمالي.</span>
        </div>
      </Teleport>
    </template>

    <div class="d-flex flex-wrap ga-3 mt-4">
      <VBtn color="primary" variant="flat" size="large" prepend-icon="tabler-device-floppy" :loading="form.processing" @click="emit('submit', false)">
        {{ submitLabel }}
      </VBtn>
      <VBtn variant="outlined" color="secondary" size="large" prepend-icon="tabler-eye" :disabled="form.processing" @click="emit('submit', true)">
        معاينة العرض
      </VBtn>
      <VBtn v-if="form.status === 'draft'" variant="outlined" color="secondary" size="large" prepend-icon="tabler-file-pencil" :disabled="form.processing" @click="saveDraft">
        حفظ كمسودة
      </VBtn>
      <VBtn variant="text" color="secondary" size="large" @click="emit('back')">
        إلغاء
      </VBtn>
    </div>

    <VDialog v-model="advanced" max-width="1000">
      <VCard>
        <VCardTitle class="font-weight-bold">
          البنود والأعمدة والضريبة
        </VCardTitle>
        <VCardText>
          <PriceQuoteLineEditor
            v-model:items="form.items"
            v-model:columns="form.columns"
            :tax-enabled="form.tax_enabled"
            :tax-mode="form.tax_mode"
            :document-tax-rate="form.document_tax_rate"
            :currency="form.currency"
            :legacy-mode="false"
            @update:tax-enabled="form.tax_enabled = $event"
            @update:tax-mode="form.tax_mode = $event"
            @update:document-tax-rate="form.document_tax_rate = $event"
          />
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VBtn color="primary" variant="flat" @click="advanced = false">
            تم
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
