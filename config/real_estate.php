<?php

/*
|--------------------------------------------------------------------------
| Real estate defaults
|--------------------------------------------------------------------------
|
| The fixed lists properties choose from: codes only, their names in each language are in
| lang/{locale}/properties.php (amenities.*, facings.*, ...). Property types, cities and
| districts are managed in Admin > Properties (App\Support\RealEstateCatalog).
|
*/

return [

    // For sale or for rent.
    'purposes' => ['sale', 'rent'],

    // draft: only staff see it. available / reserved: listed. sold / rented: kept on its own page
    // with a badge, out of the lists. archived: gone from the site.
    'statuses' => ['draft', 'available', 'reserved', 'sold', 'rented', 'archived'],
    'listed_statuses' => ['available', 'reserved'],
    'public_statuses' => ['available', 'reserved', 'sold', 'rented'],

    // How often a rent is paid.
    'rent_periods' => ['yearly', 'monthly', 'daily'],

    'furnishing' => ['unfurnished', 'semi_furnished', 'furnished'],

    // What the property is for, and its state.
    'usages' => ['residential', 'commercial', 'residential_commercial', 'agricultural', 'industrial'],
    'conditions' => ['new_unoccupied', 'new_occupied', 'used', 'under_construction', 'off_plan'],

    // Services connected to the property.
    'utilities' => ['electricity', 'water', 'sewage', 'fiber', 'paved_street', 'street_lighting'],

    // An advertising licence ending within this many days is flagged in Admin > Properties.
    'ad_license_warning_days' => 14,

    'facings' => ['north', 'south', 'east', 'west', 'north_east', 'north_west', 'south_east', 'south_west'],

    'amenities' => [
        'parking', 'elevator', 'central_ac', 'split_ac', 'kitchen', 'maid_room', 'driver_room',
        'roof', 'basement', 'annex', 'garden', 'pool', 'gym', 'security', 'balcony', 'storage',
    ],

    // Requests from visitors (App\Models\PropertyRequest): a viewing or interest on a property's
    // page, a property someone wants found, a property an owner offers, a valuation.
    'request_kinds' => ['viewing', 'interest', 'wanted', 'listing', 'valuation'],
    // new and in_progress are open; completed (done), closed (ended without an outcome) and
    // cancelled are not.
    'request_statuses' => ['new', 'in_progress', 'completed', 'closed', 'cancelled'],
    // A request that costs something: waiting, a transfer receipt to check, paid, no payment needed, or (partly) paid back.
    'payment_statuses' => ['pending', 'review', 'paid', 'waived', 'refunded', 'partly_refunded'],
    // When a viewing suits the visitor.
    'viewing_times' => ['morning', 'afternoon', 'evening'],
    // Why someone wants a valuation.
    'valuation_reasons' => ['sale', 'purchase', 'financing', 'inheritance', 'other'],
    // Pictures an owner may send with a property to list.
    'listing_photos' => 10,

    // The price ranges offered by the home page search, in SAR: [from, up to] (null: no limit).
    // Price ranges in the home search when there are too few listings to work them out from
    // (App\Support\PriceRanges): for sale, and for rent (per period).
    'price_ranges' => [[null, 500000], [500000, 1000000], [1000000, 2000000], [2000000, 5000000], [5000000, null]],
    'rent_price_ranges' => [[null, 30000], [30000, 50000], [50000, 80000], [80000, 150000], [150000, null]],

    // Where the map opens when a property has no pin yet (Riyadh).
    'map_center' => ['lat' => 24.7136, 'lng' => 46.6753],

    // Properties shown per page in the lists, and at most on the map.
    'per_page' => 12,
    'map_limit' => 300,
];
