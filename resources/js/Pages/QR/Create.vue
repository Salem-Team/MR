<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const form = useForm({
  title: '',
  content: '',
  type: 'text',
  status: 'active',
  logo: null as File | null,
  logo_size: 50,
  size: 200,
  margin: 10,
  background_color: '#FFFFFF',
  foreground_color: '#000000',
  expires_at: null as string | null,
  notes: '',
})

const typeOptions = [
  { title: 'نص', value: 'text' },
  { title: 'رابط', value: 'url' },
  { title: 'واي فاي', value: 'wifi' },
  { title: 'هاتف', value: 'phone' },
  { title: 'رسالة نصية', value: 'sms' },
  { title: 'واتساب', value: 'whatsapp' },
  { title: 'بريد إلكتروني', value: 'email' },
  { title: 'بطاقة اتصال', value: 'vcard' },
  { title: 'موقع جغرافي', value: 'location' },
]

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
]

const showWifiFields = computed(() => form.type === 'wifi')
const showSmsFields = computed(() => form.type === 'sms' || form.type === 'whatsapp')
const showEmailFields = computed(() => form.type === 'email')
const showVCardFields = computed(() => form.type === 'vcard')
const showPhoneField = computed(() => form.type === 'phone')
const showLocationFields = computed(() => form.type === 'location')

const wifiData = ref({
  ssid: '',
  password: '',
  security: 'WPA',
  hidden: false,
})

const smsData = ref({
  phone: '',
  message: '',
})

const emailData = ref({
  email: '',
  subject: '',
  body: '',
})

const vcardData = ref({
  name: '',
  phone: '',
  email: '',
  organization: '',
  url: '',
})

const locationData = ref({
  latitude: '',
  longitude: '',
})

watch(() => form.type, () => {
  // Update content based on type
  if (form.type === 'wifi')
    form.content = JSON.stringify(wifiData.value)
  else if (form.type === 'sms' || form.type === 'whatsapp')
    form.content = JSON.stringify(smsData.value)
  else if (form.type === 'email')
    form.content = JSON.stringify(emailData.value)
  else if (form.type === 'vcard')
    form.content = JSON.stringify(vcardData.value)
  else if (form.type === 'location')
    form.content = JSON.stringify(locationData.value)
  else
    form.content = ''
})

watch([wifiData, smsData, emailData, vcardData, locationData], () => {
  if (form.type === 'wifi')
    form.content = JSON.stringify(wifiData.value)
  else if (form.type === 'sms' || form.type === 'whatsapp')
    form.content = JSON.stringify(smsData.value)
  else if (form.type === 'email')
    form.content = JSON.stringify(emailData.value)
  else if (form.type === 'vcard')
    form.content = JSON.stringify(vcardData.value)
  else if (form.type === 'location')
    form.content = JSON.stringify(locationData.value)
}, { deep: true })

function submit() {
  form.post('/qr', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      form.reset()
      router.visit('/qr')
    },
  })
}
</script>

<template>
  <Head title="إنشاء رمز QR جديد" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إنشاء رمز QR جديد</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="form.title"
                  label="العنوان"
                  required
                  :error-messages="form.errors.title"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.type"
                  :items="typeOptions"
                  label="نوع رمز QR"
                  required
                  :error-messages="form.errors.type"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة"
                  :error-messages="form.errors.status"
                />
              </VCol>

              <!-- Text/URL/Phone Content -->
              <VCol
                v-if="!showWifiFields && !showSmsFields && !showEmailFields && !showVCardFields && !showPhoneField && !showLocationFields"
                cols="12"
              >
                <AppTextarea
                  v-model="form.content"
                  label="المحتوى"
                  required
                  rows="4"
                  :error-messages="form.errors.content"
                />
              </VCol>

              <!-- WiFi Fields -->
              <template v-if="showWifiFields">
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="wifiData.ssid"
                    label="اسم الشبكة (SSID)"
                    required
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="wifiData.password"
                    label="كلمة المرور"
                    type="password"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppSelect
                    v-model="wifiData.security"
                    :items="[
                      { title: 'WPA', value: 'WPA' },
                      { title: 'WEP', value: 'WEP' },
                      { title: 'لا يوجد', value: 'nopass' },
                    ]"
                    label="نوع الحماية"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <VCheckbox
                    v-model="wifiData.hidden"
                    label="شبكة مخفية"
                  />
                </VCol>
              </template>

              <!-- Phone Field -->
              <VCol
                v-if="showPhoneField"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.content"
                  label="رقم الهاتف"
                  placeholder="+2010XXXXXXX"
                  required
                  :error-messages="form.errors.content"
                />
              </VCol>

              <!-- SMS/WhatsApp Fields -->
              <template v-if="showSmsFields">
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="smsData.phone"
                    label="رقم الهاتف"
                    required
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextarea
                    v-model="smsData.message"
                    label="الرسالة"
                    rows="3"
                  />
                </VCol>
              </template>

              <!-- Location Fields -->
              <template v-if="showLocationFields">
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="locationData.latitude"
                    label="خط العرض (Latitude)"
                    placeholder="24.7136"
                    required
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="locationData.longitude"
                    label="خط الطول (Longitude)"
                    placeholder="46.6753"
                    required
                  />
                </VCol>
              </template>

              <!-- Email Fields -->
              <template v-if="showEmailFields">
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="emailData.email"
                    label="البريد الإلكتروني"
                    type="email"
                    required
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="emailData.subject"
                    label="الموضوع"
                  />
                </VCol>
                <VCol cols="12">
                  <AppTextarea
                    v-model="emailData.body"
                    label="نص الرسالة"
                    rows="4"
                  />
                </VCol>
              </template>

              <!-- vCard Fields -->
              <template v-if="showVCardFields">
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="vcardData.name"
                    label="الاسم"
                    required
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="vcardData.phone"
                    label="رقم الهاتف"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="vcardData.email"
                    label="البريد الإلكتروني"
                    type="email"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="vcardData.organization"
                    label="المنظمة"
                  />
                </VCol>
                <VCol cols="12">
                  <AppTextField
                    v-model="vcardData.url"
                    label="الموقع الإلكتروني"
                  />
                </VCol>
              </template>

              <VCol
                cols="12"
                md="6"
              >
                <AppFileInput
                  v-model="form.logo"
                  label="الشعار (اختياري)"
                  accept=".png,.jpg,.jpeg,.svg"
                  :error-messages="form.errors.logo"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.logo_size"
                  label="حجم الشعار (%)"
                  type="number"
                  min="10"
                  max="100"
                  :error-messages="form.errors.logo_size"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.size"
                  label="حجم رمز QR (بكسل)"
                  type="number"
                  min="100"
                  max="1000"
                  :error-messages="form.errors.size"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.margin"
                  label="الهامش"
                  type="number"
                  min="0"
                  max="100"
                  :error-messages="form.errors.margin"
                />
              </VCol>

              <VCol
                cols="12"
                md="2"
              >
                <AppTextField
                  v-model="form.background_color"
                  label="لون الخلفية"
                  type="color"
                  :error-messages="form.errors.background_color"
                />
              </VCol>

              <VCol
                cols="12"
                md="2"
              >
                <AppTextField
                  v-model="form.foreground_color"
                  label="لون المقدمة"
                  type="color"
                  :error-messages="form.errors.foreground_color"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.expires_at"
                  label="تاريخ انتهاء الصلاحية (اختياري)"
                  :error-messages="form.errors.expires_at"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="form.errors.notes"
                />
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    إنشاء رمز QR
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit('/qr')"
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
</template>
