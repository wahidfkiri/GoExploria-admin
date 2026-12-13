<?php

namespace Database\Seeders;

class GaspesieSecteursSeeder extends GaspesieDestinationSeeder
{
    protected const ROLE = 'secteur';

    public function run(): void
    {
        $this->seedRole();
    }
}
