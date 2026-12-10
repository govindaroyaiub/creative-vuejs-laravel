<?php

namespace App\Services\Reporting;

/**
 * One method per partner/report file, ported 1:1 from server.js. Each returns a
 * list of per-day rows with a CarbonImmutable 'date' plus numeric fields. Value
 * columns are read through Reporting::pick() so a "(EUR)"-style header rename
 * doesn't silently zero a partner.
 */
class Extractors
{
    /**
     * @param string $path     Absolute path to the file (CSV or XLSX both work).
     * @param string $filename Original filename — used to infer the site fallback.
     */
    public static function adhese(string $path, string $filename): array
    {
        $fname = mb_strtolower($filename);

        // TG / FL are checked first because some F1 filenames also contain 'adhese
        // gateway'. Anything that isn't explicitly TG or FL defaults to F1Maximaal
        // so a plainly-named file like "Adhese.csv" still routes correctly.
        if (str_contains($fname, 'adhese tg') || str_contains($fname, 'adhese topgear')) {
            $fallbackSite = 'topgear.nl';
        } elseif (str_contains($fname, 'adhese fl') || str_contains($fname, 'adhese festileaks')) {
            $fallbackSite = 'festileaks.com';
        } elseif (str_contains($fname, 'adhese jfk')) {
            $fallbackSite = 'jfk.nl';
        } else {
            $fallbackSite = 'f1maximaal.nl';
        }

        // SpreadsheetReader::rows() uses PhpSpreadsheet's IOFactory, which handles
        // both CSV and XLSX transparently — fixing the silent failure when the
        // Adhese platform exports XLSX instead of CSV.
        $rows = SpreadsheetReader::rows($path);

        $out = [];
        foreach ($rows as $r) {
            // pick() is case-insensitive and strips trailing "(EUR)"-style qualifiers.
            $date = Reporting::parseDate(Reporting::pick($r, 'date') ?? '');
            if (! $date) continue;

            // Try several common column names the Adhese platform uses for the site.
            $siteRaw = Reporting::pick($r, 'site', 'domain', 'publisher', 'website') ?? '';

            $out[] = [
                'date'    => $date,
                'site'    => mb_strtolower((string) $siteRaw) ?: $fallbackSite,
                'market'  => trim((string) (Reporting::pick($r, 'market.name', 'market') ?? '')),
                'revenue' => Reporting::stripNum(Reporting::pick($r, 'Paid Revenue', 'Revenue', 'Paid revenue')),
            ];
        }

        return $out;
    }

    /**
     * GA4 "Pages and screens: Content group" export, one property (site) per
     * file. CSV keeps the original text-based parser (needed for the leading
     * "#"-comment rows GA4's CSV export adds); XLSX goes through PhpSpreadsheet
     * with the same comment-row skip so both formats land on the same header.
     *
     * Routed by content, NOT by file extension — a real HTTP upload's temp path
     * (e.g. "phpB823.tmp") never carries the original ".csv"/".xlsx" extension,
     * so pathinfo() would always misroute a real upload to the XLSX branch.
     * That branch's own PhpSpreadsheet CSV fallback then mis-detects the
     * delimiter for this file, silently producing zero rows (no exception) —
     * a real upload of this file was doing nothing. XLSX files are ZIP
     * archives (start with "PK"); anything else here is the plain-text export.
     */
    public static function analytics(string $path): array
    {
        $isXlsx = str_starts_with((string) @file_get_contents($path, false, null, 0, 4), 'PK');
        $rows = $isXlsx
            ? self::analyticsXlsxRows($path)
            : SpreadsheetReader::csvRows(file_get_contents($path));

        $out = [];
        foreach ($rows as $r) {
            $d = Reporting::parseDate($r['Date'] ?? $r['date'] ?? '');
            if (! $d) continue;
            $out[] = [
                'date' => $d,
                'views' => Reporting::stripNum($r['Views'] ?? ''),
                'activeUsers' => Reporting::stripNum($r['Active users'] ?? ''),
                'viewsPerUser' => Reporting::stripNum($r['Views per active user'] ?? ''),
                'avgEngagement' => Reporting::stripNum($r['Average engagement time per active user'] ?? ''),
                'eventCount' => Reporting::stripNum($r['Event count'] ?? ''),
                'keyEvents' => Reporting::stripNum($r['Key events'] ?? ''),
                'totalRevenue' => Reporting::stripNum($r['Total revenue'] ?? ''),
            ];
        }

        return $out;
    }

