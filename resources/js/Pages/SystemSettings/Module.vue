<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import SettingsCardGrid from '@/components/SettingsCardGrid.vue'
import { ROUTES } from '@/routes/app-paths'

type Field = {
  name: string
  label: string
  help: string
  type: 'bool' | 'int' | 'decimal' | 'string' | 'select' | 'multiselect' | 'text' | 'textarea' | 'image'
  options: Array<{ value: string | number; title: string }>
  min: number | null
  max: number | null
  value: any
}

const props = defineProps<{
  module: { slug: string; title: string; subtitle: string }
  fields: Field[]
  canEdit: boolean
  parent: { slug: string; title: string } | null
  links: Array<{ group: string; title: string; description: string; icon: string; href: string }>
}>()

definePage({ meta: { layout: 'default' } })

const sections = computed(() => [...new Set(props.links.map(l => l.group))]
  .map(title => ({ title, cards: props.links.filter(l => l.group === title) })))

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const form = useForm<Record<string, any>>(
  Object.fromEntries(props.fields.map(f => [f.name, f.type === 'multiselect' ? [...(f.value ?? [])] : f.type === 'image' ? null : f.value])),
)

const url = `${ROUTES.SYSTEM_SETTINGS}/modules/${props.module.slug}`
const save = () => props.fields.some(f => f.type === 'image')
  ? form.transform(data => ({ ...data, _method: 'put' })).post(url, { preserveScroll: true, forceFormData: true }) // PHP لا يقرأ الملفات مع PUT
  : form.put(url, { preserveScroll: true })
</script>

<template>
  <Head :title="`إعدادات ${module.title}`" />
  <div dir="rtl">
    <VBreadcrumbs
      class="px-0"
      :items="[
        { title: 'كل الإعدادات', href: ROUTES.SYSTEM_SETTINGS },
        ...(parent ? [{ title: parent.title, href: `${ROUTES.SYSTEM_SETTINGS}/modules/${parent.slug}` }] : []),
        { title: module.title, disabled: true },
      ]"
    >
      <template #item="{ item }">
        <Link
          v-if="!item.disabled"
          :href="item.href"
        >
          {{ item.title }}
        </Link>
        <span v-else>{{ item.title }}</span>
      </template>
      <template #divider>
        <VIcon icon="tabler-chevron-left" />
      </template>
    </VBreadcrumbs>

    <VAlert
      v-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <SettingsCardGrid :sections="sections" />

    <VCard :title="links.length ? 'الإعدادات العامة' : module.title">
      <VCardText>
        <VRow
          v-for="f in fields"
          :key="f.name"
          align="center"
          class="py-2"
        >
          <VCol
            cols="12"
            md="7"
          >
            <div class="font-weight-medium">
              {{ f.label }}
            </div>
            <div class="text-body-2 text-medium-emphasis">
              {{ f.help }}
            </div>
          </VCol>
          <VCol
            cols="12"
            md="5"
          >
            <VSwitch
              v-if="f.type === 'bool'"
              v-model="form[f.name]"
              :disabled="!canEdit"
              :error-messages="form.errors[f.name]"
              hide-details="auto"
            />
            <AppSelect
              v-else-if="f.type === 'select' || f.type === 'multiselect'"
              v-model="form[f.name]"
              :items="f.options"
              :multiple="f.type === 'multiselect'"
              :chips="f.type === 'multiselect'"
              :disabled="!canEdit"
              :error-messages="form.errors[f.name]"
            />
            <template v-else-if="f.type === 'image'">
              <img
                v-if="f.value"
                :src="f.value"
                :alt="f.label"
                style="max-block-size: 80px; max-inline-size: 200px;"
                class="d-block mb-2"
              >
              <VFileInput
                v-model="form[f.name]"
                accept="image/png,image/jpeg,image/webp"
                :label="f.value ? 'تغيير الصورة' : 'اختر صورة'"
                prepend-icon=""
                prepend-inner-icon="tabler-photo"
                :disabled="!canEdit"
                :error-messages="form.errors[f.name]"
              />
            </template>
            <AppTextarea
              v-else-if="f.type === 'textarea'"
              v-model="form[f.name]"
              rows="4"
              auto-grow
              :disabled="!canEdit"
              :error-messages="form.errors[f.name]"
            />
            <AppTextField
              v-else
              v-model="form[f.name]"
              :type="['string', 'text'].includes(f.type) ? 'text' : 'number'"
              :min="f.min ?? undefined"
              :max="f.max ?? undefined"
              :step="f.type === 'decimal' ? 0.01 : 1"
              :disabled="!canEdit"
              :error-messages="form.errors[f.name]"
            />
          </VCol>
        </VRow>
      </VCardText>
      <VCardActions
        v-if="canEdit"
        class="px-4 pb-4"
      >
        <VBtn
          color="primary"
          :loading="form.processing"
          @click="save"
        >
          حفظ
        </VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>
