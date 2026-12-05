<?php

namespace Tests\System;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class TranslationKeysTest extends TestCase
{
    /**
     * @return array<string, list<string>> file name => its dotted keys
     */
    private function keysByFile(string $locale): array
    {
        $keys = [];

        foreach (glob(base_path("lang/$locale/*.php")) as $file) {
            $keys[basename($file)] = array_keys(Arr::dot(require $file));
        }

        ksort($keys);

        return $keys;
    }

    public function test_t_c_e1_07_02_every_translation_key_exists_in_ar_and_en(): void
    {
        $ar = $this->keysByFile('ar');
        $en = $this->keysByFile('en');

        $this->assertSame(array_keys($ar), array_keys($en), 'lang/ar and lang/en must have the same files.');

        foreach ($ar as $file => $keys) {
            $this->assertSame([], array_values(array_diff($keys, $en[$file])), "lang/en/$file misses keys that lang/ar has.");
            $this->assertSame([], array_values(array_diff($en[$file], $keys)), "lang/ar/$file misses keys that lang/en has.");
        }
    }

    public function test_t_c_e1_07_06_validation_messages_follow_the_language(): void
    {
        $rules = ['email' => ['required'], 'password' => [Password::min(12)]];

        app()->setLocale('ar');
        $arabic = Validator::make(['password' => 'abc'], $rules)->errors();
        app()->setLocale('en');
        $english = Validator::make(['password' => 'abc'], $rules)->errors();

        $this->assertSame('حقل البريد الإلكتروني مطلوب.', $arabic->first('email'));
        $this->assertSame('يجب ألا يقل عدد حروف حقل كلمة المرور عن 12.', $arabic->first('password'));
        $this->assertSame('The email field is required.', $english->first('email'));
        $this->assertStringNotContainsString('validation.', $arabic->first('password'));
    }
}
