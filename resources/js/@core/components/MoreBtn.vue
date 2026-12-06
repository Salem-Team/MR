<script lang="ts" setup>
interface MenuItem {
  title: string
  value: string
}

interface Props {
  menuList?: MenuItem[]
  itemProps?: boolean
  iconSize?: string
  class?: string
}

const props = withDefaults(defineProps<Props>(), {
  class: 'text-disabled',
})

const emit = defineEmits<{
  (e: 'select', value: string): void
}>()

function handleSelect(event: unknown) {
  if (typeof event === 'string')
    return emit('select', event)

  const anyEvent = event as { value?: string }
  if (anyEvent?.value)
    emit('select', anyEvent.value)
}
</script>

<template>
  <IconBtn :class="props.class">
    <VIcon
      :size="iconSize"
      icon="tabler-dots-vertical"
    />

    <VMenu
      v-if="props.menuList && props.menuList.length"
      activator="parent"
    >
      <VList>
        <VListItem
          v-for="item in props.menuList"
          :key="item.value"
          :title="item.title"
          @click="handleSelect(item.value)"
        />
      </VList>
    </VMenu>
  </IconBtn>
</template>
