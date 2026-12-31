<?php

namespace App\Services\Chat;

class ChatContentModerator
{
    /**
     * Multilingual spelled-out digit words across English, Amharic, Afaan Oromo, and Arabic.
     *
     * @var list<string>
     */
    private const array SPELLED_DIGIT_WORDS = [
        // English
        'zero', 'oh', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine',
        // Amharic (Ge'ez & Latin)
        'ዜሮ', 'አንድ', 'ሁለት', 'ሶስት', 'አራት', 'አምስት', 'ስድስት', 'ሰባት', 'ስምንት', 'ዘጠኝ',
        'hulet', 'sost', 'arat', 'amist', 'sidist', 'sebat', 'simint', 'zetegn',
        // Afaan Oromo
        'zeeroo', 'duwwaa', 'tokko', 'lama', 'sadii', 'afur', 'shan', 'jaha', 'torba', 'saddeet', 'sagal',
        // Arabic (Arabic script & Latin)
        'صفر', 'واحد', 'اثنين', 'اثنان', 'ثلاثة', 'تلاتة', 'أربعة', 'اربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تمانية', 'تسعة',
        'sifr', 'wahid', 'ithnan', 'itnen', 'thalatha', 'arbaa', 'khamsa', 'sitta', 'sabaa', 'thamaniya', 'tisaa',
    ];

    /**
     * Analyzes a message body and returns a list of violation reason codes.
     * An empty array means the message is clean and may be delivered immediately.
     *
     * @return list<string>
     */
    public function analyze(string $body): array
    {
        $reasons = [];

        if ($this->containsPhoneNumber($body)) {
            $reasons[] = 'phone_number';
        }

        if ($this->containsSpelledOutDigits($body)) {
            $reasons[] = 'spelled_out_digits';
        }

        if ($this->containsLink($body)) {
            $reasons[] = 'link';
        }

        if ($this->containsSocialHandle($body)) {
            $reasons[] = 'social_handle';
        }

        foreach ($this->detectIndecentLanguages($body) as $language) {
            $reasons[] = "indecent_language:{$language}";
        }

        return array_values(array_unique($reasons));
    }

    private function containsPhoneNumber(string $body): bool
    {
        $normalized = $this->normalizeUnicodeDigits($body);

        // Match sequences of digits possibly separated by spaces, dashes, dots, slashes, or parentheses.
        if (preg_match_all('/(?:\+?\d[\s.\-\/\(\)]*){7,}/u', $normalized, $matches)) {
            foreach ($matches[0] as $match) {
                $digitsOnly = preg_replace('/\D+/', '', $match);
                if ($digitsOnly !== null && strlen($digitsOnly) >= 7) {
                    return true;
                }
            }
        }

        return false;
    }

    private function containsSpelledOutDigits(string $body): bool
    {
        $normalized = mb_strtolower($this->normalizeUnicodeDigits($body), 'UTF-8');

        // Split on whitespace and punctuation while preserving Unicode letters & digits.
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($tokens) || count($tokens) < 6) {
            return false;
        }

        $lookup = array_flip(self::SPELLED_DIGIT_WORDS);
        $currentRun = 0;
        $spelledInRun = 0;
        $gapAllowance = 0;

        foreach ($tokens as $token) {
            $isSpelled = isset($lookup[$token]);
            $isNumericDigit = (bool) preg_match('/^\d{1,4}$/', $token);

            if ($isSpelled || $isNumericDigit) {
                $currentRun += $isNumericDigit ? strlen($token) : 1;
                if ($isSpelled) {
                    $spelledInRun++;
                }
                $gapAllowance = 0;

                if ($currentRun >= 6 && $spelledInRun >= 2) {
                    return true;
                }
            } elseif ($currentRun > 0 && $gapAllowance < 1) {
                // Allow a single filler word like "then" or "and" between spelled digits.
                $gapAllowance++;
            } else {
                $currentRun = 0;
                $spelledInRun = 0;
                $gapAllowance = 0;
            }
        }

        return false;
    }

    private function containsLink(string $body): bool
    {
        $lower = mb_strtolower($body, 'UTF-8');

        // Standard URLs and www links
        if (preg_match('/(?:https?:\/\/|www\.)\S+/iu', $lower)) {
            return true;
        }

        // Bare domain names (e.g. t.me/user, wa.me/123, example.com, site.et)
        if (preg_match('/\b[a-z0-9][a-z0-9\-]{0,61}\.(?:com|net|org|io|me|et|co|app|dev|xyz|info|ly|gg|tv)\b/iu', $lower)) {
            return true;
        }

        // Obfuscated links like "example dot com" or "site [dot] org"
        if (preg_match('/\b[a-z0-9\-]+\s*(?:\[?\s*dot\s*\]?|\(dot\))\s*(?:com|net|org|me|et|io)\b/iu', $lower)) {
            return true;
        }

        return false;
    }

    private function containsSocialHandle(string $body): bool
    {
        // Explicit @handle mentions (excluding common email-style or standalone @)
        if (preg_match('/(?:^|[\s(,;:])@[a-zA-Z0-9_]{3,32}\b/u', $body)) {
            return true;
        }

        // Off-platform messaging app solicitation
        if (preg_match('/\b(?:telegram|whatsapp|snapchat|instagram|insta|tiktok|viber|imo|signal)\b/iu', $body)) {
            return true;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function detectIndecentLanguages(string $body): array
    {
        $lower = mb_strtolower($body, 'UTF-8');
        /** @var array<string, list<string>> $lexicon */
        $lexicon = config('chat.indecent_terms', []);
        $matchedLanguages = [];

        foreach ($lexicon as $language => $terms) {
            foreach ($terms as $term) {
                $normalizedTerm = mb_strtolower(trim($term), 'UTF-8');
                if ($normalizedTerm === '') {
                    continue;
                }

                // Use Unicode word boundaries for Latin/ASCII terms, and boundary-aware match for Ge'ez/Arabic.
                $escaped = preg_quote($normalizedTerm, '/');
                if (preg_match('/(?<![\p{L}\p{N}])'.$escaped.'(?![\p{L}\p{N}])/u', $lower)) {
                    $matchedLanguages[] = (string) $language;
                    break;
                }
            }
        }

        return $matchedLanguages;
    }

    private function normalizeUnicodeDigits(string $text): string
    {
        // Convert Arabic-Indic (٠-٩) and Extended Arabic-Indic (۰-۹) digits to ASCII 0-9.
        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $easternArabic = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace(
            array_merge($arabicIndic, $easternArabic),
            array_merge($ascii, $ascii),
            $text,
        );
    }
}
