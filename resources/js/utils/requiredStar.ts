import type { FunctionalComponent } from 'vue'
import { Text, getCurrentInstance, h } from 'vue'
import { VLabel } from 'vuetify/components/VLabel'

/** «الاسم *» → النص ثم النجمة في span ملوّن (.required-star) */
function starred(node: any): any {
  if (Array.isArray(node))
    return node.map(starred)
  // محتوى الـ slot يصل ملفوفاً في Text vnode
  if (node?.type === Text)
    return starred(node.children)

  return typeof node === 'string' && node.endsWith(' *')
    ? [node.slice(0, -1), h('span', { class: 'required-star' }, '*')]
    : node
}

export const RequiredLabel: FunctionalComponent<{ text?: string }> = props => starred([props.text])
RequiredLabel.props = ['text']

/** حقول Vuetify ترسم عنوانها بـ VLabel داخلياً ولا منفذ لتغييره إلا هنا، فتصل النجمة لكل V* بلا تعديل الصفحات */
export function highlightRequiredStars() {
  const label = VLabel as any
  const setup = label.setup
  label.setup = (props: any, ctx: any) => {
    const result = setup(props, ctx)
    const vm = getCurrentInstance() as any
    const render = vm.render
    vm.render = (...args: any[]) => {
      const vnode = render(...args)
      vnode.children = starred(vnode.children)

      return vnode
    }

    return result
  }
}
