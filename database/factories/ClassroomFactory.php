<?php

namespace Database\Factories;

use App\Enums\Cycle;
use App\Models\SchoolYear;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClassroomFactory extends Factory
{
    public function definition(): array
    {
        $level = fake()->randomElement(['CE1', 'CM2', '4e', '2nde']);

        return [
            'school_year_id' => SchoolYear::current()?->id ?? SchoolYear::create([
                'label' => '2026-2027', 'starts_on' => '2026-10-01', 'ends_on' => '2027-07-31', 'is_current' => true,
            ])->id,
            'name' => $level.' '.fake()->unique()->bothify('?#'),
            'level' => $level,
            'cycle' => Cycle::Elementaire,
            'monthly_fee' => 25000,
        ];
    }
}
