<script setup lang="ts">
import { ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useDialog } from '@/composables/useDialog'
import { geoFailureMessage, getAccuratePosition } from '@/utils/geolocation'

const props = defineProps<{
  employees: { id: number; name: string; employee_code: string | null }[]
  assignments: { id: number; date: string; user: { name: string; employee_code: string | null; email?: string | null; phone?: string | null }; work_site: { name: string } | null }[]
  today: string
  embedded?: boolean
  sites: { id: number; name: string; lat: number; lng: number; radius: number; employees_count: number; project_id: number | null; project: { name: string; code: string | null } | null }[]
  projects: { id: number; name: string; code: string | null }[]
}>()

const { showConfirmDelete } = useDialog()

const dialog = ref(false)
const editingId = ref<number | null>(null)
const locating = ref(false)
const locateError = ref('')
const form = useForm({
  name: '',
  map_url: '',
  lat: null as number | string | null,
  lng: null as number | string | null,
  radius: 100 as number | string,
  project_id: null as number | null,
})

const daily = useForm({
  user_id: null as number | null,
  date: props.today,
  work_site_id: null as number | null,
})
const employeeTitle = (e: { name: string; employee_code: string | null }) => e.employee_code ? `${e.employee_code} - ${e.name}` : e.name

function saveDaily() {
  daily.post('/hr/work-sites/daily', { preserveScroll: true, onSuccess: () => daily.reset('user_id') })
}

async function removeDaily(row: any) {
  if (await showConfirmDelete(`حذف لوكيشن «${row.user.name}» ليوم ${row.date.slice(0, 10)}؟`))
    router.delete(`/hr/work-sites/daily/${row.id}`, { preserveScroll: true })
}

function open(row?: any) {
  editingId.value = row?.id ?? null
  locateError.value = ''
  form.clearErrors()
  form.name = row?.name ?? ''
  form.map_url = ''
  form.lat = row?.lat ?? null
  form.lng = row?.lng ?? null
  form.radius = row?.radius ?? 100
  form.project_id = row?.project_id ?? null
  dialog.value = true
}

function useMyLocation() {
  locating.value = true
  locateError.value = ''
  getAccuratePosition()
    .then((loc) => {
      form.map_url = ''
      form.lat = loc.lat
      form.lng = loc.lng
    })
    .catch((e) => { locateError.value = geoFailureMessage(e) })
    .finally(() => { locating.value = false })
}

function submit() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`/hr/work-sites/${editingId.value}`, options)
  else
    form.post('/hr/work-sites', options)
}

async function remove(row: any) {
  if (await showConfirmDelete(`حذف موقع «${row.name}»؟`))
    router.delete(`/hr/work-sites/${row.id}`, { preserveScroll: true })
}
</script>

