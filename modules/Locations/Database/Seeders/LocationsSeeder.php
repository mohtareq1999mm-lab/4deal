<?php

namespace Modules\Locations\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Locations\Models\Location;

/**
 * Reference data, also seeded in production. The 27 Egyptian governorates with a few well-known areas each. The seeded
 * areas are sample reference data (PLAN D30): the Admin may edit, hide or remove them in the panel. No
 * official areas list is bundled, so the Admin completes the areas in the panel. Safe to run again: a location that exists (same Arabic name under the
 * same parent) is left as it is.
 */
class LocationsSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: list<array{0: string, 1: string}>}>
     */
    private const GOVERNORATES = [
        ['القاهرة', 'Cairo', [['مدينة نصر', 'Nasr City'], ['مصر الجديدة', 'Heliopolis'], ['المعادي', 'Maadi'], ['التجمع الخامس', 'Fifth Settlement'], ['شبرا', 'Shubra']]],
        ['الجيزة', 'Giza', [['الدقي', 'Dokki'], ['المهندسين', 'Mohandessin'], ['الهرم', 'Haram'], ['6 أكتوبر', '6th of October'], ['الشيخ زايد', 'Sheikh Zayed']]],
        ['الإسكندرية', 'Alexandria', [['سموحة', 'Smouha'], ['ميامي', 'Miami'], ['سيدي جابر', 'Sidi Gaber'], ['العجمي', 'Agami'], ['المنتزه', 'Montaza']]],
        ['القليوبية', 'Qalyubia', [['بنها', 'Banha'], ['شبرا الخيمة', 'Shubra El Kheima'], ['قليوب', 'Qalyub'], ['الخانكة', 'Khanka']]],
        ['الشرقية', 'Sharqia', [['الزقازيق', 'Zagazig'], ['العاشر من رمضان', '10th of Ramadan'], ['بلبيس', 'Belbeis'], ['أبو حماد', 'Abu Hammad']]],
        ['الدقهلية', 'Dakahlia', [['المنصورة', 'Mansoura'], ['طلخا', 'Talkha'], ['ميت غمر', 'Mit Ghamr'], ['السنبلاوين', 'Sinbillawin']]],
        ['البحيرة', 'Beheira', [['دمنهور', 'Damanhur'], ['كفر الدوار', 'Kafr El Dawwar'], ['رشيد', 'Rashid'], ['إدكو', 'Edko']]],
        ['المنوفية', 'Monufia', [['شبين الكوم', 'Shibin El Kom'], ['منوف', 'Menouf'], ['السادات', 'Sadat City'], ['أشمون', 'Ashmoun']]],
        ['الغربية', 'Gharbia', [['طنطا', 'Tanta'], ['المحلة الكبرى', 'El Mahalla El Kubra'], ['كفر الزيات', 'Kafr El Zayat'], ['زفتى', 'Zifta']]],
        ['كفر الشيخ', 'Kafr El Sheikh', [['كفر الشيخ', 'Kafr El Sheikh'], ['دسوق', 'Desouk'], ['بيلا', 'Bella'], ['بلطيم', 'Baltim']]],
        ['دمياط', 'Damietta', [['دمياط', 'Damietta'], ['رأس البر', 'Ras El Bar'], ['فارسكور', 'Faraskur'], ['كفر سعد', 'Kafr Saad']]],
        ['بورسعيد', 'Port Said', [['بورفؤاد', 'Port Fouad'], ['حي الشرق', 'El Sharq'], ['حي العرب', 'El Arab'], ['حي الضواحي', 'El Dawahi']]],
        ['الإسماعيلية', 'Ismailia', [['الإسماعيلية', 'Ismailia'], ['القنطرة شرق', 'Qantara East'], ['فايد', 'Fayed'], ['التل الكبير', 'Tell El Kebir']]],
        ['السويس', 'Suez', [['حي الأربعين', 'Arbaeen'], ['حي فيصل', 'Faisal'], ['حي السويس', 'Suez District'], ['العين السخنة', 'Ain Sokhna']]],
        ['شمال سيناء', 'North Sinai', [['العريش', 'Arish'], ['الشيخ زويد', 'Sheikh Zuweid'], ['رفح', 'Rafah'], ['بئر العبد', 'Bir al-Abd']]],
        ['جنوب سيناء', 'South Sinai', [['شرم الشيخ', 'Sharm El Sheikh'], ['دهب', 'Dahab'], ['طور سيناء', 'El Tor'], ['نويبع', 'Nuweiba'], ['سانت كاترين', 'Saint Catherine']]],
        ['الفيوم', 'Faiyum', [['الفيوم', 'Faiyum'], ['سنورس', 'Sinnuris'], ['إطسا', 'Itsa'], ['طامية', 'Tamiya']]],
        ['بني سويف', 'Beni Suef', [['بني سويف', 'Beni Suef'], ['الواسطى', 'Wasta'], ['ناصر', 'Nasser'], ['ببا', 'Biba']]],
        ['المنيا', 'Minya', [['المنيا', 'Minya'], ['ملوي', 'Mallawi'], ['سمالوط', 'Samalut'], ['بني مزار', 'Beni Mazar']]],
        ['أسيوط', 'Asyut', [['أسيوط', 'Asyut'], ['ديروط', 'Dairut'], ['منفلوط', 'Manfalut'], ['أبنوب', 'Abnub']]],
        ['سوهاج', 'Sohag', [['سوهاج', 'Sohag'], ['جرجا', 'Girga'], ['طهطا', 'Tahta'], ['أخميم', 'Akhmim']]],
        ['قنا', 'Qena', [['قنا', 'Qena'], ['نجع حمادي', 'Nag Hammadi'], ['دشنا', 'Dishna'], ['قوص', 'Qus']]],
        ['الأقصر', 'Luxor', [['الأقصر', 'Luxor'], ['إسنا', 'Esna'], ['أرمنت', 'Armant'], ['الطود', 'Tod']]],
        ['أسوان', 'Aswan', [['أسوان', 'Aswan'], ['كوم أمبو', 'Kom Ombo'], ['إدفو', 'Edfu'], ['نصر النوبة', 'Nasr El Nuba']]],
        ['البحر الأحمر', 'Red Sea', [['الغردقة', 'Hurghada'], ['سفاجا', 'Safaga'], ['القصير', 'Quseir'], ['مرسى علم', 'Marsa Alam']]],
        ['الوادي الجديد', 'New Valley', [['الخارجة', 'Kharga'], ['الداخلة', 'Dakhla'], ['الفرافرة', 'Farafra'], ['باريس', 'Baris']]],
        ['مطروح', 'Matrouh', [['مرسى مطروح', 'Marsa Matrouh'], ['العلمين', 'El Alamein'], ['الحمام', 'El Hamam'], ['سيوة', 'Siwa']]],
    ];

    public function run(): void
    {
        foreach (self::GOVERNORATES as $position => [$arabic, $english, $areas]) {
            $governorate = $this->place(null, $arabic, $english, $position);

            foreach ($areas as $areaPosition => [$areaArabic, $areaEnglish]) {
                $this->place($governorate->id, $areaArabic, $areaEnglish, $areaPosition);
            }
        }
    }

    private function place(?int $parentId, string $arabic, string $english, int $position): Location
    {
        return Location::where('parent_id', $parentId)->where('name->ar', $arabic)->first()
            ?? Location::create(['parent_id' => $parentId, 'name' => ['ar' => $arabic, 'en' => $english], 'position' => $position]);
    }
}
