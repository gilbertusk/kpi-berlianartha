<?php

declare(strict_types=1);

use App\Models\User;

it('sends guests from the root straight to the login page', function (): void {
    $this->get(route('home'))->assertRedirect('/login');
});

it('sends signed-in users from the root to their dashboard', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertRedirect(route('dashboard'));
});

it('shows the login page to guests', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('name="email"', escape: false)
        ->assertSee('name="password"', escape: false);
});

it('does not offer public self-registration', function (): void {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Guest',
        'email' => 'guest@example.test',
        'password' => 'irrelevant-password',
        'password_confirmation' => 'irrelevant-password',
    ])->assertNotFound();

    $this->assertGuest();
});

it('redirects guests away from protected pages', function (string $routeName): void {
    $this->get(route($routeName))->assertRedirect(route('login'));
})->with([
    'dashboard',
    'kpi.index',
    'approvals.index',
    'reports.index',
    'administration.index',
]);
