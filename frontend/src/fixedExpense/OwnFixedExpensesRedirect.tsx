import { useTranslation } from 'react-i18next'
import { Navigate } from 'react-router'
import { useHouseholds } from '../household/householdApi'
import { NotFoundPage } from '../pages/NotFoundPage'
import { QueryResult } from '../ui/QueryResult'

// /fixed-expense, the address of "Opłaty stałe" in the menu: the fixed expenses of the household with our own money.
export function OwnFixedExpensesRedirect() {
  const { t } = useTranslation()
  const households = useHouseholds()

  return (
    <QueryResult query={households} failure={t('app.households_load_failed')}>
      {(all) => {
        const own = all.find((household) => household.isOwnFunds)

        return own ? <Navigate to={`/household/${own.id}/fixed-expense`} replace /> : <NotFoundPage />
      }}
    </QueryResult>
  )
}
