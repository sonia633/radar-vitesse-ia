# 🚦 Traffic Intersection Intelligence System

<!-- run-site -->
## ▶️ Voir le site (en local)

```bash
php -S 0.0.0.0:8000 -t standalone
# Radar IA (optionnel) : cd ai_vision && uvicorn traffic_radar:app --port 8001
```

Puis ouvrir dans le navigateur : **http://localhost:8000/login.php**

> Connexion : admin / admin123

<!-- doc-pdf -->
## 📄 Explication du code

📥 **[Télécharger le PDF d'explication du code](EXPLICATION-CODE.pdf)** — architecture, fichiers principaux, API et démarrage, expliqués pas à pas.

Couplage **Python (FastAPI + YOLO/ByteTrack)** ↔ **Laravel (API + Dashboard MySQL)**
pour la détection d'excès de vitesse sur intersection / rond-point.

```
┌─────────────────────┐   POST /api/infractions    ┌──────────────────────┐
│  Python — Radar IA  │  ───────────────────────►  │  Laravel — Dashboard │
│  YOLOv8 + ByteTrack │   {id, vitesse, zone, img} │  MySQL + Blade       │
│  vitesse = Δpx/frame│                            │  polling 3s          │
└─────────────────────┘                            └──────────────────────┘
```

## 1. Python (radar IA)

```bash
cd ai_vision
pip install -r requirements.txt
uvicorn traffic_radar:app --reload --port 8001
```

La **simulation démarre automatiquement** : de faux excès sont envoyés à Laravel.

| Action | Commande |
|---|---|
| Test d'une infraction unique | `curl -X POST http://localhost:8001/simulate` |
| Détection réelle sur vidéo   | `curl -X POST "http://localhost:8001/start?source=intersection.mp4&simulate=false"` |
| État courant                 | `curl http://localhost:8001/status` |
| Stop                         | `curl -X POST http://localhost:8001/stop` |

**À calibrer** dans `traffic_radar.py` : `LARAVEL_URL`, `SPEED_LIMIT_KMH`,
`METERS_PER_PIXEL` (calibration distance réelle/pixel) et les `ZONES`.

## 2. Laravel

Copiez les fichiers du dossier `laravel/` dans votre projet, puis :

```bash
# .env
RADAR_API_KEY=radar-secret-key      # = API_KEY côté Python

php artisan migrate                 # crée la table 'infractions'
php artisan storage:link            # expose storage/app/public via /storage
php artisan serve                   # http://localhost:8000
```

- `app/Http/Controllers/InfractionController.php` — réception + stockage
- `app/Models/Infraction.php` — modèle Eloquent
- `database/migrations/..._create_infractions_table.php` — schéma MySQL
- `routes/api.php` / `routes/web.php` — routes (à **fusionner**)
- `resources/views/dashboard.blade.php` — dashboard temps réel
- `config/services-radar-snippet.php` — clé API (à fusionner dans `config/services.php`)

Dashboard : **http://localhost:8000/dashboard**

## Format du POST Python → Laravel

```json
{
  "id_vehicule": "1042",
  "vitesse": 78.4,
  "zone": "Approche Nord",
  "image": "data:image/jpeg;base64,/9j/4AAQSk..."
}
```
En-tête requis : `X-Api-Key: radar-secret-key`
