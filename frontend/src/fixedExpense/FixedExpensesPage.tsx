import * as React from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { type Household, useHouseholds } from '../household/householdApi'
import { useHouseholdName } from '../household/householdName'
import { errorMessage } from '../messages'
import { NotFoundPage } from '../pages/NotFoundPage'
import { Card } from '../ui/Card'
import { ConfirmDialog } from '../ui/ConfirmDialog'
import { Alert } from '../ui/Feedback'
import { QueryResult } from '../ui/QueryResult'
import { FixedExpenseForm, type FixedExpenseFormValues } from './FixedExpenseForm'
import { useCreateFixedExpense, useFixedExpenses, usePlanFixedExpenses } from './fixedExpenseApi'
import { FixedExpensesTable } from './FixedExpensesTable'

const EMPTY: FixedExpenseFormValues = { day: '', contractor: null, amount: '', description: '' }

// /household/:id/fixed-expense: the fixed expenses of one household, as the history of one account. Its name heads
// the page, with "Zaplanuj wydatki" beside it and links to the fixed expenses of the other households under it; then
// the form of a new fixed expense of this household and the list of its fixed expenses.
export function FixedExpensesPage() {
  const { t } = useTranslation()
  const { id = '' } = useParams()
  const households = useHouseholds()

  return (
    <QueryResult query={households} failure={t('app.households_load_failed')}>
      {(all) => {
        const household = all.find((candidate) => String(candidate.id) === id)

        // A new key for another household: its page starts afresh, without the form or the refusal of the last one.
        return household
          ? (
            <HouseholdFixedExpenses
              key={household.id}
              household={household}
              others={all.filter((other) => other !== household)}
            />
          )
          : <NotFoundPage />
      }}
    </QueryResult>
  )
}

function HouseholdFixedExpenses({ household, others }: { household: Household; others: Household[] }) {
  const { t } = useTranslation()
  const householdName = useHouseholdName()
  const navigate = useNavigate()
  const householdId = String(household.id)
  const fixedExpenses = useFixedExpenses(householdId)
  const create = useCreateFixedExpense(householdId)
  const plan = usePlanFixedExpenses(householdId)
  // A new key gives a new, empty form after every fixed expense added.
  const [formKey, setFormKey] = React.useState(0)
  const [confirmingPlan, setConfirmingPlan] = React.useState(false)

  function planNextMonth() {
    // Afterwards the history of the main account, with the new operations, as in the web app.
    plan.mutate(undefined, { onSuccess: (result) => { void navigate(`/account/${result.accountId}/operations`) } })
  }

  return (
    <div className="space-y-6">
      <Card
        title={t('fixed_expense.household_title', { household: householdName(household.name) })}
        aside={<PlanButton planning={plan.isPending} onClick={() => setConfirmingPlan(true)} />}
      >
        {others.length > 0 && (
          <nav aria-label={t('fixed_expense.other_households')} className="flex flex-wrap gap-4 text-sm">
            {others.map((other) => (
              <Link
                key={other.id}
                to={`/household/${other.id}/fixed-expense`}
                className="text-indigo-600 dark:text-indigo-400 hover:underline"
              >
                {householdName(other.name)}
              </Link>
            ))}
          </nav>
        )}
        {/* Why the API refused to plan, e.g. the household has no main account. */}
        {plan.isError && <Alert tone="warning">{errorMessage(plan.error, t('app.plan_failed'))}</Alert>}
      </Card>
      <Card title={t('fixed_expense.add_title')} heading="h2">
        <FixedExpenseForm
          key={formKey}
          initial={EMPTY}
          submitLabel={t('fixed_expense.add')}
          save={async (input) => {
            await create.mutateAsync(input)
            setFormKey((key) => key + 1)
          }}
        />
      </Card>
      <Card title={t('fixed_expense.list_title')} heading="h2">
        <QueryResult query={fixedExpenses} failure={t('app.fixed_expenses_load_failed')}>
          {(rows) => <FixedExpensesTable fixedExpenses={rows} />}
        </QueryResult>
      </Card>
      <ConfirmDialog
        open={confirmingPlan}
        message={t('fixed_expense.confirm_plan')}
        onConfirm={planNextMonth}
        onClose={() => setConfirmingPlan(false)}
        disabled={plan.isPending}
      />
    </div>
  )
}

function PlanButton({ planning, onClick }: { planning: boolean; onClick: () => void }) {
  const { t } = useTranslation()

  return (
    <button
      type="button"
      onClick={onClick}
      disabled={planning}
      className="cursor-pointer rounded-md border border-indigo-600 dark:border-indigo-400 px-3 py-1.5 text-sm
        font-medium text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950
        disabled:cursor-wait disabled:opacity-50"
    >
      {planning ? t('app.planning') : t('fixed_expense.plan_button')}
    </button>
  )
}
