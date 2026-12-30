export interface AccountRow {
  id: number
  account_code: string
  account_name: string
  account_type: string
  parent_account_id: number | null
  branch_id: number | null
  effective_branch_id: number | null
  description: string | null
  opening_balance: number
  balance: number
  is_active: boolean
  accepts_costs: boolean
  activity_type: string
  activity_type_other: string | null
  cost_center_policy: string
  analysis_type: string
  statement_impact: string
}

/** رصيد عكس طبيعة الحساب (خزينة بالسالب مثلاً)؛ مجمع الإهلاك دائن بطبيعته. */
export const isOdd = (a: AccountRow, total: number) => total <= -0.005 && !/[إا]هلاك/.test(a.account_name)

/** أبناء كل حساب (0 = الرئيسية)، وإجماليه مع كل ما تحته. */
export function buildTree(accounts: AccountRow[]) {
  const byId = new Map(accounts.map(a => [a.id, a]))
  // حساب أبوه محذوف أو من نوع آخر يظهر كرئيسي بدل أن يختفي
  const parentOf = (a: AccountRow) => {
    const parent = byId.get(a.parent_account_id ?? 0)

    return parent?.account_type === a.account_type ? parent : undefined
  }
  const children = new Map<number, AccountRow[]>()
  for (const a of accounts) {
    const id = parentOf(a)?.id ?? 0
    children.set(id, [...(children.get(id) ?? []), a])
  }
  const totals = new Map<number, number>()
  const total = (a: AccountRow): number => {
    const sum = (children.get(a.id) ?? []).reduce((s, kid) => s + total(kid), a.balance)
    totals.set(a.id, sum)

    return sum
  }
  children.get(0)?.forEach(total)

  return { byId, parentOf, children, totals }
}
