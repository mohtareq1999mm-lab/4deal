<?php

namespace Modules\Payments\Support;

use Illuminate\Support\Str;

/**
 * One entry of the `payment_methods` setting (E5-01, D2). The setting keeps the array; this class is the only place that knows its shape.
 */
final readonly class PaymentMethod
{
    public const TYPE_MANUAL = 'manual';

    /**
     * @param  array{ar: string, en: ?string}  $name
     * @param  array{ar: string, en: ?string}  $instructions
     */
    public function __construct(
        public string $id,
        public string $type,
        public array $name,
        public array $instructions,
        public string $accountNumber,
        public bool $enabled,
    ) {}

    /**
     * A missing id gets a new UUID; a given id is kept so a request can point at the method after edits.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? Str::uuid()),
            type: (string) ($data['type'] ?? self::TYPE_MANUAL),
            name: ['ar' => (string) $data['name']['ar'], 'en' => $data['name']['en'] ?? null],
            instructions: ['ar' => (string) $data['instructions']['ar'], 'en' => $data['instructions']['en'] ?? null],
            accountNumber: (string) $data['account_number'],
            enabled: (bool) $data['enabled'],
        );
    }

    /**
     * @return array{id: string, type: string, name: array{ar: string, en: ?string}, instructions: array{ar: string, en: ?string}, account_number: string, enabled: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'instructions' => $this->instructions,
            'account_number' => $this->accountNumber,
            'enabled' => $this->enabled,
        ];
    }

    /**
     * What a reader sees: text in the reader's language, Arabic when that language has none.
     *
     * @return array{id: string, type: string, name: string, instructions: string, account_number: string}
     */
    public function forLanguage(string $language): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => ($this->name[$language] ?? null) ?: $this->name['ar'],
            'instructions' => ($this->instructions[$language] ?? null) ?: $this->instructions['ar'],
            'account_number' => $this->accountNumber,
        ];
    }
}
