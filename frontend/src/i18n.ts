import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import plMessages from './locales/pl/messages.json'
import plValidators from './locales/pl/validators.json'

// The app speaks Polish only. The texts are found by their keys, in two domains: "messages" and "validators", whose
// keys are the API's error codes.
void i18n
  .use(initReactI18next)
  .init({
    resources: { pl: { messages: plMessages, validators: plValidators } },
    lng: 'pl',
    ns: ['messages', 'validators'],
    defaultNS: 'messages',
    // React escapes what it shows anyway.
    interpolation: { escapeValue: false },
    initAsync: false,
  })

export default i18n
