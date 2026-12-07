<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import StageFormDialog from '@/components/StageFormDialog.vue'
import { useDialog } from '@/composables/useDialog'
import { ROUTES } from '@/routes/app-paths'

type SubStatus = { id: number; name: string }
type Stage = {
  id: number
  key: string
  name: string
  name_en: string | null
  color: string
  sort_order: number
  probability: number
  expected_days: number
  is_default: boolean
  is_active: boolean
  pipeline_id: number | null
  clients_count: number
  sub_statuses: SubStatus[]
}
type Pipeline = { id: number; name: string; is_default: boolean }

const props = defineProps<{ pipelines: Pipeline[]; stages: Stage[] }>()

definePage({ meta: { layout: 'default' } })

const { showConfirmDelete } = useDialog()
const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const base = `${ROUTES.SYSTEM_SETTINGS}/crm-stages`
const stagesBase = '/clients/lead-statuses'

const selectedId = ref(props.pipelines.find(p => p.is_default)?.id ?? props.pipelines[0]?.id)
const pipeline = computed(() => props.pipelines.find(p => p.id === selectedId.value))
const rows = computed(() => props.stages.filter(s => s.pipeline_id === selectedId.value))
const errorText = ref('')
const showError = (errors: Record<string, string>) => { errorText.value = Object.values(errors)[0] }

// المرحلة
const stageDialog = ref(false)
const editing = ref<Stage | null>(null)

function openStage(stage?: Stage) {
  editing.value = stage ?? null
  errorText.value = ''
  stageDialog.value = true
}

async function removeStage(stage: Stage) {
  errorText.value = ''
  if (await showConfirmDelete(`هل تريد حذف المرحلة «${stage.name}»؟`))
    router.delete(`${stagesBase}/${stage.id}`, { preserveScroll: true, onError: showError })
}

function move(index: number, step: number) {
  const ids = rows.value.map(s => s.id)
  ;[ids[index], ids[index + step]] = [ids[index + step], ids[index]]
  router.post(`${base}/reorder`, { ids }, { preserveScroll: true, onError: showError })
}

// اسم المسار أو الحالة الفرعية (نافذة واحدة)
const nameDialog = ref(false)
const nameTitle = ref('')
const nameTarget = ref({ method: 'post' as 'post' | 'put', url: '' })
const nameForm = useForm({ name: '' })

function openName(title: string, method: 'post' | 'put', url: string, name = '') {
  errorText.value = ''
  nameForm.clearErrors()
  nameForm.name = name
  nameTitle.value = title
  nameTarget.value = { method, url }
  nameDialog.value = true
}

function saveName() {
  nameForm[nameTarget.value.method](nameTarget.value.url, { preserveScroll: true, onSuccess: () => { nameDialog.value = false } })
}

async function removePipeline() {
  errorText.value = ''
  if (pipeline.value && await showConfirmDelete(`هل تريد حذف المسار «${pipeline.value.name}»؟`)) {
    router.delete(`${base}/pipelines/${pipeline.value.id}`, {
      preserveScroll: true,
      onSuccess: () => { selectedId.value = props.pipelines[0]?.id },
      onError: showError,
    })
  }
}

async function removeSub(sub: SubStatus) {
  errorText.value = ''
  if (await showConfirmDelete(`هل تريد حذف الحالة الفرعية «${sub.name}»؟`))
    router.delete(`${base}/sub-statuses/${sub.id}`, { preserveScroll: true, onError: showError })
}
</script>

