<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  /** أرقام طلبات الصفحة الحالية التي يستطيع المستخدم اعتمادها الآن */
  ids: number[]
  url: string
  /** اسم الحقل المرسل */
  param?: string
  /** سبب الرفض إلزامي كما في الرفض الفردي */
  reasonRequired?: boolean
}>()

const selected = defineModel<number[]>({ required: true })
const processing = ref(false)
const { showConfirm } = useDialog()

const allSelected = computed(() => props.ids.length > 0 && selected.value.length === props.ids.length)

// بعد التصفح أو الاعتماد يسقط من التحديد ما لم يعد مؤهلاً
watch(() => props.ids.join(), () => {
  selected.value = selected.value.filter(id => props.ids.includes(id))
})

async function approve() {
  const count = selected.value.length
  if (!await showConfirm({ title: 'تأكيد الموافقة', message: `الموافقة على ${count} طلب؟`, confirmText: 'موافقة', variant: 'primary' }))
    return
  send(props.url)
}

const rejectOpen = ref(false)
const reason = ref('')

function openReject() {
  reason.value = ''
  rejectOpen.value = true
}

function reject() {
  rejectOpen.value = false
  send(props.url.replace(/bulk-approve$/, 'bulk-reject'), { rejection_reason: reason.value.trim() })
}

function send(url: string, extra: Record<string, string> = {}) {
  router.post(url, { [props.param || 'ids']: selected.value, ...extra }, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false; selected.value = [] },
  })
}
</script>

<template>
  <div v-if="ids.length" class="d-flex align-center flex-wrap gap-4 px-4 py-2">
    <VCheckbox
      :model-value="allSelected"
      :indeterminate="selected.length > 0 && !allSelected"
      label="تحديد الكل"
      density="compact"
      hide-details
      @update:model-value="(v: any) => selected = v ? [...ids] : []"
    />
    <VBtn color="success" size="small" prepend-icon="tabler-checks" :disabled="!selected.length || processing" :loading="processing" @click="approve">
      موافقة على المحدد ({{ selected.length }})
    </VBtn>
    <VBtn color="error" variant="tonal" size="small" prepend-icon="tabler-x" :disabled="!selected.length || processing" @click="openReject">
      رفض المحدد ({{ selected.length }})
    </VBtn>

    <VDialog v-model="rejectOpen" max-width="500">
      <VCard>
        <VCardTitle>رفض {{ selected.length }} طلب</VCardTitle>
        <VCardText>
          <AppTextarea v-model="reason" :label="reasonRequired ? 'سبب الرفض *' : 'سبب الرفض (اختياري)'" maxlength="500" rows="3" />
        </VCardText>
        <VCardActions class="justify-end">
          <VBtn variant="text" color="secondary" @click="rejectOpen = false">
            إلغاء
          </VBtn>
          <VBtn color="error" :disabled="reasonRequired && !reason.trim()" @click="reject">
            تأكيد الرفض
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
