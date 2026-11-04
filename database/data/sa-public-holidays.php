<?php

/*
 * South Australian public holidays on which Maidora is closed, loaded by
 * `php artisan bookings:load-holidays` as whole-day time off for the whole
 * business. Only full days: the part-day holidays (24 and 31 December from
 * 7 pm) don't touch cleaning hours.
 *
 * Worked out from the Public Holidays Act 2023 (SA) and checked against
 * third-party lists. Before relying on it, check the list against SafeWork SA
 * (safework.sa.gov.au) and add the next year's holidays every December, then
 * run the command again (it skips the days already loaded).
 */
return [
    // 2026
    '2026-12-25' => 'Christmas Day',
    '2026-12-26' => 'Proclamation Day',
    '2026-12-28' => 'Proclamation Day (additional day)',

    // 2027
    '2027-01-01' => 'New Year’s Day',
    '2027-01-26' => 'Australia Day',
    '2027-03-08' => 'Adelaide Cup Day',
    '2027-03-26' => 'Good Friday',
    '2027-03-27' => 'Easter Saturday',
    '2027-03-28' => 'Easter Sunday',
    '2027-03-29' => 'Easter Monday',
    '2027-04-25' => 'Anzac Day',
    '2027-06-14' => 'King’s Birthday',
    '2027-10-04' => 'Labour Day',
    '2027-12-25' => 'Christmas Day',
    '2027-12-26' => 'Proclamation Day',
    '2027-12-27' => 'Christmas Day (additional day)',
    '2027-12-28' => 'Proclamation Day (additional day)',
];
