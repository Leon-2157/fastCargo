<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\Port;
use Illuminate\Support\Str;

class CountryDirectoryService
{
    private static array $countries;

    private function entries(): array
    {
        return self::$countries ??= json_decode(file_get_contents(resource_path('data/countries.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function code(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));
        $entries = $this->entries();
        if (isset($entries[$value])) {
            return $value;
        }
        foreach ($entries as $code => [$alpha3]) {
            if ($alpha3 === $value) {
                return $code;
            }
        }

        return null;
    }

    public function countryName(?string $code, ?string $locale = null): string
    {
        $key = $this->code($code);

        return $this->entries()[$key][str_starts_with($locale ?? app()->getLocale(), 'id') ? 2 : 1] ?? '';
    }

    public function formatHubLabel(Port|array|null $hub, ?string $locale = null): string
    {
        return implode(' - ', array_filter([data_get($hub, 'city') ?: data_get($hub, 'name'), $this->countryName(data_get($hub, 'country_code'), $locale)]));
    }

    public function matchCountryQuery(string $query): ?array
    {
        $code = $this->code($query);
        $needle = Str::lower(trim($query));
        foreach ($this->entries() as $key => [, $en, $id]) {
            if ($code === $key || in_array($needle, [Str::lower($en), Str::lower($id)], true)) {
                return ['iso_a2' => $key, 'name' => $this->countryName($key)];
            }
        }

        return null;
    }

    public function allCountriesList(?string $locale = null): array
    {
        $names = [];
        foreach (array_keys($this->entries()) as $code) {
            $names[$code] = $this->countryName($code, $locale);
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }
}
