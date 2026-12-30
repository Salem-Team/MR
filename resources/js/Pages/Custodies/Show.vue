<script setup lang="ts">
import AccountAnalysisSelect from '@/components/finance/AccountAnalysisSelect.vue'
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import { authUserIsSuperAdmin, usePermissionStore } from '@/stores/permissionStore'
import { ROUTES } from '@/routes/app-paths'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  costCenters?: Array<{ id: number; code: string; name: string; project_id: number | null }>
  accounts?: Array<{ id: number; account_code: string; account_name: string }>
  analyses?: Array<{ id: number; account_id: number; label: string }>
  custody: {
    id: number
    employee_id?: number
    code: string
    amount: number
    total_expenses: number
    remaining_amount: number
    collected_amount?: number
    payment_method?: string | null
    collected_payments?: Array<{ id: number; payment_number: string; client_name: string; amount: number; payment_date: string | null }>
    collected_file_payments?: Array<{ id: number; payment_number: string | null; amount: number; payment_date: string | null; invoice?: { invoice_number: string } | null }>
    total_fees?: number
    total_expenses_operating?: number
    company_percentage?: number
    company_amount?: number
    purpose: string | null
    notes: string | null
    status: string
    status_label: string
    deduct_from_project: boolean
    invoice_id?: number | null
    invoice?: { id: number; invoice_number: string } | null
    employee: { id: number; name: string; email: string } | null
    branch: { id: number; name: string } | null
    client?: { id: number; name: string; company: string | null } | null
    accountant_approved_by: number | null
    accountant_approved_at: string | null
    accountant_approver: { id: number; name: string } | null
    admin_approved_by: number | null
    admin_approved_at: string | null
    admin_approver: { id: number; name: string } | null
    expenses: Array<{
      id: number
      type?: string
      type_label?: string
      amount: number
      description: string
      expense_date: string
      notes?: string | null
      creator?: { id: number; name: string } | null
      documents: Array<{ id: number; file_name: string; file_path: string; file_url?: string }>
      expense_category?: string
      expense_category_label?: string
      payment_method?: string | null
      cost_center_id?: number | null
    }>
    documents: Array<{ id: number; file_name: string; file_path: string; type: string }>
    created_at: string
    given_at?: string | null
    renewed_at?: string | null
    renewals?: Array<{
      id: number
      renewed_at: string
      amount_added: number
      renewed_by_user?: { id: number; name: string } | null
      notes?: string | null
    }>
  }
}>()
const { showConfirm, showConfirmDelete, showAlert } = useDialog()
const permissionStore = usePermissionStore()
const inertiaPage = usePage()

const custodyShowBanner = computed(() => {
  const p = inertiaPage.props as { flash?: { success?: string; error?: string }; errors?: Record<string, string | string[]> }
  const f = p.flash
  if (f?.success)
    return { type: 'success' as const, text: String(f.success) }
  if (f?.error)
    return { type: 'error' as const, text: String(f.error) }
  const bag = p.errors?.error
  if (typeof bag === 'string' && bag.trim())
    return { type: 'error' as const, text: bag }
  if (Array.isArray(bag) && bag[0])
    return { type: 'error' as const, text: String(bag[0]) }
  return null
})

const authUserRef = computed(() => (inertiaPage.props as { auth?: { user?: { id: number; role?: string; email?: string; is_superadmin?: unknown } } }).auth?.user ?? null)

/** سوبر أدمن / أدمن (عمود role) يعاملان كمن يملكان اعتماد العهد دائماً — يتماشى مع شاشة الإنشاء */
const isPlatformAdminOrSuper = computed(() => {
  const u = authUserRef.value
  if (!u)
    return false
  if (authUserIsSuperAdmin(u))
    return true
  return String(u.role ?? '').toLowerCase().trim() === 'admin'
})

/** صلاحية السجل أو أدمن المنصة */
const canApproveCustodyStrict = computed(() =>
  permissionStore.hasPermission('finance.custodies.approve') || isPlatformAdminOrSuper.value,
)

const canEditCustodyFlow = computed(() => permissionStore.hasPermission('finance.custodies.edit'))

const authUserId = computed(() => authUserRef.value?.id ?? null)
const isCustodyAssignee = computed(
  () => authUserId.value != null && props.custody.employee_id === authUserId.value,
)

const displayName = computed(() => {
  return props.custody.employee?.name || `عهدة ${props.custody.code}`
})

/** Inertia قد لا يمرّر المصفوفات إن فُقدت — تجنّب كسر v-for وشاشة بيضاء */
const expenseRows = computed(() => (Array.isArray(props.custody.expenses) ? props.custody.expenses : []))
const custodyDocRows = computed(() => (Array.isArray(props.custody.documents) ? props.custody.documents : []))
const renewalRows = computed(() => (Array.isArray(props.custody.renewals) ? props.custody.renewals : []))

/** مستندات مرفقة بالمصروف: العلاقة نماذج؛ عمود JSON قد يكون {path,name} — نعرض الآمن فقط */
function expenseDocumentLinks(expense: {
  documents?: unknown
}): Array<{ key: string; href: string; label: string }> {
  const raw = expense?.documents
  if (!raw)
    return []
  const list = Array.isArray(raw) ? raw : []
  const out: Array<{ key: string; href: string; label: string }> = []
  list.forEach((doc: any, idx: number) => {
    if (doc && typeof doc === 'object' && !Array.isArray(doc)) {
      const id = doc.id != null ? String(doc.id) : ''
      const path = doc.file_path ?? doc.path ?? ''
      const label = (doc.file_name ?? doc.name ?? 'مستند') as string
      const href = doc.file_url || (path ? `/storage/${String(path).replace(/^\//, '')}` : '')
      if (href)
        out.push({ key: id || `doc-${idx}`, href, label })
    }
  })
  return out
}

const expenseTableRows = computed(() =>
  expenseRows.value.map(expense => ({
    expense,
    docLinks: expenseDocumentLinks(expense),
  })),
)

const activeTab = ref('expenses')

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount || 0)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending_accountant_approval: 'warning',
    pending_admin_approval: 'info',
    approved: 'success',
    closed: 'secondary',
    settled: 'primary',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

const canAddExpenses = computed(() => {
  return props.custody.status === 'approved'
})

const canClose = computed(() => {
  return props.custody.status === 'approved' && props.custody.total_expenses > 0
})

const canSettle = computed(() => {
  return props.custody.status === 'closed'
})

const custodyIsOpenForExpenseEdits = computed(() => !['closed', 'settled'].includes(props.custody.status))

/** مسؤول مالية: يعدّل أي بند. الموظف صاحب العهدة: يعدّل بنوده هو فقط. */
function canEditThisExpense(expense: { creator?: { id: number } | null; journal_entry_id?: number | null }) {
  if (!custodyIsOpenForExpenseEdits.value || expense?.journal_entry_id)
    return false
  if (canEditCustodyFlow.value)
    return true
  const cid = expense?.creator?.id
  return isCustodyAssignee.value && cid != null && cid === authUserId.value
}

interface ActionItem {
  label: string
  icon: string
  color?: string
  onClick: () => void
}

const primaryAction = computed(() => {
  if (props.custody.status === 'pending_accountant_approval') {
    if (!canApproveCustodyStrict.value)
      return null
    if (isPlatformAdminOrSuper.value)
      return { label: 'اعتماد نهائي للعهدة', icon: 'tabler-circle-check', color: 'primary', action: 'approve-accountant' }

    return { label: 'اعتماد خطوة المحاسب', icon: 'tabler-check', color: 'primary', action: 'approve-accountant' }
  }
  if (props.custody.status === 'pending_admin_approval') {
    if (!canApproveCustodyStrict.value)
      return null
    return { label: 'اعتماد العهدة (موافقة أدمن)', icon: 'tabler-circle-check', color: 'primary', action: 'approve-admin' }
  }
  if (canAddExpenses.value) {
    if (!canEditCustodyFlow.value && !isCustodyAssignee.value)
      return null
    return { label: 'إضافة صرف', icon: 'tabler-plus', color: 'primary', action: 'add-expense' }
  }
  if (canClose.value) {
    if (!canApproveCustodyStrict.value)
      return null
    return { label: 'إغلاق العهدة', icon: 'tabler-lock', color: 'primary', action: 'close' }
  }
  return null
})

/** زر رفض واضح في الرأس بدل إخفائه داخل قائمة */
const showHeaderRejectButton = computed(
  () =>
    (props.custody.status === 'pending_accountant_approval' && canApproveCustodyStrict.value)
    || (props.custody.status === 'pending_admin_approval' && canApproveCustodyStrict.value),
)

const primaryActionIsApprove = computed(
  () =>
    !!primaryAction.value
    && (primaryAction.value.action === 'approve-accountant' || primaryAction.value.action === 'approve-admin'),
)

function openRejectCustodyDialog() {
  showRejectDialog.value = true
}

function handlePrimaryAction() {
  if (!primaryAction.value)
    return
  switch (primaryAction.value.action) {
    case 'approve-accountant':
      approveAccountant()
      break
    case 'approve-admin':
      approveAdmin()
      break
    case 'add-expense':
      showAddExpenseDialog.value = true
      break
    case 'close':
      closeCustody()
      break
    default:
      break
  }
}

