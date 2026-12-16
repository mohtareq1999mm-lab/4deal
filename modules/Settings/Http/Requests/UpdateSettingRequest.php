<?php

namespace Modules\Settings\Http\Requests;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Payments\Support\PaymentMethod;
use Modules\Settings\SettingDefinition;
use Modules\Settings\SettingsRegistry;

class UpdateSettingRequest extends FormRequest
{
    public function definition(): SettingDefinition
    {
        return SettingsRegistry::find((string) $this->route('key')) ?? throw new ApiException(ErrorCode::SettingsUnknownKey);
    }

    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->hasPermissionTo($this->definition()->permission);
    }

    /**
     * Type rules only; the numeric limits are checked by the action so they answer settings.out_of_limits.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $definition = $this->definition();

        return match ($definition->type) {
            'int' => ['value' => ['required', 'integer']],
            'bool' => ['value' => ['required', 'boolean']],
            'string' => ['value' => ['nullable', 'string', 'max:'.$definition->max, ...$this->stringFormat($definition->key)]],
            'array' => [
                'value' => ['present', 'array'],
                'value.*.id' => ['nullable', 'uuid', 'distinct'],
                'value.*.type' => ['required', Rule::in([PaymentMethod::TYPE_MANUAL])],
                'value.*.name' => ['required', 'array'],
                'value.*.name.ar' => ['required', 'string', 'max:100'],
                'value.*.name.en' => ['nullable', 'string', 'max:100'],
                'value.*.instructions' => ['required', 'array'],
                'value.*.instructions.ar' => ['required', 'string', 'max:1000'],
                'value.*.instructions.en' => ['nullable', 'string', 'max:1000'],
                'value.*.account_number' => ['required', 'string', 'max:255'],
                'value.*.enabled' => ['required', 'boolean'],
            ],
            default => ['value' => ['prohibited']],
        };
    }

    public function settingValue(): mixed
    {
        $value = $this->validated('value');

        return match ($this->definition()->type) {
            'int' => (int) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'array' => array_map(fn (array $item) => PaymentMethod::fromArray($item)->toArray(), $value),
            default => $value,
        };
    }

    /**
     * @return list<string>
     */
    private function stringFormat(string $key): array
    {
        return match ($key) {
            'support_email' => ['email'],
            'support_whatsapp' => ['regex:/^\+?[0-9]{8,19}$/'],
            default => [],
        };
    }
}
