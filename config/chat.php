<?php

return [
    // Configurable supervised chat lifetime in days.
    'expiration_days' => (int) env('SUPERVISED_CHAT_EXPIRATION_DAYS', 14),

    'max_message_length' => 2000,

    // Multilingual indecent/profane terms held for moderator review.
    'indecent_terms' => [
        'english' => [
            'nude', 'nudes', 'naked', 'sexting', 'horny', 'porn', 'xxx',
            'fuck', 'fucking', 'bitch', 'slut', 'whore', 'dick', 'pussy', 'boobs',
        ],
        'amharic' => [
            'ብድ', 'ሸርሙጣ', 'እምስ', 'ቁላ', 'ወሲብ', 'ራቁት',
            'shermuta', 'sharmuta', 'wesib', 'rakut',
        ],
        'afaan_oromo' => [
            'sharmuxaa', 'qullaa', 'sagagalummaa', 'walqunnamtii saalaa', 'ejja',
        ],
        'arabic' => [
            'شرموطة', 'قحبة', 'سكس', 'نيك', 'عاري', 'عارية', 'جنس', 'زنا',
            'sharmoota', 'qahba', 'siks',
        ],
    ],
];
