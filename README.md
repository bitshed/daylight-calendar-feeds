# Daylight Calendar Feeds

Subscribable calendar feeds with one all-day event per day showing sunrise,
sunset, total daylight and how much daylight has been gained since the most
recent winter solstice.

```
Sunrise: 06:54:13 | Sunset: 19:06:37 | Extra 4h 38m 57s | Total Daylight: 12:12:24 | BST
```

The event notes repeat the figures one per line:

```
Sunrise: 06:54:13
Sunset: 19:06:37
Daylight: 12:12:24
Gained since solstice: 4h 38m 57s
Timezone: BST
```

Browse and subscribe at <https://daylight-calendar-feeds.bitshed.dev>.

## Requesting a location

[Open an issue](https://github.com/bitshed/daylight-calendar-feeds/issues) with
the place name, and its latitude and longitude if you know them.

## How it works

`bin/build` is a small PHP script with no runtime dependencies. For each
location in [`config.php`](config.php) it writes `dist/feeds/<slug>.ics`
covering the past week and the year ahead, then renders `dist/index.html`
listing every feed.

- The sun's position comes from the solar equations in Meeus, *Astronomical
  Algorithms* (the ones behind the NOAA solar calculator). Sunrise and sunset
  are the moments the top edge of the sun crosses the horizon, using the
  almanac convention of 34 arcminutes of refraction and a 16 arcminute solar
  radius. Each is found by following the sun through the local calendar day.
- "Gained" is today's daylight minus the daylight on the shortest day of the
  most recent winter: the day the solstice (December, or June south of the
  equator) falls on locally, or the day either side if that is shorter. The
  two figures come from the same model and agree to the second.
- Polar night and midnight sun are handled: a time that does not happen that
  day shows as `--:--:--`, and daylight as `00:00:00` or `24:00:00`.

### Accuracy

The figures agree with the NOAA equations to within a few seconds, and are
shown to the second so that day-to-day changes are visible. What you actually
see will differ by more than that: the model assumes a flat, unobstructed
horizon at sea level and a standard atmosphere, and one point stands in for a
whole town. Hills, buildings, altitude and the weather can each move a real
sunrise or sunset by a minute or more.

Within about half a degree of the equator the shortest days fall at the
equinoxes, not the solstice, so "gained" can be slightly negative there.

A GitHub Actions workflow rebuilds and deploys the site to GitHub Pages every
day at 00:30 UTC, and on every push to `main`.

## Adding a location

Append an entry to `locations` in `config.php`:

```php
[
    'slug' => 'bristol',              // becomes feeds/bristol.ics; never change it once published
    'name' => 'Bristol',
    'region' => 'England, United Kingdom',
    'latitude' => 51.4545,            // decimal degrees, north positive
    'longitude' => -2.5879,           // decimal degrees, east positive
    'timezone' => 'Europe/London',    // IANA identifier
],
```

## Development

Requires PHP 8.3 or later and Composer.

```bash
composer install
composer serve   # build into dist/ and preview at http://localhost:8000
composer build   # build into dist/ only
composer check   # PSR-12 (PHP_CodeSniffer), PHPStan at max level, Pest
```

## Deployment

1. In the repository's **Settings → Pages**, set **Source** to **GitHub Actions**.
2. Under **Custom domain**, enter `daylight-calendar-feeds.bitshed.dev` and save.
3. At the DNS provider for `bitshed.dev`, add a `CNAME` record for
   `daylight-calendar-feeds` pointing at `bitshed.github.io`. If the DNS is on
   Cloudflare, leave it **DNS only** (grey cloud) until GitHub has issued the
   certificate.
4. Once the DNS check passes, tick **Enforce HTTPS**.

GitHub disables scheduled workflows on public repositories after 60 days
without activity. The deploy workflow re-enables itself on every run to stop
that happening. If the feeds do stop updating, re-enable the workflow from the
**Actions** tab.

## Licence

[BSD 3-Clause](LICENSE)
