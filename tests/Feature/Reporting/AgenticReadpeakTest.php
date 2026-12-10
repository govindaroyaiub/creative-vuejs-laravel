<?php

use App\Models\ReportDay;
use App\Services\Reporting\CsvGenerator;
use App\Services\Reporting\Extractors;
use App\Services\Reporting\ReportProcessor;
use App\Services\Reporting\ReportStore;
use App\Services\Reporting\Reporting;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Agentic Deals (one GAM file, all sites) and Readpeak (F1Maximaal only):
 * revenue per site, and impressions into F1Maximaal's Impressions Sold, which
 * the Analytics f1.csv hands to ReportingServer's Trend sheet.
 */
function writeXlsx(string $path, array $rows): void
{
    $ss = new Spreadsheet();
    $ss->getActiveSheet()->fromArray($rows);
    (new Xlsx($ss))->save($path);
    $ss->disconnectWorksheets();
}

function makeAgentic(string $path, string $date): void
{
    writeXlsx($path, [
        ['Date', 'Ad unit (top level)', 'Order', 'Ad server impressions', 'Ad server clicks', 'Ad server CTR', 'Total revenue'],
        [$date, 'VM_F1Maximaal', 'mattsleeps.com - gam_a', 1000, 1, 0.001, 1.5],
        [$date, 'VM_F1Maximaal', 'mattsleeps.com - gam_b', 2000, 0, 0, 3.0],
        [$date, 'VDS_Topgear', 'mattsleeps.com - gam_a', 400, 0, 0, 0.6],
        [$date, 'RS_Racesport', 'mattsleeps.com - gam_a', 999, 0, 0, 9.0], // not one of our sites
    ]);
}

function makeReadpeak(string $path, string $date): void
{
    writeXlsx($path, [
        ['Date', 'Impressions', 'Clicks', 'Net revenue (EUR)'],
        [$date, 500, 3, 2.25],
    ]);
}

it('recognises both files, Agentic before the "GAM - " ad-requests rule', function () {
    expect(Reporting::detectFileType('Agentic (Nov 15, 2026 - Dec 8, 2026).xlsx'))->toBe('agentic')
        ->and(Reporting::detectFileType('GAM - Agentic Deals (Nov 15, 2026 - Dec 8, 2026).xlsx'))->toBe('agentic')
        ->and(Reporting::detectFileType('VDS - F1 Maximaal daily figures_2026-12-09T06_00_05.011726254Z.xlsx'))->toBe('readpeak')
        ->and(Reporting::detectFileType('Readpeak.xlsx'))->toBe('readpeak')
        // Unchanged neighbours.
        ->and(Reporting::detectFileType('GAM - Preferred and Guranteed Deals - RON (Nov 15, 2026 - Dec 8, 2026).xlsx'))->toBe('preferreddeals')
        ->and(Reporting::detectFileType('GAM - F1Maximaal (Dec 1, 2026 - Dec 8, 2026).xlsx'))->toBe('gam_f1m');
});

it('reads Agentic per site: F1 impressions + revenue, others revenue only', function () {
    $src = tempnam(sys_get_temp_dir(), 'ag');
    makeAgentic($src, '2026-12-07');

    $f1 = Extractors::agentic($src, 'f1maximaal');
    $tg = Extractors::agentic($src, 'topgear');

    expect($f1)->toHaveCount(1)
        ->and($f1[0]['impressions'])->toEqual(3000)
        ->and($f1[0]['revenue'])->toEqualWithDelta(4.5, 1e-9)
        ->and($tg[0]['impressions'])->toEqual(0)
        ->and($tg[0]['revenue'])->toEqualWithDelta(0.6, 1e-9)
        ->and(Extractors::agentic($src, 'jfk'))->toBe([]);

    @unlink($src);
});

it('adds Agentic + Readpeak to F1 Impressions Sold and the Analytics CSV', function () {
    $dir = storage_path('framework/testing/agentic-readpeak');
    is_dir($dir) ? array_map('unlink', glob("$dir/*") ?: []) : mkdir($dir, 0775, true);

    $date = now()->format('Y-m-d');
    $ag = tempnam(sys_get_temp_dir(), 'ag');
    $rp = tempnam(sys_get_temp_dir(), 'rp');
    makeAgentic($ag, $date);
    makeReadpeak($rp, $date);

    ReportProcessor::process([
        ['name' => 'Agentic (Dec 1, 2026 - Dec 8, 2026).xlsx', 'path' => $ag],
        ['name' => 'VDS - F1 Maximaal daily figures_2026-12-09.xlsx', 'path' => $rp],
    ], $dir);

    $day = fn (string $site) => ReportDay::where('site', $site)->whereDate('date', $date)->first();

    expect((float) $day('f1maximaal')->revenue['agentic'])->toEqualWithDelta(4.5, 1e-9)
        ->and((float) $day('f1maximaal')->revenue['readpeak'])->toEqualWithDelta(2.25, 1e-9)
        ->and((int) $day('f1maximaal')->impressions_sold)->toBe(3500)
        ->and((float) $day('topgear')->revenue['agentic'])->toEqualWithDelta(0.6, 1e-9)
        ->and((float) ($day('topgear')->revenue['readpeak'] ?? 0))->toEqual(0.0)
        ->and((int) $day('topgear')->impressions_sold)->toBe(0);

    // Canonical re-saved files for the ZIP: names ReportingServer will route.
    expect(is_file("$dir/Agentic.xlsx"))->toBeTrue()
        ->and(is_file("$dir/Readpeak.xlsx"))->toBeTrue();

    // The F1 Analytics CSV carries the new Impressions Sold.
    $store = ReportStore::load();
    $store['sites']['f1maximaal']['days'][$date]['analytics'] = [
        'views' => 1, 'activeUsers' => 1, 'viewsPerUser' => 1, 'avgEngagement' => 1,
        'eventCount' => 1, 'keyEvents' => 0, 'totalRevenue' => 0,
    ];
    expect(CsvGenerator::analytics($store, 'f1maximaal', $date, $date))->toContain('"3,500"');

    @unlink($ag);
    @unlink($rp);
});

it('keeps Agentic/Readpeak impressions when Adhese impressions are entered by hand', function () {
    $dir = storage_path('framework/testing/agentic-readpeak-adhese');
    is_dir($dir) ? array_map('unlink', glob("$dir/*") ?: []) : mkdir($dir, 0775, true);

    $date = now()->format('Y-m-d');
    $ag = tempnam(sys_get_temp_dir(), 'ag');
    makeAgentic($ag, $date);
    ReportProcessor::process([['name' => 'Agentic (x).xlsx', 'path' => $ag]], $dir);

    $this->actingAs(\App\Models\User::factory()->create(['permissions' => ['*'], 'email_verified_at' => now()]))
        ->post(route('reporting-save-adhese'), ['dateKey' => $date, 'adhese' => 100, 'site' => 'f1maximaal']);

    expect((int) ReportDay::where('site', 'f1maximaal')->whereDate('date', $date)->first()->impressions_sold)->toBe(3100);
    @unlink($ag);
});
