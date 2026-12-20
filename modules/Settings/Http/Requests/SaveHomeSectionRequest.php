<?php

namespace Modules\Settings\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Settings\Enums\HomeSectionType;
use Modules\Settings\Models\HomeSection;

/**
 * Create (`POST`) and edit (`PUT`) of a home section. The fields depend on the type: a banner takes `upload_id`, `link`
 * and the alt text, categories take `category_ids`, the paid ads slider takes its title and a text block takes its
 * Markdown. A `PUT` changes only the keys it sends, and the type never changes.
 */
class SaveHomeSectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $type = $creating ? $this->input('type') : HomeSection::query()->find($this->route('section'))?->type->value;
        $required = $creating ? 'required' : 'sometimes';

        $rules = [
            /**
             * The section type, sent on create only: `banner`, `categories`, `ads_slider` or `text`.
             *
             * @example text
             */
            'type' => $creating ? ['required', 'string', Rule::enum(HomeSectionType::class)] : ['prohibited'],
            /**
             * Hide the section from the home page. Default false.
             *
             * @example false
             */
            'is_hidden' => ['sometimes', 'boolean'],
            /**
             * First visible hour, Cairo time, `Y-m-dTH:00`. Null for no start.
             *
             * @example 2026-12-25T14:00
             */
            'starts_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:00'],
            /**
             * Last visible hour ends here (the section is gone from this hour), Cairo time, `Y-m-dTH:00`. Null for no end.
             *
             * @example 2026-12-31T00:00
             */
            'ends_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:00'],
        ];

        $text = ['content' => [$required, 'array'], 'content.ar' => [new ArabicRequired, 'max:20000'], 'content.en' => ['nullable', 'string', 'max:20000']];

        // `content.ar` runs even when missing, so it is added only when the content is sent or the section is new.
        if (! $creating && ! $this->has('content')) {
            $text = [];
        }

        return $rules + match ($type) {
            'banner' => [
                /**
                 * The `upload_id` of a banner image uploaded with `POST /admin/home/banner-uploads`.
                 *
                 * @example 12
                 */
                'upload_id' => [$required, 'integer', 'min:1'],
                /**
                 * Where the banner leads (http or https). Optional.
                 *
                 * @example https://example.com/sale
                 */
                'link' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            ] + $text,
            'categories' => [
                /**
                 * The main categories to show, in the order to show them.
                 *
                 * @example [3, 1, 2]
                 */
                'category_ids' => [$required, 'array', 'min:1', 'max:50'],
                'category_ids.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->whereNull('parent_id')],
            ],
            'ads_slider', 'text' => $text,
            default => [],
        };
    }
}
