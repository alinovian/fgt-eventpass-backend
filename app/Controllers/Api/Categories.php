<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use App\Models\GuestCategoryModel;

/**
 * Guest Categories Controller
 * 
 * Manages guest category operations.
 * Provides endpoints for retrieving all available guest categories.
 * Categories are used to classify event participants (VIP, Regular, etc.).
 * 
 * @package App\Controllers\Api
 */
class Categories extends ResourceController
{
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format = 'json';

    /**
     * Get All Categories
     * 
     * Retrieves all guest categories from the database.
     * Returns an empty array if no categories exist.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function index()
    {
        // Fetch all guest categories
        $model = new GuestCategoryModel();
        $data = $model->findAll();
        
        // Return data or empty array if no categories found
        return $this->respond(['status' => 200, 'data' => $data ?: []]);
    }
}
