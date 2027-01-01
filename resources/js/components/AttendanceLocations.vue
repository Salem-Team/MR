<script setup lang="ts">
export interface AttendanceLocation { label: string; work_site_id: number | null; map_url?: string | null }

const props = defineProps<{
  workSites: { id: number; name: string }[]
  errors: Record<string, string | undefined>
}>()

const rows = defineModel<AttendanceLocation[]>({ required: true })

function pickSite(row: AttendanceLocation) {
  const site = props.workSites.find(s => s.id === row.work_site_id)
  if (site)
    row.label = site.name
}
</script>

<template>
  <div class="text-subtitle-1 mb-2">
    المواقع
  </div>
  <VRow
    v-for="(row, i) in rows"
    :key="i"
    align="start"
  >
    <VCol
      cols="12"
      md="4"
    >
      <AppSelect
        v-model="row.work_site_id"
        :items="workSites"
        item-title="name"
        item-value="id"
        label="موقع العمل"
        clearable
        :error-messages="errors[`locations.${i}.work_site_id`]"
        @update:model-value="pickSite(row)"
      />
    </VCol>
    <VCol
      cols="10"
      md="4"
    >
      <AppTextField
        v-model="row.label"
        label="اسم الموقع *"
        :error-messages="errors[`locations.${i}.label`]"
      />
    </VCol>
    <VCol
      cols="12"
      md="3"
      order="last"
      order-md="0"
    >
      <AppTextField
        v-model="row.map_url"
        label="لينك الموقع"
        type="url"
        dir="ltr"
        :error-messages="errors[`locations.${i}.map_url`]"
      />
    </VCol>
    <VCol
      cols="2"
      md="1"
      class="pt-md-9"
    >
      <VBtn
        icon="tabler-trash"
        variant="text"
        color="error"
        aria-label="حذف الموقع"
        @click="rows.splice(i, 1)"
      />
    </VCol>
  </VRow>
  <VBtn
    variant="tonal"
    size="small"
    prepend-icon="tabler-plus"
    class="mt-2"
    :disabled="rows.length >= 10"
    @click="rows.push({ label: '', work_site_id: null, map_url: null })"
  >
    إضافة موقع
  </VBtn>
  <div
    v-if="errors.locations"
    class="text-error text-caption mt-1"
  >
    {{ errors.locations }}
  </div>
</template>
