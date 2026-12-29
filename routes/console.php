<?php

use App\Admin\CreateAccount;
use App\Admin\Settings\AdminSettings;
use App\Import\SftpImages;
use App\Media\MediaStorage;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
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

Artisan::command('comora:prune-notifications {--days= : Delete read notifications older than this many days}', function () {
    $days = (int) ($this->option('days') ?? app(AdminSettings::class)->pruneReadAfterDays());
    if ($days < 1) {
        $this->error('Số ngày phải lớn hơn 0.');

        return 1;
    }

    $deleted = DatabaseNotification::query()
        ->whereNotNull('read_at')
        ->where('read_at', '<', now()->subDays($days))
        ->delete();

    $this->info('Đã xóa '.$deleted.' thông báo đã đọc quá '.$days.' ngày.');

    return 0;
})->purpose('Delete read admin notifications older than the configured retention');

Artisan::command('comora:import-sftp-images', function () {
    if (! MediaStorage::enabled()) {
        $this->error('Kho ảnh S3 chưa được cấu hình.');

        return 1;
    }

    foreach (config('sftp.accounts') as $account => $email) {
        $result = app(SftpImages::class)->import($account, $email);
        $this->info("{$account}: {$result['done']} ảnh đã gắn, {$result['failed']} lỗi, {$result['waiting']} đang chờ.");
    }

    return 0;
})->purpose('Attach pictures uploaded over SFTP to products by SKU');

Schedule::command('comora:prune-notifications')->daily();
Schedule::command('comora:import-sftp-images')->everyMinute()->withoutOverlapping(60)
    ->when(fn (): bool => config('sftp.accounts') !== []);
