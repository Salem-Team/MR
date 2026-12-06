<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'

const form = useForm({
  name: '',
  code: '',
  location: '',
  description: '',
  is_active: true,
})
</script>

<template>
  <Head title="إضافة مخزن" />
  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12" md="8">
        <VCard>
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-building-warehouse" />
            إضافة مخزن جديد
          </VCardTitle>
          <VDivider />
          <VCardText>
            <form class="d-flex flex-column gap-4" @submit.prevent="form.post('/warehouses')">
              <AppTextField v-model="form.name" label="اسم المخزن" required :error-messages="form.errors.name" />
              <AppTextField v-model="form.code" label="الكود (اختياري)" :error-messages="form.errors.code" />
              <AppTextField v-model="form.location" label="الموقع" :error-messages="form.errors.location" />
              <AppTextField v-model="form.description" label="الوصف" type="textarea" :error-messages="form.errors.description" />
              <VSwitch v-model="form.is_active" label="نشط" color="primary" />
              <div class="d-flex gap-2">
                <VBtn type="submit" :loading="form.processing">
                  حفظ
                </VBtn>
                <VBtn variant="tonal" type="button" @click="router.visit('/warehouses')">
                  إلغاء
                </VBtn>
              </div>
            </form>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
