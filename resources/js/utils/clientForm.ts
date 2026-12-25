/** تعريف فورم العميل كما يرسله App\Support\ClientForm. */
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
}

export interface ClientForm {
  steps: Array<{ key: string; title: string }>
  review: boolean
  fields: ClientFormField[]
}
