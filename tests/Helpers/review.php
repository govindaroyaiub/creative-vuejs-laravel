<?php

declare(strict_types=1);

/**
 * Shared setup for the review (comments, guests, round decisions) tests.
 */

use App\Models\BannerSize;
use App\Models\Client;
use App\Models\Guest;
use App\Models\User;
use App\Models\newBanner;
use App\Models\newCategory;
use App\Models\newFeedback;
use App\Models\newFeedbackSet;
use App\Models\newPreview;
use App\Models\newVersion;
use Illuminate\Support\Str;

/** A public preview with one round of two banners. */
function reviewTree(): array
{
    $client = Client::factory()->create(['name' => 'Talpa']);
    $preview = newPreview::factory()->create(['client_id' => $client->id, 'requires_login' => false]);
    $category = newCategory::create(['preview_id' => $preview->id, 'name' => 'Banners', 'type' => 'banner', 'is_active' => true]);
    $round = newFeedback::create(['category_id' => $category->id, 'name' => 'Round 1', 'description' => 'x', 'is_active' => true]);
    $set = newFeedbackSet::create(['feedback_id' => $round->id, 'name' => null]);
    $version = newVersion::create(['feedback_set_id' => $set->id, 'name' => null]);
    $size = BannerSize::create(['width' => 300, 'height' => 250]);
    $banner = newBanner::create(['version_id' => $version->id, 'name' => 'b', 'path' => 'uploads/banners/x/', 'size_id' => $size->id, 'file_size' => '1 KB', 'position' => 1]);

    return compact('client', 'preview', 'category', 'round', 'banner');
}

/** A verified guest and the device cookie GuestAuth would set. */
function verifiedGuest(string $email = 'sarah@talpa.nl'): array
{
    $guest = Guest::create(['name' => 'Sarah', 'email' => $email, 'verified_at' => now(), 'remember_token' => Str::random(60)]);
    $cookie = $guest->id.'|'.hash_hmac('sha256', 'guest:'.$guest->id, $guest->remember_token);

    return [$guest, $cookie];
}

function staffUser(): User
{
    return User::factory()->admin()->create(['client_id' => Client::factory()->create(['name' => 'Planet Nine'])->id]);
}

function commentOn(array $t, array $extra = []): array
{
    return array_merge(['feedback_id' => $t['round']->id, 'asset_type' => 'banner', 'asset_id' => $t['banner']->id, 'body' => 'Logo bigger please'], $extra);
}

