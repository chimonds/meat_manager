<?php

/*
 * Swahili messages for the validation rules this app uses. Rules not listed fall back to
 * Laravel's English messages.
 */

return [
    'array' => 'Sehemu ya :attribute lazima iwe orodha.',
    'boolean' => 'Sehemu ya :attribute lazima iwe ndiyo au hapana.',
    'date_format' => 'Sehemu ya :attribute lazima iwe katika muundo :format.',
    'before_or_equal' => 'Sehemu ya :attribute lazima iwe tarehe ya :date au kabla yake.',
    'distinct' => 'Sehemu ya :attribute ina thamani iliyorudiwa.',
    'email' => 'Sehemu ya :attribute lazima iwe barua pepe sahihi.',
    'gt' => [
        'numeric' => 'Sehemu ya :attribute lazima iwe zaidi ya :value.',
    ],
    'in' => 'Chaguo la :attribute si sahihi.',
    'integer' => 'Sehemu ya :attribute lazima iwe namba kamili.',
    'max' => [
        'array' => 'Sehemu ya :attribute isiwe na vitu zaidi ya :max.',
        'numeric' => 'Sehemu ya :attribute isizidi :max.',
        'string' => 'Sehemu ya :attribute isizidi herufi :max.',
    ],
    'min' => [
        'array' => 'Sehemu ya :attribute lazima iwe na angalau vitu :min.',
        'numeric' => 'Sehemu ya :attribute lazima iwe angalau :min.',
        'string' => 'Sehemu ya :attribute lazima iwe na angalau herufi :min.',
    ],
    'numeric' => 'Sehemu ya :attribute lazima iwe namba.',
    'required' => 'Sehemu ya :attribute inahitajika.',
    'string' => 'Sehemu ya :attribute lazima iwe maandishi.',
    'unique' => ':attribute hiyo tayari imetumika.',
    'password' => [
        'min' => 'Sehemu ya :attribute lazima iwe na angalau herufi :min.',
    ],

    'attributes' => [
        'email' => 'barua pepe',
        'password' => 'nenosiri',
        'name' => 'jina',
        'phone' => 'simu',
        'date' => 'tarehe',
        'supplier' => 'msambazaji',
        'cost' => 'gharama',
        'animal' => 'aina ya mnyama',
        'animals' => 'wanyama',
        'animals.*.tag' => 'alama',
        'animals.*.weight' => 'uzito hai',
        'animals.*.gender' => 'jinsia',
        'animals.*.condition' => 'hali',
        'liveKg' => 'uzito hai',
        'carcassKg' => 'uzito wa mzoga',
        'tripeKg' => 'uzito wa matumbo',
        'coldRoom' => 'chumba cha baridi',
        'customer' => 'mteja',
        'rep' => 'mwakilishi wa mauzo',
        'item' => 'bidhaa',
        'qty' => 'kiasi',
        'paid' => 'kiasi kilicholipwa',
        'amount' => 'kiasi',
        'method' => 'njia ya malipo',
        'note' => 'maelezo',
        'openingBalance' => 'salio la mwanzo',
        'creditLimit' => 'kikomo cha mkopo',
        'locale' => 'lugha',
    ],
];
