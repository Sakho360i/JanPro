<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Menu de la cantine pour un jour de service. */
class CanteenMenu extends Model
{
    protected $fillable = ['date', 'starter', 'main', 'dessert', 'allergens'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
