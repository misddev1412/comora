<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('persists a record in the PostgreSQL testing database', function (): void {
    $connection = DB::connection();

    expect($connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME))->toBe('pgsql')
        ->and($connection->scalar('select current_database()'))->toBe('comora_testing');

    $user = User::factory()->create();

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'email' => $user->email,
    ]);
});