<template>
  <Head title="إدارة المراحل" />
  <div dir="rtl">
    <VBtn
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(ROUTES.SYSTEM_SETTINGS)"
    >
      كل الإعدادات
    </VBtn>

    <VAlert
      v-if="errorText"
      type="error"
      variant="tonal"
      class="mb-4"
    >
      {{ errorText }}
    </VAlert>
    <VAlert
      v-else-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <VCard class="mb-4">
      <VCardText class="d-flex align-center flex-wrap gap-2">
        <AppSelect
          v-model="selectedId"
          :items="pipelines"
          item-title="name"
          item-value="id"
          label="مسار المبيعات"
          style="min-inline-size: 220px; max-inline-size: 320px;"
        />
        <VBtn
          variant="tonal"
          prepend-icon="tabler-plus"
          @click="openName('إضافة مسار', 'post', `${base}/pipelines`)"
        >
          مسار جديد
        </VBtn>
        <VBtn
          v-if="pipeline"
          icon="tabler-edit"
          variant="text"
          aria-label="إعادة تسمية المسار"
          @click="openName('إعادة تسمية المسار', 'put', `${base}/pipelines/${pipeline.id}`, pipeline.name)"
        />
        <VBtn
          v-if="pipeline && !pipeline.is_default && !rows.length"
          icon="tabler-trash"
          variant="text"
          color="error"
          aria-label="حذف المسار"
          @click="removePipeline"
        />
      </VCardText>
    </VCard>

    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
        <span>المراحل</span>
        <VBtn
          prepend-icon="tabler-plus"
          @click="openStage()"
        >
          إضافة مرحلة
        </VBtn>
      </VCardTitle>
      <VTable>
        <thead>
          <tr>
            <th>الترتيب</th>
            <th>المرحلة</th>
            <th>الاحتمالية</th>
            <th>الأيام المتوقعة</th>
            <th>الحالات الفرعية</th>
            <th>العملاء</th>
            <th>إجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(s, i) in rows"
            :key="s.id"
          >
            <td class="text-no-wrap">
              <VBtn
                icon="tabler-arrow-up"
                variant="text"
                size="small"
                aria-label="نقل لأعلى"
                :disabled="i === 0"
                @click="move(i, -1)"
              />
              <VBtn
                icon="tabler-arrow-down"
                variant="text"
                size="small"
                aria-label="نقل لأسفل"
                :disabled="i === rows.length - 1"
                @click="move(i, 1)"
              />
            </td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="s.color"
              >
                {{ s.name }}
              </VChip>
              <span
                v-if="s.is_default"
                class="text-caption ms-2"
              >افتراضية</span>
              <span
                v-if="!s.is_active"
                class="text-caption text-medium-emphasis ms-2"
              >معطلة</span>
            </td>
            <td>{{ s.probability }}%</td>
            <td>{{ s.expected_days }}</td>
            <td>
              <!-- المستمع الفارغ مقصود: بدونه الشريحة تخفي نفسها حتى لو الحذف اتلغى أو اترفض -->
              <VChip
                v-for="sub in s.sub_statuses"
                :key="sub.id"
                size="small"
                closable
                :model-value="true"
                @update:model-value="() => {}"
                class="me-1 mb-1"
                @click="openName('تعديل الحالة الفرعية', 'put', `${base}/sub-statuses/${sub.id}`, sub.name)"
                @click:close="removeSub(sub)"
              >
                {{ sub.name }}
              </VChip>
              <VBtn
                icon="tabler-plus"
                variant="text"
                size="x-small"
                aria-label="إضافة حالة فرعية"
                @click="openName(`حالة فرعية لمرحلة ${s.name}`, 'post', `${base}/${s.id}/sub-statuses`)"
              />
            </td>
            <td>{{ s.clients_count }}</td>
            <td class="text-no-wrap">
              <VBtn
                icon="tabler-edit"
                variant="text"
                size="small"
                aria-label="تعديل"
                @click="openStage(s)"
              />
              <VBtn
                v-if="!['lost', 'done'].includes(s.key)"
                icon="tabler-trash"
                variant="text"
                size="small"
                color="error"
                aria-label="حذف"
                @click="removeStage(s)"
              />
            </td>
          </tr>
          <tr v-if="!rows.length">
            <td
              colspan="7"
              class="text-center text-medium-emphasis"
            >
              لا توجد مراحل في هذا المسار
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <StageFormDialog
      v-model="stageDialog"
      :stage="editing"
      :stages="stages"
      :pipeline-id="selectedId"
    />

    <VDialog
      v-model="nameDialog"
      max-width="420"
    >
      <VCard
        dir="rtl"
        :title="nameTitle"
      >
        <VForm @submit.prevent="saveName">
          <VCardText>
            <AppTextField
              v-model="nameForm.name"
              label="الاسم"
              maxlength="100"
              :error-messages="nameForm.errors.name"
            />
          </VCardText>
          <VCardActions class="px-4 pb-4">
            <VBtn
              type="submit"
              color="primary"
              variant="flat"
              :loading="nameForm.processing"
            >
              حفظ
            </VBtn>
            <VBtn @click="nameDialog = false">
              إلغاء
            </VBtn>
          </VCardActions>
        </VForm>
      </VCard>
    </VDialog>
  </div>
</template>
