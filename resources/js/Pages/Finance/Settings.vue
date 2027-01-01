<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import ModuleSettingsFields, { type Field } from '@/components/ModuleSettingsFields.vue'
import SettingsCardGrid from '@/components/SettingsCardGrid.vue'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  fields: Field[]
  links: Array<{ group: string; title: string; description: string; icon: string; href: string }>
  canEdit: boolean
}>()

definePage({ meta: { layout: 'default' } })

const sections = computed(() => [...new Set(props.links.map(l => l.group))]
  .map(title => ({ title, cards: props.links.filter(l => l.group === title) })))

const page = usePage()
const flash = computed(() => page.props.flash as { success?: string; error?: string } | undefined)
const { hasPermission } = usePermission()
</script>

<template>
  <Head title="إعدادات الحسابات" />
  <div dir="rtl">
    <VBreadcrumbs
      class="px-0"
      :items="[{ title: 'الحسابات', href: '/finance' }, { title: 'إعدادات الحسابات', disabled: true }]"
    >
      <template #item="{ item }">
        <Link
          v-if="!item.disabled && hasPermission('finance.dashboard.view')"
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

    <AppPageHeader
      title="إعدادات الحسابات"
      icon="tabler-settings"
    >
      <template #meta>
        <p>العملة والضريبة وبادئات المستندات ودليل الحسابات ومراكز التكلفة</p>
      </template>
    </AppPageHeader>

    <VAlert
      v-if="flash?.success || flash?.error"
      :type="flash?.error ? 'error' : 'success'"
      variant="tonal"
      class="mb-4"
    >
      {{ flash?.error || flash?.success }}
    </VAlert>

    <SettingsCardGrid :sections="sections" />

    <ModuleSettingsFields
      :groups="[{ title: 'الإعدادات العامة', fields }]"
      url="/system/settings/modules/accounting"
      :can-edit="canEdit"
      grid
    />
  </div>
</template>
