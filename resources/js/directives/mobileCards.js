// على الموبايل يظهر صف VTable ككارت؛ ننسخ عنوان العمود لكل خلية لتُعرض بجانب قيمتها
const label = el => {
  const heads = [...el.querySelectorAll('thead th')].map(th => th.ariaLabel || th.textContent.trim())

  el.querySelectorAll('tbody tr').forEach(tr => [...tr.children].forEach((td, i) => td.setAttribute('data-label', td.querySelector('.v-data-table__td-title')?.textContent.trim() || (heads[i] ?? ''))))
}

export default {
  mounted(el) {
    el.dataset.mobileCards = ''
    label(el)

    // الصفوف قد تتغير دون إعادة رسم الأب (فلترة، صفحات)
    el._labels = new MutationObserver(() => label(el))
    el._labels.observe(el, { childList: true, subtree: true })
  },
  unmounted(el) {
    el._labels?.disconnect()
  },
}
