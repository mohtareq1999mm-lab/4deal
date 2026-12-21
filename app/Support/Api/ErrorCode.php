<?php

namespace App\Support\Api;

/**
 * Stable API error codes. Values never change; the frontend depends on them.
 */
enum ErrorCode: string
{
    case ValidationFailed = 'validation.failed';
    case ArabicRequired = 'validation.arabic_required';
    case Unauthenticated = 'auth.unauthenticated';
    case Forbidden = 'auth.forbidden';
    case InvalidCredentials = 'auth.invalid_credentials';
    case CurrentPasswordWrong = 'auth.current_password_wrong';
    case GoogleOnlyAccount = 'auth.google_only_account';
    case GoogleDisabled = 'auth.google_disabled';
    case GoogleTokenInvalid = 'auth.google_token_invalid';
    case GoogleEmailUnverified = 'auth.google_email_unverified';
    case AccountSuspended = 'auth.account_suspended';
    case AccountDeactivated = 'auth.account_deactivated';
    case PasswordChangeRequired = 'auth.password_change_required';
    case TooManyAttempts = 'auth.too_many_attempts';
    case CodeInvalid = 'auth.code_invalid';
    case CodeExpired = 'auth.code_expired';
    case CodeBurned = 'auth.code_burned';
    case BackupCodeInvalid = 'auth.backup_code_invalid';
    case ChallengeInvalid = 'auth.challenge_invalid';
    case TokenExpired = 'auth.token_expired';
    case RefreshReused = 'auth.refresh_reused';
    case CaptchaFailed = 'auth.captcha_failed';
    case RegistrationsDisabled = 'auth.registrations_disabled';
    case EmailTaken = 'identity.email_taken';
    case MobileTaken = 'identity.mobile_taken';
    case ArabicDigitsNotAllowed = 'identity.arabic_digits_not_allowed';
    case UserStateInvalid = 'identity.user_state_invalid';
    case WrongGuard = 'auth.wrong_guard';
    case NotFound = 'http.not_found';
    case MethodNotAllowed = 'http.method_not_allowed';
    case TooManyRequests = 'http.too_many_requests';
    case SettingsUnknownKey = 'settings.unknown_key';
    case SettingsOutOfLimits = 'settings.out_of_limits';
    case SettingsInvalidImage = 'settings.invalid_image';
    case LegalVersionLocked = 'legal.version_locked';
    case CannotEditOwnRoles = 'authz.cannot_edit_own_roles';
    case CannotGrantUnheldPermission = 'authz.cannot_grant_unheld_permission';
    case LastSuperAdmin = 'authz.last_super_admin';
    case RoleLocked = 'authz.role_locked';
    case LocationsInvalidParent = 'locations.invalid_parent';
    case LocationsInUse = 'locations.in_use';
    case LocationsMustBeArea = 'locations.must_be_area';
    case CatalogCategoryHasAds = 'catalog.category_has_ads';
    case CatalogHideHasLiveAds = 'catalog.hide_has_live_ads';
    case LocationsHideHasLiveAds = 'locations.hide_has_live_ads';
    case CatalogMaxDepthExceeded = 'catalog.max_depth_exceeded';
    case CatalogCategoryHasChildren = 'catalog.category_has_children';
    case CatalogCategoryNotPostable = 'catalog.category_not_postable';
    case CatalogInvalidParent = 'catalog.invalid_parent';
    case CatalogFieldNotFilterable = 'catalog.field_not_filterable';
    case CatalogLabelTaken = 'catalog.label_taken';
    case CatalogSystemField = 'catalog.system_field';
    case AdsInvalidState = 'ads.invalid_state';
    case AdsNoFreeSlot = 'ads.no_free_slot';
    case AdsContactRequired = 'ads.contact_required';
    case AdsDeleteNotAllowed = 'ads.delete_not_allowed';
    case AdsRenewalDisabled = 'ads.renewal_disabled';
    case AdsRenewNotYet = 'ads.renew_not_yet';
    case AdsRevisionPending = 'ads.revision_pending';
    case AdsNeedsEdit = 'ads.needs_edit';
    case AdsFreeResubmitNotAllowed = 'ads.free_resubmit_not_allowed';
    case SubscriptionsNoAdsLeft = 'subscriptions.no_ads_left';
    case SubscriptionsNotStarted = 'subscriptions.not_started';
    case SubscriptionsEnded = 'subscriptions.ended';
    case SubscriptionsNoHomePageLeft = 'subscriptions.no_home_page_left';
    case MediaInvalidUpload = 'media.invalid_upload';
    case PaymentsRequestPending = 'payments.request_pending';
    case PaymentsRequestNotPending = 'payments.request_not_pending';
    case PaymentsInvoiceNotReady = 'payments.invoice_not_ready';
    case PackagesNotOnSale = 'packages.not_on_sale';
    case CouponsInvalid = 'coupons.invalid';
    case CouponsExpired = 'coupons.expired';
    case CouponsWrongPackage = 'coupons.wrong_package';
    case CouponsUsedUp = 'coupons.used_up';
    case ReviewsNotEligible = 'reviews.not_eligible';
    case ReviewsOwnAd = 'reviews.own_ad';
    case ReviewsAlreadyExists = 'reviews.already_exists';
    case ReportsOwnAd = 'reports.own_ad';
    case ReportsAlreadyOpen = 'reports.already_open';
    case SearchUnavailable = 'search.unavailable';
    case ServerError = 'server.error';

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed, self::ArabicRequired, self::SettingsUnknownKey, self::EmailTaken, self::MobileTaken, self::ArabicDigitsNotAllowed,
            self::SettingsOutOfLimits, self::SettingsInvalidImage, self::LocationsInvalidParent, self::LocationsMustBeArea, self::CatalogMaxDepthExceeded, self::CatalogCategoryNotPostable, self::MediaInvalidUpload, self::AdsContactRequired, self::CatalogInvalidParent, self::CatalogFieldNotFilterable, self::CatalogLabelTaken,
            self::CurrentPasswordWrong, self::CodeInvalid, self::CodeExpired, self::CodeBurned, self::BackupCodeInvalid, self::ChallengeInvalid, self::CaptchaFailed, self::GoogleEmailUnverified,
            self::CouponsInvalid, self::CouponsExpired, self::CouponsWrongPackage, self::CouponsUsedUp => 422,
            self::LegalVersionLocked, self::LastSuperAdmin, self::UserStateInvalid, self::LocationsInUse, self::CatalogHideHasLiveAds, self::LocationsHideHasLiveAds, self::CatalogCategoryHasAds, self::CatalogCategoryHasChildren, self::CatalogSystemField, self::AdsInvalidState, self::AdsNoFreeSlot, self::AdsFreeResubmitNotAllowed, self::SubscriptionsNoAdsLeft, self::SubscriptionsNotStarted, self::SubscriptionsEnded, self::SubscriptionsNoHomePageLeft => 409,
            self::AdsNeedsEdit => 422,
            self::PaymentsRequestPending, self::PaymentsRequestNotPending, self::PaymentsInvoiceNotReady, self::PackagesNotOnSale => 409,
            self::AdsDeleteNotAllowed, self::AdsRenewalDisabled, self::AdsRenewNotYet, self::AdsRevisionPending => 409,
            self::CannotEditOwnRoles,self::CannotGrantUnheldPermission, self::RoleLocked => 403,
            self::Unauthenticated, self::InvalidCredentials, self::GoogleOnlyAccount, self::GoogleTokenInvalid, self::TokenExpired, self::RefreshReused, self::WrongGuard => 401,
            self::AccountSuspended, self::AccountDeactivated, self::PasswordChangeRequired, self::RegistrationsDisabled, self::GoogleDisabled => 403,
            self::Forbidden, self::ReviewsNotEligible, self::ReviewsOwnAd, self::ReportsOwnAd => 403,
            self::ReviewsAlreadyExists, self::ReportsAlreadyOpen => 409,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::TooManyRequests, self::TooManyAttempts => 429,
            self::SearchUnavailable => 503,
            self::ServerError => 500,
        };
    }

    /**
     * Seconds a client should wait before it tries again, for the codes that mean "try later".
     */
    public function retryAfter(): ?int
    {
        return match ($this) {
            self::SearchUnavailable => 30,
            default => null,
        };
    }

    public function message(): string
    {
        return __('errors.'.$this->value);
    }
}
