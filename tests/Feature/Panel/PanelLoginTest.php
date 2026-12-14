<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Models\Admin;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

it('shows the panel login page to guests', function () {
    $this->get('/admin/login')->assertOk();
});

it('redirects guests away from the panel', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets an authenticated admin reach the panel', function () {
    $admin = Admin::factory()->owner()->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
});

it('remembers admins by default after a successful login', function () {
    $admin = Admin::factory()->owner()->create();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->assertSet('data.remember', true)
        ->set('data.email', $admin->email)
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin, 'web');
    expect($admin->fresh()->getRememberToken())->not->toBeEmpty();
});

it('allows admins to opt out of remembered login on shared devices', function () {
    $admin = Admin::factory()->owner()->create(['remember_token' => null]);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->set('data.email', $admin->email)
        ->set('data.password', 'password')
        ->set('data.remember', false)
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin, 'web');
    expect($admin->fresh()->getRememberToken())->toBeNull();
});

it('restores a remembered admin after session loss and revokes the token on logout', function () {
    $admin = Admin::factory()->owner()->create();
    $guard = Auth::guard('web');
    $guard->login($admin, true);
    $cookieName = $guard->getRecallerName();
    $cookieValue = Cookie::queued($cookieName)->getValue();
    $originalToken = $admin->fresh()->getRememberToken();

    // Simulate a new browser session with only the persistent cookie remaining.
    session()->invalidate();
    Auth::forgetGuards();

    $this->withCookie($cookieName, $cookieValue)->get('/admin')->assertOk();
    $this->assertAuthenticatedAs($admin, 'web');

    $this->post('/admin/logout')->assertRedirect();
    $this->assertGuest('web');
    expect($admin->fresh()->getRememberToken())->not->toBe($originalToken);

    // Even a retained copy of the old cookie can no longer sign in.
    session()->invalidate();
    Auth::forgetGuards();
    $this->withCookie($cookieName, $cookieValue)->get('/admin')->assertRedirect('/admin/login');
});

it('does not register authenticator-app providers for the admin panel', function () {
    expect(Filament::getPanel('admin')->getMultiFactorAuthenticationProviders())->toBeEmpty();
});

it('allows previously enrolled admins to sign in without an authenticator challenge', function () {
    $admin = Admin::factory()->owner()->create();
    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->set('data.email', $admin->email)
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin, 'web');
});
