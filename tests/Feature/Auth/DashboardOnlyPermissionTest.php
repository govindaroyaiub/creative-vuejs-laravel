<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets a dashboard-only user ("/") see the dashboard and nothing else', function () {
    $user = User::factory()->create(['role' => 'user', 'permissions' => ['/']]);

    $this->actingAs($user)->get('/dashboard')->assertOk();
    foreach (['/previews', '/clients', '/user-managements/users', '/file-transfers', '/tasks'] as $page) {
        $this->actingAs($user)->get($page)->assertForbidden();
    }
});

it('still lets a section permission open its sub-pages, not look-alikes', function () {
    $user = User::factory()->create(['role' => 'user', 'permissions' => ['/', '/clients']]);

    $this->actingAs($user)->get('/clients')->assertOk();
    $this->actingAs($user)->get('/previews')->assertForbidden();
});
