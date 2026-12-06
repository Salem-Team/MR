<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { formatDateTime } from '@/utils/date'

const props = defineProps<{
  ticket: {
    id: number
    ticketNumber: string
    subject: string
    description: string
    requester: { id: number; name: string; email: string; company: string }
    agent: { id: number; name: string } | null
    client: { id: number; name: string; company: string } | null
    status: string
    statusLabel: string
    statusColor: string
    priority: string
    priorityLabel: string
    priorityColor: string
    type: string
    typeLabel: string
    category: string
    requestedOn: string
    lastResponse: string | null
    resolvedAt: string | null
    closedAt: string | null
    resolutionNotes: string | null
  }
  messages: Array<{
    id: number
    message: string
    isInternal: boolean
    attachments: any
    createdAt: string
    user: { id: number; name: string; email: string; role: string }
  }>
  agents: Array<{ id: number; name: string }> | null
  /** From config('tickets.reply_message_max_chars') — single source of truth with ReplyTicketRequest. */
  replyMessageMaxChars: number
}>()

const replyForm = useForm({
  message: '',
  is_internal: false,
})

const statusForm = useForm({
  status: props.ticket.status,
  resolution_notes: props.ticket.resolutionNotes || '',
})

const assignForm = useForm({
  assigned_to: props.ticket.agent?.id || null,
})

const showReplyForm = ref(false)
const showStatusForm = ref(false)
const showAssignForm = ref(false)

function submitReply() {
  replyForm.post(`/tickets/${props.ticket.id}/reply`, {
    preserveScroll: true,
    onSuccess: () => {
      replyForm.reset()
      showReplyForm.value = false
    },
  })
}

function submitStatus() {
  statusForm.patch(`/tickets/${props.ticket.id}/status`, {
    preserveScroll: true,
    onSuccess: () => {
      showStatusForm.value = false
    },
  })
}

function submitAssign() {
  assignForm.patch(`/tickets/${props.ticket.id}/assign`, {
    preserveScroll: true,
    onSuccess: () => {
      showAssignForm.value = false
    },
  })
}

const statusOptions = [
  { title: 'مفتوحة', value: 'open' },
  { title: 'معلقة', value: 'pending' },
  { title: 'محلولة', value: 'resolved' },
  { title: 'مغلقة', value: 'closed' },
]
</script>

