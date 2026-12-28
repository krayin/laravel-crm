<?php

return [
    'leads' => [
        'view_permission' => 'leads.view',
        'name' => 'admin::app.leads.index.title',
        'repository' => 'Webkul\Lead\Repositories\LeadRepository',
    ],

    'persons' => [
        'view_permission' => 'contacts.persons.view',
        'name' => 'admin::app.contacts.persons.index.title',
        'repository' => 'Webkul\Contact\Repositories\PersonRepository',
    ],

    'organizations' => [
        'view_permission' => 'contacts.organizations',
        'name' => 'admin::app.contacts.organizations.index.title',
        'repository' => 'Webkul\Contact\Repositories\OrganizationRepository',
    ],

    'products' => [
        'view_permission' => 'products.view',
        'name' => 'admin::app.products.index.title',
        'repository' => 'Webkul\Product\Repositories\ProductRepository',
    ],

    'quotes' => [
        'view_permission' => 'quotes',
        'name' => 'admin::app.quotes.index.title',
        'repository' => 'Webkul\Quote\Repositories\QuoteRepository',
    ],

    'warehouses' => [
        'view_permission' => 'settings.inventory.warehouse',
        'name' => 'admin::app.settings.warehouses.index.title',
        'repository' => 'Webkul\Warehouse\Repositories\WarehouseRepository',
    ],
];
