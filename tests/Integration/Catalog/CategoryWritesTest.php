<?php

namespace Tests\Integration\Catalog;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Catalog\Events\CategorySubtreeMoved;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Services\CategoryTree;
use RuntimeException;
use Tests\TestCase;

class CategoryWritesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        app(CategoryTree::class)->forget();
    }

    public function test_t_c_e2_01_01_categories_table_has_the_tree_columns(): void
    {
        $this->assertSame(
            ['id', 'parent_id', 'name', 'image_path', 'position', 'hidden_at', 'restricted', 'created_at', 'updated_at'],
            Schema::getColumnListing('categories'),
        );
    }

    public function test_t_c_e2_01_03_a_failed_write_leaves_no_row_and_no_file(): void
    {
        $this->app->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function __construct() {}

            public function log(...$arguments): never
            {
                throw new RuntimeException('audit down');
            }
        });

        try {
            app(CategoryService::class)->create(Admin::factory()->create(), ['ar' => 'سيارات'], null, UploadedFile::fake()->image('a.jpg'));
            $this->fail('The write should have failed.');
        } catch (RuntimeException) {
            $this->assertSame(0, Category::count());
            $this->assertSame([], Storage::disk('media')->allFiles());
        }
    }

    public function test_t_c_e2_01_05_a_write_clears_the_cached_tree(): void
    {
        $service = app(CategoryService::class);
        $admin = Admin::factory()->create();
        $this->assertSame([], $service->tree());

        $service->create($admin, ['ar' => 'سيارات'], null, UploadedFile::fake()->image('a.jpg'));

        $this->assertCount(1, $service->tree());
    }

    public function test_t_c_e2_01_05_rename_replace_image_and_reorder_clear_the_cached_tree(): void
    {
        $service = app(CategoryService::class);
        $admin = Admin::factory()->create();
        $first = $service->create($admin, ['ar' => 'أول'], null, UploadedFile::fake()->image('a.jpg'));
        $second = $service->create($admin, ['ar' => 'ثان'], null, UploadedFile::fake()->image('b.jpg'));

        $this->assertSame('أول', $service->tree()[0]['name']['ar']);
        $service->rename($admin, $first, ['ar' => 'جديد']);
        $this->assertSame('جديد', $service->tree()[0]['name']['ar']);

        $oldUrl = $service->tree()[0]['image_url'];
        $service->replaceImage($admin, $first, UploadedFile::fake()->image('c.png'));
        $this->assertNotSame($oldUrl, $service->tree()[0]['image_url']);

        $service->reorder($admin, null, [$second->id, $first->id]);
        $this->assertSame($second->id, $service->tree()[0]['id']);
    }

    public function test_t_c_e2_01_11_unknown_parent_is_refused_inside_the_transaction(): void
    {
        $this->expectException(ApiException::class);

        app(CategoryService::class)->create(Admin::factory()->create(), ['ar' => 'سيارات'], 9999, UploadedFile::fake()->image('a.jpg'));
    }

    public function test_hide_show_and_remove_lock_the_row(): void
    {
        $service = app(CategoryService::class);
        $admin = Admin::factory()->create();
        $category = Category::factory()->create();
        $locks = 0;
        DB::listen(function ($query) use (&$locks, $category): void {
            if (str_contains(strtolower($query->sql), 'for update') && str_contains($query->sql, 'categories') && in_array($category->id, $query->bindings, true)) {
                $locks++;
            }
        });

        $service->hide($admin, $category);
        $service->show($admin, $category);
        $service->remove($admin, $category);

        $this->assertSame(3, $locks);
        $this->assertNull(Category::find($category->id));
    }

    public function test_a_failed_audit_keeps_the_category_and_its_image(): void
    {
        Storage::disk('media')->put('categories/keep.jpg', 'x');
        $category = Category::factory()->create(['image_path' => 'categories/keep.jpg']);
        $this->app->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function __construct() {}

            public function log(...$arguments): never
            {
                throw new RuntimeException('audit down');
            }
        });

        try {
            app(CategoryService::class)->remove(Admin::factory()->create(), $category);
            $this->fail('Expected the audit failure.');
        } catch (RuntimeException) {
        }

        $this->assertNotNull(Category::find($category->id));
        Storage::disk('media')->assertExists('categories/keep.jpg');
    }

    public function test_move_takes_the_tree_lock_first_then_the_moved_row_and_the_target_in_id_order(): void
    {
        $service = app(CategoryService::class);
        $low = Category::factory()->create();
        $high = Category::factory()->create();
        $locked = [];
        DB::listen(function ($query) use (&$locked): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'for update') && str_contains($sql, 'categories') && ! str_contains($sql, 'parent_id')) {
                $locked[] = str_contains($sql, 'order by') ? 'tree' : $query->bindings[0];
            }
        });

        $service->move(Admin::factory()->create(), $high, $low->id);

        $this->assertSame(['tree', $low->id, $high->id], $locked);
    }

    public function test_a_failed_audit_rolls_the_move_back_and_dispatches_nothing(): void
    {
        Event::fake([CategorySubtreeMoved::class]);
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $this->app->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function __construct() {}

            public function log(...$arguments): never
            {
                throw new RuntimeException('audit down');
            }
        });

        try {
            app(CategoryService::class)->move(Admin::factory()->create(), $sub, null);
            $this->fail('Expected the audit failure.');
        } catch (RuntimeException) {
        }

        $this->assertSame($main->id, $sub->fresh()->parent_id);
        Event::assertNotDispatched(CategorySubtreeMoved::class);
    }
}