    /** Same header-skip rule as {@see SpreadsheetReader::csvRows()}, sourced from an xlsx matrix. */
    private static function analyticsXlsxRows(string $path): array
    {
        $matrix = SpreadsheetReader::matrix($path);
        if (count($matrix) === 0) return [];

        $hi = 0;
        foreach ($matrix as $i => $row) {
            $first = trim((string) ($row[0] ?? ''));
            if ($first !== '' && ! str_starts_with($first, '#')) { $hi = $i; break; }
        }

        $headers = array_map(fn ($h) => trim((string) $h), $matrix[$hi]);
        $out = [];
        for ($i = $hi + 1; $i < count($matrix); $i++) {
            $row = [];
            foreach ($headers as $c => $h) {
                if ($h === '') continue;
                $row[$h] = $matrix[$i][$c] ?? '';
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Google AdSense "Report" export — one file, all sites, keyed by a `Site`
     * column carrying the full host (e.g. "www.f1maximaal.nl"). Matched loosely
     * (str_contains) so sub-domains like "forum.festileaks.com" fold into their
     * parent site and are summed per day.
     */
    public static function adsense(string $path, string $siteId): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            $site = Reporting::pick($r, 'Site', 'Domain', 'Publisher') ?? '';
            if (! Reporting::siteHostMatches($site, $siteId)) continue;
            $d = Reporting::parseDate(Reporting::pick($r, 'Date') ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Impressions'));
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Estimated earnings', 'Estimated Earnings in EUR'));
        }

        return array_values($byDate);
    }

    /**
     * GumGum export — one file, all sites, keyed by a `Zone` column carrying the
     * host. Ad Impressions feed Impressions Sold; Publisher Currency Revenue feeds
     * revenue. Loose host match, same as {@see adsense()}.
     */
    public static function gumgum(string $path, string $siteId): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            $zone = Reporting::pick($r, 'Zone', 'Site', 'Domain') ?? '';
            if (! Reporting::siteHostMatches($zone, $siteId)) continue;
            $d = Reporting::parseDate(Reporting::pick($r, 'Date') ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Ad Impressions'));
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Publisher Currency Revenue', 'Revenue'));
        }

        return array_values($byDate);
    }

    public static function seedtag(string $path, string $siteId): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! Reporting::siteHostMatches($r['Publisher'] ?? '', $siteId)) continue;
            $d = Reporting::parseDate($r['Date'] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Impressions'));
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Revenue'));
        }

