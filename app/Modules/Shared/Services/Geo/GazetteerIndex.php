<?php

namespace App\Modules\Shared\Services\Geo;

use Illuminate\Support\Str;
use PDO;

class GazetteerIndex
{
    public static function path(): string
    {
        return config('geo.gazetteer_path') ?: storage_path('app/geo/asean_places.sqlite');
    }

    public static function open(string $path): PDO
    {
        $db = new PDO('sqlite:'.$path, options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA busy_timeout=5000; PRAGMA synchronous=NORMAL');

        return $db;
    }

    public static function create(PDO $db): void
    {
        $db->exec(<<<'SQL'
            PRAGMA journal_mode=WAL;
            CREATE TABLE places (
                id INTEGER PRIMARY KEY, place_key TEXT UNIQUE, norm_name TEXT NOT NULL,
                name TEXT NOT NULL, subtitle TEXT NOT NULL, country_code TEXT NOT NULL,
                country_name TEXT NOT NULL, postal_code TEXT NOT NULL DEFAULT '',
                feature_rank INTEGER NOT NULL, population INTEGER NOT NULL DEFAULT 0,
                lat REAL NOT NULL, lng REAL NOT NULL
            );
            CREATE INDEX places_country_rank ON places (country_code, feature_rank DESC, population DESC);
            CREATE INDEX places_position ON places (country_code, lat, lng);
            CREATE INDEX places_dedupe ON places (country_code, norm_name, lat, lng);
            CREATE VIRTUAL TABLE places_fts USING fts5(
                name, subtitle, country_name, postal_code, content='places', content_rowid='id',
                tokenize='unicode61 remove_diacritics 2'
            );
            CREATE TRIGGER places_insert AFTER INSERT ON places BEGIN
                INSERT INTO places_fts(rowid,name,subtitle,country_name,postal_code)
                    VALUES(new.id,new.name,new.subtitle,new.country_name,new.postal_code);
            END;
            SQL);
    }

    public static function writer(PDO $db): \Closure
    {
        $insert = $db->prepare(<<<'SQL'
            INSERT OR IGNORE INTO places
                (place_key,norm_name,name,subtitle,country_code,country_name,postal_code,feature_rank,population,lat,lng)
            SELECT :key,:norm,:name,:subtitle,:code,:country,:postal,:rank,:population,:lat,:lng
            WHERE NOT EXISTS (
                SELECT 1 FROM places
                WHERE country_code=:code AND norm_name=:norm AND lat BETWEEN :south AND :north
                  AND ((lat-:lat)*(lat-:lat)*12364 + (lng-:lng)*(lng-:lng)*:lngScale) < 0.01
            )
            SQL);

        return static function (string $name, string $subtitle, string $code, string $country, string $postal, int $rank, int $population, float $lat, float $lng) use ($insert): void {
            $norm = self::normalize($name);
            if ($norm === '' || $norm === self::normalize($country)) {
                return;
            }
            $insert->execute([
                'key' => hash('sha256', implode('|', [$code, $norm, round($lat, 3), round($lng, 3)])),
                'norm' => $norm, 'name' => $name, 'subtitle' => $subtitle, 'code' => $code,
                'country' => $country, 'postal' => $postal, 'rank' => $rank, 'population' => $population,
                'lat' => $lat, 'lng' => $lng, 'south' => $lat - 0.00091, 'north' => $lat + 0.00091,
                'lngScale' => 12364 * cos(deg2rad($lat)) ** 2,
            ]);
        };
    }

    public static function normalize(string $name): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower(Str::ascii($name))) ?? '');
    }

    public static function subtitle(string $title, string ...$parts): string
    {
        $seen = [self::normalize($title) => true, '' => true];
        $clean = [];
        foreach ($parts as $part) {
            $key = self::normalize($part);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $clean[] = trim($part);
            }
        }

        return implode(', ', $clean);
    }
}
