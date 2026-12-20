<?php

namespace Modules\Settings\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Settings\Models\StaticPage;

interface StaticPageRepository
{
    /**
     * @return Collection<int, StaticPage>
     */
    public function all(): Collection;

    /**
     * @throws ModelNotFoundException
     */
    public function findByKeyOrFail(string $key): StaticPage;

    /**
     * Reads the row with a lock; call it inside a transaction.
     *
     * @throws ModelNotFoundException
     */
    public function lockByKeyOrFail(string $key): StaticPage;

    /**
     * @param  array<string, string>  $content  Language code to Markdown.
     */
    public function saveDraft(StaticPage $page, array $content): StaticPage;

    /**
     * Copies the draft over the published copy.
     */
    public function publish(StaticPage $page): StaticPage;
}
