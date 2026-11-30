<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('uas')) {
            $connection = config('database.default');
            throw_unless(config("database.connections.{$connection}.database") === 'FastCargo_uas', \RuntimeException::class, 'UAS demo seeding requires the FastCargo_uas database.');
        }

        $this->call(ProductionMasterSeeder::class);

        if (app()->environment('local', 'testing', 'uas')) {
            $this->call([
                UserSeeder::class,
                OperationalMasterSeeder::class,
            ]);
        }
    }
}
