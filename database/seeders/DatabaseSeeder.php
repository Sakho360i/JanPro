<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([DemoSchoolSeeder::class, DemoGradesSeeder::class, DemoMessagesSeeder::class, DemoEnrolmentSeeder::class, DemoCanteenSeeder::class, DemoTransportSeeder::class, DemoTimetableSeeder::class, DemoLogbookSeeder::class]);
    }
}
