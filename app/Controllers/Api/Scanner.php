<?php

namespace App\Controllers\Api;

use App\Models\EventGuestModel;
use App\Models\AttendanceLogModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Scanner Controller
 * 
 * Handles various check-in methods for event attendance:
 * - QR code scanning
 * - Manual name search
 * - Face recognition
 * - Participant search
 * 
 * Supports offline mode with timestamp synchronization.
 * 
 * @package App\Controllers\Api
 */
class Scanner extends ResourceController
{
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format = 'json';

    /**
     * QR Code Scan Check-in
     * 
     * Processes check-in via QR code scanning.
     * Validates the QR code and event ID before processing check-in.
     * Supports offline mode by accepting optional scannedTime parameter.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function scan()
    {
        $this->response->setContentType('application/json');

        // Parse input from multiple sources (JSON body, GET, POST)
        $input = json_decode($this->request->getBody(), true) ?? [];
        $qrcode = $input['qrcode'] ?? $_GET['qrcode'] ?? $_POST['qrcode'] ?? null;
        $eventID = $input['eventID'] ?? $_GET['eventID'] ?? $_POST['eventID'] ?? null;
        $scannedTime = $input['scannedTime'] ?? null; // Accept optional scannedTime for offline sync

        // Validate required parameters
        if (!$qrcode) {
            return $this->fail('QR Code harus diisi', 400);
        }

        if (!$eventID) {
            return $this->fail('Event ID harus diisi', 400);
        }

        // Retrieve ticket details from QR code
        $ticketModel = new EventGuestModel();
        $ticket = $ticketModel->getTicketDetail($qrcode);

        if (!$ticket) {
            return $this->failNotFound('QR Code Tidak Valid');
        }

        // Validate that QR code matches the event
        if ($ticket['eventID'] != $eventID) {
            return $this->response->setJSON([
                'status'  => 400,
                'message' => 'QR Code tidak terdaftar untuk event ini',
            ])->setStatusCode(400);
        }

        // Process the check-in
        return $this->processCheckin($ticket, $scannedTime);
    }

    /**
     * Manual Check-in by Name
     * 
     * Processes check-in by searching for participant by name.
     * Used when QR code is unavailable or damaged.
     * Supports offline mode by accepting optional scannedTime parameter.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function manual()
    {
        $this->response->setContentType('application/json');

        // Parse input from multiple sources
        $input = json_decode($this->request->getBody(), true) ?? [];
        $guestName = $input['guestName'] ?? $_GET['guestName'] ?? $_POST['guestName'] ?? null;
        $eventID = $input['eventID'] ?? $_GET['eventID'] ?? $_POST['eventID'] ?? null;
        $guestID = $input['guestID'] ?? $_GET['guestID'] ?? $_POST['guestID'] ?? null;
        $scannedTime = $input['scannedTime'] ?? null; // Accept optional scannedTime for offline sync

        // Validate required parameters
        if (!$guestName && !$guestID) {
            return $this->fail('Nama Peserta atau ID harus diisi', 400);
        }

        if (!$eventID) {
            return $this->fail('Event ID harus diisi', 400);
        }

        // Search for participant
        $ticketModel = new EventGuestModel();

        if ($guestID) {
            // Search by Guest ID (More precise)
            $ticket = $ticketModel->select('eventguests.*, guests.fullName, guests.email, guests.affiliation, guestcategories.name as category')
                ->join('guests', 'guests.id = eventguests.guestID')
                ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
                ->where('eventguests.eventID', $eventID)
                ->where('guests.id', $guestID) // Match by Guest master ID
                ->first();
        } else {
            // Fallback: Search by Name
            $ticket = $ticketModel->select('eventguests.*, guests.fullName, guests.email, guests.affiliation, guestcategories.name as category')
                ->join('guests', 'guests.id = eventguests.guestID')
                ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
                ->where('eventguests.eventID', $eventID)
                ->like('guests.fullName', $guestName)
                ->first();
        }

        if (!$ticket) {
            return $this->failNotFound('Peserta tidak terdaftar untuk event ini');
        }

        // Process the check-in
        return $this->processCheckin($ticket, $scannedTime);
    }

    /**
     * Process Check-in
     * 
     * Core method that handles the actual check-in process.
     * Updates ticket status and creates attendance log.
     * Prevents duplicate check-ins.
     * Supports offline sync by using provided scannedTime or creating new timestamp.
     * 
     * @param array $ticket The ticket/guest data
     * @param string|null $scannedTime Optional timestamp for offline sync
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    private function processCheckin($ticket, $scannedTime = null)
    {
        try {
            $ticketModel = new EventGuestModel();
            $logModel    = new AttendanceLogModel();

            // Block check-in if ticket is pending validation
            if ($ticket['status'] === 'pending') {
                return $this->response->setJSON([
                    'status'  => 400,
                    'message' => 'Peserta belum divalidasi admin!',
                    'data'    => $ticket
                ])->setStatusCode(400);
            }

            // Prevent duplicate check-ins
            if ($ticket['status'] === 'hadir') {
                return $this->response->setJSON([
                    'status'  => 400,
                    'message' => 'Peserta Sudah Check-in Sebelumnya!',
                    'data'    => $ticket
                ])->setStatusCode(400);
            }

            // Update ticket status to 'hadir' (present)
            $updateResult = $ticketModel->update($ticket['id'], ['status' => 'hadir']);

            if (!$updateResult) {
                throw new \Exception('Failed to update ticket status');
            }

            // Use provided scannedTime from offline sync, or create new timestamp
            $timeToLog = $scannedTime ?? date('H:i:s');
            
            // Create attendance log entry
            $logResult = $logModel->insert([
                'eventGuestID' => $ticket['id'],
                'scannedTime'  => $timeToLog
            ]);

            if (!$logResult) {
                throw new \Exception('Failed to create attendance log');
            }

            // Return success response with guest data
            return $this->response->setJSON([
                'status'  => 200,
                'message' => 'Check-in Berhasil',
                'data'    => [
                    'guest' => [
                        'id' => $ticket['id'] ?? 0,
                        'eventID' => $ticket['eventID'] ?? 0,
                        'guestID' => $ticket['guestID'] ?? 0,
                        'categoryID' => $ticket['categoryID'] ?? 0,
                        'fullName' => $ticket['fullName'] ?? 'N/A',
                        'email' => $ticket['email'] ?? '',
                        'affiliation' => $ticket['affiliation'] ?? '',
                        'qrcode' => $ticket['qrcode'] ?? '',
                    ],
                    'event' => ['name' => 'Event'],
                    'category' => ['categoryName' => $ticket['category'] ?? 'N/A'],
                    'attendanceLog' => [
                        'scannedAt' => date('Y-m-d H:i:s'),
                        'isFirstScan' => true
                    ]
                ]
            ])->setStatusCode(200);
        } catch (\Exception $e) {
            // Log error for debugging
            log_message('error', 'Process checkin error: ' . $e->getMessage());
            
            return $this->response->setJSON([
                'status' => 500,
                'message' => 'Check-in failed: ' . $e->getMessage()
            ])->setStatusCode(500);
        }
    }

    /**
     * Face Recognition Data Provider
     * 
     * Provides participant face embedding data for facial recognition.
     * Returns all participants with registered face embeddings for the event.
     * The actual face matching is performed on the client side.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function faceRecognition()
    {
        $this->response->setContentType('application/json');

        // Parse input data
        $input = json_decode($this->request->getBody(), true) ?? [];
        $faceEmbedding = $input['faceEmbedding'] ?? null;
        $eventID = $input['eventID'] ?? null;

        log_message('info', "Face Recognition: Starting face recognition process for event ID: $eventID");

        // Validate required parameters
        if (!$faceEmbedding) {
            log_message('error', 'Face Recognition: Face embedding is missing from request');
            return $this->fail('Face embedding harus diisi', 400);
        }

        if (!$eventID) {
            log_message('error', 'Face Recognition: Event ID is missing from request');
            return $this->fail('Event ID harus diisi', 400);
        }

        // Get all participants with face data for the event
        $ticketModel = new EventGuestModel();
        $participants = $ticketModel->select('eventguests.*, guests.fullName, guests.faceEmbedding, guestcategories.name as category')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
            ->where('eventguests.eventID', $eventID)
            ->where('guests.faceEmbedding IS NOT NULL')
            ->where('guests.faceEmbedding !=', '')
            ->findAll();

        // Check if any participants with face data exist
        if (empty($participants)) {
            log_message('info', "Face Recognition: No participants with face data found for event ID: $eventID");
            return $this->response->setJSON([
                'status' => 400,
                'message' => 'Peserta tidak terdaftar untuk event ini'
            ])->setStatusCode(400);
        }

        log_message('info', "Face Recognition: Found " . count($participants) . " participants with face data for event ID: $eventID");

        // Return participant face data for client-side matching
        return $this->response->setJSON([
            'status' => 200,
            'message' => 'Data peserta berhasil diambil',
            'data' => [
                'participants' => $participants,
                'inputFaceEmbedding' => $faceEmbedding
            ]
        ])->setStatusCode(200);
    }

    /**
     * Search Participants
     * 
     * Searches for participants in an event by name.
     * Supports partial name matching for flexible searching.
     * Used in the scanner interface for quick participant lookup.
     * 
     * @param int $eventId The event ID to search within
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function searchParticipants($eventId)
    {
        // Get search query from request
        $query = $_GET['q'] ?? $_POST['q'] ?? '';

        // Build base query for participants
        $ticketModel = new EventGuestModel();
        $participants = $ticketModel->select('eventguests.*, guests.userID, guests.fullName, guests.email, guests.phone, guests.photoUrl, guests.affiliation, guests.faceEmbedding, guestcategories.name as category, attendancelogs.scannedTime as scannedAt')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
            ->join('attendancelogs', 'attendancelogs.eventGuestID = eventguests.id', 'left')
            ->where('eventguests.eventID', $eventId);

        // Apply name filter if search query provided
        if (!empty($query)) {
            $participants = $participants->like('guests.fullName', $query);
        }

        // Execute query and return results
        $data = $participants->findAll();
        return $this->respond(['status' => 200, 'data' => $data]);
    }
}
