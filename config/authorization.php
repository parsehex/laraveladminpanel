<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super administrator role
    |--------------------------------------------------------------------------
    |
    | Users with this Spatie role bypass all authorization checks via
    | Gate::before in AuthServiceProvider.
    |
    */
    'super_admin_role' => env('AUTH_SUPER_ADMIN_ROLE', 'Super Admin'),

    /*
    |--------------------------------------------------------------------------
    | Email/password sign-in
    |--------------------------------------------------------------------------
    |
    | Set AUTH_PASSWORD_LOGIN=false to hide the password form and refuse
    | password sign-ins once everyone signs in through Authentik.
    |
    */
    'password_login' => (bool) env('AUTH_PASSWORD_LOGIN', true),

    /*
    |--------------------------------------------------------------------------
    | Roles that may access the admin panel (session "staff")
    |--------------------------------------------------------------------------
    */
    'staff_roles' => [
        'Super Admin',
        'admin',
        'developer',
        'technician',
        'sales',
        'kit_assigner',
        'kit_maker',
    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy column mapping
    |--------------------------------------------------------------------------
    |
    | The users.role string column is kept in sync with the primary Spatie role
    | for filters, exports, and backward compatibility.
    |
    */
    'legacy_admin_role_values' => [
        'admin',
        'Admin',
        'Super Admin',
        'developer',
        'technician',
        'sales',
        'kit_assigner',
        'kit_maker',
        'Manager',
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles that cannot be deleted or renamed from the UI
    |--------------------------------------------------------------------------
    */
    'protected_role_names' => [
        'Super Admin',
        'admin',
        'developer',
        'technician',
        'kit_assigner',
        'kit_maker',
        'user',
    ],
];