<template>
  <div class="inertia-hr-page">
    <Head v-if="!embedded" title="مواقع العمل" />

    <div :class="embedded ? '' : 'pa-4 pa-md-6'" dir="rtl">
      <AppPageHeader title="مواقع العمل" icon="tabler-map-pin">
        <template #actions>
          <VBtn color="primary" prepend-icon="tabler-plus" @click="open()">
            موقع جديد
          </VBtn>
        </template>
      </AppPageHeader>

      <VAlert type="info" variant="tonal" class="mb-4">
        الموظف المحدد له موقع لا يسجّل الحضور أو الانصراف إلا من داخل نطاقه. الموظف بدون موقع يسجّل من أي مكان. الموقع يُحدد من ملف الموظف.
        لو الموقع مربوط بمشروع، ساعات الحضور فيه تُحتسب تلقائياً على مركز تكلفة المشروع.
      </VAlert>

      <VCard>
        <VTable v-if="sites.length">
          <thead>
            <tr>
              <th>الموقع</th>
              <th>المشروع</th>
              <th>الإحداثيات</th>
              <th>النطاق</th>
              <th>الموظفون</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in sites" :key="row.id">
              <td class="font-weight-medium">{{ row.name }}</td>
              <td>{{ row.project?.name ?? '—' }}</td>
              <td>
                <a :href="`https://www.google.com/maps?q=${row.lat},${row.lng}`" target="_blank" rel="noopener" dir="ltr">{{ row.lat }}, {{ row.lng }}</a>
              </td>
              <td>{{ row.radius }} متر</td>
              <td>{{ row.employees_count }}</td>
              <td class="text-end text-no-wrap">
                <VBtn icon size="small" variant="tonal" color="warning" aria-label="تعديل" @click="open(row)">
                  <VIcon size="18" icon="tabler-edit" />
                </VBtn>
                <VBtn icon size="small" variant="tonal" color="error" class="ms-2" aria-label="حذف" @click="remove(row)">
                  <VIcon size="18" icon="tabler-trash" />
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد مواقع عمل" icon="tabler-map-pin" />
      </VCard>

      <VCard class="mt-4" title="لوكيشن اليوم" subtitle="الموظف المحدد له لوكيشن في يوم يسجّل منه وحده في ذلك اليوم">
        <VCardText>
          <VForm @submit.prevent="saveDaily">
            <FormFeedbackSummary :inertia-form="daily" />
            <VRow>
              <VCol cols="12" md="4">
                <AppAutocomplete v-model="daily.user_id" :items="employees" :item-title="employeeTitle" item-value="id" label="الموظف *" :error-messages="daily.errors.user_id" />
              </VCol>
              <VCol cols="12" md="4">
                <AppTextField v-model="daily.date" type="date" :min="today" label="التاريخ *" :error-messages="daily.errors.date" />
              </VCol>
              <VCol cols="12" md="4">
                <AppAutocomplete v-model="daily.work_site_id" :items="sites" item-title="name" item-value="id" label="الموقع *" :error-messages="daily.errors.work_site_id" />
              </VCol>
            </VRow>
            <VBtn type="submit" color="primary" class="mt-4" :loading="daily.processing">حفظ</VBtn>
          </VForm>
        </VCardText>
        <VTable v-if="assignments.length">
          <thead>
            <tr>
              <th>الكود</th>
              <th>الموظف</th>
              <th>الموبايل</th>
              <th>التاريخ</th>
              <th>الموقع</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in assignments" :key="row.id">
              <td>{{ row.user.employee_code || '—' }}</td>
              <td>{{ row.user.name }}<div v-if="row.user.email" class="text-caption text-medium-emphasis">{{ row.user.email }}</div></td>
              <td><bdi dir="ltr">{{ row.user.phone || '—' }}</bdi></td>
              <td>{{ row.date.slice(0, 10) }}</td>
              <td>{{ row.work_site?.name ?? '—' }}</td>
              <td class="text-end">
                <VBtn icon size="small" variant="tonal" color="error" aria-label="حذف" @click="removeDaily(row)">
                  <VIcon size="18" icon="tabler-trash" />
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد تحديدات قادمة" icon="tabler-calendar-pin" />
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="560">
      <VCard dir="rtl" :title="editingId ? 'تعديل موقع' : 'موقع عمل جديد'">
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="12">
                <AppTextField v-model="form.name" label="اسم الموقع *" :error-messages="form.errors.name" />
              </VCol>
              <VCol cols="12">
                <AppAutocomplete
                  v-model="form.project_id"
                  :items="projects"
                  :item-title="(p: any) => p.code ? `${p.name} (${p.code})` : p.name"
                  item-value="id"
                  label="المشروع (اختياري)"
                  hint="ساعات الحضور هنا تنزل على مركز تكلفة المشروع. اتركه فارغاً للمكتب"
                  persistent-hint
                  clearable
                  :error-messages="form.errors.project_id"
                />
              </VCol>
              <VCol cols="12">
                <AppTextField
                  v-model="form.map_url"
                  label="لينك الموقع على خرائط جوجل (اختياري)"
                  dir="ltr"
                  hint="الإحداثيات تُستخرج من اللينك عند الحفظ"
                  persistent-hint
                  :error-messages="form.errors.map_url"
                />
              </VCol>
              <VCol cols="12">
                <VBtn variant="tonal" prepend-icon="tabler-current-location" :loading="locating" @click="useMyLocation">
                  استخدم موقعي الحالي
                </VBtn>
                <p v-if="locateError" class="text-error text-caption mt-2 mb-0">{{ locateError }}</p>
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.lat" type="number" step="any" :label="form.map_url ? 'خط العرض (Lat)' : 'خط العرض (Lat) *'" dir="ltr" :error-messages="form.errors.lat" />
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.lng" type="number" step="any" :label="form.map_url ? 'خط الطول (Lng)' : 'خط الطول (Lng) *'" dir="ltr" :error-messages="form.errors.lng" />
              </VCol>
              <VCol cols="12">
                <AppTextField v-model="form.radius" type="number" min="20" max="5000" label="النطاق المسموح (متر) *" :error-messages="form.errors.radius" />
              </VCol>
            </VRow>
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="primary" :loading="form.processing">حفظ</VBtn>
              <VBtn variant="tonal" color="secondary" @click="dialog = false">إلغاء</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
