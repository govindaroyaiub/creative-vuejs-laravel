<?php

use App\Models\ReportDay;
use App\Services\Reporting\Extractors;
use App\Services\Reporting\ReportProcessor;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * "GAM - Preferred and Guranteed Deals - RON" covers every site, told apart by
 * the ad unit's GAM name. F1Maximaal takes impressions + revenue; every other
 * site takes the revenue only (its Impressions Sold does not change).
 */
const PD_ALL_NAME = 'GAM - Preferred and Guranteed Deals - RON (Nov 15, 2026 - Dec 8, 2026).xlsx';

function makeAllSitesPreferredDeals(string $path, string $date): void
{
    $ss = new Spreadsheet();
    $ss->getActiveSheet()->fromArray([
        ['Ad unit (all levels)', 'Date', 'Ad server impressions', 'Ad server CPM and CPC revenue', 'Total revenue'],
        ['VM_F1Maximaal » F1M_desktop_article_top_horizontal_alpha', $date, 100, 0.5, 0.5],
        ['VM_F1Maximaal » F1M_mobile_article_in-content_mixed_repeater', $date, 200, 1.0, 1.0],
        ['VDS_Topgear » TG_desktop_article_top', $date, 300, 2.0, 2.0],
        ['VDS_Jfk » JFK_mobile_article', $date, 40, 0.25, 0.25],
        ['EHM_Eisma » OHO_desktop_ros_bot_marketing_square_bravo', $date, 3, 0.01, 0.01],
        ['FL_Festileaks » FL_desktop_home', $date, 50, 0.3, 0.3],
        ['RS_Racesport » RS_desktop', $date, 999, 9.0, 9.0],   // not one of our sites
        ['Info_Podiuminfo', $date, 999, 9.0, 9.0],
    ]);
    (new Xlsx($ss))->save($path);
    $ss->disconnectWorksheets();
}

it('reads each site from the all-sites file: F1 impressions + revenue, others revenue only', function () {
    $src = tempnam(sys_get_temp_dir(), 'pd');
    makeAllSitesPreferredDeals($src, '2026-12-07');

    $f1 = Extractors::preferredDeals($src, 'f1maximaal');
    $tg = Extractors::preferredDeals($src, 'topgear');

    expect($f1)->toHaveCount(1)
        ->and($f1[0]['impressions'])->toEqual(300)
        ->and($f1[0]['revenue'])->toEqualWithDelta(1.5, 1e-9)
        ->and($tg[0]['impressions'])->toEqual(0)
        ->and($tg[0]['revenue'])->toEqualWithDelta(2.0, 1e-9)
        ->and(Extractors::preferredDeals($src, 'jfk')[0]['revenue'])->toEqualWithDelta(0.25, 1e-9)
        ->and(Extractors::preferredDeals($src, 'horses')[0]['revenue'])->toEqualWithDelta(0.01, 1e-9)
        ->and(Extractors::preferredDeals($src, 'festileaks')[0]['revenue'])->toEqualWithDelta(0.3, 1e-9);

    @unlink($src);
});

it('stores Preferred Deals revenue for every site after an upload', function () {
    $dir = storage_path('framework/testing/preferred-deals-all-sites');
    is_dir($dir) ? array_map('unlink', glob("$dir/*") ?: []) : mkdir($dir, 0775, true);

    $date = now()->format('Y-m-d');
    $src = tempnam(sys_get_temp_dir(), 'pd');
    makeAllSitesPreferredDeals($src, $date);

    ReportProcessor::process([['name' => PD_ALL_NAME, 'path' => $src]], $dir);

    $day = fn (string $site) => ReportDay::where('site', $site)->whereDate('date', $date)->first();

    expect((float) $day('f1maximaal')->revenue['preferredDeals'])->toEqualWithDelta(1.5, 1e-9)
        ->and((int) $day('f1maximaal')->impressions['preferredDeals'])->toBe(300)
        ->and((int) $day('f1maximaal')->impressions_sold)->toBe(300)
        ->and((float) $day('topgear')->revenue['preferredDeals'])->toEqualWithDelta(2.0, 1e-9)
        ->and((int) ($day('topgear')->impressions['preferredDeals'] ?? 0))->toBe(0)
        ->and((int) $day('topgear')->impressions_sold)->toBe(0)
        ->and((float) $day('jfk')->revenue['preferredDeals'])->toEqualWithDelta(0.25, 1e-9)
        ->and((float) $day('festileaks')->revenue['preferredDeals'])->toEqualWithDelta(0.3, 1e-9);

    expect(is_file("$dir/PreferredDeals.xlsx"))->toBeTrue();
    @unlink($src);
});
