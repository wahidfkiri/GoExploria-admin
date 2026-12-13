<?php

namespace Database\Seeders;

class GaspesieQuartiersSeeder extends GaspesieDestinationSeeder
{
    protected const ROLE = 'quartier';

    public function run(): void
    {
        $this->seedRole();
    }
}
