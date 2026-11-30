<?php

/*
| Printed on client-facing documents (pending-documents list, etc.).
| The case worker's own name/phone is shown as the first point of contact;
| these office details are the escalation contact.
*/
return [
    'name' => env('FIRM_NAME', 'LexTrack Pro'),
    'phone' => env('FIRM_PHONE'),
    'email' => env('FIRM_EMAIL'),
    'address' => env('FIRM_ADDRESS'),
];
