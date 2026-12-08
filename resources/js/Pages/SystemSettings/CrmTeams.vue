<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { ROUTES } from '@/routes/app-paths'

type Person = { id: number; name: string }
type Team = { id: number; name: string; leader_id: number | null; is_active: boolean; leader: Person | null; members: Person[] }

const props = defineProps<{ teams: Team[]; users: Person[]; canEdit: boolean }>()

definePage({ meta: { layout: 'default' } })

const { showConfirmDelete } = useDialog()
const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const base = `${ROUTES.SYSTEM_SETTINGS}/crm-teams`
const dialog = ref(false)
const editingId = ref<number | null>(null)
const form = useForm({ name: '', leader_id: null as number | null, is_active: true, member_ids: [] as number[] })

function open(team?: Team) {
  editingId.value = team?.id ?? null
  form.clearErrors()
  form.name = team?.name ?? ''
  form.leader_id = team?.leader_id ?? null
  form.is_active = team?.is_active ?? true
  form.member_ids = team?.members.map(m => m.id) ?? []
  dialog.value = true
}

function save() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`${base}/${editingId.value}`, options)
  else
    form.post(base, options)
}

async function remove(team: Team) {
  if (await showConfirmDelete(`هل تريد حذف الفريق «${team.name}»؟`))
    router.delete(`${base}/${team.id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="الفرق" />
  <div dir="rtl">
    <VBtn
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/crm`)"
    >
      إعدادات CRM
    </VBtn>

    <VAlert
      v-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
        <span>الفرق</span>
        <VBtn
          v-if="canEdit"
          prepend-icon="tabler-plus"
          @click="open()"
        >
          إضافة فريق
        </VBtn>
      </VCardTitle>
      <VTable>
        <thead>
          <tr>
            <th>الفريق</th>
            <th>القائد</th>
            <th>الأعضاء</th>
            <th>الحالة</th>
            <th v-if="canEdit">
              إجراءات
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="t in teams"
            :key="t.id"
          >
            <td>{{ t.name }}</td>
            <td>{{ t.leader?.name ?? '—' }}</td>
            <td>{{ t.members.map(m => m.name).join('، ') || '—' }}</td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="t.is_active ? 'success' : 'secondary'"
              >
                {{ t.is_active ? 'مفعل' : 'معطل' }}
              </VChip>
            </td>
            <td
              v-if="canEdit"
              class="text-no-wrap"
            >
              <VBtn
                icon="tabler-edit"
                variant="text"
                size="small"
                aria-label="تعديل"
                @click="open(t)"
              />
              <VBtn
                icon="tabler-trash"
                variant="text"
                size="small"
                color="error"
                aria-label="حذف"
                @click="remove(t)"
              />
            </td>
          </tr>
          <tr v-if="!teams.length">
            <td
              :colspan="canEdit ? 5 : 4"
              class="text-center text-medium-emphasis"
            >
              لا توجد فرق بعد
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <VDialog
      v-model="dialog"
      max-width="520"
    >
      <VCard
        dir="rtl"
        :title="editingId ? 'تعديل الفريق' : 'إضافة فريق'"
      >
        <VForm @submit.prevent="save">
          <VCardText class="d-flex flex-column gap-4">
            <AppTextField
              v-model="form.name"
              label="اسم الفريق"
              maxlength="100"
              :error-messages="form.errors.name"
            />
            <AppSelect
              v-model="form.leader_id"
              :items="users"
              item-title="name"
              item-value="id"
              label="قائد الفريق"
              clearable
              :error-messages="form.errors.leader_id"
            />
            <AppSelect
              v-model="form.member_ids"
              :items="users"
              item-title="name"
              item-value="id"
              label="الأعضاء"
              multiple
              chips
              :error-messages="form.errors.member_ids"
            />
            <VSwitch
              v-model="form.is_active"
              label="مفعل"
              hide-details="auto"
              :error-messages="form.errors.is_active"
            />
          </VCardText>
          <VCardActions class="px-4 pb-4">
            <VBtn
              type="submit"
              color="primary"
              variant="flat"
              :loading="form.processing"
            >
              حفظ
            </VBtn>
            <VBtn @click="dialog = false">
              إلغاء
            </VBtn>
          </VCardActions>
        </VForm>
      </VCard>
    </VDialog>
  </div>
</template>
