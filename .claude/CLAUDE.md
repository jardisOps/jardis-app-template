# Working in this project

This project was set up from jardis-app-template; tag and commit stand in
`.jardis/template.json`. One project is one domain.

- Runtime (services, `.env`, secrets, make targets, worker, database): skill
  `devops-app-template`; without Jardis, `README.md`.
- Places for hand code in `src/`: skill `generated-code-extend` section 10.
  `src/{Domain}/{BC}/Model/` is overwritten on every build.
- Yours, never generated: `public/index.php`, `bin/console`,
  `src/App/BuildHttpApp.php`, `src/App/Console/`, `src/App/FindEventRouter.php`,
  `support/`. `src/App/bootstrap.php` is written once, then yours.
- One configuration file, `.env` in the project root. Never create `.env.local`
  or `.env.{APP_ENV}`: the kernel would load it, make and compose would not.
- Switch services in `.env`, never in `support/docker-compose.yml`; no
  `env_file: ../.env` on a service, it would hand every password to every container.
- No `Dockerfile` here: the images come from `headgent/phpcli` and `headgent/phpfpm`.

Jardis places its skills when it starts (`jardis ui` or `jardis mcp`).
