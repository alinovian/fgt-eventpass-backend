<?php

namespace App\Controllers\Api;

use App\Models\UserModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * User Controller
 * 
 * Handles user profile management operations including profile viewing,
 * updating profile information, changing password, and managing settings.
 * 
 * @package App\Controllers\Api
 */
class User extends ResourceController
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
     * Loads the JWT helper for token authentication
     */
    public function __construct()
    {
        helper(['jwt']);
    }

    /**
     * Get User Profile
     * 
     * Retrieves the authenticated user's profile information.
     * Password field is excluded from the response for security.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function profile()
    {
        // Extract user ID from JWT token
        $userID = get_current_user_id();
        
        // Validate token and user authentication
        if (!$userID) {
            return $this->failUnauthorized('Token invalid');
        }

        // Retrieve user data from database
        $model = new UserModel();
        $user = $model->find($userID);
        
        // Check if user exists
        if (!$user) {
            return $this->failNotFound('User tidak ditemukan');
        }

        // Remove password from response for security
        unset($user['password']);
        return $this->respond($user);
    }

    /**
     * Update User Profile
     * 
     * Updates the authenticated user's profile information.
     * Only fullName and email fields can be updated through this endpoint.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function updateProfile()
    {
        // Get authenticated user ID from JWT token
        $userID = get_current_user_id();
        $model = new UserModel();

        // Prepare data for update
        $data = [
            'id' => $userID,
            'fullName' => $this->request->getVar('fullName'),
            'email' => $this->request->getVar('email')
        ];

        // Attempt to save the updated profile
        if ($model->save($data)) {
            return $this->respond(['status' => 200, 'message' => 'Profil berhasil diperbarui']);
        }
        
        // Return validation errors if save failed
        return $this->fail($model->errors());
    }

    /**
     * Change User Password
     * 
     * Allows authenticated users to change their password.
     * Requires the old password for verification before updating.
     * The new password is hashed using PASSWORD_DEFAULT algorithm.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function changePassword()
    {
        // Get authenticated user ID from JWT token
        $userID = get_current_user_id();
        $model = new UserModel();

        // Retrieve password parameters from request
        $oldPass = $this->request->getVar('oldPassword');
        $newPass = $this->request->getVar('newPassword');

        // Fetch user data to verify old password
        $user = $model->find($userID);
        
        // Verify that the old password is correct
        if (!password_verify($oldPass, $user['password'])) {
            return $this->fail('Password lama salah', 400);
        }

        // Hash the new password and save to database
        $model->save([
            'id' => $userID,
            'password' => password_hash($newPass, PASSWORD_DEFAULT)
        ]);

        return $this->respond(['status' => 200, 'message' => 'Password berhasil diganti']);
    }

    /**
     * Update User Settings
     * 
     * Placeholder endpoint for updating user preferences and settings.
     * Currently returns a success message without performing any operations.
     * Can be extended to handle various user-specific settings in the future.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function updateSettings()
    {
        // TODO: Implement settings update logic when needed
        return $this->respond(['status' => 200, 'message' => 'Pengaturan disimpan']);
    }
}
