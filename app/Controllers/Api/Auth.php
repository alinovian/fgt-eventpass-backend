<?php

namespace App\Controllers\Api;

use App\Models\UserModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Authentication Controller
 * 
 * Handles user authentication operations including registration and login.
 * Provides JWT token-based authentication for API access.
 * 
 * @package App\Controllers\Api
 */
class Auth extends ResourceController
{
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format = 'json';

    /**
     * Constructor
     * 
     * Loads JWT helper for token generation
     */
    public function __construct()
    {
        helper(['jwt']);
    }

    /**
     * User Registration
     * 
     * Registers a new user account with validation.
     * Password is hashed using PASSWORD_DEFAULT algorithm for security.
     * Validates email uniqueness and minimum password length.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function register()
    {
        // Define validation rules for registration
        $rules = [
            'fullName' => 'required',
            'email' => 'required|valid_email', // Removed is_unique check here
            'password' => 'required|min_length[6]',
            'role' => 'required|in_list[admin,user]' // Validate role input
        ];

        // Custom validation error messages
        $messages = [
            // Custom messages if needed
        ];

        // Validate input data
        if (!$this->validate($rules, $messages)) {
            return $this->fail($this->validator->getErrors());
        }

        $email = $this->request->getVar('email');
        $role = $this->request->getVar('role');

        // Manual check for unique email + role combination
        $model = new UserModel();
        $existingUser = $model->where('email', $email)->where('role', $role)->first();
        if ($existingUser) {
            return $this->fail(['email' => 'Email sudah terdaftar sebagai ' . $role]);
        }

        // Prepare user data with hashed password
        $model = new UserModel();
        $data = [
            'fullName' => $this->request->getVar('fullName'),
            'email' => $email,
            'password' => password_hash($this->request->getVar('password'), PASSWORD_DEFAULT),
            'role' => $role
        ];

        // Attempt to save new user
        if ($model->save($data)) {
            return $this->respondCreated(['status' => 201, 'message' => 'Registrasi Berhasil']);
        }

        return $this->fail('Gagal menyimpan data user');
    }

    /**
     * User Login
     * 
     * Authenticates a user with email and password.
     * Returns a JWT token for subsequent API requests upon successful authentication.
     * The token contains user ID and email for identification.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function login()
    {
        // Get login credentials from request
        $email = $this->request->getVar('email');
        $password = $this->request->getVar('password');
        $role = $this->request->getVar('role'); // Role is now required for login

        if (!$role) {
            return $this->fail('Role is required for login');
        }

        // Find user by email
        // Find user by email AND role
        $model = new UserModel();
        $user = $model->where('email', $email)->where('role', $role)->first();

        // Verify user exists and password is correct
        if (!$user || !password_verify($password, $user['password'])) {
            return $this->failUnauthorized('Email atau password salah');
        }

        // Generate JWT token for authenticated user
        $token = create_jwt_token($user['id'], $user['email']);

        // Return success response with token and user data
        return $this->respond([
            'status' => 200,
            'message' => 'Login Berhasil',
            'token' => $token,
            'data' => [
                'id' => $user['id'],
                'fullName' => $user['fullName'],
                'email' => $user['email'],
                'role' => $user['role']
            ]
        ]);
    }
}
