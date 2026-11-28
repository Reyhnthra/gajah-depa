<?php

namespace App\Support;

class TextFormat
{
    /**
     * Format nama menjadi kombinasi huruf besar dan kecil (Title Case).
     * Menjaga gelar seperti S.Pd / M.Pd tetap rapi dan merapikan spasi berlebih.
     */
    public static function nama(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = preg_replace('/\s+/', ' ', trim($value));
        if ($clean === '') {
            return '';
        }

        return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Format email menjadi huruf kecil semua tanpa spasi.
     */
    public static function email(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = preg_replace('/\s+/', '', trim($value));
        return mb_strtolower($clean, 'UTF-8');
    }
}
