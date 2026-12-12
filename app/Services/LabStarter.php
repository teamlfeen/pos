<?php

namespace App\Services;

/**
 * دليل البداية للمختبر ومركز الأشعة (TAS-2982): القيم المرجعية الشائعة للبالغين (يعدّلها المختبر حسب أجهزته وكواشفه).
 * المدى: [الجنس، من عمر، إلى عمر، الأدنى، الأعلى، نص]، والعمر بالسنوات والحد الأعلى غير مشمول.
 */
final class LabStarter
{
    private const REPORT = "الدواعي السريرية:\n\nالتقنية:\n\nالنتائج:\n\nالانطباع:\n";

    public const TESTS = [
        ['kind' => 'lab', 'code' => 'CBC', 'name' => 'صورة الدم الكاملة', 'name_en' => 'Complete blood count', 'sample' => 'blood', 'tat_hours' => 4, 'price' => 60, 'params' => [
            ['name' => 'الهيموغلوبين (HGB)', 'unit' => 'g/dL', 'ranges' => [['sex' => 'male', 'age_min' => 18, 'low' => 13.5, 'high' => 17.5], ['sex' => 'female', 'age_min' => 18, 'low' => 12, 'high' => 15.5], ['age_max' => 18, 'low' => 11, 'high' => 16]]],
            ['name' => 'كريات الدم البيضاء (WBC)', 'unit' => '10^9/L', 'ranges' => [['low' => 4, 'high' => 11]]],
            ['name' => 'كريات الدم الحمراء (RBC)', 'unit' => '10^12/L', 'ranges' => [['sex' => 'male', 'low' => 4.5, 'high' => 5.9], ['sex' => 'female', 'low' => 4.1, 'high' => 5.1]]],
            ['name' => 'الهيماتوكريت (HCT)', 'unit' => '%', 'ranges' => [['sex' => 'male', 'low' => 41, 'high' => 53], ['sex' => 'female', 'low' => 36, 'high' => 46]]],
            ['name' => 'الصفائح الدموية (PLT)', 'unit' => '10^9/L', 'ranges' => [['low' => 150, 'high' => 450]]],
        ]],
        ['kind' => 'lab', 'code' => 'FBS', 'name' => 'سكر الدم الصائم', 'name_en' => 'Fasting blood sugar', 'sample' => 'serum', 'tat_hours' => 2, 'price' => 25, 'instructions' => 'صيام 8 ساعات على الأقل', 'params' => [
            ['name' => 'الجلوكوز', 'unit' => 'mg/dL', 'ranges' => [['low' => 70, 'high' => 100]]],
        ]],
        ['kind' => 'lab', 'code' => 'HBA1C', 'name' => 'السكر التراكمي', 'name_en' => 'HbA1c', 'sample' => 'blood', 'tat_hours' => 6, 'price' => 70, 'params' => [
            ['name' => 'HbA1c', 'unit' => '%', 'ranges' => [['low' => 4, 'high' => 5.6]]],
        ]],
        ['kind' => 'lab', 'code' => 'LIPID', 'name' => 'الدهون الثلاثية والكوليسترول', 'name_en' => 'Lipid profile', 'sample' => 'serum', 'tat_hours' => 6, 'price' => 90, 'instructions' => 'صيام 12 ساعة', 'params' => [
            ['name' => 'الكوليسترول الكلي', 'unit' => 'mg/dL', 'ranges' => [['high' => 200]]],
            ['name' => 'الدهون الثلاثية', 'unit' => 'mg/dL', 'ranges' => [['high' => 150]]],
            ['name' => 'الكوليسترول النافع (HDL)', 'unit' => 'mg/dL', 'ranges' => [['sex' => 'male', 'low' => 40], ['sex' => 'female', 'low' => 50]]],
            ['name' => 'الكوليسترول الضار (LDL)', 'unit' => 'mg/dL', 'ranges' => [['high' => 100]]],
        ]],
        ['kind' => 'lab', 'code' => 'CREA', 'name' => 'وظائف الكلى (الكرياتينين)', 'name_en' => 'Creatinine', 'sample' => 'serum', 'tat_hours' => 4, 'price' => 35, 'params' => [
            ['name' => 'الكرياتينين', 'unit' => 'mg/dL', 'ranges' => [['sex' => 'male', 'low' => 0.7, 'high' => 1.3], ['sex' => 'female', 'low' => 0.6, 'high' => 1.1]]],
            ['name' => 'اليوريا', 'unit' => 'mg/dL', 'ranges' => [['low' => 15, 'high' => 45]]],
        ]],
        ['kind' => 'lab', 'code' => 'LFT', 'name' => 'وظائف الكبد', 'name_en' => 'Liver function', 'sample' => 'serum', 'tat_hours' => 4, 'price' => 60, 'params' => [
            ['name' => 'ALT', 'unit' => 'U/L', 'ranges' => [['low' => 7, 'high' => 56]]],
            ['name' => 'AST', 'unit' => 'U/L', 'ranges' => [['low' => 10, 'high' => 40]]],
            ['name' => 'البيليروبين الكلي', 'unit' => 'mg/dL', 'ranges' => [['low' => 0.1, 'high' => 1.2]]],
        ]],
        ['kind' => 'lab', 'code' => 'TSH', 'name' => 'هرمون الغدة الدرقية', 'name_en' => 'TSH', 'sample' => 'serum', 'tat_hours' => 24, 'price' => 80, 'params' => [
            ['name' => 'TSH', 'unit' => 'mIU/L', 'ranges' => [['low' => 0.4, 'high' => 4]]],
        ]],
        ['kind' => 'lab', 'code' => 'VITD', 'name' => 'فيتامين د', 'name_en' => 'Vitamin D (25-OH)', 'sample' => 'serum', 'tat_hours' => 24, 'price' => 150, 'params' => [
            ['name' => 'فيتامين د', 'unit' => 'ng/mL', 'ranges' => [['low' => 30, 'high' => 100]]],
        ]],
        ['kind' => 'lab', 'code' => 'CRP', 'name' => 'البروتين التفاعلي', 'name_en' => 'C-reactive protein', 'sample' => 'serum', 'tat_hours' => 4, 'price' => 50, 'params' => [
            ['name' => 'CRP', 'unit' => 'mg/L', 'ranges' => [['high' => 5]]],
        ]],
        ['kind' => 'lab', 'code' => 'UA', 'name' => 'تحليل البول الكامل', 'name_en' => 'Urinalysis', 'sample' => 'urine', 'tat_hours' => 2, 'price' => 40, 'params' => [
            ['name' => 'اللون', 'type' => 'text', 'ranges' => [['text' => 'أصفر']]],
            ['name' => 'الحموضة (pH)', 'ranges' => [['low' => 4.5, 'high' => 8]]],
            ['name' => 'البروتين', 'type' => 'text', 'ranges' => [['text' => 'سلبي']]],
            ['name' => 'السكر', 'type' => 'text', 'ranges' => [['text' => 'سلبي']]],
            ['name' => 'كريات الدم البيضاء', 'unit' => '/HPF', 'ranges' => [['low' => 0, 'high' => 5]]],
            ['name' => 'كريات الدم الحمراء', 'unit' => '/HPF', 'ranges' => [['low' => 0, 'high' => 2]]],
        ]],
        ['kind' => 'radiology', 'code' => 'CXR', 'name' => 'أشعة سينية على الصدر', 'name_en' => 'Chest X-ray', 'modality' => 'xray', 'tat_hours' => 2, 'price' => 150, 'template' => self::REPORT],
        ['kind' => 'radiology', 'code' => 'USABD', 'name' => 'موجات صوتية على البطن', 'name_en' => 'Abdominal ultrasound', 'modality' => 'us', 'tat_hours' => 2, 'price' => 300, 'instructions' => 'صيام 6 ساعات', 'template' => self::REPORT],
        ['kind' => 'radiology', 'code' => 'CTBRAIN', 'name' => 'أشعة مقطعية على الدماغ', 'name_en' => 'CT brain', 'modality' => 'ct', 'tat_hours' => 24, 'price' => 800, 'template' => self::REPORT],
        ['kind' => 'radiology', 'code' => 'MRIKNEE', 'name' => 'رنين مغناطيسي على الركبة', 'name_en' => 'MRI knee', 'modality' => 'mri', 'tat_hours' => 48, 'price' => 1200, 'template' => self::REPORT],
    ];

    public const PANELS = [
        ['code' => 'CHECKUP', 'name' => 'الفحص الشامل', 'name_en' => 'Full check-up', 'tat_hours' => 24, 'price' => 450, 'tests' => ['CBC', 'FBS', 'HBA1C', 'LIPID', 'CREA', 'LFT', 'TSH', 'VITD']],
        ['code' => 'DIAB', 'name' => 'باقة السكري', 'name_en' => 'Diabetes panel', 'tat_hours' => 6, 'price' => 150, 'tests' => ['FBS', 'HBA1C', 'CREA']],
    ];
}
