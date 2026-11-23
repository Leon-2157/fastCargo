<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ProductionMasterSeeder extends Seeder
{
    /**
     * Seed idempotent master and reference data safe for production deployment.
     * Contains zero dummy user accounts (password) or demo transactions.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PortSeeder::class,
            SystemSettingsSeeder::class,
            ReferenceDataSeeder::class,
            Stage5CustomsSeeder::class,
            KnowledgeArticleSeeder::class,
            AseanCountryOperatorSeeder::class,
        ]);
    }
}
