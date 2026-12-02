<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;

/**
 * Guests Controller
 * 
 * Manages guest/participant operations including CRUD operations.
 * Handles guest registration with photo uploads, profile updates, and deletion.
 * Photos are stored in the uploads/guests directory.
 * 
 * @package App\Controllers\Api
 */
class Guests extends ResourceController
{
    /**
     * Model name for the controller
     * 
     * @var string
     */
    protected $modelName = 'App\Models\GuestModel';
    
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format    = 'json';

    /**
     * Get All Guests
     * 
     * Retrieves all guests or filters by user ID if provided.
     * Used to get guests for a specific user or all guests.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function index()
    {
        // Get optional userID filter from query parameters
        $userID = $this->request->getVar('userID');
        
        // Fetch guests: filtered by user or all guests
        $data = $userID ? $this->model->where('userID', $userID)->findAll() : $this->model->findAll();
        
        return $this->respond($data);
    }

    /**
     * Get Single Guest
     * 
     * Retrieves detailed information for a specific guest by ID.
     * 
     * @param int|null $id The guest ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function show($id = null)
    {
        // Find guest by ID
        $data = $this->model->find($id);
        
        if ($data) {
            return $this->respond([
                'status' => 200,
                'message' => 'Data tamu berhasil dimuat',
                'data' => $data
            ]);
        }
        
        return $this->failNotFound('Tamu tidak ditemukan');
    }

    /**
     * Create New Guest
     * 
     * Creates a new guest with optional photo upload.
     * Photo is validated and stored in uploads/guests directory.
     * Returns the created guest data including the generated ID.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function create()
    {
        // Get guest data from POST request
        $data = $this->request->getPost();

        // Handle photo upload if provided
        $file = $this->request->getFile('photo');
        if ($file && $file->isValid() && !$file->hasMoved()) {
            // Generate random filename for security
            $newName = $file->getRandomName();
            
            // Move file to uploads directory
            $file->move(FCPATH . 'uploads/guests', $newName);
            
            // Store the public URL for the photo
            $data['photoUrl'] = base_url('uploads/guests/' . $newName);
        }

        // Attempt to insert the guest
        if ($this->model->insert($data)) {
            $data['id'] = $this->model->getInsertID();
            return $this->respondCreated([
                'status' => 201,
                'message' => 'Berhasil disimpan',
                'id' => $data['id'],
                'data' => $data
            ]);
        }

        // Return validation errors if insert failed
        return $this->fail($this->model->errors());
    }

    /**
     * Update Guest
     * 
     * Updates an existing guest's information.
     * Merges new data with existing data to preserve unchanged fields.
     * Accepts JSON input for data update.
     * 
     * @param int|null $id The guest ID to update
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function update($id = null)
    {
        // Find existing guest record
        $guest = $this->model->find($id);
        
        if (!$guest) {
            return $this->failNotFound('Tamu tidak ditemukan');
        }

        // Initialize data array
        $data = [];
        $isFileUpload = false;

        // Try to get JSON input first
        // Note: getJSON throws exception if body is not JSON, so we need to be careful with Multipart requests
        $input = null;
        try {
            if (strpos($this->request->getHeaderLine('Content-Type'), 'application/json') !== false) {
                 $input = $this->request->getJSON(true);
            }
        } catch (\Exception $e) {
            // Ignore JSON parsing error, fall through to check POST
        }

        if (!$input) {
            // Fallback to POST data (for Multipart/Form-Data)
            $input = $this->request->getPost();
            
            // Handle Method Spoofing for PUT
            if (isset($input['_method']) && strtoupper($input['_method']) === 'PUT') {
                 unset($input['_method']);
            }
            
            // Check for file upload
            $file = $this->request->getFile('photo');
            if ($file && $file->isValid() && !$file->hasMoved()) {
                $isFileUpload = true;
                
                // Delete old photo if exists
                $oldPhotoUrl = $guest['photoUrl'];
                if ($oldPhotoUrl && $oldPhotoUrl != '-' && strpos($oldPhotoUrl, 'http') !== false) {
                    $fileName = basename($oldPhotoUrl);
                    $filePath = FCPATH . 'uploads/guests/' . $fileName;
                    if (file_exists($filePath)) {
                        unlink($filePath);
                    }
                }

                // Upload new photo
                $newName = $file->getRandomName();
                $file->move(FCPATH . 'uploads/guests', $newName);
                $data['photoUrl'] = base_url('uploads/guests/' . $newName);
            }
        }

        // If no input and no file upload, fail
        if (!$input && !$isFileUpload) {
             return $this->fail('Tidak ada data untuk diupdate');
        }

        // Merge new data with mapped fields
        $data['id'] = $id;
        if (isset($input['fullName'])) $data['fullName'] = $input['fullName'];
        if (isset($input['email'])) $data['email'] = $input['email'];
        if (isset($input['phone'])) $data['phone'] = $input['phone'];
        if (isset($input['affiliation'])) $data['affiliation'] = $input['affiliation'];
        if (isset($input['faceEmbedding'])) $data['faceEmbedding'] = $input['faceEmbedding'];
        
        // Only update photoUrl from input if not already set by file upload
        if (isset($input['photoUrl']) && !isset($data['photoUrl'])) {
            $data['photoUrl'] = $input['photoUrl'];
        }

        // Preserve userID if it exists
        if (isset($guest['userID'])) {
            $data['userID'] = $guest['userID'];
        }

        // Attempt to save updated data
        if ($this->model->save($data)) {
            // Retrieve and return updated guest data
            $updatedGuest = $this->model->find($id);
            return $this->respond([
                'status' => 200,
                'message' => 'Data tamu berhasil diperbarui',
                'data' => $updatedGuest
            ]);
        }

        return $this->fail($this->model->errors());
    }

    /**
     * Delete Guest
     * 
     * Deletes a guest and their associated photo from storage.
     * Photo file is removed from the uploads/guests directory if it exists.
     * 
     * @param int|null $id The guest ID to delete
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function delete($id = null)
    {
        // Find guest record
        $guest = $this->model->find($id);

        if (!$guest) {
            return $this->failNotFound('Tamu tidak ditemukan');
        }

        // Delete associated photo file if it exists
        $photoUrl = $guest['photoUrl'];
        if ($photoUrl && $photoUrl != '-' && strpos($photoUrl, 'http') !== false) {
            // Extract filename from URL
            $fileName = basename($photoUrl);
            $filePath = FCPATH . 'uploads/guests/' . $fileName;

            // Delete file from storage
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        // Delete guest record from database
        if ($this->model->delete($id)) {
            return $this->respondDeleted(['status' => 200, 'message' => 'Data Tamu dan Foto berhasil dihapus']);
        }

        return $this->failServerError('Gagal menghapus data');
    }
}
