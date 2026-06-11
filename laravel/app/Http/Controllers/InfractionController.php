<?php

namespace App\Http\Controllers;

use App\Models\Infraction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InfractionController extends Controller
{
    /**
     * POST /api/infractions
     * Réception d'un excès de vitesse envoyé par le script Python (radar IA).
     */
    public function store(Request $request): JsonResponse
    {
        // 1) Sécurité minimale : clé API partagée avec Python.
        if ($request->header('X-Api-Key') !== config('services.radar.api_key', env('RADAR_API_KEY'))) {
            return response()->json(['message' => 'Clé API invalide.'], 401);
        }

        // 2) Validation du payload.
        $data = $request->validate([
            'id_vehicule' => 'required|string|max:64',
            'vitesse'     => 'required|numeric|min:0',
            'zone'        => 'required|string|max:120',
            'image'       => 'nullable|string', // JPEG base64 (data URI ou brut)
        ]);

        // 3) Décodage + stockage de l'image base64 -> storage/app/public/infractions.
        $imagePath = null;
        if (!empty($data['image'])) {
            $imagePath = $this->storeBase64Image($data['image']);
        }

        // 4) Persistance MySQL.
        $infraction = Infraction::create([
            'id_vehicule' => $data['id_vehicule'],
            'vitesse'     => $data['vitesse'],
            'zone'        => $data['zone'],
            'image_path'  => $imagePath,
        ]);

        // (Optionnel temps réel) : broadcast vers le dashboard via websockets.
        // broadcast(new \App\Events\InfractionDetected($infraction));

        return response()->json([
            'message'   => 'Infraction enregistrée.',
            'id'        => $infraction->id,
            'image_url' => $infraction->image_url,
        ], 201);
    }

    /**
     * GET /api/infractions
     * Flux JSON consommé par le dashboard (polling temps réel).
     */
    public function latest(Request $request): JsonResponse
    {
        $items = Infraction::latest()->take(30)->get()->map(fn ($i) => [
            'id'          => $i->id,
            'id_vehicule' => $i->id_vehicule,
            'vitesse'     => $i->vitesse,
            'zone'        => $i->zone,
            'image_url'   => $i->image_url,
            'created_at'  => $i->created_at->format('d/m/Y H:i:s'),
        ]);

        return response()->json($items);
    }

    /** Décode une image base64 (data URI ou brut) et la stocke. Retourne le chemin relatif. */
    private function storeBase64Image(string $raw): ?string
    {
        if (Str::contains($raw, ',')) {
            $raw = Str::after($raw, ','); // retire le préfixe "data:image/jpeg;base64,"
        }
        $binary = base64_decode($raw, true);
        if ($binary === false) {
            return null;
        }
        $path = 'infractions/' . now()->format('Ymd_His') . '_' . Str::random(6) . '.jpg';
        Storage::disk('public')->put($path, $binary);
        return $path;
    }
}
