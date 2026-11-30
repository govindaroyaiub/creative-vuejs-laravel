<?php

declare(strict_types=1);

namespace Tests\Feature\Tasks;

use App\Models\Board;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** A board the user is a member of (the Tasks page only lists those). */
function boardFor(User $user, string $name, int $position): Board
{
    $board = Board::create(['user_id' => $user->id, 'name' => $name, 'position' => $position]);
    $board->members()->attach($user->id);

    return $board;
}

it('reopens the board this browser used last', function () {
    $user = User::factory()->admin()->create();
    boardFor($user, 'First', 1);
    $second = boardFor($user, 'Second', 2);

    // Opening a board remembers it...
    $this->actingAs($user)->get("/tasks/board/{$second->id}")
        ->assertOk()
        ->assertCookie('tasks_last_board', (string) $second->id);

    // ...and plain /tasks goes back to it.
    $this->actingAs($user)->withCookie('tasks_last_board', (string) $second->id)
        ->get('/tasks')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('board.id', $second->id));
});

it('ignores a remembered board the user cannot see', function () {
    $user = User::factory()->admin()->create();
    $first = boardFor($user, 'First', 1);
    $someoneElses = boardFor(User::factory()->admin()->create(), 'Not yours', 1);

    $this->actingAs($user)->withCookie('tasks_last_board', (string) $someoneElses->id)
        ->get('/tasks')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('board.id', $first->id));
});

it('switching boards replaces the remembered one', function () {
    $user = User::factory()->admin()->create();
    $mine = boardFor($user, 'My Board', 1);
    $security = boardFor($user, 'Security & access', 2);

    // Remembered: Security. Switch to My Board...
    $this->actingAs($user)->withCookie('tasks_last_board', (string) $security->id)
        ->get("/tasks/board/{$mine->id}")
        ->assertOk()
        ->assertCookie('tasks_last_board', (string) $mine->id);

    // ...as an Inertia (XHR) visit too, which is how the board switcher navigates.
    $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->actingAs($user)->withCookie('tasks_last_board', (string) $security->id)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version])
        ->get("/tasks/board/{$mine->id}")
        ->assertOk()
        ->assertCookie('tasks_last_board', (string) $mine->id);
});
