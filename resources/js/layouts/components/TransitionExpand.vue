<!-- توسيع/طي بالـ CSS فقط (بدون Vue Transition) — يمنع تحذير "Property child was accessed during render" -->

<script lang="ts">
import { defineComponent, h } from 'vue'

export default defineComponent({
  name: 'TransitionExpand',
  props: {
    open: { type: Boolean, default: true },
  },
  setup(props, { slots }) {
    return () => {
      const content = slots.default?.()
      const children = content == null ? [] : Array.isArray(content) ? content : [content]
      return h(
        'div',
        {
          class: ['transition-expand-wrapper', { 'transition-expand-wrapper--open': props.open }],
        },
        children.length ? h('div', { class: 'transition-expand-inner' }, children) : null,
      )
    }
  },
})
</script>

<style>
.transition-expand-wrapper {
  overflow: hidden;
  max-block-size: 0;
  transition: max-block-size var(--expand-transition-duration, 0.25s) ease;
}

.transition-expand-wrapper--open {
  max-block-size: 70vh;
}

.transition-expand-inner {
  overflow: hidden;
}
</style>
