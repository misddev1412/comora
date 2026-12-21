<?php

return [
    /*
    | When enabled, administrators must set up app-based two-factor authentication
    | before they can use the admin panel. Staff accounts may still opt in from their profile.
    */
    'require_mfa_for_admins' => (bool) env('ADMIN_REQUIRE_MFA', false),
];
