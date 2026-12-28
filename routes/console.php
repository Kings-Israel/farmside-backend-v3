<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// There is no public sign-up, because every user can manage the whole site.
Artisan::command('user:create', function () {
    $input = [
        'name' => $this->ask('Name'),
        'email' => strtolower((string) $this->ask('Email')),
        'password' => $this->secret('Password'),
    ];

    $validator = Validator::make($input, [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users'],
        'password' => ['required', Password::defaults()],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    User::create($input);
    $this->info("{$input['email']} can now log in to the dashboard.");
})->purpose('Create a dashboard user');
