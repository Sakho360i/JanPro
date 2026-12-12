<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Véhicule de l'école (car, minibus) avec ses papiers à renouveler. */
class TransportVehicle extends Model
{
    protected $fillable = ['plate', 'name', 'capacity', 'insurance_expires_on', 'inspection_expires_on', 'is_active'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'insurance_expires_on' => 'date', 'inspection_expires_on' => 'date', 'is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransportLine::class, 'vehicle_id');
    }

    /** @return list<array{what:string, on:CarbonInterface, expired:bool}> Papiers expirés ou bientôt expirés. */
    public function documentWarnings(CarbonInterface $today): array
    {
        $limit = $today->copy()->addDays((int) config('transport.document_warning_days'));
        $out = [];
        foreach (['insurance_expires_on' => 'Assurance', 'inspection_expires_on' => 'Visite technique'] as $field => $what) {
            if ($this->{$field} && $this->{$field}->lte($limit)) {
                $out[] = ['what' => $what, 'on' => $this->{$field}, 'expired' => $this->{$field}->lt($today)];
            }
        }

        return $out;
    }
}
