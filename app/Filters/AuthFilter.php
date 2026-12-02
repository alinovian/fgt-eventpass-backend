<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Authentication Filter
 * 
 * Validates JWT tokens for protected API routes.
 * This filter checks for valid authentication tokens in request headers
 * and denies access to unauthorized requests.
 * 
 * @package App\Filters
 */
class AuthFilter implements FilterInterface
{
    /**
     * Before Filter
     * 
     * Executes before the controller method is called.
     * Validates JWT token from Authorization header.
     * Returns 401 response if token is missing or invalid.
     * 
     * @param RequestInterface $request The current request object
     * @param array|null $arguments Optional filter arguments
     * @return ResponseInterface|void Returns response for unauthorized access, void otherwise
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        // Skip authentication for OPTIONS requests (CORS preflight)
        if ($request->getMethod() === 'options') {
            return;
        }

        try {
            helper('jwt');
        } catch (\Throwable $e) {
            return Services::response()
                ->setJSON(['status' => 500, 'message' => 'Internal Error: Helper JWT tidak ditemukan.'])
                ->setStatusCode(500);
        }

        if (!function_exists('get_token_from_header')) {
            return Services::response()
                ->setJSON(['status' => 500, 'message' => 'Internal Error: Fungsi JWT belum termuat.'])
                ->setStatusCode(500);
        }

        $token = get_token_from_header();

        if (!$token) {
            return Services::response()
                ->setJSON(['status' => 401, 'message' => 'Akses ditolak. Token tidak ditemukan.'])
                ->setStatusCode(401);
        }

        $decoded = validate_jwt($token);
        if (!$decoded) {
            log_message('error', 'JWT validation failed for token: ' . substr($token, 0, 20) . '...');
            return Services::response()
                ->setJSON(['status' => 401, 'message' => 'Token tidak valid atau expired.'])
                ->setStatusCode(401);
        }
        
        log_message('info', 'User berhasil diautentikasi: ' . ($decoded['email'] ?? 'unknown'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}
}
