<?php
declare(strict_types=1);

/** Text and options for the four login pages (key = access level). */
function login_roles(): array
{
    return [
        'donor' => [
            'key' => 'donor', 'eyebrow' => 'DONOR LOGIN', 'roleName' => 'Donor',
            'heading' => 'Welcome back', 'subtitle' => 'Track your donations and BioPoints.',
            'emailPlaceholder' => 'name@email.com',
            'tagline' => 'Turn used cooking oil into rewards.',
            'who' => 'UCO contributor: household, restaurant, school canteen or institution.',
            'can' => [
                'View your own donation history and total volume',
                'Check your BioPoints and redemption history',
                'Get SMS or in-app updates when your points change',
            ],
            'cannot' => 'Operational and batch data',
            'note' => null,
            'allowRequestAccess' => true,
        ],
        'admin' => [
            'key' => 'admin', 'eyebrow' => 'ADMIN LOGIN', 'roleName' => 'Admin',
            'heading' => 'Admin login', 'subtitle' => 'Restricted to authorized administrators.',
            'emailPlaceholder' => 'admin@organization.com',
            'tagline' => 'Run the whole BioLoop platform.',
            'who' => 'Team lead and system owner.',
            'can' => [
                'Full access to all modules',
                'Manage user accounts and roles',
                'Configure bins, reward rates and system settings',
                'Generate and export all reports',
                'Final authority on batch release',
            ],
            'cannot' => null,
            'note' => null,
            'allowRequestAccess' => false,
        ],
        'operator' => [
            'key' => 'operator', 'eyebrow' => 'OPERATOR LOGIN', 'roleName' => 'Operator',
            'heading' => 'Operator login', 'subtitle' => 'Log pickups, batches, tests and deliveries.',
            'emailPlaceholder' => 'operator@organization.com',
            'tagline' => 'From pickup to delivery, on record.',
            'who' => 'Team member handling collections, processing and deliveries.',
            'can' => [
                'Log bin pickups and update bin status',
                'Create and manage batch records',
                'Enter test results and link them to batches',
                'Create and update delivery orders',
            ],
            'cannot' => 'System settings and reward configuration',
            'note' => null,
            'allowRequestAccess' => true,
        ],
        'adviser' => [
            'key' => 'adviser', 'eyebrow' => 'ADVISER LOGIN', 'roleName' => 'Adviser',
            'heading' => 'Adviser login', 'subtitle' => 'Review testing records and batch history.',
            'emailPlaceholder' => 'adviser@school.edu',
            'tagline' => 'Review and sign off with confidence.',
            'who' => 'Faculty adviser or designated lab supervisor.',
            'can' => [
                'Read-only access to testing records and batch history',
                'Add remarks or sign-off notes to test entries',
                'View reports (exports need Admin approval)',
            ],
            'cannot' => 'Donor and reward data',
            'note' => 'Read-only access. Remarks are recorded under your name.',
            'allowRequestAccess' => true,
        ],
    ];
}
