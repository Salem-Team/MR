<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { ROUTES } from '@/routes/app-paths'

interface Stage { key: string; title: string; visible: boolean; custom: boolean; source: string }

const props = defineProps<{ stages: Stage[]; defaults: Stage[]; canEdit: boolean }>()

definePage({ meta: { layout: 'default' } })

const { showConfirmDelete } = useDialog()
const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const copy = (value: Stage[]): Stage[] => JSON.parse(JSON.stringify(value))
const form = useForm({ stages: copy(props.stages) })
const errorText = ref('')

const SOURCES: Record<string, string> = {
  data: 'تتم تلقائياً بربط المشروع بعميل',
  client: 'تتم تلقائياً من رحلة العميل، أو يدوياً من المشروع',
  project: 'تتبع حالة المشروع تلقائياً',
  manual: 'تُحدَّد يدوياً من المشروع',
}

function move(index: number, by: number) {
  const [stage] = form.stages.splice(index, 1)

  form.stages.splice(index + by, 0, stage)
}

const add = () => form.stages.push({ key: `c_${Math.random().toString(36).slice(2, 10)}`, title: '', visible: true, custom: true, source: 'manual' })

async function remove(index: number) {
  if (await showConfirmDelete(`هل تريد حذف المرحلة «${form.stages[index].title || 'بدون اسم'}»؟ لن تظهر في أي مشروع. لإيقافها مؤقتاً أخفِها بدلاً من حذفها.`))
    form.stages.splice(index, 1)
}

/** المراحل الأساسية ترجع للافتراضي، والمضافة تبقى في الآخر. */
function restoreDefaults() {
  form.stages = [...copy(props.defaults), ...form.stages.filter(s => s.custom)]
}

function save() {
  errorText.value = ''
  form.put(`${ROUTES.SYSTEM_SETTINGS}/project-stages`, {
    preserveScroll: true,
    onSuccess: () => {
      form.defaults({ stages: copy(props.stages) })
      form.reset()
    },
    onError: (errors) => { errorText.value = Object.values(errors)[0] },
  })
}
</script>

<template>
  <Head title="مراحل المشروع" />
  <div dir="rtl">
    <VBtn variant="text" prepend-icon="tabler-arrow-right" class="mb-2" @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/projects`)">
      إعدادات المشاريع
    </VBtn>

    <VCard class="mb-4">
      <VCardText class="d-flex align-center flex-wrap gap-3">
        <div class="flex-grow-1">
          <h1 class="text-h5 mb-1">
            مراحل المشروع
          </h1>
          <p class="text-medium-emphasis mb-0">
            المراحل التي تظهر في تبويب «المراحل» وأعلى صفحة المشروع، بأسمائها وترتيبها.
          </p>
        </div>
        <VBtn v-if="canEdit" variant="text" @click="restoreDefaults">
          استعادة الافتراضي
        </VBtn>
        <VBtn v-if="canEdit" color="primary" :loading="form.processing" @click="save">
          حفظ
        </VBtn>
      </VCardText>
    </VCard>

    <VAlert v-if="errorText" type="error" variant="tonal" class="mb-4">
      {{ errorText }}
    </VAlert>
    <VAlert v-else-if="flashSuccess && !form.isDirty" type="success" variant="tonal" class="mb-4">
      {{ flashSuccess }}
    </VAlert>

    <VCard>
      <VCardText>
        <div v-for="(stage, i) in form.stages" :key="stage.key" class="stage-row" :data-stage="stage.key">
          <AppTextField
            v-model="stage.title"
            class="stage-row__title"
            :class="{ 'opacity-60': !stage.visible }"
            :label="`المرحلة ${i + 1}`"
            maxlength="50"
            :disabled="!canEdit"
            :hint="SOURCES[stage.source]"
            persistent-hint
            :error-messages="(form.errors as any)[`stages.${i}.title`]"
          />
          <div class="d-flex align-center gap-1">
            <VSwitch v-model="stage.visible" label="ظاهرة" hide-details class="me-2" :disabled="!canEdit" />
            <template v-if="canEdit">
              <VBtn icon="tabler-arrow-up" variant="text" size="small" aria-label="نقل المرحلة لأعلى" :disabled="i === 0" @click="move(i, -1)" />
              <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="نقل المرحلة لأسفل" :disabled="i === form.stages.length - 1" @click="move(i, 1)" />
              <VBtn v-if="stage.custom" icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف المرحلة" @click="remove(i)" />
            </template>
          </div>
        </div>
        <VBtn v-if="canEdit" variant="tonal" prepend-icon="tabler-plus" class="mt-4" :disabled="form.stages.length >= 20" @click="add">
          إضافة مرحلة
        </VBtn>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.stage-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  border-block-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding-block: 12px;
}

.stage-row__title { flex: 1 1 260px; }
</style>
