# E1-07 Arabic and English with RTL and LTR

ClickUp: https://app.clickup.com/t/123nktk117d. Stage: S4 (backend part). Ticket: #4.

User story: As a user, I want to use the platform in Arabic or English, so that I can read it comfortably.

## Acceptance criteria (word for word)

1. A user can switch language at any time. The default is always Arabic, not the browser language. The language is part of the link: Arabic has no prefix and English is under /en, with the usual hreflang and canonical tags.
2. The public site is in Arabic and English and the layout direction follows the language on every screen. The Admin dashboard is Arabic only (right to left), and its content input fields support both languages.
3. Interface text is 100% translated in both languages on the public site, and a CI check fails if a text is missing.
4. Content entered by the Admin: Arabic is required (checked by the backend) and English is optional. When English is missing, the Arabic text is shown.
5. Ads: the title and the description may have an Arabic version and an English version. At least one version is required and the other is optional (an "add English version" button keeps the form simple). The page shows the version that matches the language, and if only one exists it is shown. Other fields are not translated. (Details are handled in the ads and search epics.)
6. The user's language is saved on the account. Emails sent from the background use it, and a visitor's code email uses the language of the screen. All system emails are translated. API errors return a stable code and a translated message based on the request language.
7. Numbers are always English digits (0-9), everywhere. Numbers, phone numbers and prices inside Arabic text keep their own left-to-right order. Currency is shown as "ج.م" in Arabic and "EGP" in English.
8. Design rules: Arabic-first design; direction-aware CSS (start and end, not left and right); arrows mirror and fixed icons do not; Arabic plural forms handled by the translation library; a clear Arabic web font; Gregorian dates with Egyptian month names; sliders, date pickers and charts tested right to left.
9. Tone: Egyptian colloquial Arabic for interface text, with a short style guide and word list agreed by the team. The Terms, the Privacy Policy and invoices use simplified formal Arabic.
10. Arabic text in PDF invoices is tested early, and the PDF tool is chosen in Sprint 1.

Backend scope (BE sub-task): translatable content with Arabic fallback and Arabic-required validation, user language preference, language from `Accept-Language`, translated error messages. Criteria 1 (links), 2, 5 (ads), 7 (display), 8, 9 are frontend or UI, or belong to later epics.

## Endpoints

No new endpoint. Every endpoint reads `Accept-Language`: `ar` or `en`; anything else becomes `ar`. `PATCH /api/v1/me/language` is in E1-10.

## Tables and columns

Translatable fields use `spatie/laravel-translatable` (JSON `{ar, en}`), fallback to Arabic. `users.locale` (default `ar`).

## Error codes

`validation.arabic_required`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-07-01 | 1, 2 | manual | Key screens in both languages with the right direction (FE/UI) |
| TC-E1-07-02 | 3 | System | `test_TC_E1_07_02_every_translation_key_exists_in_ar_and_en` |
| TC-E1-07-03 | 4 | Feature | `test_TC_E1_07_03_arabic_required_english_optional` |
| TC-E1-07-04 | 4 | Unit | `test_TC_E1_07_04_missing_english_falls_back_to_arabic` |
| TC-E1-07-05 | 5 | manual | Ads titles and descriptions (ads epic) |
| TC-E1-07-06 | 6 | Feature | `test_TC_E1_07_06_error_message_follows_accept_language` |
| TC-E1-07-07 | 6 | Feature | `test_TC_E1_07_07_unknown_language_becomes_arabic` |
| TC-E1-07-08 | 6 | Integration | `test_TC_E1_07_08_background_email_uses_saved_language` |
| TC-E1-07-09 | 7 | manual | English digits and currency display (FE) |
| TC-E1-07-10 | 8, 9 | manual | Design rules and tone review (UI) |
| TC-E1-07-11 | 10 | manual | Arabic PDF invoice test; the PDF tool is an open question (see PLAN.md) |
