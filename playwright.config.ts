import { defineConfig } from '@playwright/test'

const baseURL = 'http://127.0.0.1:18962'

export default defineConfig({
  testDir: './tests/browser',
  outputDir: './tmp/playwright',
  workers: 1,
  use: {
    baseURL,
    browserName: 'chromium',
    channel: process.env.FLASHBOARD_BROWSER_CHANNEL,
  },
  webServer: {
    command: 'bash tests/browser/serve.sh',
    stderr: process.env.CI ? 'pipe' : 'ignore',
    url: baseURL + '/admin/resources/orders',
    gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
    timeout: 15000,
  },
})
