<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chauffeur (pas de compte dans l'appli : c'est l'accompagnateur qui pointe). */
class TransportDriver extends Model
{
    protected $fillable = ['name', 'phone', 'license_expires_on', 'is_active'];

    protected function casts(): array
    {
        return ['license_expires_on' => 'date', 'is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransportLine::class, 'driver_id');
    }

    public function licenseWarning(CarbonInterface $today): ?array
    {
        $limit = $today->copy()->addDays((int) config('transport.document_warning_days'));

        return $this->license_expires_on && $this->license_expires_on->lte($limit)
            ? ['what' => 'Permis', 'on' => $this->license_expires_on, 'expired' => $this->license_expires_on->lt($today)]
            : null;
    }
}
