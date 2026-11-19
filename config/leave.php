<?php

return [
    /*
    | Weekly off days, excluded when counting leave days (0 = Sunday … 6 =
    | Saturday). Default is a Monday–Saturday working week.
    */
    'weekend_days' => array_map('intval', explode(',', env('LEAVE_WEEKEND_DAYS', '0'))),
];
