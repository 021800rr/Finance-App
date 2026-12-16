import '@testing-library/jest-dom/vitest'
import { cleanup, configure } from '@testing-library/react'
import { afterEach } from 'vitest'
import '../i18n'

// What runs before the tests: the matchers of jest-dom (toBeInTheDocument, toHaveValue…), and the texts.

// findBy… and waitFor wait up to 5 s for what they look for, not 1 s: on a slow machine (a fresh clone, cold caches)
// a page may take longer than 1 s to show its data. A fast machine does not wait longer: the wait ends when it is
// found.
configure({ asyncUtilTimeout: 5000 })

// jsdom does not implement modal dialogs; the browser supplies focus trapping and the backdrop.
Object.defineProperties(HTMLDialogElement.prototype, {
  showModal: {
    configurable: true,
    value(this: HTMLDialogElement) { this.setAttribute('open', '') },
  },
  close: {
    configurable: true,
    value(this: HTMLDialogElement) { this.removeAttribute('open') },
  },
})

// Every test starts with an empty page.
afterEach(() => {
  cleanup()
})
