/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    // The browser asks the front for /api; Vite passes it on to the backend, so no CORS is needed.
    proxy: {
      '/api': 'http://finance-nginx-dev',
    },
  },
  // npm test: the *.test.ts(x) files next to the code, in a browser simulated by jsdom.
  test: {
    environment: 'jsdom',
    setupFiles: ['src/test/setup.ts'],
    // At most 4 test files at once. By default there is one per CPU core: on a 16-core machine 15 simulated browsers
    // start together, and the slowest interface tests then miss their 5 s limit though nothing is wrong.
    maxWorkers: 4,
    // Each worker builds its simulated browser (jsdom) once and runs every test file in a fresh context of it, so the
    // files stay isolated but no longer pay for a new browser each: the whole run takes about a third of the time.
    pool: 'vmThreads',
    // A test may take 15 s, not 5 s: well over the 5 s that findBy… and waitFor wait (src/test/setup.ts), so on a slow
    // machine the test fails at the wait, which tells what was missing, not at its own limit.
    testTimeout: 15_000,
    // npm run coverage: which code the tests run, as a summary in the terminal and as coverage/index.html. Every source
    // file counts, also one that no test opens; the generated API types, the tests themselves and main.tsx do not
    // (it only starts the app in the browser; its rules live in modules with tests, e.g. queryClient.ts).
    coverage: {
      provider: 'v8',
      include: ['src/**/*.{ts,tsx}'],
      exclude: ['src/generated/**', 'src/test/**', 'src/**/*.test.{ts,tsx}', 'src/main.tsx'],
      reporter: ['text-summary', 'html'],
    },
  },
})
