<?php

namespace App\Services\ImageKit;

use ImageKit\ImageKit;

class DeleteService
{
    public function __construct(public $fileId = null, public $imageIds = null) {}

    public function run(): void
    {
        $imageKit = new ImageKit(
            config('services.imagekit.public_key'),
            config('services.imagekit.private_key'),
            config('services.imagekit.endpoint_key')
        );

        if ($this->fileId !== null) {
            $imageKit->deleteFile($this->fileId);
        }

        if ($this->imageIds !== null) {
            $imageKit->bulkDeleteFiles($this->imageIds);
        }
    }
}
