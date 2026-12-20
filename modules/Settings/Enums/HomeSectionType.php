<?php

namespace Modules\Settings\Enums;

/**
 * The four home page section types (Epic 8 D10).
 */
enum HomeSectionType: string
{
    case Banner = 'banner';
    case Categories = 'categories';
    case AdsSlider = 'ads_slider';
    case Text = 'text';
}
