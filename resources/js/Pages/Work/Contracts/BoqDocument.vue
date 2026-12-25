<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { onBeforeUnmount, ref } from 'vue'
import axios from 'axios'
import { useDialog } from '@/composables/useDialog'

interface Section { heading: string; body: string }
interface Doc { title: string; basmala: string; sign_first: string; sign_second: string; fields: Record<string, string>; sections: Section[] }

const props = defineProps<{
  contract: { id: number; contract_number: string; client_id: number | null; client_name?: string | null }
  document: Doc
  title: string
  auto: Record<string, string>
  canEdit: boolean
  canSaveTemplate: boolean
}>()

const { showConfirm: confirm } = useDialog()
const base = `/work/contracts/${props.contract.id}/boq-document`
const form = useForm<Doc>(JSON.parse(JSON.stringify(props.document)))
const frame = ref<HTMLIFrameElement>()
const renderError = ref('')
const busy = ref(false)

// الشاشة هي العقد نفسه (قالب الـ blade في وضع التعديل داخل iframe من نفس الأصل)، وهنا نربط فراغاته بالنموذج
const page = () => frame.value!.contentDocument!
function lineOf(el: Element) {
  return [...el.querySelectorAll<HTMLElement>('[data-g],[data-t],[data-key],[data-v]')]
    .map(n => n.dataset.g ?? (n.hasAttribute('data-t') ? n.textContent : `{${n.dataset.key ?? n.dataset.v}}`))
    .join('')
}
function setLine(el: HTMLElement) {
  const section = form.sections[Number(el.dataset.s)]
  const lines = section.body.split('\n')
  lines[Number(el.dataset.i)] = lineOf(el)
  section.body = lines.join('\n')
}
// السطر الذي مُسح نصه لا يُحفظ
const tidy = (body: string) => body.split('\n').filter(line => !['', '-'].includes(line.trim())).join('\n')
form.transform(data => ({ ...data, sections: data.sections.map(s => ({ ...s, body: tidy(s.body) })) }))

const numeric = (text: string) => text.replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d))).replace('٫', '.').replace(/[^\d.]/g, '')

let busyRender = false
let latest = 0
let timer: ReturnType<typeof setTimeout>
async function refresh(html = false) {
  const call = ++latest
  busyRender ||= html
  try {
    const { data } = await axios.post(`${base}/render`, { ...JSON.parse(JSON.stringify(form.data())), html })
    if (call !== latest)
      return
    renderError.value = ''
    if (data.html) { page().body.innerHTML = new DOMParser().parseFromString(data.html, 'text/html').body.innerHTML }
    else {
      page().querySelectorAll<HTMLElement>('span[data-key], span[data-v]').forEach((el) => {
        const value = data.values[el.dataset.key ?? el.dataset.v!] ?? ''
        if (el !== page().activeElement && el.textContent !== value)
          el.textContent = value
      })
    }
  }
  catch (e: any) {
    renderError.value = Object.values<string[]>(e.response?.data?.errors ?? {})[0]?.[0] ?? 'تعذر تحديث العقد، حاول مرة أخرى'
  }
  finally {
    if (call === latest)
      busyRender = false
  }
}
// تغيّر في البنود: يُعاد رسمها من نفس القالب
function redraw() {
  clearTimeout(timer)
  // البند الجديد «- » يبقى حتى يُكتب فيه؛ الحفظ هو الذي يحذف الفارغ
  form.sections.forEach(s => (s.body = s.body.split('\n').filter(line => line.trim()).join('\n')))

  return refresh(true)
}

function onInput(event: Event) {
  const el = event.target as HTMLElement & { value?: string }
  if (el.tagName !== 'INPUT' && !el.textContent)
    el.textContent = ''
  const text = (el.tagName === 'INPUT' ? el.value! : el.textContent!).replace(/\n+/g, ' ')
  const { key, doc } = el.dataset
  if (key) {
    form.fields[key] = ['total', 'pct1', 'pct2', 'fee_pct', 'finishing_pct', 'furniture_pct'].includes(key) ? numeric(text) : text
    page().querySelectorAll<HTMLElement & { value?: string }>(`[data-key="${key}"]`).forEach((other) => {
      if (other === el)
        return
      if (other.tagName === 'INPUT')
        other.value = text
      else other.textContent = text
    })
    clearTimeout(timer)
    timer = setTimeout(refresh, 400)
  }
  else if (doc) {
    form[doc as 'title' | 'basmala' | 'sign_first' | 'sign_second'] = text
  }
  else if (el.hasAttribute('data-h')) {
    form.sections[Number(el.parentElement!.dataset.s)].heading = text
  }
  else if (el.hasAttribute('data-t')) {
    setLine(el.closest<HTMLElement>('[data-i]')!)
  }
}

function addLine(s: number, after?: number) {
  const lines = form.sections[s].body.split('\n')
  lines.splice(after === undefined ? lines.length : after + 1, 0, '- ')
  form.sections[s].body = lines.join('\n')
  const i = after === undefined ? lines.length - 1 : after + 1
  redraw().then(() => page().querySelector<HTMLElement>(`[data-i="${i}"][data-s="${s}"] [data-t]`)?.focus())
}
function onKeydown(event: KeyboardEvent) {
  const el = event.target as HTMLElement
  if (event.key !== 'Enter' || !el.isContentEditable)
    return
  event.preventDefault()
  const line = el.closest<HTMLElement>('[data-i]')
  if (line && !busyRender)
    addLine(Number(line.dataset.s), Number(line.dataset.i))
}

