# RentreBien API

API Laravel pour le projet mobile RentreBien.

## Stack

- Laravel 13
- PHP 8.4
- Routes API dans `routes/api.php`
- Prefixe API deja configure en `/api`
- SQLite par defaut pour demarrer vite
- Dockerfile pret pour Koyeb
- Port local cible : `8082`

## Lancer en local sans Docker

Installer les dependances :

```bash
composer install
```

Creer le fichier `.env` si besoin :

```bash
cp .env.example .env
php artisan key:generate
```

Lancer le serveur local :

```bash
composer run dev
```

L'API sera disponible ici :

```text
http://localhost:8082/api/health
```

Pour ajouter tes routes, modifie `routes/api.php`.

Exemple :

```php
Route::get('/hello', function () {
    return response()->json(['message' => 'Hello RentreBien']);
});
```

Cette route sera accessible sur :

```text
http://localhost:8082/api/hello
```

## Lancer avec Docker

Construire et lancer le container :

```bash
docker compose up --build
```

Tester :

```bash
curl http://localhost:8082/api/health
```

## Deploiement Koyeb

Sur Koyeb, cree un service depuis le repo GitHub et choisis le builder Dockerfile.

Variables d'environnement recommandees :

```text
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ton-domaine-koyeb
LOG_CHANNEL=stderr
DB_CONNECTION=sqlite
DB_DATABASE=/var/www/html/database/database.sqlite
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
```

Koyeb fournit automatiquement `PORT` pour les services web. Le Dockerfile utilise cette variable, avec `8082` comme valeur par defaut.

Pour une API stateless de depart, le container genere une `APP_KEY` temporaire si aucune variable `APP_KEY` n'est fournie. Pour une vraie production, ajoute une variable `APP_KEY` stable dans Koyeb :

```bash
php artisan key:generate --show
```

## Commandes utiles

Lister les routes :

```bash
php artisan route:list
```

Lancer les tests :

```bash
php artisan test
```
# RentreBien_API
