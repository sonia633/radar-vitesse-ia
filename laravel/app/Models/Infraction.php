<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Infraction extends Model
{
    protected $fillable = [
        'id_vehicule',
        'vitesse',
        'zone',
        'image_path',
    ];

    protected $casts = [
        'vitesse'    => 'float',
        'created_at' => 'datetime',
    ];

    /** URL publique de l'image de l'infraction (ou null). */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? asset('storage/' . $this->image_path) : null;
    }
}
