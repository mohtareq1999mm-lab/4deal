<?php

namespace Tests\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ADR 0001: controllers call a Service, the Service calls a Repository, only the Repository touches a Model.
 */
class ControllerLayeringTest extends TestCase
{
    /**
     * Controllers that may touch a Model directly, as 'relative/path.php' => reason. Keep empty.
     *
     * @var array<string, string>
     */
    private const ALLOWED = [];

    public function test_no_http_class_queries_a_model_directly(): void
    {
        $violations = [];

        foreach (glob(base_path('modules/*/Http/{,*/}*.php'), GLOB_BRACE) as $file) {
            $relative = str_replace('\\', '/', substr($file, strlen(base_path()) + 1));

            if (str_contains($relative, '/Http/Requests/') || array_key_exists($relative, self::ALLOWED)) {
                continue;
            }

            foreach ($this->directModelCalls((string) file_get_contents($file)) as $call) {
                $violations[] = "$relative: $call";
            }
        }

        $this->assertSame([], $violations, "Move these calls into a Repository:\n".implode("\n", $violations));
    }

    public function test_no_service_queries_a_model_directly(): void
    {
        $violations = [];

        foreach (glob(base_path('modules/*/Services/*.php')) as $file) {
            $relative = str_replace('\\', '/', substr($file, strlen(base_path()) + 1));

            // A Service may open DB::transaction, so only Model calls count here.
            foreach ($this->directModelCalls((string) file_get_contents($file), allowDb: true) as $call) {
                $violations[] = "$relative: $call";
            }
        }

        $this->assertSame([], $violations, "Move these calls into a Repository:\n".implode("\n", $violations));
    }

    public function test_no_command_or_job_queries_a_model_directly(): void
    {
        $violations = [];
        $files = glob(base_path('modules/*/{Console,Jobs}/*.php'), GLOB_BRACE) ?: [];

        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file, strlen(base_path()) + 1));

            foreach ($this->directModelCalls((string) file_get_contents($file), allowDb: true) as $call) {
                $violations[] = "$relative: $call";
            }
        }

        $this->assertNotEmpty($files, 'Expected at least one command to scan.');
        $this->assertSame([], $violations, "Commands and jobs call a Service, not a Model:\n".implode("\n", $violations));
    }

    public function test_scanner_finds_model_queries_and_the_db_facade(): void
    {
        $source = <<<'PHP'
        <?php
        use Modules\Admin\Models\Admin;
        use Illuminate\Support\Facades\DB;
        class FakeController
        {
            public function index(Admin $admin) { return Admin::query()->get() + DB::table('x')->get() + $admin->name; }
        }
        PHP;

        $this->assertSame(['Admin::query()', 'DB::'], $this->directModelCalls($source));
        $this->assertSame([], $this->directModelCalls("<?php\nuse Modules\\Admin\\Models\\Admin;\nclass Ok { public function show(Admin \$a) { return \$a; } }"));
        $this->assertSame(['Admin::query()'], $this->directModelCalls($source, allowDb: true), 'Services may use DB::transaction.');
        $this->assertSame([], $this->directModelCalls("<?php\nuse Modules\\Admin\\Models\\Admin;\nclass Ok { public function morph() { return Admin::class; } }"));
    }

    /**
     * @return list<string>
     */
    private function directModelCalls(string $source, bool $allowDb = false): array
    {
        $found = [];

        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;/m', $source, $imports, PREG_SET_ORDER);

        foreach ($imports as $import) {
            $class = $import[1];
            $alias = $import[2] ?? substr($class, (int) strrpos($class, '\\') + 1);

            if ($class === DB::class) {
                $isModel = ! $allowDb;
            } else {
                $isModel = class_exists($class) && is_subclass_of($class, Model::class);
            }

            if ($isModel && preg_match_all('/\b'.preg_quote($alias, '/').'::(\w*)/', $source, $calls, PREG_SET_ORDER)) {
                foreach ($calls as $call) {
                    // ::class and the pure static hash() helpers of a model run no query.
                    if (in_array($call[1], ['class', 'hash'], true)) {
                        continue;
                    }

                    $found[] = $class === DB::class ? 'DB::' : "$alias::{$call[1]}()";
                }
            }
        }

        return array_values(array_unique($found));
    }
}