const canRenew = computed(() => {
  return props.custody.status === 'approved' && !['closed', 'settled'].includes(props.custody.status)
})

const showRenewDialog = ref(false)
const renewForm = useForm({
  amount_added: '' as string,
  notes: '',
})
function renewCustody() {
  showRenewDialog.value = true
}
function submitRenew() {
  renewForm
    .transform((data) => {
      const out: Record<string, string | number> = {}
      if (data.notes && String(data.notes).trim())
        out.notes = String(data.notes)
      if (data.amount_added !== '' && data.amount_added != null) {
        const n = Number.parseFloat(String(data.amount_added))
        if (!Number.isNaN(n) && n >= 0)
          out.amount_added = n
      }
      return out
    })
    .post(`/custodies/${props.custody.id}/renew`, {
      preserveScroll: true,
      onSuccess: () => {
        showRenewDialog.value = false
        renewForm.reset()
      },
    })
}

const expenseStatus: Record<string, { label: string; color: string }> = {
  pending: { label: 'في انتظار الاعتماد', color: 'warning' },
  rejected: { label: 'مرفوض', color: 'error' },
}
const reviewForm = useForm({ rejection_reason: '' })
const rejectingExpenseId = ref<number | null>(null)
function approveExpense(id: number) {
  reviewForm.post(`/custodies/${props.custody.id}/expenses/${id}/approve`, { preserveScroll: true })
}
function voidExpense(id: number) {
  if (window.confirm('إلغاء المصروف المعتمد؟ سيُعكس قيده ويعود مبلغه لرصيد العهدة.'))
    reviewForm.post(`/custodies/${props.custody.id}/expenses/${id}/void`, { preserveScroll: true })
}
function submitRejectExpense() {
  reviewForm.post(`/custodies/${props.custody.id}/expenses/${rejectingExpenseId.value}/reject`, {
    preserveScroll: true,
    onSuccess: () => {
      rejectingExpenseId.value = null
      reviewForm.reset()
    },
  })
}

const showSettleDialog = ref(false)
const settleForm = useForm({
  settlement_notes: '',
})
function submitSettle() {
  settleForm.post(`/custodies/${props.custody.id}/settle`, {
    preserveScroll: true,
    onSuccess: () => {
      showSettleDialog.value = false
      settleForm.reset()
    },
  })
}

const secondaryActions = computed<ActionItem[]>(() => {
  const actions: ActionItem[] = []
  if (canClose.value && canApproveCustodyStrict.value)
    actions.push({ label: 'إغلاق العهدة', icon: 'tabler-lock', color: 'primary', onClick: closeCustody })

  if (canSettle.value && canApproveCustodyStrict.value)
    actions.push({ label: 'تسوية العهدة', icon: 'tabler-checks', color: 'success', onClick: () => (showSettleDialog.value = true) })

  return actions
})

/** عهد جديدة: انتظار أدمن فقط؛ عهد قديمة بمرحلة محاسب تظهر السلسلة كاملة */
const approvals = computed(() => {
  const c = props.custody
  const rows: Array<{ role: string; name: string; date: string | null | undefined; approved: boolean }> = []
  const hasAccountantLeg
    = !!c.accountant_approved_at || c.status === 'pending_accountant_approval'
  if (hasAccountantLeg) {
    rows.push({
      role: 'موافقة المحاسب',
      name: c.accountant_approver?.name || '—',
      date: c.accountant_approved_at,
      approved: !!c.accountant_approved_at,
    })
  }
  rows.push({
    role: 'موافقة الأدمن',
    name: c.admin_approver?.name || '—',
    date: c.admin_approved_at,
    approved: !!c.admin_approved_at,
  })
  return rows
})

const approveForm = useForm({
  notes: '',
})

const showRejectDialog = ref(false)
const rejectForm = useForm({
  rejection_reason: '',
})

const showAddExpenseDialog = ref(false)
const addExpenseError = ref('')
const expenseForm = useForm({
  type: 'expenses' as 'fees' | 'expenses',
  expense_category: 'other' as 'fees' | 'transportation' | 'other',
  amount: '' as string,
  description: '',
  expense_date: new Date().toLocaleDateString('en-CA'),
  cost_center_id: null as number | null,
  account_id: null as number | null,
  analysis_id: null as number | null,
  notes: '',
  payment_method: 'cash' as string | null,
  documents: null as File[] | File | null,
  // حقول الفاتورة الحكومية
  create_gov_invoice: false,
  gov_entity: '',
  gov_invoice_number: '',
  gov_currency: 'EGP',
  gov_tax_rate: 0,
  gov_status: 'draft' as 'draft' | 'submitted',
  gov_invoice_date: new Date().toLocaleDateString('en-CA'),
  gov_due_date: '',
  gov_description: '',
  gov_notes: '',
  gov_items: [] as Array<{ description: string; quantity: number; rate: number; amount: number }>,
})
const showEditExpenseDialog = ref(false)
const editingExpenseId = ref<number | null>(null)
const editExpenseForm = useForm({
  type: 'expenses' as 'fees' | 'expenses',
  expense_category: 'other' as 'fees' | 'transportation' | 'other',
  amount: '' as string,
  description: '',
  expense_date: '',
  notes: '',
  account_id: null as number | null,
  analysis_id: null as number | null,
  cost_center_id: null as number | null,
  payment_method: 'cash' as string | null,
})

/** مركز المصروف، وإلا مركز العهدة كما يُرحّل في القيد. */
const centerName = (id?: number | null) => props.costCenters?.find(c => c.id === (id ?? (props.custody as any).cost_center_id))?.name

const typeLabel = (type: string) => (type === 'fees' ? 'رسوم' : 'أتعاب / مصروفات')

function addExpense() {
  addExpenseError.value = ''
  const amount = Number.parseFloat(expenseForm.amount)
  if (!amount || amount <= 0) {
    addExpenseError.value = 'أدخل مبلغاً صحيحاً'
    return
  }
  if (!expenseForm.description?.trim()) {
    addExpenseError.value = 'أدخل وصف المصروف'
    return
  }
  if (expenseForm.create_gov_invoice && !expenseForm.gov_entity?.trim()) {
    addExpenseError.value = 'أدخل اسم الجهة الحكومية'
    return
  }
  const formData = new FormData()
  formData.set('type', expenseForm.type)
  formData.set('expense_category', expenseForm.expense_category)
  formData.set('amount', String(amount))
  formData.set('description', expenseForm.description)
  formData.set('expense_date', expenseForm.expense_date)
  if (expenseForm.notes) formData.set('notes', expenseForm.notes)
  if (expenseForm.payment_method) formData.set('payment_method', expenseForm.payment_method)
  if (expenseForm.cost_center_id) formData.set('cost_center_id', String(expenseForm.cost_center_id))
  if (expenseForm.account_id) formData.set('account_id', String(expenseForm.account_id))
  if (expenseForm.analysis_id) formData.set('analysis_id', String(expenseForm.analysis_id))

  // حقول الفاتورة الحكومية
  formData.set('create_gov_invoice', expenseForm.create_gov_invoice ? '1' : '0')
  if (expenseForm.create_gov_invoice) {
    formData.set('gov_entity', expenseForm.gov_entity)
    if (expenseForm.gov_invoice_number) formData.set('gov_invoice_number', expenseForm.gov_invoice_number)
    formData.set('gov_currency', expenseForm.gov_currency || 'EGP')
    formData.set('gov_tax_rate', String(expenseForm.gov_tax_rate || 0))
    formData.set('gov_status', expenseForm.gov_status || 'draft')
    formData.set('gov_invoice_date', expenseForm.gov_invoice_date || expenseForm.expense_date)
    if (expenseForm.gov_due_date) formData.set('gov_due_date', expenseForm.gov_due_date)
    if (expenseForm.gov_description) formData.set('gov_description', expenseForm.gov_description)
    if (expenseForm.gov_notes) formData.set('gov_notes', expenseForm.gov_notes)
    // أصناف الفاتورة
    const items = expenseForm.gov_items.length
      ? expenseForm.gov_items
      : [{ description: expenseForm.description, quantity: 1, rate: amount, amount }]
    items.forEach((item, i) => {
      formData.set(`gov_items[${i}][description]`, item.description || '')
      formData.set(`gov_items[${i}][quantity]`, String(item.quantity || 1))
      formData.set(`gov_items[${i}][rate]`, String(item.rate || amount))
      formData.set(`gov_items[${i}][amount]`, String(item.amount || amount))
    })
  }

  const files = expenseForm.documents
  if (files) {
    const arr = Array.isArray(files) ? files : [files]
    arr.forEach((file) => {
      if (file instanceof File) formData.append('documents[]', file)
    })
  }
  router.post(`/custodies/${props.custody.id}/add-expense`, formData, {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      showAddExpenseDialog.value = false
      addExpenseError.value = ''
      expenseForm.reset()
      expenseForm.type = 'expenses'
      expenseForm.expense_category = 'other'
      expenseForm.expense_date = new Date().toLocaleDateString('en-CA')
      expenseForm.gov_invoice_date = new Date().toLocaleDateString('en-CA')
      expenseForm.gov_items = []
    },
    onError: (errors) => {
      addExpenseError.value = errors?.error || errors?.amount || errors?.gov_entity || 'تعذر إضافة المصروف. تأكد من البيانات.'
    },
  })
}

