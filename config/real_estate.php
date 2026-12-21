<?php

/*
|--------------------------------------------------------------------------
| Real estate defaults
|--------------------------------------------------------------------------
|
| The lists properties choose from: codes only, their names in each language are in
| lang/{locale}/properties.php (types.*, cities.*, districts.{city}.*, amenities.*, ...).
| Add a city, district or amenity here and give it a name in both languages.
|
*/

return [

    // For sale or for rent.
    'purposes' => ['sale', 'rent'],

    'types' => [
        'apartment', 'villa', 'floor', 'duplex', 'townhouse', 'building', 'land',
        'office', 'shop', 'warehouse', 'farm', 'rest_house', 'chalet',
    ],

    // Types that are a plot or a whole building: no bedrooms or floor number to fill in.
    'without_rooms' => ['land', 'warehouse', 'farm'],

    // draft: only staff see it. available / reserved: listed. sold / rented: kept on its own page
    // with a badge, out of the lists. archived: gone from the site.
    'statuses' => ['draft', 'available', 'reserved', 'sold', 'rented', 'archived'],
    'listed_statuses' => ['available', 'reserved'],
    'public_statuses' => ['available', 'reserved', 'sold', 'rented'],

    // How often a rent is paid.
    'rent_periods' => ['yearly', 'monthly', 'daily'],

    'furnishing' => ['unfurnished', 'semi_furnished', 'furnished'],

    'facings' => ['north', 'south', 'east', 'west', 'north_east', 'north_west', 'south_east', 'south_west'],

    'amenities' => [
        'parking', 'elevator', 'central_ac', 'split_ac', 'kitchen', 'maid_room', 'driver_room',
        'roof', 'basement', 'annex', 'garden', 'pool', 'gym', 'security', 'balcony', 'storage',
    ],

    // City => its districts (codes). A city with no districts listed takes none.
    'cities' => [
        'riyadh' => [
            'al_malqa', 'hittin', 'al_narjis', 'al_yasmin', 'al_sahafa', 'al_aqiq', 'al_nakheel', 'al_olaya',
            'al_rawdah', 'al_malaz', 'qurtubah', 'al_arid', 'tuwaiq', 'al_suwaidi', 'al_qirawan', 'al_wadi',
        ],
        'jeddah' => [
            'al_shati', 'al_rawdah', 'al_hamra', 'al_salamah', 'al_zahra', 'obhur_north', 'al_naeem',
            'al_basateen', 'al_marwah', 'al_safa', 'al_rehab', 'al_andalus',
        ],
        'makkah' => ['al_aziziyah', 'al_awali', 'al_shawqiyah', 'al_naseem', 'al_zahir', 'al_rusaifah'],
        'madinah' => ['al_aziziyah', 'qurban', 'al_aqiq', 'al_khalidiyah', 'al_iskan', 'shuran'],
        'dammam' => ['al_faisaliyah', 'al_shatea', 'al_nur', 'al_mazruiyah', 'al_fursan', 'al_hamra'],
        'khobar' => ['al_aqrabiyah', 'al_rakah', 'al_hizam_al_akhdar', 'al_shamaliyah', 'al_ulaya', 'al_yarmouk'],
        'dhahran' => ['al_dawhah', 'al_qusur', 'al_jamiyin'],
        'al_ahsa' => ['al_mubarraz', 'al_hufuf', 'al_rashidiyah'],
        'taif' => ['al_hawiyah', 'al_shifa', 'al_hada', 'al_wesam'],
        'abha' => ['al_mansak', 'al_khalidiyah', 'al_numais', 'al_mahalah'],
        'khamis_mushait' => ['al_rasras', 'al_dhabab', 'al_mousa'],
        'tabuk' => ['al_muruj', 'al_rawdah', 'al_faisaliyah'],
        'buraydah' => ['al_iskan', 'al_rayyan', 'al_safra'],
        'hail' => ['al_nugrah', 'al_matar', 'al_khuzama'],
        'jazan' => ['al_safa', 'al_rawdah', 'al_shati'],
        'najran' => ['al_faisaliyah', 'al_fahd', 'al_amir_mishal'],
    ],

    // Requests from visitors (App\Models\PropertyRequest): a viewing or interest on a property's
    // page, a property someone wants found, a property an owner offers, a valuation.
    'request_kinds' => ['viewing', 'interest', 'wanted', 'listing', 'valuation'],
    'request_statuses' => ['new', 'in_progress', 'completed', 'cancelled'],
    // When a viewing suits the visitor.
    'viewing_times' => ['morning', 'afternoon', 'evening'],
    // Why someone wants a valuation.
    'valuation_reasons' => ['sale', 'purchase', 'financing', 'inheritance', 'other'],
    // Pictures an owner may send with a property to list.
    'listing_photos' => 10,

    // The price ranges offered by the home page search, in SAR: [from, up to] (null: no limit).
    'price_ranges' => [[null, 500000], [500000, 1000000], [1000000, 2000000], [2000000, 5000000], [5000000, null]],

    // Where the map opens when a property has no pin yet (Riyadh).
    'map_center' => ['lat' => 24.7136, 'lng' => 46.6753],

    // Properties shown per page in the lists, and at most on the map.
    'per_page' => 12,
    'map_limit' => 300,
];
