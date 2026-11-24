<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\ActiveServiceCountryService;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\Geo\GazetteerIndex;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SQLite3;
use Throwable;
use ZipArchive;

class SyncAseanGazetteerCommand extends Command
{
    protected $signature = 'geo:sync-asean';

    protected $description = 'Rebuild the ASEAN address index from GeoNames and FastCargo hubs';

    private const SOURCE = 'https://download.geonames.org/export/';

    private string $workspace;

    public function handle(CountryDirectoryService $directory): int
    {
        $target = GazetteerIndex::path();
        File::ensureDirectoryExists(dirname($target).'/tmp');
        $lock = fopen(dirname($target).'/tmp/sync.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Another gazetteer sync is already running.');

            return self::FAILURE;
        }

        $this->workspace = dirname($target).'/tmp/build-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->workspace);
        $build = $this->workspace.'/places.sqlite';
        try {
            $db = GazetteerIndex::open($build);
            GazetteerIndex::create($db);
            $db->beginTransaction();
            $write = GazetteerIndex::writer($db);
            foreach (Port::orderBy('id')->cursor() as $port) {
                $write($port->name, GazetteerIndex::subtitle($port->name, $port->city), $port->country_code, $directory->countryName($port->country_code, 'en'), '', 100, 0, $port->latitude, $port->longitude);
            }
            $admin = $this->administrativeNames();
            foreach (ActiveServiceCountryService::ASEAN_CORE as $code) {
                $this->line("Indexing {$directory->countryName($code, 'en')}");
                $country = $directory->countryName($code, 'en');
                $this->indexCountry($code, $country, $admin, $write);
                $this->indexPostal($code, $country, $write);
            }
            $db->exec("INSERT INTO places_fts(places_fts) VALUES('optimize')");
            $db->commit();
            $count = $db->query('SELECT count(*) FROM places')->fetchColumn();
            if ($count <= 50000) {
                throw new RuntimeException("GeoNames data incomplete: {$count} indexed places.");
            }
            unset($write, $db);
            $this->publish($build, $target);
            $this->info("Indexed {$count} places. Source: GeoNames (CC BY 4.0) and FastCargo hubs.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            unset($write, $db);
            File::deleteDirectory($this->workspace);
            fclose($lock);
        }
    }

    private function publish(string $build, string $target): void
    {
        if (! is_file($target)) {
            if (! rename($build, $target)) {
                throw new RuntimeException('Could not publish the gazetteer.');
            }

            return;
        }

        $source = new SQLite3($build, SQLITE3_OPEN_READONLY);
        $destination = new SQLite3($target, SQLITE3_OPEN_READWRITE);
        $destination->busyTimeout(5000);
        if (! $source->backup($destination)) {
            throw new RuntimeException('Could not replace the gazetteer. Existing data was retained.');
        }
    }

    private function download(string $resource, string $name): string
    {
        $file = $this->workspace.'/'.$name;
        Http::withoutRedirecting()->connectTimeout(10)->timeout(180)->retry(3, 500)
            ->withOptions(['sink' => $file])->get(self::SOURCE.$resource)->throw();

        return $file;
    }

    private function administrativeNames(): array
    {
        $names = [];
        foreach (['admin1CodesASCII.txt', 'admin2Codes.txt'] as $name) {
            $stream = fopen($this->download('dump/'.$name, $name), 'rb');
            try {
                while (($line = fgets($stream)) !== false) {
                    [$id, $name, $ascii] = explode("\t", trim($line));
                    if (in_array(substr($id, 0, 2), ActiveServiceCountryService::ASEAN_CORE, true)) {
                        $names[$id] = $ascii ?: $name;
                    }
                }
            } finally {
                fclose($stream);
            }
        }

        return $names;
    }

    private function indexCountry(string $code, string $country, array $admin, \Closure $write): void
    {
        $zip = $this->download("dump/{$code}.zip", $code.'.zip');
        foreach ($this->rows($zip, $code.'.txt') as $row) {
            $key = "{$code}.{$row[10]}.{$row[11]}";
            if ($row[6] === 'A' && in_array($row[7], ['ADM3', 'ADM4'], true)) {
                $admin[$key.'.'.$row[12].($row[7] === 'ADM4' ? '.'.$row[13] : '')] = $this->latinName($row);
            }
        }

        foreach ($this->rows($zip, $code.'.txt') as $row) {
            $rank = $this->rank($row[6], $row[7], (int) $row[14]);
            if ($rank === 0 || $row[8] !== $code) {
                continue;
            }

            $region = "{$code}.{$row[10]}";
            $district = "{$region}.{$row[11]}";
            $subdistrict = "{$district}.{$row[12]}";
            $name = $this->latinName($row);
            $subtitle = GazetteerIndex::subtitle($name, $admin[$subdistrict] ?? '', $admin[$district] ?? '', $admin[$region] ?? '');
            $write($name, $subtitle, $code, $country, '', $rank, (int) $row[14], (float) $row[4], (float) $row[5]);
        }
    }

    private function latinName(array $row): string
    {
        return preg_match('/^[\p{Latin}\p{M}\p{N}\p{P}\p{Zs}]+$/u', $row[1]) ? $row[1] : $row[2];
    }

    private function rank(string $class, string $code, int $population): int
    {
        return match (true) {
            $code === 'PPLC' => 110,
            $class === 'P' && ($code === 'PPLA' || $population > 100000) => 95,
            $class === 'P' && ! in_array($code, ['PPLQ', 'PPLH', 'PPLX'], true) => 60,
            in_array($code, ['ADM1', 'ADM2'], true) => 85,
            in_array($code, ['ADM3', 'ADM4'], true) => 65,
            in_array($code, ['AIRP', 'PRT'], true) => 100,
            in_array($code, ['RSTN', 'INDS', 'UNIV', 'HOSP', 'MALL', 'BLDG', 'HTL', 'RD', 'ST'], true) => 75,
            default => 0,
        };
    }

    private function indexPostal(string $code, string $country, \Closure $write): void
    {
        try {
            $zip = $this->download("zip/{$code}.zip", $code.'-postal.zip');
        } catch (RequestException $exception) {
            if ($exception->response->status() !== 404) {
                throw $exception;
            }
            $this->warn("GeoNames does not publish postal data for {$country}.");

            return;
        }

        foreach ($this->rows($zip, $code.'.txt', 11) as $row) {
            if ($row[0] === $code && is_numeric($row[9]) && is_numeric($row[10])) {
                $write($row[2], GazetteerIndex::subtitle($row[2], $row[7], $row[5], $row[3], $row[1]), $code, $country, $row[1], 55, 0, (float) $row[9], (float) $row[10]);
            }
        }
    }

    private function rows(string $path, string $member, int $minColumns = 19): iterable
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException("Invalid GeoNames archive: {$path}");
        }
        $stream = $archive->getStream($member);
        if ($stream === false) {
            throw new RuntimeException("Missing {$member} in GeoNames archive.");
        }
        try {
            while (($line = fgets($stream)) !== false) {
                $row = explode("\t", rtrim($line, "\r\n"));
                if (count($row) >= $minColumns) {
                    yield $row;
                }
            }
        } finally {
            fclose($stream);
            $archive->close();
        }
    }
}
