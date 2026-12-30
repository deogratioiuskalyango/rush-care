// Runs against a dev server that is already up (php artisan serve) with the demo seed loaded.
// The counter dev user's password comes from the project's .env (RUSH_CARE_DEV_PASSWORD), never from this file.
import { defineConfig, devices } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';

const env = Object.fromEntries(
  readFileSync(new URL('../../../../../.env', import.meta.url), 'utf8').split('\n')
    .filter((l) => /^RUSH_CARE_DEV_[A-Z_]+=/.test(l)).map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).replace(/^"|"$/g, '')]; }),
);
process.env.RC_USER ??= env.RUSH_CARE_DEV_EMAIL ?? 'counter.dev@rushcare.test';
process.env.RC_PASSWORD ??= env.RUSH_CARE_DEV_PASSWORD ?? '';

export default defineConfig({
  testDir: '.',
  timeout: 60_000,
  workers: 1,
  use: { baseURL: process.env.RC_BASE_URL ?? 'http://127.0.0.1:8000', ...devices['Pixel 5'], viewport: { width: 390, height: 844 },
    // A system Chromium avoids a browser download; otherwise run `npx playwright install chromium`.
    launchOptions: { executablePath: process.env.RC_CHROMIUM ?? (existsSync('/usr/bin/chromium') ? '/usr/bin/chromium' : undefined) } },
});
