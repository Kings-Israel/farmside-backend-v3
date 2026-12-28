<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('there is no public sign-up', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    expect(User::count())->toBe(0);
});

test('dashboard users can be created from the command line', function () {
    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Test User')
        ->expectsQuestion('Email', 'Test@example.com')
        ->expectsQuestion('Password', 'a-long-password')
        ->assertSuccessful();

    $user = User::sole();
    expect($user->email)->toBe('test@example.com')
        ->and(Hash::check('a-long-password', $user->password))->toBeTrue();

    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Again')
        ->expectsQuestion('Email', 'test@example.com')
        ->expectsQuestion('Password', 'a-long-password')
        ->assertFailed();
});