        return array_values($byDate);
    }

    public static function teads(string $path, string $siteId): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! Reporting::siteHostMatches($r['Websites & Apps'] ?? '', $siteId)) continue;
            $d = Reporting::parseDate($r['Day'] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Sold Impressions'));
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Estimated Earnings in EUR', 'Estimated Earnings'));
        }

        return array_values($byDate);
    }

    public static function showheroes(string $path, string $siteId): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! Reporting::siteHostMatches($r['Site'] ?? '', $siteId)) continue;
            $dv = $r['Date and Time'] ?? '';
            if ($dv === '' || mb_strtolower((string) $dv) === 'totals') continue;
            $d = Reporting::parseDate($dv); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Ad Impressions'));
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Premium Revenue'));
        }

        return array_values($byDate);
    }

    public static function gam(string $path, string $siteId): array
    {
        $prefix = Reporting::SITES[$siteId]['gamPrefix'];
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! str_starts_with((string) ($r['Ad unit (all levels)'] ?? ''), $prefix)) continue;
            $d = Reporting::parseDate($r['Date'] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'revenue' => 0.0];
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'AdSense revenue'))
                + Reporting::stripNum(Reporting::pick($r, 'Ad Exchange revenue'));
        }

        return array_values($byDate);
    }

    public static function adform(string $path, string $siteId): array
    {
        $prefix = Reporting::SITES[$siteId]['adformPrefix'];
        if (! in_array('Sheet', SpreadsheetReader::sheetNames($path), true)) return [];
        $rows = SpreadsheetReader::matrix($path, 'Sheet');
        if (count($rows) < 4) return [];

        $headers = array_map(fn ($h) => trim((string) $h), $rows[2]);
        $lc = array_map('strtolower', $headers);
        $ci = fn (string $name) => array_search(strtolower($name), $lc, true);
        $dateIdx = $ci('Date');
        $placeIdx = $ci('Placement');
        $impIdx = $ci('Impressions');
        $revIdx = -1;
        foreach ($lc as $i => $h) {
            if (str_contains($h, 'revenue') && ! str_contains($h, 'available')) { $revIdx = $i; break; }
        }

        $byDate = [];
        for ($i = 3; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (! str_contains((string) ($row[$placeIdx] ?? ''), $prefix)) continue;
            $d = Reporting::parseDate($row[$dateIdx] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum($row[$impIdx] ?? '');
            $byDate[$k]['revenue'] += Reporting::stripNum($revIdx >= 0 ? ($row[$revIdx] ?? '') : '');
        }

        return array_values($byDate);
    }

    /**
     * Ogury revenue is in USD. $rate is either a callable (dateKey => USD→EUR
     * rate) — the live path, converting each row the way the Go ReportingServer
     * does: round(round(usd, 2) × rate, 2) — or a flat multiplier, kept for the
     * legacy parity fixture generated with a fixed rate.
     */
    public static function ogury(string $path, string $siteId, float|callable $rate): array
    {
        $site = Reporting::SITES[$siteId];
        // Ogury may still report a renamed site under its old host (jfk.men), so
        // match the site's former domains (aliases) as well.
        $assetMatches = array_map('mb_strtolower', [$site['oguryAsset'], ...($site['aliases'] ?? [])]);
        // New "Full Report" export: one row per ad unit, dated by "UTC Date", with
        // the publisher in "Asset name". Older exports used a "Statistics 1" sheet
        // keyed by "Asset"/"Date"; pick() tolerates either naming so both parse.
        // The selector still targets "statistics" (old data sheet) and otherwise
        // falls through to the new export's sole "Full Report" sheet — crucially
        // NOT matching the old format's "Report" metadata sheet.
        $rows = SpreadsheetReader::rows($path, ['contains' => 'statistics', 'fallbackIndex' => 1]);
        $byDate = [];
        foreach ($rows as $r) {
            $publisher = mb_strtolower((string) (Reporting::pick($r, 'Asset name', 'Asset') ?? ''));
            $matched = false;
            foreach ($assetMatches as $m) {
                if (str_contains($publisher, $m)) { $matched = true; break; }
            }
            if (! $matched) continue;
            $d = Reporting::parseDate(Reporting::pick($r, 'UTC Date', 'Date') ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Impressions'));
            $usd = Reporting::stripNum(Reporting::pick($r, 'Revenues', 'Revenue'));
            $byDate[$k]['revenue'] += is_callable($rate)
                ? round(round($usd, 2) * $rate($k), 2)
                : $usd * $rate;
        }

        return array_values($byDate);
    }

    /**
     * Ad requests + GAM impressions per day for one site, from the General Data
     * Download (the same file {@see gam()} reads revenue from). Summed over the
     * site's ad units; identical per day to GAM's per-site "GAM - {site}" export,
     * which is no longer needed. Same row shape as {@see gamF1m()}.
     */
    public static function gamAdRequests(string $path, string $siteId): array
    {
        $prefix = Reporting::SITES[$siteId]['gamPrefix'];
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! str_starts_with((string) ($r['Ad unit (all levels)'] ?? ''), $prefix)) continue;
            $d = Reporting::parseDate($r['Date'] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'totalAdRequests' => 0.0, 'gamImpressions' => 0.0];
            $byDate[$k]['totalAdRequests'] += Reporting::stripNum(Reporting::pick($r, 'Total ad requests'));
            $byDate[$k]['gamImpressions'] += Reporting::stripNum(Reporting::pick($r, 'Ad Exchange impressions'))
                + Reporting::stripNum(Reporting::pick($r, 'AdSense impressions'));
        }

        return array_values($byDate);
    }

    public static function gamF1m(string $path): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            $d = Reporting::parseDate($r['Date'] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] = [
                'date' => $d,
                'totalAdRequests' => Reporting::stripNum(Reporting::pick($r, 'Total ad requests')),
                'gamImpressions' => Reporting::stripNum(Reporting::pick($r, 'Ad Exchange impressions'))
                    + Reporting::stripNum(Reporting::pick($r, 'AdSense impressions')),
            ];
        }

        return array_values($byDate);
    }

    public static function outbrain(string $csv): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::csvRows($csv) as $r) {
            $pub = mb_strtolower((string) ($r['Publisher'] ?? ''));
            if ($pub !== '' && ! str_contains($pub, 'f1maximaal')) continue;
            $d = Reporting::parseDate($r['Day'] ?? ''); if (! $d) continue;
            $byDate[Reporting::dateKey($d)] = [
                'date' => $d,
                'impressions' => Reporting::stripNum(Reporting::pick($r, 'Paid Pageviews')),
                'revenue' => Reporting::stripNum(Reporting::pick($r, 'Revenue')),
            ];
        }

        return array_values($byDate);
    }

    public static function impressionsF1(string $path): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            $d = Reporting::parseDate($r['Date'] ?? ''); if (! $d) continue;
            $byDate[Reporting::dateKey($d)] = [
                'date' => $d,
                'adhese' => Reporting::stripNum(Reporting::pick($r, 'Adhese')),
            ];
        }

        return array_values($byDate);
    }

    /**
     * GAM "Preferred and Guranteed Deals - RON": one file for every site, each
     * row's "Ad unit (all levels)" starting with the site's GAM name (same as the
     * GAM download). Revenue for every site; impressions only for F1Maximaal
     * (they count towards its Impressions Sold, other sites take revenue only).
     * The older F1-only export has the same columns and still works.
     */
    public static function preferredDeals(string $path, string $siteId = 'f1maximaal'): array
    {
        $prefix = Reporting::SITES[$siteId]['gamPrefix'];
        $withImpressions = $siteId === 'f1maximaal';
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! str_starts_with((string) ($r['Ad unit (all levels)'] ?? ''), $prefix)) continue;
            $d = Reporting::parseDate($r['Date'] ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            if ($withImpressions) {
                $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Ad server impressions'));
            }
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Ad server CPM and CPC revenue', 'Total revenue'));
        }

        return array_values($byDate);
    }

    /**
     * GAM "Agentic Deals" export: one file for every site, each row's
     * "Ad unit (top level)" being the site's GAM name (VM_F1Maximaal, VDS_Topgear,
     * VDS_Jfk). Several rows per day (one per order) are summed. Revenue for every
     * site; impressions only for F1Maximaal, same as Preferred Deals.
     */
    public static function agentic(string $path, string $siteId): array
    {
        $prefix = Reporting::SITES[$siteId]['gamPrefix'];
        $withImpressions = $siteId === 'f1maximaal';
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            if (! str_starts_with((string) (Reporting::pick($r, 'Ad unit (top level)', 'Ad unit') ?? ''), $prefix)) continue;
            $d = Reporting::parseDate(Reporting::pick($r, 'Date') ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            if ($withImpressions) {
                $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Ad server impressions'));
            }
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Total revenue'));
        }

        return array_values($byDate);
    }

    /**
     * Readpeak "VDS - F1 Maximaal daily figures" export: F1Maximaal only, no site
     * column, one row per day (Date | Impressions | Clicks | Net revenue (EUR)).
     */
    public static function readpeak(string $path): array
    {
        $byDate = [];
        foreach (SpreadsheetReader::rows($path) as $r) {
            $d = Reporting::parseDate(Reporting::pick($r, 'Date') ?? ''); if (! $d) continue;
            $k = Reporting::dateKey($d);
            $byDate[$k] ??= ['date' => $d, 'impressions' => 0.0, 'revenue' => 0.0];
            $byDate[$k]['impressions'] += Reporting::stripNum(Reporting::pick($r, 'Impressions'));
            $byDate[$k]['revenue'] += Reporting::stripNum(Reporting::pick($r, 'Net revenue', 'Revenue'));
        }

        return array_values($byDate);
    }
}
