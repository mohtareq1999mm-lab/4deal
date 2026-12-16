<?php

namespace Modules\Audit\Support;

/**
 * Removes secrets and proof of payment file paths, and partly masks emails, mobile numbers and payment account numbers in audit values.
 */
class AuditMasker
{
    private const SECRET_PATTERN = '/password|token|secret|otp|backup_code|verification_code|^code$|^proof/i';

    private const ACCOUNT_PATTERN = '/account_number|iban/i';

    private const CONTACT_PATTERN = '/email|mobile|phone|whatsapp/i';

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function mask(array $values): array
    {
        $masked = [];

        foreach ($values as $key => $value) {
            $key = (string) $key;

            if (preg_match(self::SECRET_PATTERN, $key)) {
                continue;
            }

            if (is_string($value) && preg_match(self::ACCOUNT_PATTERN, $key)) {
                $masked[$key] = str_repeat('*', max(0, mb_strlen($value) - 4)).mb_substr($value, -4);
            } elseif (is_array($value)) {
                $masked[$key] = $this->mask($value);
            } elseif (is_string($value) && (preg_match(self::CONTACT_PATTERN, $key) || $this->isContactSettingValue($key, $values))) {
                $masked[$key] = str_contains($value, '@') ? $this->maskEmail($value) : $this->maskMobile($value);
            } else {
                $masked[$key] = $value;
            }
        }

        return $masked;
    }

    /**
     * A setting entry is ['key' => 'support_email', 'value' => ...]: the value is masked by the setting key.
     *
     * @param  array<string, mixed>  $siblings
     */
    private function isContactSettingValue(string $key, array $siblings): bool
    {
        return $key === 'value' && is_string($siblings['key'] ?? null) && preg_match(self::CONTACT_PATTERN, $siblings['key']) === 1;
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    private function maskMobile(string $mobile): string
    {
        $length = mb_strlen($mobile);

        if ($length <= 5) {
            return str_repeat('*', $length);
        }

        return mb_substr($mobile, 0, 3).str_repeat('*', $length - 5).mb_substr($mobile, -2);
    }
}
