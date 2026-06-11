"""
==================================================================
  TRAFFIC INTERSECTION INTELLIGENCE — Module Radar IA (FastAPI)
==================================================================
Détecte + suit les véhicules sur un flux vidéo d'intersection /
rond-point, estime leur vitesse (km/h) à partir du déplacement des
boîtes de détection entre frames, et notifie Laravel en cas d'excès.

Pipeline réel :
  vidéo/RTSP --> YOLOv8/v10 (.track, ByteTrack) --> vitesse px/frame
  --> conversion km/h --> si > LIMITE : capture frame + POST Laravel

Deux modes :
  - SIMULATION (par défaut) : génère de faux excès, ne nécessite ni
    YOLO ni GPU. Idéal pour tester la chaîne Python -> Laravel.
  - RÉEL : décommentez l'appel et installez ultralytics.

Lancement :
  pip install -r requirements.txt
  uvicorn traffic_radar:app --reload --port 8001

  # Déclencher une infraction simulée :
  curl -X POST http://localhost:8001/simulate

  # Démarrer la détection réelle sur une vidéo :
  curl -X POST "http://localhost:8001/start?source=intersection.mp4&simulate=false"
==================================================================
"""

import asyncio
import base64
import threading
import time
from dataclasses import dataclass, field
from typing import Optional

import cv2
import numpy as np
import requests
from fastapi import FastAPI, Query

# ----------------------------- Configuration -----------------------------
LARAVEL_URL = "http://localhost:8000/api/infractions"   # Route POST côté Laravel
API_KEY = "radar-secret-key"                            # doit matcher RADAR_API_KEY (.env Laravel)
SPEED_LIMIT_KMH = 50.0                                  # seuil d'infraction
COOLDOWN_S = 8.0                                        # anti-spam : 1 flash max / véhicule / 8s

# Calibration : combien de mètres réels couvre 1 pixel à l'écran ?
# Mesurez une distance connue au sol (ex : passage piéton = 4 m sur 160 px)
# => METERS_PER_PIXEL = 4 / 160 = 0.025
METERS_PER_PIXEL = 0.025

# Zones de l'intersection (x1, y1, x2, y2) en pixels. À caler sur votre image.
# Le centre de la boîte d'un véhicule détermine sa zone d'appartenance.
ZONES = {
    "Approche Nord":  (260, 0,   460, 220),
    "Approche Sud":   (260, 300, 460, 540),
    "Approche Est":   (470, 180, 720, 360),
    "Approche Ouest": (0,   180, 250, 360),
}

# Classes véhicules dans le dataset COCO : voiture, moto, bus, camion.
VEHICLE_CLASS_IDS = [2, 3, 5, 7]
MODEL_PATH = "yolov8n.pt"      # nano = rapide ; téléchargé au 1er run
CONF_THRESHOLD = 0.40


# ----------------------------- État partagé -----------------------------
@dataclass
class RadarState:
    running: bool = False
    source: str = ""
    last_speeds: dict = field(default_factory=dict)   # id_vehicule -> dernière vitesse
    infractions_sent: int = 0
    last_cooldown: dict = field(default_factory=dict)  # id_vehicule -> timestamp dernier flash


state = RadarState()
_worker: Optional[threading.Thread] = None


# ----------------------------- Utilitaires -----------------------------
def zone_of(cx: float, cy: float) -> Optional[str]:
    """Retourne le nom de la zone contenant le point (cx, cy), sinon None."""
    for name, (x1, y1, x2, y2) in ZONES.items():
        if x1 <= cx <= x2 and y1 <= cy <= y2:
            return name
    return None


def frame_to_base64(frame: np.ndarray) -> str:
    """Encode une frame BGR (numpy) en JPEG base64 (data URI complet)."""
    ok, buf = cv2.imencode(".jpg", frame, [cv2.IMWRITE_JPEG_QUALITY, 80])
    if not ok:
        return ""
    return "data:image/jpeg;base64," + base64.b64encode(buf).decode("utf-8")


