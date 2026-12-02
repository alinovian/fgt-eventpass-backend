<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index');

// =========================================================================
// API ROUTES
// Base URL: http://localhost:8080/index.php/api/...
// =========================================================================
$routes->group('api', ['namespace' => 'App\Controllers\Api'], function ($routes) {

    // 1. PUBLIC ROUTES (Tanpa Token)
    // Endpoint: /api/auth/login, /api/auth/register
    $routes->group('auth', function ($routes) {
        $routes->post('register', 'Auth::register');
        $routes->post('login', 'Auth::login');
    });

    // 2. PROTECTED ROUTES (Wajib Token)
    // Semua route di dalam sini otomatis dicek oleh 'authFilter'
    $routes->group('', ['filter' => 'authFilter'], function ($routes) {

        // --- User Profile ---
        $routes->get('user/profile', 'User::profile');
        $routes->post('user/profile', 'User::updateProfile');
        $routes->post('user/password', 'User::changePassword');
        $routes->post('user/settings', 'User::updateSettings');

        // --- Master Data (Categories) ---
        // Hanya GET karena read-only untuk dropdown
        $routes->get('categories', 'Categories::index');

        // --- Manajemen Event (CRUD) ---
        // Custom routes di atas resource routes
        $routes->get('events/(:num)/attendance', 'Reports::realtime/$1');
        $routes->get('events/(:num)/participants', 'Ticket::listByEvent/$1');
        
        // Resource routes (index, show, create, update, delete)
        $routes->get('events/joined', 'Events::getJoinedEvents');
        $routes->post('events/join', 'Events::join');
        $routes->resource('events', ['controller' => 'Events']);

        // --- Manajemen Tamu (CRUD) ---
        $routes->resource('guests', ['controller' => 'Guests']);

        // --- Transaksi Tiket ---
        $routes->get('tickets', 'Ticket::index');
        $routes->post('tickets', 'Ticket::create');
        $routes->post('tickets/category', 'Ticket::updateCategory');
        $routes->get('tickets/pending/(:num)', 'Ticket::getPending/$1');
        $routes->post('tickets/validate', 'Ticket::validateTicket');

        // --- Scanner & Check-in ---
        $routes->post('scanner/scan', 'Scanner::scan');
        $routes->post('scanner/manual', 'Scanner::manual');
        $routes->post('scanner/face', 'Scanner::faceRecognition');
        $routes->get('scanner/search/(:num)', 'Scanner::searchParticipants/$1');

        // --- Laporan & Logs ---
        $routes->get('reports', 'Reports::index');
        $routes->get('reports/(:num)', 'Reports::show/$1');
        $routes->get('reports/(:num)/logs', 'Reports::logs/$1');
    });
});