<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Runs the four Gaspésie destination seeders in parent-before-child order. */
class GaspesieDestinationsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GaspesieSecteursSeeder::class,
            GaspesieVillesSeeder::class,
            GaspesieArrondissementsSeeder::class,
            GaspesieQuartiersSeeder::class,
        ]);
    }
}
