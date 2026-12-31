<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import ModuleSettingsFields, { type Field } from '@/components/ModuleSettingsFields.vue'
import SettingsCardGrid from '@/components/SettingsCardGrid.vue'
import { usePermission } from '@/composables/usePermission'
import { ROUTES } from '@/routes/app-paths'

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

// بطاقة لكل موضوع، وزر حفظ واحد تحتها
const fieldGroups = computed(() => [...new Set(props.fields.map(f => f.section ?? (props.links.length ? 'الإعدادات العامة' : props.module.title)))]
  .map(title => ({ title, fields: props.fields.filter(f => (f.section ?? (props.links.length ? 'الإعدادات العامة' : props.module.title)) === title) })))

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const { hasPermission } = usePermission()
</script>

<template>
  <Head :title="`إعدادات ${module.title}`" />
  <div dir="rtl">
    <VBreadcrumbs
      class="px-0"
      :items="[
        ...(hasPermission('settings.system.view') ? [{ title: 'كل الإعدادات', href: ROUTES.SYSTEM_SETTINGS }] : []),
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

    <AppPageHeader
      v-if="module.slug === 'hr'"
      :title="`إعدادات ${module.title}`"
      icon="tabler-settings"
    >
      <template #meta>
        <p>{{ module.subtitle }}</p>
      </template>
    </AppPageHeader>

    <VAlert
      v-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <SettingsCardGrid :sections="sections" />

    <ModuleSettingsFields
      :groups="fieldGroups"
      :url="`${ROUTES.SYSTEM_SETTINGS}/modules/${module.slug}`"
      :can-edit="canEdit"
    />
  </div>
</template>
