<?php

namespace App\Support\Pdf;

/**
 * Fixed Devanagari sample used to evaluate PDF engines (C-08).
 *
 * Each line targets one shaping feature. A correct renderer shows the
 * pre-base vowel sign "ि" to the LEFT of its consonant, joins conjuncts
 * (क्ष, त्र, ज्ञ, श्र, द्व) into single glyphs, and places reph (र्) above
 * the following consonant.
 */
final class HindiPdfSample
{
    /**
     * @return array<string, string> feature => text
     */
    public static function lines(): array
    {
        return [
            'Pre-base matra (ि)' => 'किताब, विद्यालय, समिति, हिन्दी',
            'Conjunct क्ष / त्र / ज्ञ' => 'क्षेत्र, पत्र, ज्ञान, प्रमाणपत्र',
            'Conjunct श्र / द्व / स्थ' => 'श्रीमती, द्वितीय, स्थिति',
            'Reph (र्)' => 'कार्य, धर्म, पूर्ण, सदस्यता प्रक्रिया',
            'Nukta / chandrabindu / anusvara' => 'ज़िला, फ़ॉर्म, हाँ, संघ',
            'Membership terms' => 'सदस्यता क्रमांक, स्वीकृत, निलंबित, अवधि समाप्त',
            'Election terms' => 'राष्ट्रीय अध्यक्ष, उपाध्यक्ष, महासचिव, मतगणना',
            'Digits and currency' => 'शुल्क ₹ 500.00 — रसीद संख्या 2026/0001',
        ];
    }

    public static function paragraph(): string
    {
        return 'संघ की सदस्यता के लिए ऑनलाइन पंजीकरण करें। स्वीकृति के बाद आपको '
            .'एक विशिष्ट सदस्यता क्रमांक और डिजिटल पहचान पत्र प्राप्त होगा। '
            .'राष्ट्रीय स्तर के चुनाव में मतदान केवल पात्र सदस्य ही कर सकेंगे।';
    }
}
