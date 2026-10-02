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

## Routes API

Les 4 routes ci-dessous utilisent le verbe `GET` mais attendent un corps JSON (`Content-Type: application/json`) pour les entrees. Une entree invalide renvoie un statut `422` avec le detail des erreurs de validation.

### GET /api/yelo/stations

Liste toutes les stations Yelo (velos en libre-service).

Entree : aucune.

Sortie :

```json
{
    "updated_at": "2026-06-17T11:12:55+02:00",
    "stations": [
        {
            "id": "54 La Corniche",
            "name": "54 La Corniche",
            "lat": 46.153549,
            "lon": -1.176959,
            "places_disponibles": 4,
            "velos_disponibles": 4
        }
    ]
}
```

### GET /api/yelo/stations/nearby

Liste les stations Yelo a moins de 500m des coordonnees fournies, triees par distance croissante.

Entree :

```json
{
    "lat": 46.1590,
    "lon": -1.1520
}
```

- `lat` : nombre, requis, entre -90 et 90
- `lon` : nombre, requis, entre -180 et 180

Sortie : meme format que `/api/yelo/stations`, chaque station ayant en plus un champ `distance_metres`.

```json
{
    "updated_at": "2026-06-17T11:12:55+02:00",
    "stations": [
        {
            "id": "05 Place de Verdun",
            "name": "05 Place de Verdun",
            "lat": 46.162735,
            "lon": -1.152561,
            "places_disponibles": 7,
            "velos_disponibles": 1,
            "distance_metres": 120
        }
    ]
}
```

### GET /api/bus/stops

Liste les bus (reseau Yelo bus) qui partent entre l'horaire indique et 15 minutes plus tard, tous arrets et lignes confondus.

Entree :

```json
{
    "horaire": "08:30"
}
```

- `horaire` : chaine, requise, au format `HH:MM` ou `HH:MM:SS`

Sortie :

```json
{
    "horaire": "08:30:00",
    "horaire_max": "08:45:00",
    "bus": [
        {
            "ligne": "D4",
            "destination": "Les Minimes",
            "arret": "Proudhon",
            "heure_depart": "08:32:00"
        }
    ]
}
```

### GET /api/bus/stops/nearby

Liste les arrets de bus a moins de 500m des coordonnees fournies, tries par distance croissante. Si `horaire` est fourni, ajoute aussi les bus qui passent par ces arrets entre l'horaire indique et 15 minutes plus tard (meme logique que `/api/bus/stops`).

Entree :

```json
{
    "lat": 46.1590,
    "lon": -1.1520,
    "horaire": "08:30"
}
```

- `lat` : nombre, requis, entre -90 et 90
- `lon` : nombre, requis, entre -180 et 180
- `horaire` : chaine, optionnelle, au format `HH:MM` ou `HH:MM:SS`

Sortie sans `horaire` :

```json
{
    "arrets": [
        {
            "name": "Proudhon",
            "lat": 46.153206,
            "lon": -1.131053,
            "id": "MOBIITI:Quay:114617",
            "distance_metres": 230
        }
    ]
}
```

Sortie avec `horaire` : le meme champ `arrets`, plus `horaire`, `horaire_max` et `bus` (meme format que `/api/bus/stops`, restreint aux arrets proches).

```json
{
    "arrets": [
        {
            "name": "Proudhon",
            "lat": 46.153206,
            "lon": -1.131053,
            "id": "MOBIITI:Quay:114617",
            "distance_metres": 230
        }
    ],
    "horaire": "08:30:00",
    "horaire_max": "08:45:00",
    "bus": [
        {
            "ligne": "D4",
            "destination": "Les Minimes",
            "arret": "Proudhon",
            "heure_depart": "08:32:00"
        }
    ]
}
```

## Lancer avec Docker

Le fichier `.env` local (voir plus haut) est transmis au container via `env_file` dans `docker-compose.yml` : verifie qu'il existe et contient une vraie valeur pour `YELO_AGGLO_API_KEY` avant de builder, sinon la route Yelo retombe silencieusement (avec un log d'avertissement) sur le flux GBFS statique.

Construire et lancer le container :

```bash
docker compose up --build
```

Tester :

```bash
curl http://localhost:8082/api/health
```

En cas de doute sur une route externe (Yelo, Bus), suivre les logs applicatifs (`LOG_CHANNEL=stderr`, donc directement dans stdout du container) :

```bash
docker compose logs -f api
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
YELO_GBFS_URL=https://opendata.agglo-larochelle.fr/sites/default/files/dataset/2dc/df9ac-ca89-4e3f-af7e-5d75f255ee5e/gbfs.json
YELO_AGGLO_API_URL=https://api.agglo-larochelle.fr/production/yelo-api
YELO_AGGLO_API_KEY=ta-cle-agglo-la-rochelle
BUS_GTFS_ZIP_URL=https://www.data.gouv.fr/api/1/datasets/r/030b9c31-4237-4355-a4d5-842861d225be
```

Sans `YELO_AGGLO_API_KEY`, `/api/yelo/stations` fonctionne quand meme mais bascule sur le flux GBFS statique (moins a jour) au lieu de l'API temps reel de l'agglo.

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
