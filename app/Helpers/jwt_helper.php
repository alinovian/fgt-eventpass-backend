<?php

/**
 * JWT Helper Functions
 * 
 * Provides utility functions for JSON Web Token (JWT) operations
 * including token creation, validation, and extraction from headers.
 * Uses Firebase JWT library for encoding and decoding tokens.
 * 
 * @package App\Helpers
 */

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Create JWT Token
 * 
 * Generates a new JWT token with user credentials.
 * The token contains user ID and email for authentication purposes.
 * Token expiration can be configured via JWT_TTL environment variable.
 * 
 * @param int $userId The unique identifier of the user
 * @param string $email The email address of the user
 * @return string The encoded JWT token
 */
function create_jwt_token($userId, $email)
{
    // Get secret key from environment configuration
    $key = getenv('JWT_SECRET');
    $time = time();
    // $ttl = getenv('JWT_TTL') ?: 3600; // Token expiration time (currently disabled)

    // Prepare token payload with user data and timestamps
    $payload = [
        'iat' => $time,              // Issued at timestamp
        // 'exp' => $time + $ttl,    // Expiration timestamp (optional)
        'uid' => $userId,            // User ID
        'email' => $email            // User email
    ];

    // Encode and return the JWT token using HS256 algorithm
    return JWT::encode($payload, $key, 'HS256');
}

/**
 * Get Token from Header
 * 
 * Extracts the JWT token from the Authorization header.
 * Expects the token to be in the format: "Bearer {token}"
 * 
 * @return string|null Returns the token string if found, null otherwise
 */
function get_token_from_header()
{
    // Get the current request instance
    $request = service('request');
    $header = $request->header('Authorization');

    // Return null if Authorization header is not present
    if (!$header) return null;

    $tokenString = $header->getValue();

    // Extract token from "Bearer {token}" format using regex
    if (preg_match('/Bearer\s(\S+)/', $tokenString, $matches)) {
        return $matches[1];
    }

    // Return null if token format is invalid
    return null;
}

/**
 * Validate JWT Token
 * 
 * Decodes and validates a JWT token using the secret key.
 * Verifies the token signature and checks for expiration (if configured).
 * 
 * @param string $token The JWT token to validate
 * @return array|false Returns decoded payload as array if valid, false on failure
 */
function validate_jwt($token)
{
    try {
        // Get secret key from environment
        $key = getenv('JWT_SECRET');
        
        // Decode and validate the token using HS256 algorithm
        $decoded = JWT::decode($token, new Key($key, 'HS256'));
        
        // Return the decoded payload as an associative array
        return (array) $decoded;
    } catch (Exception $e) {
        // Log validation errors for debugging and security monitoring
        log_message('error', 'Validasi JWT Error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Get Current User ID
 * 
 * Extracts the user ID from the JWT token in the current request.
 * This is a convenience function that combines token extraction and validation.
 * 
 * @return int|null Returns the user ID if authenticated, null otherwise
 */
function get_current_user_id()
{
    // Extract token from Authorization header
    $token = get_token_from_header();
    if (!$token) return null;

    // Validate token and extract user ID from payload
    $decoded = validate_jwt($token);
    return $decoded ? $decoded['uid'] : null;
}
