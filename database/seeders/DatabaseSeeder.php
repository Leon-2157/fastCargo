<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProductionMasterSeeder::class);

        if (app()->environment('local', 'testing')) {
            $this->call([
                UserSeeder::class,
                OperationalMasterSeeder::class,
            ]);
        }
    }
}
