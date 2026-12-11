# Testgen — Black-Box Test Automation Platform

Course project for Software Testing (ISTQB), Faculty of Sciences of Sfax.

## Quick Start (Docker Compose)

```bash
cp .env.example .env
docker compose up -d
```

Services (ports configurable via `.env`):
- **PostgreSQL** — `localhost:${DB_PORT:-5432}`
- **Backend (Laravel)** — `localhost:${BACKEND_PORT:-8000}`
- **Frontend (Angular)** — `localhost:${FRONTEND_PORT:-4200}`
- **AI Service** — `localhost:${AI_SERVICE_PORT:-8001}`

## Manual Commands

```bash
# Start all services
docker compose up -d

# Stop all services
docker compose down

# View logs
docker compose logs -f

# Backend setup (first run)
docker compose exec backend composer install
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan migrate --force
docker compose exec backend php artisan db:seed --force

# Run backend tests
docker compose exec backend php artisan test

# Frontend setup (first run)
docker compose exec frontend npm install
```

## Guardrails

- Black-box test design only — derive from requirements, not source code
- Never commit secrets — use `.env`
- Canonical schema: `contracts/test_case.schema.json`
