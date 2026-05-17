<?php

use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $this->get(route('register'));

    $response = $this->post(route('register.store'), [
        '_token' => session()->token(),
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'acepta_terminos' => 'on',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('registration requires terms acceptance', function () {
    $this->get(route('register'));

    $response = $this->from(route('register'))->post(route('register.store'), [
        '_token' => session()->token(),
        'name' => 'Test User',
        'email' => 'without-terms@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response
        ->assertSessionHasErrors('acepta_terminos')
        ->assertRedirect(route('register'));

    $this->assertGuest();
    expect(User::query()->where('email', 'without-terms@example.com')->exists())->toBeFalse();
});

test('registration stores legal acceptance evidence', function () {
    $this->get(route('register'));

    $response = $this->post(route('register.store'), [
        '_token' => session()->token(),
        'name' => 'Legal User',
        'email' => 'legal@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'acepta_terminos' => 'on',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'legal@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user?->terminos_aceptados_en)->not->toBeNull()
        ->and($user?->terminos_version)->toBe('v1.0')
        ->and($user?->terminos_aceptados_ip)->toBe('127.0.0.1');
});
