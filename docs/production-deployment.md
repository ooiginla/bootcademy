# Production deployment

GitHub `main` is the single source of truth for Bootcademy application code. Make and test changes in `/Users/ooiginla/Sites/bootcademy`, then commit and push the approved release to `main`.

The production checkout is `/var/www/bootcademy` and is owned by `root`. With an authenticated SSH session, confirm the branch and working tree first. If the checkout contains unexplained changes, stop and preserve them before deploying.

Run the production server's deployment script as `root`:

```bash
cd /var/www/bootcademy
git status --short --branch
bash ./deploy-production.sh
```

The server-local script fetches and pulls the release, installs locked dependencies, builds frontend assets, runs migrations, refreshes Laravel caches, and restarts or reloads the application services.

After it finishes, verify the deployed revision matches the intended GitHub commit and smoke-test the application. The older `scripts/deploy-production-after-pull.sh` is kept as a reference for the previous hook-based workflow.
