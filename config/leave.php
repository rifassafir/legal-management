<?php

return [
    /*
    | Weekly off days, excluded when counting leave days (0 = Sunday … 6 =
    | Saturday). Default is a Monday–Saturday working week.
    */
    'weekend_days' => array_map('intval', explode(',', env('LEAVE_WEEKEND_DAYS', '0'))),

    /*
    | Employees may cancel their own leave until this time on the leave's
    | start date (24h "HH:MM"). 00:00 = until the first day begins. After it,
    | they can only "Request cancellation", which their approver decides.
    */
    'cancel_cutoff' => env('LEAVE_CANCEL_CUTOFF', '00:00'),
];
