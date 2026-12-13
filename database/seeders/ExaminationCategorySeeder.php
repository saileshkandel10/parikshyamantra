<?php

namespace Database\Seeders;

use App\Models\ExaminationCategory;
use Illuminate\Database\Seeder;

/**
 * Illustrative top-level examination categories ONLY (EN + NE names).
 *
 * These are starter labels so the directory is usable on day one — they are
 * not official data. Administrators can rename, deactivate, delete or add
 * categories from the admin UI without developer involvement. No exam
 * organizations, examinations, syllabi or subjects are seeded: official
 * content must be entered by administrators from official sources.
 * Idempotent: matched by slug, existing rows are left untouched.
 */
class ExaminationCategorySeeder extends Seeder
{
    /** @var list<array{slug: string, name_en: string, name_ne: string}> */
    public const CATEGORIES = [
        ['slug' => 'government-loksewa', 'name_en' => 'Government & Loksewa', 'name_ne' => 'सरकारी तथा लोकसेवा'],
        ['slug' => 'banking-finance', 'name_en' => 'Banking & Finance', 'name_ne' => 'बैंकिङ तथा वित्त'],
        ['slug' => 'security-forces', 'name_en' => 'Security Forces', 'name_ne' => 'सुरक्षा निकाय'],
        ['slug' => 'teaching', 'name_en' => 'Teaching', 'name_ne' => 'शिक्षण'],
        ['slug' => 'health', 'name_en' => 'Health', 'name_ne' => 'स्वास्थ्य'],
        ['slug' => 'ngo-ingo', 'name_en' => 'NGO/INGO', 'name_ne' => 'गैरसरकारी संस्था'],
        ['slug' => 'private-sector', 'name_en' => 'Private Sector', 'name_ne' => 'निजी क्षेत्र'],
        ['slug' => 'entrance-examinations', 'name_en' => 'Entrance Examinations', 'name_ne' => 'प्रवेश परीक्षा'],
        ['slug' => 'school-examinations', 'name_en' => 'School Examinations', 'name_ne' => 'विद्यालय परीक्षा'],
        ['slug' => 'professional-examinations', 'name_en' => 'Professional Examinations', 'name_ne' => 'व्यावसायिक परीक्षा'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $index => $category) {
            ExaminationCategory::withTrashed()->firstOrCreate(
                ['slug' => $category['slug']],
                [
                    'name_en' => $category['name_en'],
                    'name_ne' => $category['name_ne'],
                    'sort_order' => ($index + 1) * 10,
                    'is_active' => true,
                ],
            );
        }
    }
}