def send_infraction(id_vehicule: str, vitesse: float, zone: str, image_b64: str) -> None:
    """Notifie Laravel d'un excès de vitesse (POST JSON)."""
    payload = {
        "id_vehicule": str(id_vehicule),
        "vitesse": round(float(vitesse), 1),
        "zone": zone,
        "image": image_b64,        # JPEG encodé base64
    }
    try:
        r = requests.post(
            LARAVEL_URL,
            json=payload,
            headers={"X-Api-Key": API_KEY, "Accept": "application/json"},
            timeout=4,
        )
        state.infractions_sent += 1
        print(f"[Laravel] {r.status_code} | véhicule={id_vehicule} "
              f"{vitesse:.1f} km/h @ {zone}")
    except requests.RequestException as e:
        print(f"[Laravel] Erreur d'envoi : {e}")


def flag_if_speeding(id_vehicule: str, vitesse: float, zone: str,
                     frame: np.ndarray) -> None:
    """Applique le seuil + cooldown puis déclenche l'envoi si excès."""
    if vitesse < SPEED_LIMIT_KMH or zone is None:
        return
    now = time.time()
    if now - state.last_cooldown.get(id_vehicule, 0) < COOLDOWN_S:
        return  # déjà flashé récemment
    state.last_cooldown[id_vehicule] = now
    send_infraction(id_vehicule, vitesse, zone, frame_to_base64(frame))


# ----------------------------- Boucle RÉELLE (YOLO) -----------------------------
def run_real_detection(source: str) -> None:
    """
    Détection + tracking + estimation de vitesse sur flux réel.
    Vitesse : déplacement du centre de boîte entre deux frames consécutives,
    converti px -> mètres -> km/h via METERS_PER_PIXEL et le FPS de la source.
    """
    from ultralytics import YOLO  # import paresseux : seulement en mode réel

    model = YOLO(MODEL_PATH)
    src = int(source) if source.isdigit() else source
    cap = cv2.VideoCapture(src)
    if not cap.isOpened():
        print(f"❌ Source illisible : {source}")
        state.running = False
        return

    fps = cap.get(cv2.CAP_PROP_FPS) or 25.0
    prev_centers: dict = {}      # id -> (cx, cy)
    speed_window: dict = {}      # id -> liste des dernières vitesses (lissage)

    while state.running:
        ok, frame = cap.read()
        if not ok:
            break

        # Tracking persistant (ByteTrack intégré à ultralytics).
        results = model.track(
            frame, persist=True, classes=VEHICLE_CLASS_IDS,
            conf=CONF_THRESHOLD, tracker="bytetrack.yaml", verbose=False,
        )
        boxes = results[0].boxes
        if boxes.id is None:
            continue

        for box, tid in zip(boxes.xyxy.cpu().numpy(), boxes.id.cpu().numpy()):
            tid = int(tid)
            x1, y1, x2, y2 = box
            cx, cy = (x1 + x2) / 2, (y1 + y2) / 2

            # --- Estimation de vitesse ---
            if tid in prev_centers:
                px, py = prev_centers[tid]
                dist_px = np.hypot(cx - px, cy - py)              # déplacement (pixels)
                dist_m = dist_px * METERS_PER_PIXEL              # -> mètres
                speed_ms = dist_m * fps                          # m/s (1 frame = 1/fps s)
                speed_kmh = speed_ms * 3.6                       # -> km/h

                # Lissage sur 5 dernières mesures pour réduire le bruit.
                w = speed_window.setdefault(tid, [])
                w.append(speed_kmh)
                if len(w) > 5:
                    w.pop(0)
                smoothed = sum(w) / len(w)

                state.last_speeds[tid] = smoothed
                flag_if_speeding(str(tid), smoothed, zone_of(cx, cy), frame)

            prev_centers[tid] = (cx, cy)

    cap.release()
    state.running = False
    print("Détection terminée.")


