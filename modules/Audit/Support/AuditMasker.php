<?php

namespace Modules\Audit\Support;

/**
 * Removes secrets and partly masks emails and mobile numbers in audit values.
 */
class AuditMasker
{
    private const SECRET_PATTERN = '/password|token|secret|otp|backup_code|verification_code|^code$/i';

    private const CONTACT_PATTERN = '/email|mobile|phone/i';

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

            if (is_array($value)) {
                $masked[$key] = $this->mask($value);
            } elseif (is_string($value) && preg_match(self::CONTACT_PATTERN, $key)) {
                $masked[$key] = str_contains($value, '@') ? $this->maskEmail($value) : $this->maskMobile($value);
            } else {
                $masked[$key] = $value;
            }
        }

        return $masked;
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
