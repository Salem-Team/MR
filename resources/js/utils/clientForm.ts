/** تعريف فورم (عميل، عميل محتمل، مشروع) كما يرسله App\Support\FormSettings. */
export interface ClientFormField {
  key: string
  label: string
  type: string
  types: string[]
  step: string
  required: boolean
  visible: boolean
  half: boolean
  options: string[]
  custom: boolean
  locked: string[]
  /** لا يظهر عند الإضافة */
  edit_only: boolean
}

export interface ClientForm {
  steps: Array<{ key: string; title: string }>
  review: boolean
  fields: ClientFormField[]
}

/** القيم الابتدائية للحقول الإضافية الظاهرة. نعم/لا قد تُحفظ «1» أو «0» لو أُرسل الفورم مع ملفات. */
export function customInitial(definition: ClientForm, saved?: Record<string, any> | null): Record<string, any> {
  return Object.fromEntries(definition.fields.filter(f => f.custom && f.visible)
    .map(f => [f.key, f.type === 'switch' ? Boolean(Number(saved?.[f.key] ?? 0)) : saved?.[f.key] ?? '']))
}
