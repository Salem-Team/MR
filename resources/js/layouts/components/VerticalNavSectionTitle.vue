<script lang="ts" setup>
import { layoutConfig } from '@layouts'
import { can } from '@layouts/plugins/casl'
import { useLayoutConfigStore } from '@layouts/stores/config'
import type { NavSectionTitle } from '@layouts/types'
import { getDynamicI18nProps } from '@layouts/utils'

const props = defineProps<{
  item: NavSectionTitle
}>()

const configStore = useLayoutConfigStore()
const shallRenderIcon = configStore.isVerticalNavMini()
</script>

<template>
  <li
    v-if="props.item && props.item.heading && can(props.item.action, props.item.subject)"
    class="nav-section-title"
  >
    <div class="title-wrapper">
      <Transition
        name="vertical-nav-section-title"
        mode="out-in"
      >
        <Component
          :is="shallRenderIcon ? (layoutConfig.app.iconRenderer || 'div') : (layoutConfig.app.i18n.enable ? 'i18n-t' : 'span')"
          v-if="props.item.heading"
          :key="`section-title-${props.item.heading}-${shallRenderIcon}`"
          :class="shallRenderIcon ? 'placeholder-icon' : 'title-text'"
          v-bind="{ ...(layoutConfig.icons?.sectionTitlePlaceholder || {}), ...getDynamicI18nProps(props.item.heading, 'span') }"
        >
          {{ !shallRenderIcon ? props.item.heading : null }}
        </Component>
      </Transition>
    </div>
  </li>
</template>
