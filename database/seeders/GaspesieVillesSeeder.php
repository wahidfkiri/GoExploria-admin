<?php

namespace Database\Seeders;

class GaspesieVillesSeeder extends GaspesieDestinationSeeder
{
    protected const ROLE = 'ville';

    public function run(): void
    {
        $this->seedRole();
    }
}
