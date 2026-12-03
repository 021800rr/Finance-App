import { useTranslation } from 'react-i18next'

// The name of a household on the screen, everywhere it appears: its translation home.<name> when it has one (the
// household "Matka" of the database is "Mama", "Mom"), its name from the database otherwise.
export function useHouseholdName(): (name: string) => string {
  const { t } = useTranslation()

  return (name) => t(`home.${name}`, { defaultValue: name })
}
