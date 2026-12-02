<?php

namespace Database\Factories;

use App\Models\FileUpload;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Registry rows only — no file is written to disk.
 *
 * @extends Factory<FileUpload>
 */
class FileUploadFactory extends Factory
{
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'disk' => 'private',
            'path' => 'documents/'.$uuid.'.pdf',
            'original_name' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'sha256' => hash('sha256', $uuid),
            'purpose' => 'identity_proof',
        ];
    }
}
