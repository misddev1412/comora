<?php

use App\Admin\CreateAccount;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('comora:make-admin {email}', function () {
    $email = strtolower(trim($this->argument('email')));
    $name = $this->ask('Tên quản trị viên');
    $password = $this->secret('Mật khẩu (tối thiểu 12 ký tự)');

    $validator = Validator::make(compact('email', 'name', 'password'), [
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'name' => ['required', 'string', 'max:255'],
        'password' => ['required', 'string', 'min:12', 'max:72'],
    ]);

    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }

    $user = app(CreateAccount::class)->create($validator->validated(), isAdmin: true, staffRole: null, actor: null);

    $this->info('Đã tạo tài khoản quản trị '.$user->email);

    return 0;
})->purpose('Create an authorized Comora admin account');
