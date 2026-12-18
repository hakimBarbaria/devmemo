# Dev Memo

Dev Memo est une petite plateforme pour les développeurs. On peut partager des mémos (correction de bug, astuce, idée, bout de code), les aimer et les commenter.

Le projet est fait en PHP natif, avec SQLite, Tailwind CSS et Flowbite. C'est un projet DevOps : tests, Docker, CI/CD, scans de sécurité, Kubernetes et observabilité.

## Fonctionnalités

- Créer, lire, modifier et supprimer un mémo (avec validation des données : erreur 422 si les données sont fausses)
- Likes et commentaires
- Filtre par type : `bug-fix`, `tip`, `idea`, `snippet`
- Pages HTML (vues `.phtml`) et API JSON sous `/api`
- Route `/health` qui vérifie la base de données
- Route `/metrics` pour les métriques (format Prometheus)
- Logs en JSON et identifiant de trace pour chaque requête

## Structure du projet

```
public/index.php      point d'entrée et routeur
src/                  base de données, logique des mémos, API, pages web, observabilité
views/                pages .phtml et petits morceaux réutilisables (partials)
tests/                tests PHPUnit
k8s/                  fichiers Kubernetes
monitoring/           configuration de Prometheus et Grafana
.github/workflows/    pipeline CI/CD
Dockerfile, docker-compose.yml
```

## Ce qu'il faut installer

- PHP 8.3 avec les extensions `pdo_sqlite` et `mbstring`
- Composer (pour les tests)
- Docker Desktop (pour Docker et Docker Compose)
- kubectl et kind (pour Kubernetes)

## Lancer l'application en local

```bash
php -S localhost:8000 -t public public/index.php
```

Ouvre http://localhost:8000. Le fichier SQLite est créé tout seul dans le dossier `data/`.

Pour changer l'endroit de la base de données, utilise la variable `DB_PATH` (exemple : `DB_PATH=/tmp/app.sqlite`).

Sous Windows, si la commande `php` n'est pas reconnue, ajoute le dossier de PHP (par exemple `C:\xampp\php`) dans les variables d'environnement, puis ferme et rouvre le terminal.

## Lancer les tests

```bash
composer install
vendor/bin/phpunit
```

Sous Windows PowerShell : `vendor\bin\phpunit`

## Lancer avec Docker

```bash
docker compose up --build
```

Ouvre http://localhost:8000. Les données sont gardées dans un volume Docker nommé `memo-data`. Elles restent après `docker compose down`. La commande `docker compose down -v` supprime aussi le volume.

Tu peux aussi utiliser l'image publiée sur Docker Hub :

```bash
docker run -p 8000:8000 hakimbarbaria/devmemo:latest
```

Le fichier `docker-compose.yml` lance aussi Prometheus et Grafana (voir la partie Observabilité).

Si un port est déjà utilisé sur ton PC (par exemple le port 3000), change le premier nombre dans `docker-compose.yml`. Exemple : `"3001:3000"`.

## Lancer sur Kubernetes (kind)

```bash
kind create cluster --name devmemo
kubectl apply -f k8s/
kubectl rollout status deployment/devmemo
kubectl get pods,svc,pvc
kubectl port-forward svc/devmemo 8000:80
```

Ouvre http://localhost:8000.

Dans `k8s/deployment.yaml`, l'image doit avoir un tag qui existe vraiment sur Docker Hub (par exemple `latest` ou le SHA du commit). Si le tag n'existe pas, le pod reste en `ImagePullBackOff`.

Le déploiement utilise **1 seul réplica**, et c'est voulu. SQLite est un seul fichier sur un volume `ReadWriteOnce`. Plusieurs pods ne peuvent pas l'utiliser en même temps sans risque. Pour avoir plusieurs réplicas, il faut une vraie base de données (MySQL ou PostgreSQL) dans son propre pod.

## Exemples d'API

```bash
# vérifier que l'application marche
curl http://localhost:8000/health

# créer un mémo
curl -X POST http://localhost:8000/api/memos \
  -H "Content-Type: application/json" \
  -d '{"title":"Fix CORS","content":"Ajouter le header","type":"tip","author":"hakim"}'

# lister les mémos (filtre optionnel par type)
curl "http://localhost:8000/api/memos?type=tip"

# lire, modifier, aimer, supprimer
curl http://localhost:8000/api/memos/1
curl -X PUT http://localhost:8000/api/memos/1 \
  -H "Content-Type: application/json" \
  -d '{"title":"Fix CORS v2","content":"Mis à jour","type":"tip","author":"hakim"}'
curl -X POST http://localhost:8000/api/memos/1/like
curl -X DELETE http://localhost:8000/api/memos/1
```

| Méthode | Chemin | Description |
|---|---|---|
| GET | `/health` | Vérifie que l'application et la base marchent |
| GET | `/metrics` | Métriques au format Prometheus |
| GET | `/api/memos` | Liste des mémos (`?type=`) |
| POST | `/api/memos` | Crée un mémo (201, ou 422 avec les erreurs) |
| GET | `/api/memos/{id}` | Un mémo avec ses commentaires |
| PUT | `/api/memos/{id}` | Modifie un mémo |
| DELETE | `/api/memos/{id}` | Supprime un mémo (204) |
| POST | `/api/memos/{id}/like` | Ajoute un like |

Sous Windows PowerShell, utilise `curl.exe` (et pas `curl`) et mets un `\` devant les guillemets dans le JSON (`\"`).

## CI/CD (GitHub Actions)

