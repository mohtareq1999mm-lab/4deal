<?php

namespace Tests\Unit\Support;

use App\Support\Files\PrivateFileStore;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PrivateFileStoreTest extends TestCase
{
    private const TYPES = ['image/png' => 'png', 'application/pdf' => 'pdf'];

    public function test_the_type_comes_from_the_first_bytes_not_the_name(): void
    {
        $store = new PrivateFileStore;

        $this->assertSame('png', $store->extensionOf(UploadedFile::fake()->createWithContent('proof.pdf', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==')), self::TYPES, 100));
        $this->assertSame('pdf', $store->extensionOf(UploadedFile::fake()->createWithContent('a.png', "%PDF-1.4\n%%EOF"), self::TYPES, 100));
        $this->assertNull($store->extensionOf(UploadedFile::fake()->createWithContent('a.png', 'plain text'), self::TYPES, 100));
        $this->assertNull($store->extensionOf(UploadedFile::fake()->image('big.png', 20, 20)->size(200), self::TYPES, 100));
    }

    public function test_the_store_has_no_way_to_delete_a_file(): void
    {
        $this->assertSame([], array_values(array_filter(get_class_methods(PrivateFileStore::class), fn (string $method): bool => str_contains(strtolower($method), 'delete') || str_contains(strtolower($method), 'remove'))));
    }
}
