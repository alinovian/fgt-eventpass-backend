<?php

namespace App\Controllers\Api;

use App\Models\EventGuestModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Ticket Controller
 * 
 * Manages event tickets (event-guest relationships).
 * Handles:
 * - Ticket listing with guest and category information
 * - Ticket creation with QR code generation
 * - Category updates for participants
 * 
 * @package App\Controllers\Api
 */
class Ticket extends ResourceController
{
    /**
     * Model name for the controller
     * 
     * @var string
     */
    protected $modelName = 'App\Models\EventGuestModel';
    
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format    = 'json';

    /**
     * Get All Tickets
     * 
     * Retrieves all tickets with guest and category information.
     * Can be filtered by event ID.
     * Includes guest details and category names in the response.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function index()
    {
        // Get optional event ID filter
        $eventID = $this->request->getVar('eventID');
        
        // Build query with joins for guest and category data
        $baseQuery = $this->model->select('eventguests.*, guests.fullName as guestName, guests.affiliation, guests.email, guests.phone, guests.photoUrl, guestcategories.name as categoryName')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left');

        // Apply event filter if provided
        if ($eventID) {
            $baseQuery->where('eventguests.eventID', $eventID);
        }

        return $this->respond($baseQuery->findAll());
    }

    /**
     * Create New Ticket
     * 
     * Creates a new ticket (event-guest relationship) with auto-generated QR code.
     * QR code format: EV{eventID}-GST{guestID}-{randomHash}
     * Initial status is set to 'belum_hadir' (not yet attended).
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function create()
    {
        // Get ticket data from request
        $eventID = $this->request->getVar('eventID');
        $guestID = $this->request->getVar('guestID');
        
        // Generate unique QR code for the ticket
        $qrString = 'EV' . $eventID . '-GST' . $guestID . '-' . substr(md5(time()), 0, 5);

        // Prepare ticket data
        $data = [
            'eventID' => $eventID,
            'guestID' => $guestID,
            'categoryID' => $this->request->getVar('categoryID'),
            'qrcode' => $qrString,
            'status' => 'belum_hadir'
        ];

        // Attempt to save the ticket
        if ($this->model->save($data)) {
            return $this->respondCreated([
                'status' => 201,
                'message' => 'Tiket Berhasil Dibuat',
                'id' => $this->model->getInsertID(),
                'qrcode' => $qrString
            ]);
        }
        
        return $this->fail($this->model->errors());
    }
    
    /**
     * List Tickets by Event
     * 
     * Retrieves all participants/tickets for a specific event.
     * Includes complete guest information, category, and contact details.
     * 
     * @param int|null $eventID The event ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function listByEvent($eventID = null)
    {
        // Fetch all tickets for the event with related data
        $data = $this->model->select('eventguests.*, guests.fullName, guests.affiliation, guests.email, guests.phone, guests.photoUrl, guestcategories.name as category, attendancelogs.scannedTime as attendedAt')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
            ->join('attendancelogs', 'attendancelogs.eventGuestID = eventguests.id', 'left')
            ->where('eventguests.eventID', $eventID)
            ->where('eventguests.status !=', 'pending')
            ->findAll();

        return $this->respond([
            'status' => 200,
            'message' => 'Data peserta berhasil dimuat',
            'data' => $data
        ]);
    }

    /**
     * Update Participant Category
     * 
     * Updates the category assignment for a specific participant in an event.
     * Used to change guest categories (e.g., from Regular to VIP).
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function updateCategory()
    {
        // Get required parameters
        $eventID = $this->request->getVar('eventID');
        $guestID = $this->request->getVar('guestID');
        $categoryID = $this->request->getVar('categoryID');

        // Validate all required parameters are provided
        if (!$eventID || !$guestID || !$categoryID) {
            return $this->fail('eventID, guestID, dan categoryID harus diisi');
        }

        // Find the event-guest relationship
        $eventGuest = $this->model->where('eventID', $eventID)
            ->where('guestID', $guestID)
            ->first();

        if (!$eventGuest) {
            return $this->failNotFound('Data peserta tidak ditemukan di event ini');
        }

        // Update the category
        if ($this->model->update($eventGuest['id'], ['categoryID' => $categoryID])) {
            return $this->respond([
                'status' => 200,
                'message' => 'Kategori berhasil diperbarui'
            ]);
        }

        return $this->fail($this->model->errors());
    }

    /**
     * Get Pending Tickets
     * 
     * Retrieves all pending participants for a specific event.
     * 
     * @param int|null $eventID The event ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function getPending($eventID = null)
    {
        $data = $this->model->select('eventguests.*, guests.fullName, guests.affiliation, guests.email, guests.phone, guests.photoUrl, guestcategories.name as category')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
            ->where('eventguests.eventID', $eventID)
            ->where('eventguests.status', 'pending')
            ->findAll();

        return $this->respond([
            'status' => 200,
            'message' => 'Data peserta pending berhasil dimuat',
            'data' => $data
        ]);
    }

    /**
     * Validate Ticket
     * 
     * Approves or Rejects a pending ticket.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function validateTicket()
    {
        $ticketID = $this->request->getVar('ticketID');
        $action = $this->request->getVar('action'); // 'approve' or 'reject'

        if (!$ticketID || !$action) {
            return $this->fail('Ticket ID dan action harus diisi');
        }

        $ticket = $this->model->find($ticketID);

        if (!$ticket) {
            return $this->failNotFound('Tiket tidak ditemukan');
        }

        if ($action === 'approve') {
            $dataToUpdate = ['status' => 'belum_hadir'];
            
            // Check if categoryID is provided for update
            $categoryID = $this->request->getVar('categoryID');
            if ($categoryID) {
                $dataToUpdate['categoryID'] = $categoryID;
            }

            if ($this->model->update($ticketID, $dataToUpdate)) {
                return $this->respond(['status' => 200, 'message' => 'Peserta berhasil disetujui']);
            }
        } elseif ($action === 'reject') {
            // When rejecting, delete the guest record and photo completely
            // 1. Get the guestID from the ticket
            $guestID = $ticket['guestID'];
            
            // 2. Load GuestModel to access guest data
            $guestModel = new \App\Models\GuestModel();
            $guest = $guestModel->find($guestID);
            
            if ($guest) {
                // 3. Delete the photo file if it exists
                $photoUrl = $guest['photoUrl'];
                if ($photoUrl && $photoUrl != '-' && strpos($photoUrl, 'http') !== false) {
                    $fileName = basename($photoUrl);
                    $filePath = FCPATH . 'uploads/guests/' . $fileName;
                    
                    if (file_exists($filePath)) {
                        unlink($filePath);
                    }
                }
                
                // 4. Delete the guest record from guests table
                $guestModel->delete($guestID);
            }
            
            // 5. Delete the ticket record from eventguests table
            if ($this->model->delete($ticketID)) {
                return $this->respond(['status' => 200, 'message' => 'Peserta ditolak dan data dihapus']);
            }
        } else {
            return $this->fail('Action tidak valid');
        }

        return $this->fail($this->model->errors());
    }
}
