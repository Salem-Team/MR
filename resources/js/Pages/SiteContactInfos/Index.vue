<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import AppCrudActions from '@/components/AppCrudActions.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  items: any[]
  types: Record<string, string>
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

definePage({
  meta: { layout: 'default' },
})

const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'site.contact_infos.create',
    edit: 'site.contact_infos.edit',
    delete: 'site.contact_infos.delete',
  },
  () => props.can,
)

const typeLabel = (type: string) => props.types[type] ?? type
</script>

<template>
  <Head title="معلومات الاتصال — الموقع" />
  <div dir="rtl" class="site-admin-fill">
    <VCard variant="flat" class="mb-6 contact-hero-card" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
        <div class="d-flex align-center gap-3">
          <VIcon icon="tabler-phone" size="28" color="primary" />
          <div>
            <h1 class="text-h4 font-weight-bold mb-1">
              معلومات الاتصال (الموقع)
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              الهواتف والبريد والفروع الظاهرة على الموقع — الفروع من هنا تظهر في /locations فوراً بعد الحفظ
            </p>
          </div>
        </div>
        <div class="d-flex gap-2">
          <Link v-if="canCreate" href="/site/contact-infos/create" class="v-btn v-btn--variant-elevated v-btn--color-primary v-btn--rounded-pill">
            <VIcon icon="tabler-plus" start /> إضافة
          </Link>
          <Link href="/" class="v-btn v-btn--variant-tonal v-btn--rounded-pill">
            <VIcon icon="tabler-external-link" start /> عرض الموقع
          </Link>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="contact-list-card" elevation="0">
      <VTable>
        <thead>
          <tr>
            <th>النوع</th>
            <th>التسمية</th>
            <th>القيمة</th>
            <th>تفاصيل الفرع</th>
            <th>ترتيب</th>
            <th>نشط</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!props.items?.length">
            <td colspan="7" class="pa-0">
              <DsEmptyState
                compact
                title="لا توجد معلومات اتصال"
                description="أضف هواتف وبريداً وفروعاً لتظهر في الموقع وصفحة الفروع."
                icon="tabler-phone"
              >
                <VBtn
                  v-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  href="/site/contact-infos/create"
                >
                  إضافة
                </VBtn>
              </DsEmptyState>
            </td>
          </tr>
          <tr v-for="item in props.items" :key="item.id">
            <td>{{ typeLabel(item.type) }}</td>
            <td>{{ item.label || '—' }}</td>
            <td class="text-body-2">
              {{ item.value }}
            </td>
            <td class="text-body-2 text-medium-emphasis">
              <template v-if="item.type === 'branch'">
                <div v-if="item.locality || item.governorate">
                  {{ [item.locality, item.governorate].filter(Boolean).join('، ') }}
                </div>
                <div v-if="item.telephone">{{ item.telephone }}</div>
                <div v-if="item.slug" dir="ltr">/locations/{{ item.slug }}</div>
                <span v-if="!item.locality && !item.governorate && !item.telephone && !item.slug">—</span>
              </template>
              <template v-else>—</template>
            </td>
            <td>{{ item.sort_order }}</td>
            <td>
              <VChip :color="item.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
                {{ item.is_active ? 'نشط' : 'معطّل' }}
              </VChip>
            </td>
            <td>
              <AppCrudActions
                :edit-url="`/site/contact-infos/${item.id}/edit`"
                :delete-url="`/site/contact-infos/${item.id}`"
                :can="{ edit: canEdit, delete: canDelete }"
                permission-edit="site.contact_infos.edit"
                permission-delete="site.contact_infos.delete"
                delete-confirm-message="حذف هذا العنصر؟ سيختفي من الموقع."
                size="small"
              />
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.site-admin-fill {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 28px;
  box-sizing: border-box;

  @media (max-width: 1100px) {
    padding: 4px 14px 22px;
  }

  @media (max-width: 680px) {
    padding: 2px 8px 18px;
  }
}

.contact-hero-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  box-shadow: 0 4px 22px rgba(15, 23, 42, 0.05);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08), rgba(var(--v-theme-info), 0.05));
}

.contact-list-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}
</style>
