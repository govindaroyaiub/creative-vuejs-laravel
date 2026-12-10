<?php

use App\Models\ReportDay;
use App\Services\Reporting\Extractors;
use App\Services\Reporting\ReportProcessor;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Ad requests + GAM impressions come from the General Data Download, so the
 * per-site "GAM - {site}" exports are no longer needed (still accepted).
 */
function makeGeneral(string $path, string $date): void
{
    $ss = new Spreadsheet();
    $ss->getActiveSheet()->fromArray([
        ['Ad unit (all levels)', 'Date', 'Total ad requests', 'Total fill rate', 'AdSense impressions', 'AdSense revenue', 'Ad Exchange impressions', 'Ad Exchange revenue', 'Ad Exchange average eCPM'],
        ['VM_F1Maximaal » F1M_desktop_top', $date, 1000, 0.9, 10, 0.1, 500, 1.0, 2],
        ['VM_F1Maximaal » F1M_mobile_sticky', $date, 2000, 0.9, 0, 0, 700, 2.0, 2],
        ['VDS_Topgear » TG_desktop_top', $date, 300, 0.9, 0, 0, 100, 0.5, 5],
        ['EHM_Eisma » OHO_desktop', $date, 50, 0.9, 0, 0, 20, 0.1, 5],
    ]);
    (new Xlsx($ss))->save($path);
    $ss->disconnectWorksheets();
}

it('sums ad requests and GAM impressions per site from the General Data Download', function () {
    $src = tempnam(sys_get_temp_dir(), 'gen');
    makeGeneral($src, '2026-12-07');

    $f1 = Extractors::gamAdRequests($src, 'f1maximaal');
    expect($f1)->toHaveCount(1)
        ->and($f1[0]['totalAdRequests'])->toEqual(3000)
        ->and($f1[0]['gamImpressions'])->toEqual(1210)
        ->and(Extractors::gamAdRequests($src, 'topgear')[0]['totalAdRequests'])->toEqual(300)
        ->and(Extractors::gamAdRequests($src, 'jfk'))->toBe([]);

    @unlink($src);
});

it('fills ad requests + Impressions Sold without the per-site GAM files', function () {
    $dir = storage_path('framework/testing/gam-general');
    is_dir($dir) ? array_map('unlink', glob("$dir/*") ?: []) : mkdir($dir, 0775, true);

    $date = now()->format('Y-m-d');
    $src = tempnam(sys_get_temp_dir(), 'gen');
    makeGeneral($src, $date);

    ReportProcessor::process([['name' => 'General Data Download for Publishers - 5 publishers (x).xlsx', 'path' => $src]], $dir);

    $day = fn (string $site) => ReportDay::where('site', $site)->whereDate('date', $date)->first();
    expect((int) $day('f1maximaal')->total_ad_requests)->toBe(3000)
        ->and((int) $day('f1maximaal')->impressions['gam'])->toBe(1210)
        ->and((int) $day('f1maximaal')->impressions_sold)->toBe(1210)
        ->and((int) $day('topgear')->total_ad_requests)->toBe(300)
        // Horses never had a per-site export; the General file covers it too.
        ->and((int) $day('horses')->total_ad_requests)->toBe(50)
        ->and((int) $day('horses')->impressions['gam'])->toBe(20);

    @unlink($src);
});

it('no longer lists the per-site GAM files as missing', function () {
    $m = new ReflectionMethod(\App\Http\Controllers\ReportingController::class, 'missingFromTypes');
    $missing = $m->invoke(app(\App\Http\Controllers\ReportingController::class), ['General Data Download (x).xlsx' => 'gam']);
    expect(implode('|', $missing))->not->toContain('GAM Ad Requests');
});
