<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/** Shared import helpers for the four region-51 Gaspésie seeders. */
abstract class GaspesieDestinationSeeder extends Seeder
{
    protected const REGION_ID = 51;
    private const REGION_SOURCE_ID = '37774';
    protected const ROLE = '';

    protected function seedRole(): void
    {
        $region = DB::table('regions')->where('id', self::REGION_ID)->first();
        if (!$region) {
            throw new RuntimeException('La région Gaspésie id=51 doit exister avant ce seeder.');
        }

        $file = database_path('seeders/data/canada-legacy-destinations.json');
        if (!is_file($file)) {
            throw new RuntimeException('Le manifeste canadien des destinations est introuvable.');
        }

        $payload = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $types = [];
        foreach ($payload['types'] ?? [] as $id => $type) {
            $types[(string) $id] = $this->role((string) ($type['name'] ?? ''));
        }

        $rows = [];
        foreach ($payload['locations'] ?? [] as $row) {
            $rows[(string) ($row['id'] ?? '')] = $row;
        }
        if (!isset($rows[self::REGION_SOURCE_ID])) {
            throw new RuntimeException('La Gaspésie est absente du manifeste canadien.');
        }

        // Build the Gaspésie subtree only.
        $selected = [self::REGION_SOURCE_ID => true];
        do {
            $changed = false;
            foreach ($rows as $id => $row) {
                if (isset($selected[(string) ($row['parent_id'] ?? '')]) && !isset($selected[$id])) {
                    $selected[$id] = true;
                    $changed = true;
                }
            }
        } while ($changed);

        $table = match (static::ROLE) {
            'secteur' => 'secteurs',
            'ville' => 'villes',
            'arrondissement' => 'arrondissements',
            'quartier' => 'quartiers',
            default => throw new RuntimeException('Type de seeder Gaspésie invalide.'),
        };
        if (!Schema::hasTable($table)) {
            throw new RuntimeException("La table [{$table}] est introuvable.");
        }

        $country = null;
        if (static::ROLE === 'ville') {
            $country = DB::table('countries')->where('iso2', 'CA')->orWhere('code', 'CAN')->first();
            if (!$country) {
                throw new RuntimeException('Le Canada doit exister avant le seeder des villes.');
            }
        }

        $count = 0;
        DB::transaction(function () use ($rows, $selected, $types, $region, $country, $table, &$count): void {
            foreach ($rows as $sourceId => $row) {
                if (!isset($selected[$sourceId]) || $sourceId === self::REGION_SOURCE_ID) {
                    continue;
                }
                if (($types[(string) ($row['type_id'] ?? '')] ?? null) !== static::ROLE) {
                    continue;
                }

                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $parents = $this->parentsFor(static::ROLE, $row, $rows, $types, $region, $country);
                if ($parents === null) {
                    throw new RuntimeException("Parent introuvable pour [{$name}] dans le seeder Gaspésie.");
                }
                [$parentColumns, $values] = $parents;
                $values['name'] = $name;

                foreach (['population' => 'population', 'superficie' => 'area', 'latitude' => 'latitude', 'longitude' => 'longitude', 'description' => 'description'] as $source => $column) {
                    $value = $row[$source] ?? null;
                    if ($value !== null && $value !== '') {
                        $values[$column] = $value;
                    }
                }
                if (Schema::hasColumn($table, 'is_active')) {
                    $values['is_active'] = (bool) ($row['is_activated'] ?? true);
                }
                $values = array_filter($values, fn ($value, $column) => Schema::hasColumn($table, $column), ARRAY_FILTER_USE_BOTH);

                $query = DB::table($table)->where('name', $name);
                foreach ($parentColumns as $column => $value) {
                    $value === null ? $query->whereNull($column) : $query->where($column, $value);
                }
                $id = $query->value('id');
                if ($id) {
                    DB::table($table)->where('id', $id)->update($values + ['updated_at' => now()]);
                } else {
                    DB::table($table)->insert($values + ['created_at' => now(), 'updated_at' => now()]);
                }
                $count++;
            }
        });

        $this->command?->info(ucfirst(static::ROLE) . "s Gaspésie traités : {$count} (région 51).");
    }

    private function parentsFor(string $role, array $row, array $rows, array $types, object $region, ?object $country): ?array
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($role === 'secteur') {
            return [
                ['region_id' => self::REGION_ID],
                ['region_id' => self::REGION_ID, 'classification' => 'Secteur touristique'],
            ];
        }

        $city = $this->nearestAncestor($row, $rows, $types, 'ville');
        $sector = $this->nearestAncestor($row, $rows, $types, 'secteur');
        if ($role === 'ville') {
            if (!$sector) {
                return null;
            }
            $sectorId = DB::table('secteurs')->where('region_id', self::REGION_ID)->where('name', $sector['name'])->value('id');
            if (!$sectorId) {
                return null;
            }
            return [
                ['region_id' => self::REGION_ID, 'secteur_id' => (int) $sectorId],
                [
                    'region_id' => self::REGION_ID,
                    'secteur_id' => (int) $sectorId,
                    'province_id' => $region->province_id,
                    'country_id' => $country->id,
                    'classification' => 'Municipalité',
                ],
            ];
        }

        if (!$city) {
            return null;
        }
        $sectorId = null;
        if ($sector) {
            $sectorId = DB::table('secteurs')->where('region_id', self::REGION_ID)->where('name', $sector['name'])->value('id');
        }
        $cityQuery = DB::table('villes')->where('region_id', self::REGION_ID)->where('name', $city['name']);
        if ($sectorId) {
            $cityQuery->where('secteur_id', $sectorId);
        }
        $cityId = $cityQuery->value('id');
        if (!$cityId) {
            return null;
        }

        if ($role === 'arrondissement') {
            return [
                ['ville_id' => (int) $cityId],
                ['ville_id' => (int) $cityId, 'classification' => 'Arrondissement'],
            ];
        }

        $arrondissement = $this->nearestAncestor($row, $rows, $types, 'arrondissement');
        $arrondissementId = $arrondissement
            ? DB::table('arrondissements')->where('ville_id', (int) $cityId)->where('name', $arrondissement['name'])->value('id')
            : null;
        if ($arrondissement && !$arrondissementId) {
            return null;
        }

        return [
            ['ville_id' => (int) $cityId, 'arrondissement_id' => $arrondissementId ? (int) $arrondissementId : null],
            ['ville_id' => (int) $cityId, 'arrondissement_id' => $arrondissementId ? (int) $arrondissementId : null, 'classification' => 'Quartier'],
        ];
    }

    private function nearestAncestor(array $row, array $rows, array $types, string $role): ?array
    {
        $parentId = (string) ($row['parent_id'] ?? '');
        while ($parentId !== '' && isset($rows[$parentId])) {
            $parent = $rows[$parentId];
            if (($types[(string) ($parent['type_id'] ?? '')] ?? null) === $role) {
                return $parent;
            }
            $parentId = (string) ($parent['parent_id'] ?? '');
        }
        return null;
    }

    private function role(string $name): ?string
    {
        $key = Str::lower(Str::ascii($name));
        if (str_contains($key, 'quartier')) return 'quartier';
        if (str_contains($key, 'arrondissement')) return 'arrondissement';
        if (str_contains($key, 'secteur')) return 'secteur';
        if (str_contains($key, 'ville') || str_contains($key, 'municipal') || str_contains($key, 'city')) return 'ville';
        return null;
    }
}
