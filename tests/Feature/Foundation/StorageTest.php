<?php

namespace Tests\Feature\Foundation;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 1: private storage (identity proofs, documents, receipts, ID cards)
 * is not web-accessible; only the public disk is linked into /public.
 */
class StorageTest extends TestCase
{
    public function test_private_and_local_disks_are_outside_the_web_root(): void
    {
        $publicPath = realpath(public_path());

        foreach (['private', 'local'] as $disk) {
            $root = (string) config("filesystems.disks.{$disk}.root");
            $this->assertStringStartsWith(storage_path('app'), $root);
            $this->assertStringStartsNotWith((string) $publicPath, $root);
            $this->assertFalse((bool) config("filesystems.disks.{$disk}.serve"), "Disk [{$disk}] must not be served.");
            $this->assertArrayNotHasKey('url', (array) config("filesystems.disks.{$disk}"));
        }
    }

    public function test_no_file_serving_route_is_registered_for_non_public_disks(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.private'));
    }

    public function test_only_the_public_disk_is_symlinked(): void
    {
        $links = (array) config('filesystems.links');

        $this->assertCount(1, $links);
        $this->assertSame(storage_path('app/public'), array_values($links)[0]);
    }

    public function test_file_on_private_disk_cannot_be_fetched_over_http(): void
    {
        $name = 'phase1-probe-'.Str::random(12).'.txt';
        Storage::disk('private')->put("documents/{$name}", 'secret identity proof');

        try {
            $this->get("/storage/documents/{$name}")->assertNotFound();
            $this->get("/storage/private/documents/{$name}")->assertNotFound();
            $this->get("/storage/app/private/documents/{$name}")->assertNotFound();
            $this->get("/storage/../storage/app/private/documents/{$name}")->assertNotFound();
        } finally {
            Storage::disk('private')->delete("documents/{$name}");
        }
    }

    public function test_public_disk_url_is_under_storage(): void
    {
        $this->assertSame(config('app.url').'/storage/logo.png', Storage::disk('public')->url('logo.png'));
    }
}