<template>
  <Head :title="`شكوى #${ticket.ticketNumber}`" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="show-page-header">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-4">
            <div>
              <h5 class="text-h5 mb-1">
                {{ ticket.subject }}
              </h5>
              <div class="text-body-2 text-medium-emphasis">
                رقم التذكرة: {{ ticket.ticketNumber }}
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                variant="tonal"
                @click="router.visit(`/tickets/${ticket.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                @click="router.visit('/tickets')"
              >
                رجوع
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow>
              <VCol
                cols="12"
                md="8"
              >
                <!-- Ticket Details -->
                <VCard
                  variant="tonal"
                  class="mb-4"
                >
                  <VCardText>
                    <div class="mb-4">
                      <div class="text-body-2 text-medium-emphasis mb-1">
                        الوصف
                      </div>
                      <div class="text-body-1">
                        {{ ticket.description }}
                      </div>
                    </div>

                    <VRow>
                      <VCol
                        cols="12"
                        sm="6"
                      >
                        <div class="text-body-2 text-medium-emphasis mb-1">
                          الحالة
                        </div>
                        <VChip
                          :color="ticket.statusColor"
                          size="small"
                        >
                          {{ ticket.statusLabel }}
                        </VChip>
                      </VCol>
                      <VCol
                        cols="12"
                        sm="6"
                      >
                        <div class="text-body-2 text-medium-emphasis mb-1">
                          الأولوية
                        </div>
                        <VChip
                          :color="ticket.priorityColor"
                          size="small"
                          variant="tonal"
                        >
                          {{ ticket.priorityLabel }}
                        </VChip>
                      </VCol>
                      <VCol
                        cols="12"
                        sm="6"
                      >
                        <div class="text-body-2 text-medium-emphasis mb-1">
                          النوع
                        </div>
                        <div class="text-body-1">
                          {{ ticket.typeLabel }}
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        sm="6"
                      >
                        <div class="text-body-2 text-medium-emphasis mb-1">
                          الفئة
                        </div>
                        <div class="text-body-1">
                          {{ ticket.category || '-' }}
                        </div>
                      </VCol>
                    </VRow>
                  </VCardText>
                </VCard>

                <!-- Messages -->
                <div class="mb-4">
                  <h6 class="text-h6 mb-4">
                    الرسائل ({{ messages.length }})
                  </h6>
                  <div class="d-flex flex-column gap-4">
                    <VCard
                      v-for="message in messages"
                      :key="message.id"
                      :variant="message.isInternal ? 'tonal' : 'flat'"
                      :color="message.isInternal ? 'warning' : undefined"
                    >
                      <VCardText>
                        <div class="d-flex justify-space-between align-start mb-2">
                          <div>
                            <div class="text-body-1 font-weight-medium">
                              {{ message.user.name }}
                            </div>
                            <div class="text-caption text-medium-emphasis">
                              {{ formatDateTime(message.createdAt) }}
                              <VChip
                                v-if="message.isInternal"
                                size="x-small"
                                color="warning"
                                class="ms-2"
                              >
                                داخلية
                              </VChip>
                            </div>
                          </div>
                        </div>
                        <div class="text-body-1">
                          {{ message.message }}
                        </div>
                      </VCardText>
                    </VCard>
                  </div>
                </div>

                <!-- Reply Form -->
                <VCard
                  v-if="showReplyForm"
                  variant="tonal"
                  class="mb-4"
                >
                  <VCardText>
                    <VForm @submit.prevent="submitReply">
                      <FormFeedbackSummary :inertia-form="replyForm" />
                      <VRow>
                        <VCol cols="12">
                          <AppTextarea
                            v-model="replyForm.message"
                            label="الرد"
                            required
                            rows="4"
                            :counter="props.replyMessageMaxChars"
                            :maxlength="props.replyMessageMaxChars"
                            :error-messages="replyForm.errors.message"
                          />
                        </VCol>
                        <VCol
                          v-if="agents"
                          cols="12"
                        >
                          <VCheckbox
                            v-model="replyForm.is_internal"
                            label="رسالة داخلية (لا يراها العميل)"
                          />
                        </VCol>
                        <VCol cols="12">
                          <div class="d-flex gap-2">
                            <VBtn
                              type="submit"
                              :loading="replyForm.processing"
                            >
                              إرسال
                            </VBtn>
                            <VBtn
                              variant="tonal"
                              color="secondary"
                              @click="showReplyForm = false"
                            >
                              إلغاء
                            </VBtn>
                          </div>
                        </VCol>
                      </VRow>
                    </VForm>
                  </VCardText>
                </VCard>

                <VBtn
                  v-if="!showReplyForm"
                  prepend-icon="tabler-message"
                  @click="showReplyForm = true"
                >
                  إضافة رد
                </VBtn>
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <!-- Sidebar -->
                <VCard
                  variant="tonal"
                  class="mb-4"
                >
                  <VCardTitle>معلومات التذكرة</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="mb-3">
                      <div class="text-body-2 text-medium-emphasis mb-1">
                        الطالب
                      </div>
                      <div class="text-body-1">
                        {{ ticket.requester.name }}
                      </div>
                      <div class="text-caption text-medium-emphasis">
                        {{ ticket.requester.email }}
                      </div>
                    </div>

                    <div class="mb-3">
                      <div class="text-body-2 text-medium-emphasis mb-1">
                        الوكيل المعين
                      </div>
                      <div class="text-body-1">
                        {{ ticket.agent?.name || 'غير معين' }}
                      </div>
                    </div>

                    <div class="mb-3">
                      <div class="text-body-2 text-medium-emphasis mb-1">
                        تاريخ الإنشاء
                      </div>
                      <div class="text-body-1">
                        {{ formatDateTime(ticket.requestedOn) }}
                      </div>
                    </div>

                    <div
                      v-if="ticket.lastResponse"
                      class="mb-3"
                    >
                      <div class="text-body-2 text-medium-emphasis mb-1">
                        آخر رد
                      </div>
                      <div class="text-body-1">
                        {{ formatDateTime(ticket.lastResponse) }}
                      </div>
                    </div>
                  </VCardText>
                </VCard>

                <!-- Actions -->
                <VCard
                  v-if="agents"
                  variant="tonal"
                >
                  <VCardTitle>الإجراءات</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="d-flex flex-column gap-2">
                      <VBtn
                        variant="outlined"
                        block
                        @click="showStatusForm = !showStatusForm"
                      >
                        تغيير الحالة
                      </VBtn>
                      <VBtn
                        variant="outlined"
                        block
                        @click="showAssignForm = !showAssignForm"
                      >
                        تعيين وكيل
                      </VBtn>
                    </div>

                    <!-- Status Form -->
                    <VForm
                      v-if="showStatusForm"
                      class="mt-4"
                      @submit.prevent="submitStatus"
                    >
                      <FormFeedbackSummary :inertia-form="statusForm" />
                      <VRow>
                        <VCol cols="12">
                          <AppSelect
                            v-model="statusForm.status"
                            :items="statusOptions"
                            label="الحالة"
                            required
                          />
                        </VCol>
                        <VCol
                          v-if="statusForm.status === 'resolved'"
                          cols="12"
                        >
                          <AppTextarea
                            v-model="statusForm.resolution_notes"
                            label="ملاحظات الحل"
                            rows="3"
                          />
                        </VCol>
                        <VCol cols="12">
                          <div class="d-flex gap-2">
                            <VBtn
                              type="submit"
                              :loading="statusForm.processing"
                              size="small"
                            >
                              حفظ
                            </VBtn>
                            <VBtn
                              variant="tonal"
                              color="secondary"
                              size="small"
                              @click="showStatusForm = false"
                            >
                              إلغاء
                            </VBtn>
                          </div>
                        </VCol>
                      </VRow>
                    </VForm>

                    <!-- Assign Form -->
                    <VForm
                      v-if="showAssignForm"
                      class="mt-4"
                      @submit.prevent="submitAssign"
                    >
                      <FormFeedbackSummary :inertia-form="assignForm" />
                      <VRow>
                        <VCol cols="12">
                          <AppSelect
                            v-model="assignForm.assigned_to"
                            :items="[{ title: 'غير معين', value: null }, ...agents.map(a => ({ title: a.name, value: a.id }))]"
                            label="الوكيل"
                          />
                        </VCol>
                        <VCol cols="12">
                          <div class="d-flex gap-2">
                            <VBtn
                              type="submit"
                              :loading="assignForm.processing"
                              size="small"
                            >
                              حفظ
                            </VBtn>
                            <VBtn
                              variant="tonal"
                              color="secondary"
                              size="small"
                              @click="showAssignForm = false"
                            >
                              إلغاء
                            </VBtn>
                          </div>
                        </VCol>
                      </VRow>
                    </VForm>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
