<?php

/*
|--------------------------------------------------------------------------
| LBMIS roles, permissions and modules
|--------------------------------------------------------------------------
|
| Permissions are created from this file by `php artisan lbmis:sync-permissions`,
| which every deploy runs. The roles below are the built-in roles' starting point:
| after that, the system admin changes them (and adds new ones) on the Roles page.
| A new permission added here is given to the built-in roles listed with it.
|
| outlet_scope decides which outlets a role can see:
|   all      - every outlet
|   assigned - only outlets the user is assigned to (Users page)
|   owned    - only outlets of the user's franchisee company
|
*/

return [

    'roles' => [
        'admin' => [
            'label' => 'System admin',
            'outlet_scope' => 'all',
            'permissions' => ['*'],
        ],
        'manager' => [
            'label' => 'Manager',
            'outlet_scope' => 'all',
            'permissions' => [
                'outlets.view', 'outlets.manage',
                'franchisees.view', 'franchisees.manage',
                'subscriptions.manage',
                'payments.view',
                'openings.view', 'openings.manage', 'openings.work', 'openings.approve',
                'machines.manage', 'vendors.manage',
                'sales.view', 'sales.manage', 'sales.approve', 'sales.settings',
                'customers.view', 'customers.manage',
            ],
        ],
        'admin-staff' => [
            'label' => 'Admin staff',
            'outlet_scope' => 'all',
            'permissions' => [
                'outlets.view', 'outlets.manage',
                'franchisees.view', 'franchisees.manage',
                'openings.view', 'openings.manage', 'openings.work',
                'machines.manage', 'vendors.manage',
                'sales.view', 'sales.manage',
                'customers.view', 'customers.manage',
            ],
        ],
        'staff' => [
            'label' => 'Staff',
            'outlet_scope' => 'assigned',
            'permissions' => [
                'outlets.view',
                'openings.view', 'openings.work',
                'machines.manage',
            ],
        ],
        'franchise-owner' => [
            'label' => 'Franchise owner',
            'outlet_scope' => 'owned',
            'permissions' => [
                'outlets.view',
                'subscription.view-own',
                'openings.view',
                'customer.portal',
            ],
        ],
    ],

    /*
    | Every permission the system knows. "*" in a role above means all of these.
    */
    'permissions' => [
        'roles.manage' => 'Create roles and choose what each role can do',
        'users.manage' => 'Create, edit and deactivate users',
        'departments.manage' => 'Manage departments',
        'franchisees.view' => 'View franchisee companies',
        'franchisees.manage' => 'Create and edit franchisee companies',
        'outlets.view' => 'View outlets (limited by outlet scope)',
        'outlets.manage' => 'Create and edit outlets',
        'plans.manage' => 'Manage subscription plans',
        'subscriptions.manage' => 'Assign plans to franchisees',
        'subscription.view-own' => 'View own subscription (franchise owners)',
        'payments.view' => 'View all payments and check their status with GKash',
        'payments.refund' => 'Refund payments through GKash',
        'openings.view' => 'View outlet openings and their tasks (limited by outlet scope)',
        'openings.manage' => 'Start openings, assign tasks and mark tasks not needed',
        'openings.work' => 'Work on and complete opening tasks of their own department',
        'openings.approve' => 'Give Management approvals in an opening, including go-live',
        'machines.manage' => 'Add and edit the machines at an outlet',
        'vendors.manage' => 'Manage vendors and in-house teams',
        'customer.portal' => 'Customers: edit their own details and their franchisee companies',
        'customers.view' => 'View customers (franchise owners, directors, partners)',
        'customers.manage' => 'Create and edit customers, verify them and send their login',
        'sales.view' => 'View TR forms (Sales Confirmation Orders)',
        'sales.manage' => 'Fill in and submit TR forms',
        'sales.approve' => 'Approve or send back TR forms (sales manager)',
        'sales.settings' => 'Edit the selling companies, their bank details and TR numbers',
    ],

    /*
    | Franchisee entity types (URS amendment, Dec 2026). The ID label is what the registration
    | number is called for that type.
    */
    'franchisee_entities' => [
        'company' => [
            'label' => 'Company',
            'id_label' => 'SSM ROC no.',
            'subtypes' => [
                'sdn_bhd' => 'Private Limited Company (Sdn Bhd)',
                'bhd' => 'Public Limited Company (Bhd)',
                'clg' => 'Company Limited by Guarantee (CLG)',
                'unlimited' => 'Unlimited Company',
                'foreign' => 'Foreign Company',
            ],
        ],
        'business' => [
            'label' => 'Business entity',
            'id_label' => 'SSM ROB no.',
            'subtypes' => [
                'llp' => 'Limited Liability Partnership (LLP/PLT)',
                'partnership' => 'General partnership',
                'sole' => 'Sole proprietorship',
            ],
        ],
        'cooperative' => [
            'label' => 'Cooperative',
            'id_label' => 'SKM ID',
            'subtypes' => [
                'koperasi' => 'Koperasi',
            ],
        ],
    ],

    // A customer's role in a franchisee.
    'customer_positions' => [
        'owner' => 'Owner',
        'director' => 'Director',
        'partner' => 'Partner',
        'shareholder' => 'Shareholder',
        'other' => 'Other',
    ],

    /*
    | The stages of an outlet opening (URS W1 and W2). Each template task belongs to one.
    */
    'opening_phases' => [
        1 => 'Approve and start',
        2 => 'Premises and licences',
        3 => 'Build',
        4 => 'Fit-out',
        5 => 'Audit and go-live',
    ],

    /*
    | Where uploaded evidence (photos, documents) is stored. "documents" is a folder in the
    | server's storage volume, which survives deploys. Point it at the Synology NAS later.
    */
    'documents_disk' => env('DOCUMENTS_DISK', 'documents'),

    /*
    | The TR form (Sales Confirmation Order).
    */
    'sales' => [
        'sst_rate' => (float) env('SALES_SST_RATE', 8),
        // The item rows and machine models with prices are on Admin → Price list (price_items table).
        'important_notes' => [
            'Administration fee shall be imposed 20% for cancellation of order.',
            'Validity of the order subject to successful clearance of cheque/payment.',
            'Validity 30 days from date of this order.',
            'Price are subjected to change without prior notice.',
        ],
    ],

    /*
    | Automatic renewal of paid plans (charged with the card saved at the first payment).
    | A failed renewal is retried once a day; after max_attempts failures the plan expires.
    */
    'renewals' => [
        'max_attempts' => 3,
    ],

    /*
    | Modules that can be sold to franchise owners in a plan.
    | subscription => true: franchise owners need an active plan that includes it.
    | Internal roles are never limited by plans, only by their permissions.
    */
    'modules' => [
        'outlets' => ['label' => 'Outlet profile', 'subscription' => false],
        'documents' => ['label' => 'Documents & licence reminders', 'subscription' => true],
        'tickets' => ['label' => 'Maintenance tickets', 'subscription' => true],
        'reports' => ['label' => 'Reports & analytics', 'subscription' => true],
    ],

];