function openEditExpense(expense: any) {
  editingExpenseId.value = expense.id
  editExpenseForm.type = expense.type ?? 'expenses'
  editExpenseForm.expense_category = (expense.expense_category || 'other') as 'fees' | 'transportation' | 'other'
  editExpenseForm.amount = String(expense.amount ?? '')
  editExpenseForm.description = expense.description ?? ''
  editExpenseForm.expense_date = expense.expense_date ?? ''
  editExpenseForm.notes = expense.notes ?? ''
  editExpenseForm.account_id = expense.account_id ?? null
  editExpenseForm.analysis_id = expense.analysis_id ?? null
  editExpenseForm.cost_center_id = expense.cost_center_id ?? null
  editExpenseForm.payment_method = expense.payment_method || 'cash'
  showEditExpenseDialog.value = true
}

function updateExpense() {
  if (!editingExpenseId.value)
    return
  const amount = Number.parseFloat(editExpenseForm.amount)
  if (!amount || amount <= 0) {
    showAlert('أدخل مبلغاً صحيحاً', 'warning')
    return
  }
  if (!editExpenseForm.description?.trim()) {
    showAlert('أدخل وصف المصروف', 'warning')
    return
  }
  const payload: Record<string, unknown> = {
    type: editExpenseForm.type,
    expense_category: editExpenseForm.expense_category,
    amount: editExpenseForm.amount,
    description: editExpenseForm.description,
    expense_date: editExpenseForm.expense_date,
    notes: editExpenseForm.notes,
    account_id: editExpenseForm.account_id,
    analysis_id: editExpenseForm.analysis_id,
    cost_center_id: editExpenseForm.cost_center_id,
    payment_method: editExpenseForm.payment_method,
  }
  editExpenseForm.transform(() => payload).put(`/custodies/${props.custody.id}/expenses/${editingExpenseId.value}`, {
    preserveScroll: true,
    onSuccess: () => {
      showEditExpenseDialog.value = false
      editExpenseForm.reset()
      editingExpenseId.value = null
    },
  })
}

