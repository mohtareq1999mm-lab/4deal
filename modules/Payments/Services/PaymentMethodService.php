<?php

namespace Modules\Payments\Services;

use Modules\Payments\Support\PaymentMethod;
use Modules\Settings\Settings;

/**
 * Reads the `payment_methods` setting as typed methods. Admin changes go through the Settings API.
 */
class PaymentMethodService
{
    public function __construct(private Settings $settings) {}

    /**
     * @return list<PaymentMethod>
     */
    public function all(): array
    {
        return array_values(array_map(PaymentMethod::fromArray(...), (array) $this->settings->get('payment_methods')));
    }

    /**
     * The methods a user may pay with, text in the given language.
     *
     * @return list<array{id: string, type: string, name: string, instructions: string, account_number: string}>
     */
    public function enabledFor(string $language): array
    {
        return array_values(array_map(
            fn (PaymentMethod $method): array => $method->forLanguage($language),
            array_filter($this->all(), fn (PaymentMethod $method): bool => $method->enabled),
        ));
    }
}
