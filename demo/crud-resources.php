<?php

declare(strict_types=1);

// Trusted server configuration. Publication never grants physical access or permissions.
return [
    'demo.items' => [
        'connection' => 'primary', 'table' => 'items',
        'operations' => ['LIST','GET','CREATE','UPDATE','DELETE'],
        'fields' => ['id','code','rating'], 'writableFields' => ['id','code','rating']
    ],
    'demo.customers' => [
        'connection' => 'primary', 'table' => 'customers',
        'operations' => ['LIST','GET','CREATE','UPDATE','DELETE'],
        'fields' => ['id','name'], 'writableFields' => ['id','name']
    ]
];
