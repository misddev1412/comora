<?php

use App\Models\MediaFile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

it('limits media listings and file access to the uploading admin', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $visitor = User::factory()->create();
    $owner->forceFill(['is_admin' => true])->save();
    $other->forceFill(['is_admin' => true])->save();

    $file = $owner->mediaFiles()->create([
        'object_key' => 'private-media/'.$owner->id.'/test.pdf',
        'original_name' => 'test.pdf',
        'mime_type' => 'application/pdf',
        'size' => 128,
    ]);

    expect(MediaFile::ownedBy($owner)->sole()->id)->toBe($file->id)
        ->and(MediaFile::ownedBy($other)->exists())->toBeFalse()
        ->and(MediaFile::ownedBy($visitor)->exists())->toBeFalse()
        ->and(MediaFile::ownedBy(null)->exists())->toBeFalse()
        ->and(Gate::forUser($owner)->allows('view', $file))->toBeTrue()
        ->and(Gate::forUser($other)->allows('view', $file))->toBeFalse()
        ->and(Gate::forUser($visitor)->allows('create', MediaFile::class))->toBeFalse()
        ->and($file->publicUrl())->toBeNull();
});

it('serves an inline preview of a private image only to its owner', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));

    $owner = User::factory()->create(['is_admin' => true]);
    $other = User::factory()->create(['is_admin' => true]);
    $file = $owner->mediaFiles()->create([
        'object_key' => 'private-media/'.$owner->id.'/photo.png',
        'original_name' => 'photo.png',
        'mime_type' => 'image/png',
        'size' => 3,
    ]);
    $disk = Storage::fake('s3');
    $disk->put($file->object_key, 'PNG');
    $url = "/media/{$file->id}/preview";

    $this->get($url)->assertForbidden();
    $this->actingAs($other)->get($url)->assertForbidden();
    $this->actingAs($owner)->get($url)->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertStreamedContent('PNG');

    $file->update(['mime_type' => 'application/pdf']);
    $this->get($url)->assertNotFound();
});

it('filters the live editor library by owner, visibility, file type and search', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    config(['filesystems.disks.s3.url' => 'https://media.example.test']);

    $owner = User::factory()->create(['is_admin' => true]);
    $other = User::factory()->create(['is_admin' => true]);
    foreach ([
        [$owner, 'hero.png', 'image/png', true],
        [$owner, 'intro.mp4', 'video/mp4', true],
        [$owner, 'private.png', 'image/png', false],
        [$other, 'other.png', 'image/png', true],
    ] as [$user, $name, $mime, $public]) {
        $user->mediaFiles()->create([
            'object_key' => 'images/storefront/'.$name,
            'original_name' => $name,
            'mime_type' => $mime,
            'size' => 1024,
            'is_public' => $public,
        ]);
    }

    $this->getJson('/live-edit-storefront/media/image')->assertForbidden();
    $this->actingAs($owner)->getJson('/live-edit-storefront/media/image')
        ->assertOk()->assertJsonCount(1, 'files')->assertJsonPath('files.0.url', 'https://media.example.test/images/storefront/hero.png');
    $this->getJson('/live-edit-storefront/media/video?q=INTRO')
        ->assertOk()->assertJsonCount(1, 'files')->assertJsonPath('files.0.name', 'intro.mp4');
    $this->getJson('/live-edit-storefront/media/video?q=hero')->assertOk()->assertJsonCount(0, 'files');
    $this->getJson('/live-edit-storefront/media/unknown')->assertNotFound();
});
