# Frontend (Angular 22)

UI for the Forest Cover Type platform: results, catalog, records, prediction form, login/register, submissions.
See the root [README](../README.md) for the full guide.

```powershell
npm ci
npx ng serve                  # http://localhost:4200, calls the PHP API on http://localhost:8080 (public/config.json)
npx ng lint
npx ng test --watch=false
npx ng build                  # dist/frontend/browser, served by Nginx in Docker
```
