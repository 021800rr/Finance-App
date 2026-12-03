import { useTranslation } from 'react-i18next'
import { useNavigate, useParams } from 'react-router'
import { type Household, useHouseholds } from '../household/householdApi'
import { Card } from '../ui/Card'
import { formAmount } from '../ui/form'
import { QueryResult } from '../ui/QueryResult'
import { FixedExpenseForm } from './FixedExpenseForm'
import { type FixedExpense, type FixedExpenseChanges, useFixedExpense, useUpdateFixedExpense } from './fixedExpenseApi'

// /fixed-expense/:id/edit: the same form with the values of one fixed expense and its household, which moves it to
// another one; back to the list of its household after a save.
export function EditFixedExpensePage() {
  const { t } = useTranslation()
  const { id = '' } = useParams()
  const fixedExpense = useFixedExpense(id)
  const households = useHouseholds()

  return (
    <QueryResult query={fixedExpense} failure={t('app.fixed_expense_load_failed')} notFound fresh>
      {(found) => (
        <QueryResult query={households} failure={t('app.households_load_failed')}>
          {(all) => <EditForm fixedExpense={found} households={all} />}
        </QueryResult>
      )}
    </QueryResult>
  )
}

function EditForm({ fixedExpense, households }: { fixedExpense: FixedExpense; households: Household[] }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const update = useUpdateFixedExpense(fixedExpense.id)
  const listOf = (householdId: number) => `/household/${householdId}/fixed-expense`

  return (
    <Card title={t('fixed_expense.edit_title')}>
      <FixedExpenseForm
        initial={{
          householdId: fixedExpense.householdId,
          day: String(fixedExpense.day),
          contractor: { id: fixedExpense.contractorId, name: fixedExpense.contractorName },
          amount: formAmount(fixedExpense.amount),
          description: fixedExpense.description ?? '',
        }}
        households={households}
        save={async (input) => {
          // The contractor and the household go along only when they change (PATCH /api/fixed_expenses/{id}).
          const { contractorId, householdId = fixedExpense.householdId, ...rest } = input
          const changes: FixedExpenseChanges = {
            ...rest,
            ...(contractorId === undefined || contractorId === fixedExpense.contractorId ? {} : { contractorId }),
            ...(householdId === fixedExpense.householdId ? {} : { householdId }),
          }
          await update.mutateAsync(changes)
          // The list of the household it belongs to now.
          await navigate(listOf(householdId))
        }}
        // As in the web app: back to the list.
        onCancel={() => { void navigate(listOf(fixedExpense.householdId)) }}
      />
    </Card>
  )
}