async function onClick(event: Event) {
  const button = (event.target as HTMLElement).closest<HTMLButtonElement>('button[data-act]')
  if (!button || busyRender)
    return
  const i = Number(button.dataset.s)
  const act = button.dataset.act
  if (act === 'line')
    return addLine(i)
  if (act === 'add') {
    form.sections.push({ heading: 'بند جديد', body: '' })
  }
  else if (act === 'del') {
    if (!await confirm({ title: 'حذف البند', message: `حذف «${form.sections[i].heading || 'المقدمة'}» من العقد؟` }))
      return
    form.sections.splice(i, 1)
  }
  else {
    const [section] = form.sections.splice(i, 1)
    form.sections.splice(i + (act === 'up' ? -1 : 1), 0, section)
  }
  redraw()
}

let observer: ResizeObserver | undefined
function bind() {
  const doc = page()
  observer?.disconnect()
  observer = new ResizeObserver(() => { frame.value!.style.height = `${doc.body.offsetHeight}px` })
  observer.observe(doc.body)
  if (!props.canEdit)
    return
  doc.addEventListener('input', onInput)
  doc.addEventListener('keydown', onKeydown)
  doc.addEventListener('click', onClick)
  // عند مغادرة الفراغ يُعرض بشكله المطبوع (تنسيق المبلغ، التفقيط التلقائي)
  doc.addEventListener('focusout', (e) => {
    if ((e.target as HTMLElement).dataset.key)
      setTimeout(refresh)
  })
}
onBeforeUnmount(() => {
  clearTimeout(timer)
  observer?.disconnect()
})

function save(then?: () => void) {
  form.put(base, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      form.defaults()
      then?.()
    },
  })
}
// الطباعة والحفظ في المستندات يعملان على المحفوظ، فنحفظ التعديلات أولاً
const whenSaved = (then: () => void) => (props.canEdit && form.isDirty ? save(then) : then())
const downloadPdf = () => whenSaved(() => { window.location.href = `${base}/pdf` })
function saveToClient() {
  return whenSaved(() => router.post(`${base}/client-document`, {}, {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { busy.value = true },
    onFinish: () => { busy.value = false },
  }))
}

async function pull() {
  if (!await confirm({ title: 'سحب البيانات', message: 'سيتم استبدال الفراغات المعبأة تلقائياً بأحدث ما في ملف العميل والعقد والمقايسة.' }))
    return
  router.reload({
    only: ['auto'],
    onSuccess: () => {
      for (const [key, value] of Object.entries(props.auto)) {
        if (value !== '')
          form.fields[key] = value
      }

      form.fields.amount_words = ''
      redraw()
    },
  })
}

async function saveTemplate() {
  if (!await confirm({ title: 'حفظ كقالب افتراضي', message: 'ستستخدم العقود الجديدة هذه العناوين والبنود وبيانات الشركة.' }))
    return
  form.put(`${base}/template`, { preserveScroll: true, preserveState: true })
}
</script>

<template>
  <Head :title="`${title} - ${contract.contract_number}`" />
  <div dir="rtl">
    <AppPageHeader :title="title" icon="tabler-file-text">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="router.visit(`/work/contracts/${contract.id}`)">
          العقد
        </VBtn>
      </template>
      <template #meta>
        <p>{{ contract.client_name }} · #{{ contract.contract_number }}</p>
      </template>
      <template #actions>
        <VBtn v-if="canEdit" color="primary" variant="flat" prepend-icon="tabler-device-floppy" :loading="form.processing" @click="save()">
          حفظ
        </VBtn>
        <VBtn prepend-icon="tabler-download" @click="downloadPdf">
          تحميل PDF
        </VBtn>
        <VBtn v-if="canEdit && contract.client_id" prepend-icon="tabler-folder-plus" :loading="busy" @click="saveToClient">
          حفظ في مستندات العميل
        </VBtn>
        <VBtn v-if="canEdit" prepend-icon="tabler-refresh" @click="pull">
          سحب البيانات
        </VBtn>
        <VBtn v-if="canSaveTemplate" prepend-icon="tabler-template" @click="saveTemplate">
          حفظ كقالب افتراضي
        </VBtn>
      </template>
    </AppPageHeader>

    <VAlert v-if="Object.keys(form.errors).length || renderError" type="error" variant="tonal" class="mb-4">
      {{ Object.values(form.errors)[0] ?? renderError }}
    </VAlert>

    <div v-if="canEdit" class="d-flex align-center justify-space-between flex-wrap gap-2 mb-2">
      <p class="text-body-2 text-medium-emphasis mb-0">
        اكتب داخل العقد مباشرة. Enter يضيف بنداً مرقّماً.
      </p>
      <VChip v-if="form.isDirty" color="warning" size="small" variant="tonal">
        تعديلات غير محفوظة
      </VChip>
    </div>

    <VCard class="paper">
      <iframe ref="frame" :src="`${base}/preview${canEdit ? '?edit=1' : ''}`" :title="title" @load="bind" />
    </VCard>

    <!-- زر حفظ ثانٍ آخر العقد حتى لا يصعد المستخدم لأعلى الصفحة -->
    <div v-if="canEdit" class="paper d-flex align-center justify-end flex-wrap gap-3 mt-4">
      <span v-if="Object.keys(form.errors).length" class="text-body-2 text-error">{{ Object.values(form.errors)[0] }}</span>
      <VChip v-else-if="form.isDirty" color="warning" size="small" variant="tonal">
        تعديلات غير محفوظة
      </VChip>
      <VBtn color="primary" prepend-icon="tabler-device-floppy" :loading="form.processing" @click="save()">
        حفظ
      </VBtn>
    </div>
  </div>
</template>

<style scoped>
.paper { max-inline-size: 1000px; margin-inline: auto; }
.paper iframe { display: block; inline-size: 100%; min-block-size: 75vh; border: 0; background: #fff; }
</style>