Le pipeline est dans `.github/workflows/ci.yml`. Il se lance à chaque push et à chaque pull request sur `feature/backend`.

1. **test** : lance PHPUnit
2. **sast** : analyse le code avec Semgrep (le rapport est gardé comme artefact `sast-report`)
3. **build-and-push** : construit l'image Docker et l'envoie sur Docker Hub avec deux tags : `latest` et le SHA du commit
4. **deploy** : crée un cluster kind dans le runner, applique les fichiers `k8s/` avec la nouvelle image, puis fait un test rapide (health, création et lecture d'un mémo)
5. **dast** : lance l'image et la scanne avec OWASP ZAP (le rapport est gardé comme artefact `zap-report`)

Les jobs `build-and-push`, `deploy` et `dast` ne tournent que sur un push, pas sur une pull request.

Les identifiants Docker Hub sont dans les secrets GitHub (`DOCKERHUB_USERNAME` et `DOCKERHUB_TOKEN`). Ils ne sont jamais dans le code.

Pour voir les rapports : onglet **Actions**, clique sur un run, puis va en bas de la page, dans la partie **Artifacts**.

## Observabilité

L'application a les trois piliers de l'observabilité, sans bibliothèque externe.

**1. Logs (ce qui s'est passé).** Chaque requête écrit une ligne JSON sur la sortie d'erreur, avec la date, le niveau, la méthode, le chemin, le code de statut, la durée en millisecondes et l'identifiant de trace. Les erreurs sont aussi loguées. Pour les voir :

```bash
docker compose logs app
kubectl logs deploy/devmemo
```

**2. Métriques (combien et à quelle vitesse).** La route `/metrics` donne un compteur de requêtes (`http_requests_total`), un histogramme de durée (`http_request_duration_seconds`) et le nombre de mémos (`devmemo_memos`). PHP oublie tout entre deux requêtes, donc les compteurs sont gardés dans une table SQLite. Les URL inconnues sont comptées sous le nom `other`, pour éviter une explosion du nombre de séries. Les routes `/health` et `/metrics` ne sont pas comptées, car Kubernetes et Prometheus les appellent très souvent.

```bash
curl http://localhost:8000/metrics
```

**3. Traçage (le chemin d'une requête).** Chaque requête reçoit un identifiant de trace au format `traceparent` (le format du standard W3C, utilisé par OpenTelemetry). Il est renvoyé dans les en-têtes `traceparent` et `X-Trace-Id`, et écrit dans chaque ligne de log. Si la requête arrive déjà avec un `traceparent`, la même trace est continuée.

```bash
curl -i http://localhost:8000/api/memos
```

**Tableau de bord.** Avec `docker compose up --build`, trois services démarrent :

| Service | Adresse | Rôle |
|---|---|---|
| Application | http://localhost:8000 | Dev Memo |
| Prometheus | http://localhost:9090 | Récupère `/metrics` toutes les 5 secondes |
| Grafana | http://localhost:3000 (ou 3001 si tu as changé le port) | Tableau de bord |

Dans Prometheus, va dans **Status > Targets** : la cible `devmemo` doit être **UP**.

Dans Grafana (identifiant `admin`, mot de passe `admin`), la source de données Prometheus est déjà configurée. Crée un dashboard avec ces requêtes :

| Panneau | Requête |
|---|---|
| Requêtes par seconde | `sum(rate(http_requests_total[1m]))` |
| Requêtes par code de statut | `sum by (status) (rate(http_requests_total[1m]))` |
| Latence p95 (secondes) | `histogram_quantile(0.95, sum by (le) (rate(http_request_duration_seconds_bucket[1m])))` |
| Latence moyenne | `sum(rate(http_request_duration_seconds_sum[1m])) / sum(rate(http_request_duration_seconds_count[1m]))` |
| Mémos stockés | `devmemo_memos` |

Pour voir bouger les graphiques, fais des requêtes sur l'application (clique dans les pages, crée des mémos, essaie une mauvaise URL).

## Sécurité

- **SAST** avec Semgrep et **DAST** avec OWASP ZAP, dans le pipeline.
- Le conteneur tourne avec un **utilisateur non root**.
- Des en-têtes de sécurité sont ajoutés dans `public/index.php` : `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy` et `Cross-Origin-Resource-Policy`. L'en-tête `X-Powered-By` (qui montre la version de PHP) est retiré.
- Les secrets sont dans les secrets GitHub, jamais dans le dépôt.

Limites connues :

- Pas de connexion (login) : tout le monde peut créer et supprimer des mémos.
- Pas de jeton CSRF sur les formulaires.
- Tailwind et Flowbite sont chargés depuis un CDN, donc on ne peut pas encore mettre une politique CSP stricte ni l'intégrité des sous-ressources (SRI).
- La route `/metrics` est publique. En production, il faudrait la protéger.

## Limites connues et améliorations possibles

- SQLite oblige à utiliser un seul réplica. En production, on utiliserait MySQL ou PostgreSQL.
- Le serveur intégré de PHP (`php -S`) est fait pour le développement. En production, on utiliserait nginx avec php-fpm.
- Compiler Tailwind avec son outil en ligne de commande (Dockerfile multi-étapes) et héberger les fichiers CSS et JS soi-même, puis ajouter une CSP stricte.
- Ajouter les utilisateurs, le login et la protection CSRF.
- Utiliser un vrai SDK OpenTelemetry avec un collecteur pour le traçage.
- Déployer sur un cluster dans le cloud (bonus).