async function deleteExpense(expenseId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المصروف؟')) {
    router.delete(`/custodies/${props.custody.id}/expenses/${expenseId}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}

function custodyApprovalErrorMessage(errs: Record<string, string | string[] | undefined>): string {
  const bag = errs || {}
  const top = bag.error
  if (typeof top === 'string' && top.trim())
    return top
  if (Array.isArray(top) && top[0])
    return String(top[0])
  const flat = Object.values(bag).flat().filter((v): v is string => typeof v === 'string' && v.trim().length > 0)
  return flat[0] || 'تعذّر إتمام الموافقة. تحقق من حالة العهدة أو الصلاحيات.'
}

async function approveAccountant() {
  if (await showConfirm('هل تريد اعتماد هذه العهدة في المرحلة الحالية؟')) {
    approveForm.post(`/custodies/${props.custody.id}/approve-accountant`, {
      preserveScroll: true,
      onError: e => showAlert(custodyApprovalErrorMessage(e), 'error'),
    })
  }
}

async function rejectAccountant() {
  if (!rejectForm.rejection_reason) {
    showAlert('يرجى إدخال سبب الرفض', 'warning')
    return
  }
  if (await showConfirm('هل أنت متأكد من رفض هذه العهدة؟')) {
    rejectForm.post(`/custodies/${props.custody.id}/reject-accountant`, {
      preserveScroll: true,
      onSuccess: () => {
        showRejectDialog.value = false
        rejectForm.rejection_reason = ''
      },
      onError: e => showAlert(custodyApprovalErrorMessage(e), 'error'),
    })
  }
}

async function approveAdmin() {
  if (await showConfirm('تأكيد اعتماد العهدة نهائياً بعد موافقة المحاسب؟')) {
    approveForm.post(`/custodies/${props.custody.id}/approve-admin`, {
      preserveScroll: true,
      onError: e => showAlert(custodyApprovalErrorMessage(e), 'error'),
    })
  }
}

async function rejectAdmin() {
  if (!rejectForm.rejection_reason) {
    showAlert('يرجى إدخال سبب الرفض', 'warning')
    return
  }
  if (await showConfirm('هل أنت متأكد من رفض هذه العهدة؟')) {
    rejectForm.post(`/custodies/${props.custody.id}/reject-admin`, {
      preserveScroll: true,
      onSuccess: () => {
        showRejectDialog.value = false
        rejectForm.rejection_reason = ''
      },
      onError: e => showAlert(custodyApprovalErrorMessage(e), 'error'),
    })
  }
}

async function closeCustody() {
  if (await showConfirm('هل أنت متأكد من إغلاق هذه العهدة؟')) {
    router.post(`/custodies/${props.custody.id}/close`, {
      preserveScroll: true,
    })
  }
}
</script>

<template>
  <Head :title="custody?.code ? `عهدة ${custody.code}` : 'تفاصيل العهدة'" />

  <div v-if="!custody?.id" class="pa-8 custody-show-page" dir="rtl">
    <VAlert type="warning" variant="tonal" class="mb-0">
      تعذر عرض العهدة. إن استمرت المشكلة، حدّث الصفحة أو ارجع إلى
      <a :href="ROUTES.CUSTODIES_INDEX" class="text-primary font-weight-medium">قائمة العهد</a>.
    </VAlert>
  </div>

  <div v-else class="show-page-layout custody-show-page" dir="rtl">
    <VAlert
      v-if="custodyShowBanner"
      :type="custodyShowBanner.type === 'success' ? 'success' : 'error'"
      variant="tonal"
      closable
      class="mx-4 mt-4"
      rounded="lg"
    >
      {{ custodyShowBanner.text }}
    </VAlert>
    <div class="page-container">
      <AppPageHeader
        variant="gradient"
        class="custody-show-app-header mb-1"
        :title="displayName"
        icon="tabler-wallet"
      >
        <template #title-append>
          <VChip :color="getStatusColor(custody.status)" size="small" variant="flat" class="status-chip custody-show-status-chip">
            <span class="status-dot" />
            {{ custody.status_label }}
          </VChip>
        </template>
        <template #after>
          <div class="d-flex flex-wrap align-center gap-2 custody-show-header-meta">
            <span class="code-pill custody-show-code-pill">{{ custody.code }}</span>
          </div>
        </template>
        <template #actions>
          <div class="header-actions">
            <VBtn icon variant="tonal" type="button" class="icon-btn custody-show-header-btn" :href="ROUTES.CUSTODIES_INDEX">
              <VIcon icon="tabler-arrow-left" />
            </VBtn>
            <VBtn
              v-if="primaryAction"
              type="button"
              :color="primaryAction.color"
              :prepend-icon="primaryAction.icon"
              class="primary-cta custody-show-header-btn"
              :loading="primaryActionIsApprove && approveForm.processing"
              :disabled="primaryActionIsApprove && approveForm.processing"
              @click="handlePrimaryAction"
            >
              {{ primaryAction.label }}
            </VBtn>
            <VBtn
              v-if="showHeaderRejectButton"
              type="button"
              variant="flat"
              color="error"
              prepend-icon="tabler-hand-stop"
              class="custody-reject-header-btn custody-show-header-btn"
              @click="openRejectCustodyDialog"
            >
              رفض العهدة
            </VBtn>
            <VBtn
              v-if="canRenew && canEditCustodyFlow"
              type="button"
              variant="tonal"
              color="info"
              prepend-icon="tabler-circle-plus"
              class="custody-show-header-btn"
              @click="renewCustody()"
            >
              تجديد العهدة
            </VBtn>
            <VMenu v-if="secondaryActions.length" location="bottom start">
              <template #activator="{ props: menuProps }">
                <VBtn
                  v-bind="menuProps"
                  type="button"
                  variant="tonal"
                  class="custody-overflow-menu-btn custody-show-header-btn"
                  prepend-icon="tabler-dots-vertical"
                >
                  إجراءات إضافية
                </VBtn>
              </template>
              <VList density="comfortable" class="custody-overflow-menu-list">
                <VListItem v-for="item in secondaryActions" :key="item.label" @click="item.onClick">
                  <template #prepend>
                    <VIcon :icon="item.icon" />
                  </template>
                  <VListItemTitle>{{ item.label }}</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>
          </div>
        </template>
      </AppPageHeader>

      <VAlert
        v-if="custody.status === 'pending_admin_approval'"
        type="info"
        variant="tonal"
        density="comfortable"
        rounded="lg"
        class="mb-3"
      >
        <template v-if="canApproveCustodyStrict">
          يمكنك <strong>اعتماد العهدة</strong> أو <strong>رفضها</strong> من الأزرار أعلاه؛ بعد الاعتماد يصبح الصرف متاحاً للموظف المعني.
        </template>
        <template v-else-if="isCustodyAssignee">
          عهدتك <strong>بانتظار اعتماد الأدمن</strong>. بعد التفعيل يمكنك من هنا تسجيل <strong>الأتعاب والمصروفات</strong> مع <strong>مرفقات</strong> (صور، PDF، فواتير).
        </template>
        <template v-else>
          هذه العهدة <strong>بانتظار موافقة أدمن</strong> على النظام لتفعيلها. صرف العهدة يتاح فقط بعد الاعتماد (يُدار من إدارة الصلاحيات).
        </template>
      </VAlert>

      <VAlert
        v-else-if="custody.status === 'pending_accountant_approval' && isCustodyAssignee && !canApproveCustodyStrict"
        type="warning"
        variant="tonal"
        density="comfortable"
        rounded="lg"
        class="mb-3"
      >
        عهدتك في <strong>مرحلة محاسب</strong>. بعد اكتمال الموافقات يمكنك تسجيل الصرف والمرفقات من هذه الصفحة.
      </VAlert>

      <VAlert
        v-else-if="custody.status === 'pending_accountant_approval' && canApproveCustodyStrict"
        type="info"
        variant="tonal"
        density="comfortable"
        rounded="lg"
        class="mb-3"
      >
        <template v-if="isPlatformAdminOrSuper">
          <strong>سوبر أدمن / أدمن:</strong> زر «اعتماد نهائي للعهدة» يعتمد العهدة بالكامل في خطوة واحدة عند الحاجة.
        </template>
        <template v-else>
          هذه العهدة في <strong>مرحلة محاسب</strong> (سجل قديم أو مسار خاص). اعتمادك ينقلها لمرحلة موافقة الأدمن إن لزم.
        </template>
      </VAlert>

      <!-- الإحصائيات الرئيسية -->
      <section class="stats-grid">
        <div class="stat-card stat-card--primary">
          <div class="stat-header">
            <span class="stat-title">مبلغ العهدة</span>
            <span class="stat-icon"><VIcon icon="tabler-wallet" size="20" /></span>
          </div>
          <div class="stat-value">
            {{ formatCurrency(custody.amount) }}
          </div>
        </div>
        <div class="stat-card stat-card--info">
          <div class="stat-header">
            <span class="stat-title">إجمالي المصروفات</span>
            <span class="stat-icon"><VIcon icon="tabler-receipt" size="20" /></span>
          </div>
          <div class="stat-value">
            {{ formatCurrency(custody.total_expenses) }}
          </div>
        </div>
        <div class="stat-card stat-card--operating">
          <div class="stat-header">
            <span class="stat-title">الأتعاب</span>
            <span class="stat-icon"><VIcon icon="tabler-cash" size="20" /></span>
          </div>
          <div class="stat-value">
            {{ formatCurrency(custody.total_expenses_operating ?? 0) }}
          </div>
        </div>
        <div class="stat-card stat-card--company">
          <div class="stat-header">
            <span class="stat-title">نسبة الشركة ({{ custody.company_percentage || 0 }}%)</span>
            <span class="stat-icon"><VIcon icon="tabler-building" size="20" /></span>
          </div>
          <div class="stat-value">
            {{ formatCurrency(custody.company_amount || 0) }}
          </div>
        </div>
        <div class="stat-card stat-card--info">
          <div class="stat-header">
            <span class="stat-title">المحصّل على العهدة</span>
            <span class="stat-icon"><VIcon icon="tabler-cash" size="20" /></span>
          </div>
          <div class="stat-value">
            {{ formatCurrency(custody.collected_amount ?? 0) }}
          </div>
        </div>
        <div class="stat-card stat-card--remaining">
          <div class="stat-header">
            <span class="stat-title">المتبقي من العهدة</span>
            <span class="stat-icon"><VIcon icon="tabler-coins" size="20" /></span>
          </div>
          <div class="stat-value">
            {{ formatCurrency(custody.remaining_amount) }}
          </div>
        </div>
      </section>

      <!-- بيانات العهدة والموافقات -->
      <section class="info-grid">
        <div class="info-card">
          <div class="card-title">
            <VIcon icon="tabler-user" size="18" />
            بيانات العهد
          </div>
          <div class="info-list">
            <div class="info-item">
              <span class="info-label">الموظف</span>
              <span class="info-value">{{ custody.employee?.name || '—' }}</span>
            </div>
            <div class="info-item">
              <span class="info-label">طريقة الدفع</span>
              <span class="info-value">{{ paymentMethodLabel(custody.payment_method) }}</span>
            </div>
            <div class="info-item">
              <span class="info-label">الفرع</span>
              <span class="info-value"><BranchChip :branch="custody.branch" /></span>
            </div>
            <div v-if="custody.client" class="info-item">
              <span class="info-label">العميل</span>
              <span class="info-value d-flex align-center gap-1">
                <VIcon icon="tabler-user-check" size="14" color="warning" />
                {{ custody.client.name }}
                <span v-if="custody.client.company" class="text-medium-emphasis text-caption">({{ custody.client.company }})</span>
              </span>
            </div>
            <div class="info-item">
              <span class="info-label">تاريخ ووقت الإنشاء</span>
              <span class="info-value">{{ formatDateTime(custody.created_at) }}</span>
            </div>
            <div class="info-item">
              <span class="info-label">تاريخ ووقت الإعطاء</span>
              <span class="info-value">{{ custody.given_at ? formatDateTime(custody.given_at) : '—' }}</span>
            </div>
            <div class="info-item">
              <span class="info-label">تاريخ ووقت آخر تجديد</span>
              <span class="info-value">{{ custody.renewed_at ? formatDateTime(custody.renewed_at) : '—' }}</span>
            </div>
            <div class="info-item info-item--full">
              <span class="info-label">الغرض</span>
              <p class="info-purpose-text">
                {{ custody.purpose || '—' }}
              </p>
            </div>
          </div>
        </div>

        <!-- سلسلة الموافقات -->
        <div class="info-card approvals-card">
          <div class="card-title">
            <VIcon icon="tabler-check" size="18" />
            سلسلة الموافقات
          </div>
          <div class="approvals-list">
            <div v-for="(item, index) in approvals" :key="item.role" class="approval-group">
              <div class="approval-item" :class="item.approved ? 'is-approved' : 'is-pending'">
                <div class="approval-icon">
                  <VIcon icon="tabler-check" size="16" />
                </div>
                <div>
                  <div class="approval-role">
                    {{ item.role }}
                  </div>
                  <div class="approval-name">
                    {{ item.name }}
                  </div>
                  <div class="approval-date">
                    <VIcon icon="tabler-calendar" size="12" />
                    {{ item.date ? formatDate(item.date) : '—' }}
                  </div>
                </div>
              </div>
              <div v-if="index < approvals.length - 1" class="approval-connector" />
            </div>
          </div>
        </div>

        <!-- سجل تجديدات العهدة -->
        <div v-if="renewalRows.length > 0" class="info-card">
          <div class="card-title">
            <VIcon icon="tabler-refresh" size="18" />
            سجل التجديد (متى، بكم، من مين)
          </div>
          <VTable density="compact">
            <thead>
              <tr>
                <th class="text-right">
                  التاريخ والوقت
                </th>
                <th class="text-right">
                  المبلغ المضاف
                </th>
                <th class="text-right">
                  من سجّل
                </th>
                <th class="text-right">
                  ملاحظات
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in renewalRows" :key="r.id">
                <td>{{ formatDateTime(r.renewed_at) }}</td>
                <td>{{ (r.amount_added && Number(r.amount_added) > 0) ? formatCurrency(Number(r.amount_added)) : '—' }}</td>
                <td>{{ r.renewed_by_user?.name || '—' }}</td>
                <td>{{ r.notes || '—' }}</td>
              </tr>
            </tbody>
          </VTable>
        </div>
      </section>

      <!-- التحصيلات على العهدة -->
      <section v-if="(custody.collected_payments?.length ?? 0) + (custody.collected_file_payments?.length ?? 0) > 0" class="table-card">
        <div class="table-card-header">
          <h3>التحصيلات على العهدة</h3>
        </div>
        <VTable>
          <tbody>
            <tr v-for="p in custody.collected_payments" :key="`p${p.id}`">
              <td>{{ p.payment_number }} — {{ p.client_name }}</td>
              <td>{{ p.payment_date ? formatDate(p.payment_date) : '—' }}</td>
              <td class="amount-cell">{{ formatCurrency(p.amount) }}</td>
            </tr>
            <tr v-for="p in custody.collected_file_payments" :key="`f${p.id}`">
              <td>{{ p.payment_number || '—' }} — فاتورة {{ p.invoice?.invoice_number || '—' }}</td>
              <td>{{ p.payment_date ? formatDate(p.payment_date) : '—' }}</td>
              <td class="amount-cell">{{ formatCurrency(p.amount) }}</td>
            </tr>
          </tbody>
        </VTable>
      </section>

      <!-- المصروفات والمستندات -->
      <section class="table-card">
        <div class="table-card-header">
          <h3>المصروفات (رسوم وأتعاب)</h3>
          <div class="table-tabs">
            <button
              type="button"
              class="table-tab" :class="[activeTab === 'expenses' ? 'is-active' : '']"
              @click="activeTab = 'expenses'"
            >
              المصروفات
            </button>
            <button
              type="button"
              class="table-tab" :class="[activeTab === 'docs' ? 'is-active' : '']"
              @click="activeTab = 'docs'"
            >
              المستندات
            </button>
          </div>
        </div>

        <div v-if="activeTab === 'expenses'" class="table-wrapper">
          <VTable density="comfortable">
            <thead>
              <tr>
                <th class="text-right">
                  نوع المصروف
                </th>
                <th class="text-right">
                  المبلغ
                </th>
                <th class="text-right">
                  الوصف
                </th>
                <th class="text-right">
                  التاريخ
                </th>
                <th class="text-right">
                  من سجّل
                </th>
                <th class="text-right">
                  المستندات
                </th>
                <th class="text-center">
                  الإجراءات
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in expenseTableRows" :key="row.expense.id">
                <td>
                  <VChip :color="row.expense.type === 'fees' ? 'primary' : 'info'" variant="tonal" size="small" class="me-1">
                    {{ row.expense.type_label ?? typeLabel(row.expense.type ?? 'expenses') }}
                  </VChip>
                  <VChip v-if="row.expense.payment_method" variant="outlined" size="x-small" color="info" class="me-1">
                    {{ paymentMethodLabel(row.expense.payment_method) }}
                  </VChip>
                  <VChip v-if="row.expense.expense_category_label" variant="outlined" size="x-small" color="secondary">
                    {{ row.expense.expense_category_label }}
                  </VChip>
                </td>
                <td class="amount-cell">
                  {{ formatCurrency(row.expense.amount) }}
                </td>
                <td>
                  {{ row.expense.description }}
                  <div class="text-caption" :class="centerName(row.expense.cost_center_id) ? 'text-medium-emphasis' : 'text-error'">
                    مركز التكلفة: {{ centerName(row.expense.cost_center_id) ?? 'بدون' }}
                  </div>
                  <div
                    v-if="row.expense.analysis_label"
                    class="text-caption text-medium-emphasis"
                  >
                    {{ row.expense.analysis_label }}
                  </div>
                  <div v-if="expenseStatus[row.expense.status]">
                    <VChip :color="expenseStatus[row.expense.status].color" variant="tonal" size="x-small">
                      {{ expenseStatus[row.expense.status].label }}
                    </VChip>
                    <span v-if="row.expense.rejection_reason" class="text-caption text-error ms-1">
                      {{ row.expense.rejection_reason }}
                    </span>
                  </div>
                </td>
                <td>{{ formatDate(row.expense.expense_date) }}</td>
                <td>{{ row.expense.creator?.name || '—' }}</td>
                <td>
                  <template
                    v-for="d in row.docLinks"
                    :key="d.key"
                  >
                    <a
                      :href="d.href"
                      target="_blank"
                      rel="noopener"
                      class="me-1 text-primary"
                    >
                      {{ d.label }}
                    </a>
                  </template>
                  <span
                    v-if="!row.docLinks.length"
                    class="text-medium-emphasis"
                  >—</span>
                </td>
                <td class="text-center">
                  <div class="d-flex gap-1 justify-center actions-cell">
                    <template v-if="row.expense.status === 'pending' && canApproveCustodyStrict">
                      <VBtn
                        icon
                        variant="text"
                        class="row-action-btn text-success"
                        size="small"
                        aria-label="اعتماد المصروف"
                        :disabled="reviewForm.processing"
                        @click="approveExpense(row.expense.id)"
                      >
                        <VIcon icon="tabler-check" size="18" />
                      </VBtn>
                      <VBtn
                        icon
                        variant="text"
                        class="row-action-btn text-error"
                        size="small"
                        aria-label="رفض المصروف"
                        :disabled="reviewForm.processing"
                        @click="rejectingExpenseId = row.expense.id"
                      >
                        <VIcon icon="tabler-x" size="18" />
                      </VBtn>
                    </template>
                    <VBtn
                      v-if="row.expense.journal_entry_id && row.expense.status === 'approved' && custody.status === 'approved' && canApproveCustodyStrict"
                      icon
                      variant="text"
                      class="row-action-btn text-warning"
                      size="small"
                      aria-label="إلغاء اعتماد المصروف"
                      title="إلغاء اعتماد المصروف"
                      :disabled="reviewForm.processing"
                      @click="voidExpense(row.expense.id)"
                    >
                      <VIcon icon="tabler-arrow-back-up" size="18" />
                    </VBtn>
                    <VBtn
                      icon
                      variant="text"
                      class="row-action-btn"
                      size="small"
                      aria-label="تعديل"
                      :disabled="!canEditThisExpense(row.expense)"
                      @click="openEditExpense(row.expense)"
                    >
                      <VIcon icon="tabler-edit" size="18" />
                    </VBtn>
                    <VBtn
                      icon
                      variant="text"
                      class="row-action-btn text-error"
                      size="small"
                      aria-label="حذف"
                      :disabled="!canEditThisExpense(row.expense)"
                      @click="deleteExpense(row.expense.id)"
                    >
                      <VIcon icon="tabler-trash" size="18" />
                    </VBtn>
                  </div>
                </td>
              </tr>
            </tbody>
          </VTable>
          <div class="table-footer">
            عرض {{ expenseRows.length }} من أصل {{ expenseRows.length }} سجل
          </div>
        </div>

        <div v-else class="docs-wrapper">
          <div v-if="custodyDocRows.length" class="docs-list">
            <VList density="comfortable">
              <VListItem v-for="doc in custodyDocRows" :key="doc.id">
                <VListItemTitle>{{ doc.file_name }}</VListItemTitle>
                <VListItemSubtitle>{{ doc.type }}</VListItemSubtitle>
                <template #append>
                  <VBtn :href="doc.file_url || `/storage/${doc.file_path}`" target="_blank" rel="noopener" variant="tonal" size="small" color="primary">
                    عرض
                  </VBtn>
                </template>
              </VListItem>
            </VList>
          </div>
          <DsEmptyState
            v-else
            compact
            title="لا توجد مستندات"
            description="ارفع مستندات داعمة للعهدة عند الحاجة لتظهر في هذه القائمة."
            icon="tabler-files-off"
          />
        </div>
      </section>
    </div>

    <VDialog :model-value="rejectingExpenseId !== null" max-width="500" @update:model-value="rejectingExpenseId = null">
      <VCard title="رفض المصروف">
        <VCardText>
          <AppTextarea
            v-model="reviewForm.rejection_reason"
            label="سبب الرفض *"
            rows="3"
            :error-messages="reviewForm.errors.rejection_reason"
          />
        </VCardText>
        <VCardActions class="justify-end">
          <VBtn variant="text" @click="rejectingExpenseId = null">إلغاء</VBtn>
          <VBtn color="error" variant="flat" :loading="reviewForm.processing" @click="submitRejectExpense">رفض</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Add Expense Dialog -->
    <VDialog v-model="showAddExpenseDialog" max-width="700" persistent scrollable>
      <VCard>
        <VCardTitle class="d-flex align-center gap-2 flex-wrap pa-4">
          <VIcon icon="tabler-receipt-plus" color="primary" />
          تسجيل صرف على العهدة
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <VAlert v-if="addExpenseError" type="error" variant="tonal" class="mb-4" density="compact" rounded="lg">
            {{ addExpenseError }}
          </VAlert>

          <!-- ─── Basic Expense Fields ─── -->
          <VRow>
            <VCol cols="12" sm="6">
              <VSelect
                v-model="expenseForm.type"
                :items="[
                  { title: 'رسوم', value: 'fees' },
                  { title: 'أتعاب / مصروفات', value: 'expenses' },
                ]"
                item-title="title" item-value="value"
                label="نوع الصرف *" density="comfortable"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <VSelect
                v-model="expenseForm.expense_category"
                :items="[
                  { title: 'رسوم', value: 'fees' },
                  { title: 'مواصلات', value: 'transportation' },
                  { title: 'أخرى', value: 'other' },
                ]"
                item-title="title" item-value="value"
                label="صنف المصروف *" density="comfortable"
                hint="تحديد دقيق: رسوم، مواصلات، أو أخرى" persistent-hint
              />
            </VCol>
            <VCol cols="12" sm="6">
              <AppTextField v-model="expenseForm.amount" label="المبلغ *" type="number" step="0.01" min="0" />
            </VCol>
            <VCol cols="12" sm="6">
              <AppDateTimePicker v-model="expenseForm.expense_date" label="التاريخ *" />
            </VCol>
            <VCol cols="12">
              <AppTextField v-model="expenseForm.description" label="الوصف *" placeholder="مثال: رسوم استشارة، مواصلات، إلخ" />
            </VCol>
            <VCol cols="12" md="6">
              <AppSelect
                v-model="expenseForm.account_id"
                :items="(accounts ?? []).map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))"
                label="حساب المصروف (اختياري)"
                clearable
                :error-messages="expenseForm.errors.account_id"
                @update:model-value="expenseForm.analysis_id = null"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AccountAnalysisSelect
                v-model="expenseForm.analysis_id"
                :account-id="expenseForm.account_id"
                :analyses="analyses"
                :error-messages="expenseForm.errors.analysis_id"
              />
            </VCol>
            <VCol cols="12" md="6">
              <PaymentMethodSelect v-model="expenseForm.payment_method" label="طريقة الدفع *" :error-messages="expenseForm.errors.payment_method" />
            </VCol>
            <VCol cols="12">
              <AppTextarea v-model="expenseForm.notes" label="ملاحظات" rows="2" />
            </VCol>
            <VCol cols="12">
              <AppSelect
                v-model="expenseForm.cost_center_id"
                :items="(costCenters ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
                label="مركز التكلفة (اختياري، الافتراضي مركز العهدة)"
                clearable
              />
            </VCol>
            <VCol cols="12">
              <VFileInput
                v-model="expenseForm.documents"
                label="مرفقات مرتبطة بالصرف (اختياري)"
                multiple chips show-size
                accept="image/*,.pdf,.doc,.docx"
                hint="إرفاق فواتير، صور إيصالات، أو PDF يدعم المراجعة المحاسبية لاحقاً." persistent-hint
              />
            </VCol>
          </VRow>

          <!-- ─── Government Invoice Toggle ─── -->
          <VDivider class="my-4" />

          <div class="gov-invoice-toggle-row d-flex align-center gap-3 pa-3 rounded-lg mb-2">
            <VSwitch
              v-model="expenseForm.create_gov_invoice"
              color="warning"
              hide-details
              density="compact"
            />
            <div>
              <div class="font-weight-bold text-body-2">
                <VIcon icon="tabler-building-bank" size="16" color="warning" class="me-1" />
                إنشاء فاتورة حكومية مرتبطة
              </div>
              <div class="text-caption text-medium-emphasis">
                سيظهر هذا الصرف في قسم الفواتير الحكومية مع بيانات الموظف والعهدة
              </div>
            </div>
          </div>

          <!-- ─── Government Invoice Form (conditional) ─── -->
          <VExpandTransition>
            <div v-if="expenseForm.create_gov_invoice" class="gov-invoice-section mt-2">
              <VAlert type="warning" variant="tonal" density="compact" rounded="lg" class="mb-4" icon="tabler-building-bank">
                <div class="text-body-2 font-weight-bold mb-1">تفاصيل الفاتورة الحكومية</div>
                <div class="text-caption">ستُنشأ فاتورة حكومية تلقائياً مرتبطة بهذا الصرف والعهدة والموظف.</div>
              </VAlert>

              <VRow>
                <VCol cols="12" sm="6">
                  <AppTextField
                    v-model="expenseForm.gov_entity"
                    label="الجهة الحكومية *"
                    placeholder="مثال: مصلحة الضرائب، الشهر العقاري..."
                    prepend-inner-icon="tabler-building-bank"
                  />
                </VCol>
                <VCol cols="12" sm="6">
                  <AppTextField
                    v-model="expenseForm.gov_invoice_number"
                    label="رقم الفاتورة"
                    placeholder="يُولَّد تلقائياً إذا تُرك فارغاً"
                  />
                </VCol>
                <VCol cols="12" sm="4">
                  <AppDateTimePicker v-model="expenseForm.gov_invoice_date" label="تاريخ الفاتورة" />
                </VCol>
                <VCol cols="12" sm="4">
                  <AppDateTimePicker v-model="expenseForm.gov_due_date" label="تاريخ الاستحقاق" />
                </VCol>
                <VCol cols="12" sm="4">
                  <AppTextField
                    v-model.number="expenseForm.gov_tax_rate"
                    label="نسبة الضريبة %"
                    type="number" min="0" max="100"
                    suffix="%"
                  />
                </VCol>
                <VCol cols="12" sm="6">
                  <AppTextField v-model="expenseForm.gov_currency" label="العملة" placeholder="EGP" />
                </VCol>
                <VCol cols="12" sm="6">
                  <AppSelect
                    v-model="expenseForm.gov_status"
                    :items="[
                      { title: 'مسودة', value: 'draft' },
                      { title: 'مقدمة', value: 'submitted' },
                    ]"
                    label="حالة الفاتورة"
                  />
                </VCol>
                <VCol cols="12">
                  <AppTextarea v-model="expenseForm.gov_description" label="وصف الفاتورة" rows="2" />
                </VCol>
              </VRow>

              <!-- Items Section -->
              <div class="d-flex align-center justify-space-between mb-3 mt-2">
                <div class="text-body-2 font-weight-bold">
                  <VIcon icon="tabler-list" size="16" class="me-1" />
                  أصناف الفاتورة
                  <span class="text-caption text-medium-emphasis ms-1">(اختياري — يُنشأ صنف تلقائي من المبلغ)</span>
                </div>
                <VBtn
                  size="x-small"
                  color="primary"
                  variant="tonal"
                  prepend-icon="tabler-plus"
                  @click="expenseForm.gov_items.push({ description: '', quantity: 1, rate: Number(expenseForm.amount) || 0, amount: Number(expenseForm.amount) || 0 })"
                >
                  إضافة صنف
                </VBtn>
              </div>

              <div v-if="expenseForm.gov_items.length" class="gov-items-table">
                <div class="gov-items-header d-flex gap-2 mb-2 px-1">
                  <span style="flex:2" class="text-caption font-weight-bold text-medium-emphasis">الوصف</span>
                  <span style="flex:1" class="text-caption font-weight-bold text-medium-emphasis text-center">الكمية</span>
                  <span style="flex:1" class="text-caption font-weight-bold text-medium-emphasis text-center">السعر</span>
                  <span style="flex:1" class="text-caption font-weight-bold text-medium-emphasis text-center">المبلغ</span>
                  <span style="width:32px" />
                </div>
                <div
                  v-for="(item, i) in expenseForm.gov_items"
                  :key="i"
                  class="gov-item-row d-flex align-center gap-2 mb-2"
                >
                  <AppTextField
                    v-model="item.description"
                    style="flex:2" density="compact" hide-details
                    placeholder="وصف الصنف"
                  />
                  <AppTextField
                    v-model.number="item.quantity"
                    style="flex:1" type="number" density="compact" hide-details min="0"
                    @update:model-value="() => { item.amount = (item.quantity || 0) * (item.rate || 0) }"
                  />
                  <AppTextField
                    v-model.number="item.rate"
                    style="flex:1" type="number" density="compact" hide-details min="0"
                    @update:model-value="() => { item.amount = (item.quantity || 0) * (item.rate || 0) }"
                  />
                  <div style="flex:1" class="text-caption text-center font-weight-bold">
                    {{ ((item.quantity || 0) * (item.rate || 0)).toFixed(2) }}
                  </div>
                  <VBtn icon size="x-small" variant="text" color="error" @click="expenseForm.gov_items.splice(i, 1)">
                    <VIcon icon="tabler-trash" size="14" />
                  </VBtn>
                </div>
              </div>

              <VCard v-if="!expenseForm.gov_items.length" class="gov-items-empty pa-3 mb-2" variant="tonal" rounded="lg">
                <div class="text-caption text-center text-medium-emphasis">
                  <VIcon icon="tabler-info-circle" size="14" class="me-1" />
                  سيُنشأ صنف واحد تلقائياً من بيانات المصروف (الوصف + المبلغ)
                </div>
              </VCard>
            </div>
          </VExpandTransition>
        </VCardText>

        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="text" @click="showAddExpenseDialog = false">إلغاء</VBtn>
          <VBtn
            color="primary"
            :prepend-icon="expenseForm.create_gov_invoice ? 'tabler-building-bank' : 'tabler-check'"
            @click="addExpense"
          >
            {{ expenseForm.create_gov_invoice ? 'حفظ + إنشاء فاتورة حكومية' : 'إضافة الصرف' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Edit Expense Dialog -->
    <VDialog v-model="showEditExpenseDialog" max-width="600" persistent>
      <VCard>
        <VCardTitle>تعديل المصروف</VCardTitle>
        <VCardText>
          <VRow>
            <VCol cols="12" sm="6">
              <VSelect
                v-model="editExpenseForm.type"
                :items="[
                  { title: 'رسوم', value: 'fees' },
                  { title: 'أتعاب / مصروفات', value: 'expenses' },
                ]"
                item-title="title"
                item-value="value"
                label="نوع الصرف *"
                density="comfortable"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <VSelect
                v-model="editExpenseForm.expense_category"
                :items="[
                  { title: 'رسوم', value: 'fees' },
                  { title: 'مواصلات', value: 'transportation' },
                  { title: 'أخرى', value: 'other' },
                ]"
                item-title="title"
                item-value="value"
                label="صنف المصروف *"
                density="comfortable"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <AppTextField v-model="editExpenseForm.amount" label="المبلغ *" type="number" step="0.01" min="0" />
            </VCol>
            <VCol cols="12" sm="6">
              <AppDateTimePicker v-model="editExpenseForm.expense_date" label="التاريخ *" />
            </VCol>
            <VCol cols="12">
              <AppTextField
                v-model="editExpenseForm.description"
                label="الوصف *"
                placeholder="مثال: رسوم استشارة، مواصلات، إلخ"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppSelect
                v-model="editExpenseForm.account_id"
                :items="(accounts ?? []).map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))"
                label="حساب المصروف (اختياري)"
                clearable
                :error-messages="editExpenseForm.errors.account_id"
                @update:model-value="editExpenseForm.analysis_id = null"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AccountAnalysisSelect
                v-model="editExpenseForm.analysis_id"
                :account-id="editExpenseForm.account_id"
                :analyses="analyses"
                :error-messages="editExpenseForm.errors.analysis_id"
              />
            </VCol>
            <VCol cols="12" md="6">
              <PaymentMethodSelect v-model="editExpenseForm.payment_method" label="طريقة الدفع *" :error-messages="editExpenseForm.errors.payment_method" />
            </VCol>
            <VCol cols="12">
              <AppSelect
                v-model="editExpenseForm.cost_center_id"
                :items="(costCenters ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
                label="مركز التكلفة (اختياري، الافتراضي مركز العهدة)"
                clearable
                :error-messages="editExpenseForm.errors.cost_center_id"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea v-model="editExpenseForm.notes" label="ملاحظات" rows="2" />
            </VCol>
          </VRow>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="showEditExpenseDialog = false">
            إلغاء
          </VBtn>
          <VBtn color="primary" @click="updateExpense">
            تحديث
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Rejection Dialog -->
    <VDialog v-model="showRejectDialog" max-width="520" scrollable>
      <VCard class="custody-reject-dialog-card">
        <VCardTitle class="custody-reject-dialog-title d-flex align-center gap-2 flex-wrap">
          <VIcon icon="tabler-hand-stop" class="custody-reject-dialog-title-icon" />
          <span>رفض العهدة</span>
        </VCardTitle>
        <VCardText>
          <p class="text-body-2 custody-reject-dialog-hint mb-4">
            <template v-if="custody.status === 'pending_accountant_approval'">
              سجّل سبباً واضحاً؛ ستُرفض العهدة في مرحلة المحاسب ولا يمكن صرفها بعدها.
            </template>
            <template v-else>
              سجّل سبباً واضحاً؛ ستُرفض العهدة بعد موافقة المحاسب ولن تُعتمد للصرف.
            </template>
          </p>
          <AppTextarea
            v-model="rejectForm.rejection_reason"
            label="سبب الرفض *"
            rows="4"
            placeholder="مثال: بيانات ناقصة، مبلغ غير مناسب، إلخ."
          />
        </VCardText>
        <VCardActions class="custody-reject-dialog-actions">
          <VSpacer />
          <VBtn variant="text" type="button" class="custody-reject-dialog-cancel" @click="showRejectDialog = false; rejectForm.rejection_reason = ''">
            إلغاء
          </VBtn>
          <VBtn
            color="error"
            variant="flat"
            type="button"
            :loading="rejectForm.processing"
            @click="custody.status === 'pending_accountant_approval' ? rejectAccountant() : rejectAdmin()"
          >
            تأكيد رفض العهدة
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Renew Custody Dialog -->
    <VDialog v-model="showRenewDialog" max-width="500" persistent>
      <VCard>
        <VCardTitle>تجديد العهدة وزيادة المبلغ</VCardTitle>
        <VCardText>
          <p class="text-body-2 text-medium-emphasis mb-4">
            يُسجَّل التجديد في السجل. إن أدخلت مبلغاً مضافاً يُضاف إلى <strong>مبلغ العهدة</strong> فيزداد السقف المتاح للصرف (ويتحدّث المتبقي تلقائياً). يمكن ترك المبلغ فارغاً لتسجيل تجديد إداري فقط.
          </p>
          <VRow>
            <VCol cols="12">
              <AppTextField
                v-model="renewForm.amount_added"
                label="المبلغ المضاف للعهدة (اختياري)"
                type="number"
                step="0.01"
                min="0"
                placeholder="0"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea v-model="renewForm.notes" label="ملاحظات" rows="3" />
            </VCol>
          </VRow>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" type="button" @click="showRenewDialog = false">
            إلغاء
          </VBtn>
          <VBtn color="primary" type="button" :loading="renewForm.processing" :disabled="renewForm.processing" @click="submitRenew">
            تأكيد التجديد
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Settle Custody Dialog (تسوية العهدة) -->
    <VDialog v-model="showSettleDialog" max-width="520" persistent>
      <VCard>
        <VCardTitle class="d-flex align-center gap-2">
          <VIcon icon="tabler-checks" />
          تسوية العهدة
        </VCardTitle>
        <VCardText>
          <p class="text-body-2 text-medium-emphasis mb-3">
            العهدة مغلقة. يمكنك إتمام التسوية وتسجيل ملاحظات (اختياري). تتطلب التسوية موافقة المحاسب وموافقة المدير/الأدمن.
          </p>
          <div class="settle-details mb-4 pa-3 rounded-lg bg-surface-variant">
            <div class="text-subtitle-2 font-weight-bold mb-2">
              تفاصيل التسوية
            </div>
            <div class="d-flex flex-column gap-1 text-body-2">
              <div class="d-flex justify-space-between">
                <span class="text-medium-emphasis">مبلغ العهدة:</span>
                <span class="font-weight-medium">{{ formatCurrency(custody.amount) }}</span>
              </div>
              <div class="d-flex justify-space-between">
                <span class="text-medium-emphasis">إجمالي المصروفات:</span>
                <span class="font-weight-medium">{{ formatCurrency(custody.total_expenses) }}</span>
              </div>
              <div class="d-flex justify-space-between">
                <span class="text-medium-emphasis">المتبقي:</span>
                <span class="font-weight-medium">{{ formatCurrency(custody.remaining_amount) }}</span>
              </div>
            </div>
          </div>
          <AppTextarea
            v-model="settleForm.settlement_notes"
            label="ملاحظات التسوية"
            placeholder="أدخل أي ملاحظات خاصة بالتسوية (اختياري)"
            rows="3"
            :error-messages="settleForm.errors.settlement_notes"
          />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="showSettleDialog = false">
            إلغاء
          </VBtn>
          <VBtn color="success" :loading="settleForm.processing" @click="submitSettle">
            تسوية
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style lang="scss" scoped>
.custody-show-page {
  position: relative;
  min-height: 100vh;
  padding: var(--app-page-padding-xs, 12px);
  color: rgb(var(--v-theme-on-background));
  background: transparent;
  @media (min-width: 600px) { padding: var(--app-page-padding-sm, 16px); }
  @media (min-width: 960px) { padding: var(--app-page-padding-md, 20px); }
  @media (min-width: 1280px) { padding: 24px; }
}

.page-container {
  position: relative;
  z-index: 1;
  max-width: 1200px;
  margin: 0 auto;
  display: flex;
  flex-direction: column;
  gap: 1rem;
  @media (min-width: 600px) { gap: 1.25rem; }
  @media (min-width: 960px) { gap: 24px; }
}

.status-chip {
  border-radius: 999px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.status-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: currentColor;
}

.code-pill {
  padding: 4px 10px;
  border-radius: 999px;
  font-weight: 600;
  background: rgba(var(--v-theme-primary), 0.15);
  color: rgb(var(--v-theme-primary));
}

.custody-show-page :deep(.custody-show-app-header .custody-show-code-pill) {
  background: rgba(255, 255, 255, 0.2);
  color: rgba(255, 255, 255, 0.95);
  border: 1px solid rgba(255, 255, 255, 0.35);
}

.custody-show-page :deep(.custody-show-app-header .custody-show-header-btn.icon-btn) {
  background: rgba(255, 255, 255, 0.16) !important;
  color: #fff !important;
  border: 1px solid rgba(255, 255, 255, 0.28) !important;
}

.header-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: center;
  @media (min-width: 600px) { justify-content: flex-end; }
  @media (max-width: 599px) {
    width: 100%;
    .primary-cta, .custody-reject-header-btn, .custody-overflow-menu-btn, .icon-btn {
      flex: 1;
      min-width: 0;
      min-height: 44px;
    }
  }
}

.icon-btn {
  border-radius: 12px;
}

.primary-cta {
  border-radius: 14px;
  font-weight: 600;
  box-shadow: 0 12px 30px rgba(var(--v-theme-primary), 0.35);
}

.custody-overflow-menu-btn {
  border-radius: 14px;
}

/* زر الرفض: واضح على خلفية الرأس المتدرجة + متناسق مع ألوان الخطأ في الفاتح/الداكن */
.custody-show-page :deep(.custody-show-app-header .custody-reject-header-btn) {
  border-radius: 14px;
  font-weight: 700;
  letter-spacing: 0.01em;
  box-shadow: 0 6px 20px rgba(0, 0, 0, 0.22);
}

.custody-show-page :deep(.custody-show-app-header .custody-overflow-menu-btn) {
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.2) !important;
  color: rgba(255, 255, 255, 0.98) !important;
  border: 1px solid rgba(255, 255, 255, 0.45) !important;
}

.custody-reject-dialog-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.custody-reject-dialog-title {
  color: rgb(var(--v-theme-on-surface));
  font-weight: 700;
}

.custody-reject-dialog-title-icon {
  color: rgb(var(--v-theme-error));
}

.custody-reject-dialog-hint {
  color: rgba(var(--v-theme-on-surface), 0.72);
}

.custody-reject-dialog-actions {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding: 12px 16px;
}

.custody-reject-dialog-cancel {
  color: rgb(var(--v-theme-on-surface)) !important;
}

.custody-overflow-menu-list {
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
}

.debt-alert {
  border-radius: 12px;
  @media (max-width: 599px) {
    .d-flex.justify-space-between { flex-direction: column; gap: 0.75rem; align-items: stretch; }
  }
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 10px;
  @media (min-width: 480px) {
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 12px;
  }
  @media (min-width: 600px) {
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
  }
  @media (min-width: 960px) {
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
  }
}

.stat-card {
  padding: 12px;
  border-radius: 14px;
  border: 1px solid rgba(var(--v-border-color), 0.3);
  background: rgba(var(--v-theme-surface), 0.7);
  backdrop-filter: blur(12px);
  box-shadow: 0 6px 16px rgba(15, 23, 42, 0.1);
  transition: transform 0.2s ease;
  @media (min-width: 600px) {
    padding: 18px;
    border-radius: 20px;
    box-shadow: 0 14px 28px rgba(15, 23, 42, 0.18);
  }
}

.stat-card:hover {
  transform: translateY(-4px);
}

.stat-card--primary {
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.9), rgba(var(--v-theme-primary), 0.6));
  color: rgb(var(--v-theme-on-primary));
  border-color: rgba(var(--v-theme-primary), 0.4);
}

.stat-card--remaining {
  border-color: rgba(var(--v-theme-warning), 0.4);
  color: rgb(var(--v-theme-warning));
}

.stat-card--operating {
  border-color: rgba(var(--v-theme-error), 0.2);
}

.stat-card--info {
  border-color: rgba(var(--v-theme-info), 0.3);
}

.stat-card--company {
  border-color: rgba(var(--v-theme-success), 0.4);
  background: linear-gradient(135deg, rgba(var(--v-theme-success), 0.1), rgba(var(--v-theme-success), 0.05));
}

.stat-card--client-total {
  border-color: rgba(var(--v-theme-primary), 0.4);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.1), rgba(var(--v-theme-primary), 0.05));
}

.stat-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
}

.stat-title {
  font-size: 13px;
  color: inherit;
  opacity: 0.8;
}

.stat-icon {
  width: 36px;
  height: 36px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.15);
}

.stat-card--primary .stat-title {
  color: rgb(var(--v-theme-on-primary));
  opacity: 0.9;
}

.stat-value {
  font-size: 1rem;
  font-weight: 700;
  letter-spacing: 0.2px;
  @media (min-width: 480px) { font-size: 1.15rem; }
  @media (min-width: 600px) { font-size: 22px; }
}

.info-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1rem;
  @media (min-width: 600px) {
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 20px;
  }
  @media (min-width: 960px) {
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  }
}

.info-card {
  background: rgba(var(--v-theme-surface), 0.85);
  border-radius: 16px;
  padding: 16px;
  border: 1px solid rgba(var(--v-border-color), 0.3);
  backdrop-filter: blur(14px);
  @media (min-width: 600px) {
    border-radius: 24px;
    padding: 20px;
  }
}

.info-card--main {
  @media (min-width: 960px) { grid-column: span 2; }
}

.card-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 16px;
  font-weight: 700;
  margin-bottom: 16px;
}

.projects-list {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-inline: -4px;
  padding-inline: 4px;
}

.projects-list :deep(table) {
  min-width: 420px;
}

.empty-projects {
  padding: 16px;
}

.info-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.info-item {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.info-item--full {
  grid-column: 1 / -1;
}

.info-label {
  font-size: 12px;
  color: rgba(var(--v-theme-on-surface), 0.6);
}

.info-value {
  font-size: 15px;
  font-weight: 600;
}

.info-purpose-text {
  margin: 8px 0 0;
  font-size: 14px;
  color: rgba(var(--v-theme-on-surface), 0.85);
}

.approvals-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.approval-item {
  display: flex;
  gap: 12px;
  background: rgba(var(--v-theme-background), 0.4);
  border-radius: 16px;
  padding: 12px;
  border: 1px solid transparent;
}

.approval-item.is-approved {
  border-color: rgba(var(--v-theme-success), 0.35);
}

.approval-item.is-pending {
  border-color: rgba(var(--v-theme-warning), 0.35);
}

.approval-icon {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-success), 0.2);
  color: rgb(var(--v-theme-success));
}

.approval-item.is-pending .approval-icon {
  background: rgba(var(--v-theme-warning), 0.2);
  color: rgb(var(--v-theme-warning));
}

.approval-role {
  font-size: 13px;
  font-weight: 700;
}

.approval-name {
  font-size: 14px;
  color: rgba(var(--v-theme-on-surface), 0.85);
}

.approval-date {
  font-size: 12px;
  color: rgba(var(--v-theme-on-surface), 0.6);
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 4px;
}

.approval-connector {
  width: 2px;
  height: 16px;
  margin-right: 20px;
  border-right: 2px dashed rgba(var(--v-border-color), 0.5);
}

.table-card {
  background: rgba(var(--v-theme-surface), 0.9);
  border-radius: 16px;
  border: 1px solid rgba(var(--v-border-color), 0.3);
  overflow: hidden;
  backdrop-filter: blur(12px);
  @media (min-width: 600px) { border-radius: 24px; }
}

.custody-show-page .table-wrapper {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-inline: -4px;
  padding-inline: 4px;
}

.custody-show-page .table-wrapper :deep(table) {
  min-width: 720px;
  @media (max-width: 599px) { min-width: 600px; }
}

.table-card-header {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  padding: 18px 20px;
  border-bottom: 1px solid rgba(var(--v-border-color), 0.25);
}

.table-card-header h3 {
  margin: 0;
  font-size: 16px;
  font-weight: 700;
}

.table-tabs {
  display: flex;
  gap: 8px;
}

.table-tab {
  border: 1px solid transparent;
  background: transparent;
  color: rgba(var(--v-theme-on-surface), 0.65);
  padding: 8px 14px;
  border-radius: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}

.table-tab.is-active {
  background: rgba(var(--v-theme-primary), 0.25);
  color: rgb(var(--v-theme-primary));
  border-color: rgba(var(--v-theme-primary), 0.3);
  box-shadow: 0 10px 24px rgba(var(--v-theme-primary), 0.25);
}

.table-wrapper :deep(table) {
  width: 100%;
}

.table-wrapper :deep(thead tr) {
  background: rgba(var(--v-theme-background), 0.35);
}

.table-wrapper :deep(thead th) {
  font-size: 12px;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.65);
}

.table-wrapper :deep(tbody tr) {
  transition: background 0.2s ease;
}

.table-wrapper :deep(tbody tr:hover) {
  background: rgba(var(--v-theme-primary), 0.06);
}

.amount-cell {
  font-weight: 700;
  color: rgb(var(--v-theme-on-surface));
}

.row-action-btn {
  opacity: 0.6;
}

.table-wrapper :deep(tbody tr:hover) .row-action-btn {
  opacity: 1;
}

.actions-cell .row-action-btn {
  border-radius: 8px;
}

.table-footer {
  padding: 12px 20px;
  font-size: 12px;
  color: rgba(var(--v-theme-on-surface), 0.55);
  border-top: 1px solid rgba(var(--v-border-color), 0.2);
  text-align: center;
}

.docs-wrapper {
  padding: 16px 20px 24px;
}

.docs-list {
  background: rgba(var(--v-theme-background), 0.25);
  border-radius: 16px;
  padding: 8px;
}

.empty-state {
  padding: 24px;
  text-align: center;
  color: rgba(var(--v-theme-on-surface), 0.55);
  background: rgba(var(--v-theme-background), 0.25);
  border-radius: 16px;
}

@media (max-width: 1024px) {
  .info-card--main {
    grid-column: span 1;
  }
}

// ── Government Invoice in Expense Dialog ───────────────────────────
.gov-invoice-toggle-row {
  background: rgba(var(--v-theme-warning), 0.06);
  border: 1px solid rgba(var(--v-theme-warning), 0.2);
}

.gov-invoice-section {
  border: 1px solid rgba(var(--v-theme-warning), 0.25);
  border-radius: 12px;
  padding: 16px;
  background: rgba(var(--v-theme-warning), 0.03);
}

.gov-items-table {
  background: rgba(var(--v-theme-surface-variant), 0.1);
  border-radius: 8px;
  padding: 8px;
  border: 1px solid rgba(var(--v-border-color), 0.12);
}

.gov-items-empty {
  border: 1px dashed rgba(var(--v-border-color), 0.25) !important;
}
</style>
