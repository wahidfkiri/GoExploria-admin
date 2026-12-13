<?php

namespace Database\Seeders;

class GaspesieArrondissementsSeeder extends GaspesieDestinationSeeder
{
    protected const ROLE = 'arrondissement';

    public function run(): void
    {
        $this->seedRole();
    }
}
