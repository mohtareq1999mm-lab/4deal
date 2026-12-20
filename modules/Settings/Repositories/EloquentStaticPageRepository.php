<?php

namespace Modules\Settings\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Models\StaticPage;

class EloquentStaticPageRepository implements StaticPageRepository
{
    public function all(): Collection
    {
        return StaticPage::query()->orderBy('id')->get();
    }

    public function findByKeyOrFail(string $key): StaticPage
    {
        return StaticPage::query()->where('key', $key)->firstOrFail();
    }

    public function lockByKeyOrFail(string $key): StaticPage
    {
        return StaticPage::query()->where('key', $key)->lockForUpdate()->firstOrFail();
    }

    public function saveDraft(StaticPage $page, array $content): StaticPage
    {
        foreach (array_diff(array_keys($page->getTranslations('draft')), array_keys($content)) as $language) {
            $page->forgetTranslation('draft', $language);
        }

        $page->setTranslations('draft', $content)->save();

        return $page;
    }

    public function publish(StaticPage $page): StaticPage
    {
        $draft = $page->getTranslations('draft');

        foreach (array_diff(array_keys($page->getTranslations('published')), array_keys($draft)) as $language) {
            $page->forgetTranslation('published', $language);
        }

        $page->setTranslations('published', $draft)->fill(['published_at' => now()])->save();

        return $page;
    }
}
