# Attributions and maintenance

FastCargo is maintained by [Leon-2157](https://github.com/Leon-2157). The [commit history](https://github.com/Leon-2157/fastCargo/commits) records changes and contributors. The [technology inventory](TECHNOLOGY.md) identifies resolved packages and maintainer-reported development tools.

| Component or material | Credit and source |
|---|---|
| Application framework and tooling | Laravel, Laravel Sanctum, Livewire, Spatie Laravel Permission, PHPUnit, Tailwind CSS and Vite. Package-level licensing and upstream repositories are recorded in the [Composer lockfile](../composer.lock) and [npm lockfile](../package-lock.json). |
| Mapping | MapLibre GL JS renders the maps. The active style credits OpenStreetMap contributors, Google map data or Esri imagery. Preserve these on-map credits. [Map source definitions](../resources/js/maps/map-style-vector.js) |
| Gazetteer | The optional ASEAN gazetteer import reads GeoNames country data. [GeoNames export](https://download.geonames.org/export/) · [Importer](../app/Console/Commands/SyncAseanGazetteerCommand.php) |
| Location and weather services | Esri ArcGIS supplies address lookup. Nominatim is an optional address provider. OpenWeather supplies forecast data. [OpenWeather forecast reference](https://openweathermap.org/forecast5) |
| Typography | The frontend requests Space Grotesk, Plus Jakarta Sans, Instrument Sans and JetBrains Mono through the Laravel Vite plugin’s Bunny Fonts integration. [Build configuration](../vite.config.js) |
| Icons | Font Awesome Free 5.12.0 by Fonticons. Its bundled notice identifies CC BY 4.0 for icons, SIL OFL 1.1 for fonts, and MIT for code. [Distributed notice](../public/assets/vendor/fontawesome/css/all.min.css) |
| QR decoding | jsQR 1.4.0 by Cosmo Wolfe decodes QR images for the operator scanner and payment settings. [Upstream project](https://github.com/cozmo/jsQR) · [Distributed Apache 2.0 license](../public/assets/dashboard/js/jsQR.LICENSE.txt) |
| Gateway dashboard | Alpine.js and Tailwind CSS. [Gateway third-party notices](../services/waG/THIRD_PARTY_NOTICES.md) |

Third-party material retains its upstream terms. The maintainer should verify provenance and redistribution terms for the bundled country-boundary dataset before redistributing it separately. [Geographic asset](../public/data/world-countries.geojson)
