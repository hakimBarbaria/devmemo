# Dev Memo

A small community platform for developers: share memos (bug fixes, tips, ideas, snippets), like them and comment on them. Built with native PHP, SQLite, Tailwind CSS and Flowbite, as a DevOps project covering tests, Docker, CI/CD, security scans and Kubernetes.

## Features

- Memo CRUD with validation (HTTP 422 on invalid input)
- Likes and comments, filter by type (`bug-fix`, `tip`, `idea`, `snippet`)
- HTML pages (`.phtml` views) and a JSON API under `/api`
- `/health` endpoint that checks the database

## Project structure

```
public/index.php   front controller and router
src/               database, memo logic, API and web handlers
views/             .phtml pages and reusable partials
tests/             PHPUnit tests
k8s/               Kubernetes manifests
.github/workflows/ CI/CD pipeline
Dockerfile, docker-compose.yml
```

## Prerequisites

- PHP 8.3 with `pdo_sqlite` and `mbstring`
- Composer (for tests)
- Docker Desktop (for the container steps)
- kubectl and kind (for the Kubernetes steps)

## Run locally

```bash
php -S localhost:8000 -t public public/index.php
```

Open http://localhost:8000. The SQLite file is created automatically in `data/`.
To store it elsewhere, set `DB_PATH` (for example `DB_PATH=/tmp/app.sqlite`).

## Run the tests

```bash
composer install
vendor/bin/phpunit
```

On Windows PowerShell: `vendor\bin\phpunit`.

## Run with Docker

```bash
docker compose up --build
```

Open http://localhost:8000. Data is kept in the named volume `memo-data`, so it survives `docker compose down` (use `down -v` to delete it).

Or use the published image:

```bash
docker run -p 8000:8000 hakimbarbaria/devmemo:latest
```

## Run on Kubernetes (kind)

```bash
kind create cluster --name devmemo
kubectl apply -f k8s/
kubectl rollout status deployment/devmemo
kubectl get pods,svc,pvc
kubectl port-forward svc/devmemo 8000:80
```

Open http://localhost:8000.

The deployment runs **1 replica** on purpose: SQLite is a single file on a `ReadWriteOnce` volume, so several pods cannot safely share it. Using several replicas requires a real database in its own pod.

## API examples

```bash
# health
curl http://localhost:8000/health

# create a memo
curl -X POST http://localhost:8000/api/memos \
  -H "Content-Type: application/json" \
  -d '{"title":"Fix CORS","content":"Add the header","type":"tip","author":"hakim"}'

# list (optional filter by type)
curl "http://localhost:8000/api/memos?type=tip"

# read, update, delete, like
curl http://localhost:8000/api/memos/1
curl -X PUT http://localhost:8000/api/memos/1 \
  -H "Content-Type: application/json" \
  -d '{"title":"Fix CORS v2","content":"Updated","type":"tip","author":"hakim"}'
curl -X POST http://localhost:8000/api/memos/1/like
curl -X DELETE http://localhost:8000/api/memos/1
```

| Method | Path | Description |
|---|---|---|
| GET | `/health` | Health check |
| GET | `/api/memos` | List memos (`?type=`) |
| POST | `/api/memos` | Create a memo (201, or 422 with errors) |
| GET | `/api/memos/{id}` | Memo with its comments |
| PUT | `/api/memos/{id}` | Update a memo |
| DELETE | `/api/memos/{id}` | Delete a memo (204) |
| POST | `/api/memos/{id}/like` | Add a like |

On Windows PowerShell, use `curl.exe` and escape the quotes in the JSON body (`\"`).

## CI/CD

The pipeline in `.github/workflows/ci.yml` runs on pushes and pull requests to `feature/backend`:

1. **test**: PHPUnit
2. **sast**: Semgrep (report saved as the `sast-report` artifact)
3. **build-and-push**: builds the image and pushes `latest` and the commit SHA tag to Docker Hub
4. **deploy**: creates a kind cluster in the runner, applies `k8s/` with the new image and runs a smoke test
5. **dast**: scans the pushed image with OWASP ZAP (report saved as the `zap-report` artifact)

The last three jobs only run on a push, not on pull requests. Docker Hub credentials are stored in GitHub Secrets (`DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN`).

## Security

- SAST with Semgrep and DAST with OWASP ZAP run in the pipeline.
- The container runs as a non-root user.
- Known limitations: no authentication, no CSRF tokens, and Tailwind and Flowbite are loaded from a CDN, so a strict Content-Security-Policy is not possible yet.

## Observability

TODO: describe the `/metrics` endpoint, the JSON log format, the request ID and the dashboard once they are implemented.

## Known limitations

- SQLite means a single replica. A production setup would use MySQL or PostgreSQL.
- PHP's built-in server is for development. Production would use nginx with php-fpm.
