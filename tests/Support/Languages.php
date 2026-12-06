<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

/**
 * The scripts every artifact of this package must survive. They are kept in one place so the CSV,
 * JSON Lines, spreadsheet and PDF fixtures all prove the same thing: Latin with and without
 * diacritics, the three CJK writing systems, two right-to-left scripts, and scripts whose shaping
 * or combining marks break a naive renderer.
 *
 * @see docs/05-maintenance/03-languages.md
 */
final class Languages
{
    /**
     * One row per language: the label a reader sees, written by a speaker's convention, plus a
     * number and an amount so the typed columns are exercised in every script.
     *
     * @return array<string, array{language: string, department: string, note: string, visits: int, revenue: string}>
     */
    public static function rows(): array
    {
        return [
            'en' => [
                'language' => 'en',
                'department' => 'Outpatient Department',
                'note' => 'Reviewed by the duty clinician',
                'visits' => 412,
                'revenue' => '184500.00',
            ],
            'vi' => [
                'language' => 'vi',
                'department' => 'Khoa Nội tổng hợp',
                'note' => 'Đã quyết toán với bảo hiểm y tế',
                'visits' => 318,
                'revenue' => '96250.50',
            ],
            'zh-Hans' => [
                'language' => 'zh-Hans',
                'department' => '北京门诊部',
                'note' => '已完成医保结算',
                'visits' => 207,
                'revenue' => '45120.00',
            ],
            'zh-Hant' => [
                'language' => 'zh-Hant',
                'department' => '臺北門診部',
                'note' => '已完成醫保結算',
                'visits' => 164,
                'revenue' => '38990.25',
            ],
            'ja' => [
                'language' => 'ja',
                'department' => '小児科（東京）',
                'note' => '保険請求済み・ひらがなとカタカナ',
                'visits' => 121,
                'revenue' => '31500.75',
            ],
            'ko' => [
                'language' => 'ko',
                'department' => '소아과 외래',
                'note' => '보험 청구 완료',
                'visits' => 98,
                'revenue' => '21040.00',
            ],
            'ar' => [
                'language' => 'ar',
                'department' => 'قسم العيادات الخارجية',
                'note' => 'تمت التسوية مع التأمين الصحي',
                'visits' => 76,
                'revenue' => '15800.40',
            ],
            'he' => [
                'language' => 'he',
                'department' => 'מרפאת חוץ',
                'note' => 'ההתחשבנות עם הביטוח הושלמה',
                'visits' => 54,
                'revenue' => '9900.10',
            ],
            'th' => [
                'language' => 'th',
                'department' => 'แผนกผู้ป่วยนอก',
                'note' => 'เรียกเก็บเงินประกันแล้ว',
                'visits' => 143,
                'revenue' => '27310.60',
            ],
            'hi' => [
                'language' => 'hi',
                'department' => 'बाह्य रोगी विभाग',
                'note' => 'बीमा दावा पूरा हुआ',
                'visits' => 132,
                'revenue' => '18750.00',
            ],
            'ru' => [
                'language' => 'ru',
                'department' => 'Поликлиническое отделение',
                'note' => 'Расчёт со страховой завершён',
                'visits' => 89,
                'revenue' => '12450.80',
            ],
            'el' => [
                'language' => 'el',
                'department' => 'Εξωτερικά Ιατρεία',
                'note' => 'Η εκκαθάριση ολοκληρώθηκε',
                'visits' => 67,
                'revenue' => '8420.35',
            ],
        ];
    }

    /**
     * The department label of one language.
     */
    public static function department(string $language): string
    {
        return self::rows()[$language]['department'];
    }

    /**
     * Every language tag these fixtures cover, in the order the rows are written.
     *
     * @return list<string>
     */
    public static function tags(): array
    {
        return array_keys(self::rows());
    }
}
