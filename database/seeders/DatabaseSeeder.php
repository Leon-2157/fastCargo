<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('simulation')) {
            $connection = config('database.default');
            throw_unless(config("database.connections.{$connection}.database") === 'FastCargo_simulation', \RuntimeException::class, 'Simulation seeding requires the FastCargo_simulation database.');
        }

        $this->call(ProductionMasterSeeder::class);

        if (app()->environment('local', 'testing', 'simulation')) {
            $this->call([
                UserSeeder::class,
                OperationalMasterSeeder::class,
            ]);
        }
    }
}