# ----------------------------- Boucle SIMULATION -----------------------------
def make_fake_frame(id_vehicule: str, vitesse: float, zone: str) -> np.ndarray:
    """Génère une fausse image d'intersection annotée (aucun YOLO requis)."""
    frame = np.full((540, 720, 3), 40, dtype=np.uint8)
    # Dessine les zones.
    for name, (x1, y1, x2, y2) in ZONES.items():
        cv2.rectangle(frame, (x1, y1), (x2, y2), (90, 90, 90), 1)
        cv2.putText(frame, name, (x1 + 4, y1 + 18),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.5, (160, 160, 160), 1)
    # Le "véhicule" en infraction (rouge).
    zx1, zy1, zx2, zy2 = ZONES.get(zone, (300, 240, 420, 320))
    cv2.rectangle(frame, (zx1 + 20, zy1 + 20), (zx1 + 110, zy1 + 80), (0, 0, 255), 2)
    cv2.putText(frame, f"#{id_vehicule}  {vitesse:.0f} km/h",
                (zx1 + 20, zy1 + 14), cv2.FONT_HERSHEY_SIMPLEX, 0.6, (0, 0, 255), 2)
    return frame


def run_simulation() -> None:
    """Génère périodiquement de faux excès de vitesse et notifie Laravel."""
    import random
    vid = 1000
    while state.running:
        time.sleep(random.uniform(3, 6))
        vid += random.randint(1, 4)
        vitesse = random.uniform(SPEED_LIMIT_KMH + 5, 120)
        zone = random.choice(list(ZONES.keys()))
        state.last_speeds[vid] = vitesse
        frame = make_fake_frame(str(vid), vitesse, zone)
        flag_if_speeding(str(vid), vitesse, zone, frame)
    print("Simulation arrêtée.")


# ----------------------------- API FastAPI -----------------------------
app = FastAPI(title="Traffic Intersection Radar IA")


@app.get("/")
def health():
    return {
        "service": "Traffic Intersection Radar IA",
        "running": state.running,
        "mode": "simulation" if state.source == "simulate" else state.source,
        "speed_limit_kmh": SPEED_LIMIT_KMH,
        "zones": list(ZONES.keys()),
        "infractions_sent": state.infractions_sent,
    }


@app.get("/status")
def status():
    return {
        "running": state.running,
        "infractions_sent": state.infractions_sent,
        "tracked_vehicles": len(state.last_speeds),
        "last_speeds": {str(k): round(v, 1) for k, v in state.last_speeds.items()},
    }


@app.post("/start")
def start(
    source: str = Query("0", description="0=webcam, chemin vidéo ou URL RTSP"),
    simulate: bool = Query(True, description="True = mode démo sans YOLO"),
):
    global _worker
    if state.running:
        return {"ok": False, "message": "Déjà en cours."}
    state.running = True
    state.source = "simulate" if simulate else source
    target = run_simulation if simulate else (lambda: run_real_detection(source))
    _worker = threading.Thread(target=target, daemon=True)
    _worker.start()
    return {"ok": True, "mode": state.source}


@app.post("/stop")
def stop():
    state.running = False
    return {"ok": True, "message": "Arrêt demandé."}


@app.post("/simulate")
def simulate_one():
    """Déclenche immédiatement UNE infraction simulée (test rapide de la chaîne)."""
    import random
    vid = random.randint(1000, 9999)
    vitesse = random.uniform(SPEED_LIMIT_KMH + 10, 130)
    zone = random.choice(list(ZONES.keys()))
    frame = make_fake_frame(str(vid), vitesse, zone)
    send_infraction(str(vid), vitesse, zone, frame_to_base64(frame))
    return {"ok": True, "id_vehicule": vid, "vitesse": round(vitesse, 1), "zone": zone}


# Démarrage auto de la simulation au lancement (pratique pour la démo).
@app.on_event("startup")
async def _auto_start():
    await asyncio.sleep(0.5)
    if not state.running:
        state.running = True
        state.source = "simulate"
        threading.Thread(target=run_simulation, daemon=True).start()
