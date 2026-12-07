<script setup lang="ts">
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import SettingsCardGrid from '@/components/SettingsCardGrid.vue'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  modules: Array<{ slug: string; title: string; subtitle: string; icon: string; group: string }>
}>()

definePage({ meta: { layout: 'default' } })

const sections = computed(() => {
  const general = {
    title: 'إعدادات النظام',
    description: 'ترقيم المشاريع وملفات التسوية والفروع وسياسات عامة',
    icon: 'tabler-settings',
    href: `${ROUTES.SYSTEM_SETTINGS}/general`,
  }

  return ['التنظيم', 'مسار المبيعات', 'التشغيل'].map(title => ({
    title,
    cards: [
      ...(title === 'التنظيم' ? [general] : []),
      ...props.modules.filter(m => m.group === title).map(m => ({
        title: m.title,
        description: m.subtitle,
        icon: m.icon,
        href: `${ROUTES.SYSTEM_SETTINGS}/modules/${m.slug}`,
      })),
    ],
  }))
})
</script>

<template>
  <Head title="الإعدادات" />
  <div dir="rtl">
    <SettingsCardGrid :sections="sections" />
  </div>
</template>
