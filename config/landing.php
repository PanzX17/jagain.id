<?php

// Contact details & content file for the public landing page. Empty values render as a visible placeholder.
return [
    'email' => env('LANDING_CONTACT_EMAIL', ''),
    'location' => env('LANDING_CONTACT_LOCATION', ''),
    'phone' => env('LANDING_CONTACT_PHONE', ''),
    'storage_path' => env('LANDING_STORAGE_PATH', storage_path('app/landing.json')),
];
