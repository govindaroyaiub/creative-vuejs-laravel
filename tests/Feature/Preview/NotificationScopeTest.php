<?php

declare(strict_types=1);

use App\Models\Client;
use App\Models\Notification;
use App\Models\User;
use App\Models\newPreview;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => Event::fake());

it('notifies only the people who can see the preview', function () {
    $staff = User::factory()->admin()->create(['client_id' => Client::factory()->create(['name' => 'Planet Nine'])->id]);
    $talpa = Client::factory()->create(['name' => 'Talpa']);
    $other = Client::factory()->create(['name' => 'Other']);

    $talpaUser = User::factory()->admin()->create(['client_id' => $talpa->id]);
    $otherUser = User::factory()->admin()->create(['client_id' => $other->id]);
    $teamGuest = User::factory()->admin()->create(['client_id' => $other->id]);
    $actor = User::factory()->admin()->create(['client_id' => $talpa->id]);

    $preview = newPreview::factory()->create(['client_id' => $talpa->id, 'team_members' => [$teamGuest->id]]);

    NotificationService::notifyPreviewUsers($preview->id, 'test', 'T', 'M', '/x', [], $actor->id);

    expect(Notification::pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$staff->id, $talpaUser->id, $teamGuest->id])->sort()->values()->all())
        ->and(Notification::where('user_id', $otherUser->id)->exists())->toBeFalse();
});

it('skips users without the notifications permission', function () {
    $talpa = Client::factory()->create(['name' => 'Talpa']);
    User::factory()->create(['client_id' => $talpa->id, 'permissions' => ['/previews']]);
    $preview = newPreview::factory()->create(['client_id' => $talpa->id]);

    NotificationService::notifyPreviewUsers($preview->id, 'test', 'T', 'M', '/x');

    expect(Notification::count())->toBe(0);
});
