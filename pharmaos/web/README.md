# PharmaOS web

Staff web app for PharmaOS Core: sign-in, Command Centre, Demand, Forecasts.

```bash
npm ci
npm run dev        # http://127.0.0.1:5173, proxies /api to Core on :8001 (PHARMAOS_CORE_URL to change)
npm test           # vitest
npm run typecheck
npm run build
```

Design tokens come from `docs/DESIGN.md`. Every screen checks permissions from `/me`, but the API is the real gate.
