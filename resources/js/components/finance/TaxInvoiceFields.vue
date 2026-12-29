<script setup lang="ts">
/** حقول الفاتورة الضريبية الخاصة بالعميل، مشتركة بين الإنشاء والتعديل. */
defineProps<{ form: any }>()
</script>

<template>
  <VCol
    cols="12"
    md="6"
  >
    <AppTextField
      v-model="form.client_tax_number"
      label="الرقم الضريبي للعميل"
      placeholder="3xxxxxxxxxxxxx3"
      maxlength="15"
      :error-messages="form.errors.client_tax_number"
    />
  </VCol>
  <VCol
    cols="12"
    md="6"
  >
    <AppTextField
      v-model="form.client_commercial_register"
      label="سجل تجاري / رقم موحد للعميل"
      :error-messages="form.errors.client_commercial_register"
    />
  </VCol>
</template>
