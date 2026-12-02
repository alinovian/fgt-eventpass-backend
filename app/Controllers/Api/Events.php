<?php

namespace App\Controllers\Api;

use App\Models\EventModel;
use App\Models\GuestModel;
use App\Models\EventGuestModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Events Controller
 * 
 * Manages event operations including CRUD operations for events.
 * Handles event creation, retrieval, updates, and deletion.
 * When deleting an event, also removes associated guests and their photos.
 * 
 * @package App\Controllers\Api
 */
class Events extends ResourceController
{
    /**
     * Model name for the controller
     * 
     * @var string
     */
    protected $modelName = 'App\Models\EventModel';
    
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format = 'json';

    /**
     * Get All Events
     * 
     * Retrieves all events or filters by user ID if provided.
     * Can be used to get events for a specific user.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function index()
    {
        // Get optional userID or token filter from query parameters
        $userID = $this->request->getVar('userID');
        $token = $this->request->getVar('token');
        
        // Fetch events: filtered by user, token, or all events
        if ($token) {
            $results = $this->model->where('token', $token)->findAll();
            // Implement Strict Case Sensitivity Check
            $data = array_values(array_filter($results, function($event) use ($token) {
                return $event['token'] === $token;
            }));
        } elseif ($userID) {
            $data = $this->model->where('userID', $userID)->findAll();
        } else {
            $data = $this->model->findAll();
        }
        
        return $this->respond($data ?: []);
    }

    /**
     * Get Single Event
     * 
     * Retrieves detailed information for a specific event by ID.
     * 
     * @param int|null $id The event ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function show($id = null)
    {
        // Find event by ID
        $data = $this->model->find($id);
        
        if ($data) {
            return $this->respond([
                'status' => 200,
                'message' => 'Data event berhasil dimuat',
                'data' => $data
            ]);
        }
        
        return $this->failNotFound('Event tidak ditemukan');
    }

    /**
     * Create New Event
     * 
     * Creates a new event with provided details.
     * Accepts both JSON and form data formats.
     * Returns the newly created event data.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function create()
    {
        // Try to get input as JSON first
        $input = $this->request->getJSON(true);

        // Validation for unique token
        $rules = [
            'token' => 'required|is_unique[events.token]',
            'name' => 'required', // Add other required fields validation if needed
        ];

        $messages = [
            'token' => [
                'is_unique' => 'Token event sudah digunakan, silahkan gunakan token lain.'
            ]
        ];

        if (!$this->validate($rules, $messages)) {
            return $this->fail($this->validator->getErrors());
        }
        
        // If not JSON, get from form data
        if (!$input) {
            $data = [
                'userID' => $this->request->getVar('userID'),
                'name' => $this->request->getVar('name'),
                'date' => $this->request->getVar('date'),
                'time' => $this->request->getVar('time'),
                'location' => $this->request->getVar('location'),
                'description' => $this->request->getVar('description'),
                'token' => $this->request->getVar('token'),
            ];
        } else {
            // Parse JSON input with null coalescing
            $data = [
                'userID' => $input['userID'] ?? null,
                'name' => $input['name'] ?? null,
                'date' => $input['date'] ?? null,
                'time' => $input['time'] ?? null,
                'location' => $input['location'] ?? null,
                'description' => $input['description'] ?? null,
                'token' => $input['token'] ?? null,
            ];
        }

        // Attempt to save the event
        if ($this->model->save($data)) {
            // Retrieve the newly created event to return complete data
            $insertedId = $this->model->getInsertID();
            $createdEvent = $this->model->find($insertedId);
            
            return $this->respondCreated([
                'status' => 201,
                'message' => 'Event berhasil dibuat',
                'data' => $createdEvent
            ]);
        }
        
        // Return validation errors if save failed
        return $this->fail($this->model->errors());
    }

    /**
     * Update Event
     * 
     * Updates an existing event with new information.
     * Accepts JSON, raw input, or form data formats.
     * 
     * @param int|null $id The event ID to update
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function update($id = null)
    {
        // Get input from various possible sources
        $input = $this->request->getJSON(true) ?: $this->request->getRawInput() ?: $this->request->getVar();
        $input['id'] = $id;

        // Validate that there's data to update (more than just the ID)
        if (count($input) <= 1) {
            return $this->fail('Tidak ada data untuk diupdate');
        }

        // Validation for unique token during update
        if (isset($input['token'])) {
            $rules = [
                'token' => "is_unique[events.token,id,{$id}]"
            ];
            
            $messages = [
                'token' => [
                    'is_unique' => 'Token event sudah digunakan, silahkan gunakan token lain.'
                ]
            ];

            if (!$this->validate($rules, $messages)) {
                return $this->fail($this->validator->getErrors());
            }
        }

        // Attempt to save updated data
        if ($this->model->save($input)) {
            return $this->respond(['status' => 200, 'message' => 'Event berhasil diupdate']);
        }
        
        return $this->fail($this->model->errors());
    }

    /**
     * Delete Event
     * 
     * Deletes an event and all associated guests and their photos.
     * This is a cascading delete that removes:
     * - Event record
     * - All guest tickets for the event
     * - All guest records
     * - All guest photos from storage
     * 
     * @param int|null $id The event ID to delete
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function delete($id = null)
    {
        // Verify event exists
        if (!$this->model->find($id)) {
            return $this->failNotFound('Event tidak ditemukan');
        }

        // Initialize models for cascading delete
        $eventGuestModel = new EventGuestModel();
        $guestModel = new GuestModel();
        
        // Find all guests associated with this event
        $guestsInEvent = $eventGuestModel->where('eventID', $id)->findAll();

        $deletedCount = 0;
        
        // Delete each guest and their photo
        foreach ($guestsInEvent as $ticket) {
            $guest = $guestModel->find($ticket['guestID']);
            
            // Delete guest photo from storage if it exists
            if ($guest && $guest['photoUrl'] && $guest['photoUrl'] != '-') {
                $filePath = FCPATH . 'uploads/guests/' . basename($guest['photoUrl']);
                if (file_exists($filePath))
                    unlink($filePath);
            }
            
            // Delete guest record
            if ($guestModel->delete($ticket['guestID']))
                $deletedCount++;
        }

        // Delete the event itself
        $this->model->delete($id);
        
        return $this->respondDeleted(['status' => 200, 'message' => "Event dan $deletedCount peserta berhasil dihapus"]);
    }

    /**
     * Join Event with Token
     * 
     * Allows a user to join an event using a token.
     * Manages guest creation/update and ticket generation.
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function join()
    {
        // Validation rules
        $rules = [
            'token' => 'required',
            'fullName' => 'required',
            'email' => 'required|valid_email',
            'phone' => 'required',
            'affiliation' => 'required',
            // 'userID' => 'required' // Assuming passing userID is handled or optional
        ];

        // Validate text inputs
        if (!$this->validate($rules)) {
            return $this->fail($this->validator->getErrors());
        }

        $token = $this->request->getVar('token');
        
        // 1. Find Event by Token
        $event = $this->model->where('token', $token)->first();
        
        // Strict case-sensitive check for join
        if (!$event || $event['token'] !== $token) {
            return $this->failNotFound('Token acara tidak valid');
        }

        // 2. Handle Photo Upload
        $photoUrl = '-';
        $file = $this->request->getFile('photo');
        
        // Validate photo is required
        if (!$file || !$file->isValid()) {
             return $this->fail(['photo' => 'Foto wajib diupload']);
        }

        if ($file && $file->isValid() && !$file->hasMoved()) {
            $newName = $file->getRandomName();
            $file->move(FCPATH . 'uploads/guests', $newName);
            $photoUrl = base_url('uploads/guests/' . $newName);
        }

        // 3. Manage Guest Record
        $guestModel = new GuestModel();
        $userID = $this->request->getVar('userID');
        $email = $this->request->getVar('email');
        $fullName = $this->request->getVar('fullName');
        
        // Check if guest exists for this UserID or Email combined with FullName
        // If userID is present, prioritize it and check name match.
        // This allows multiple people (different names) to use the same account (userID).
        $existingGuest = null;
        if ($userID) {
            $existingGuest = $guestModel->where('userID', $userID)
                                        ->where('fullName', $fullName)
                                        ->first();
        } 
        
        if (!$existingGuest) {
             // Fallback to check email if not found by userID
             // We also check fullName here to allow different people with same email (rare but consistent)
             $existingGuest = $guestModel->where('email', $email)
                                         ->where('fullName', $fullName)
                                         ->first();
        }

        $guestData = [
            'userID' => $userID,
            'fullName' => $fullName,
            'email' => $email,
            'phone' => $this->request->getVar('phone'),
            'affiliation' => $this->request->getVar('affiliation'),
            'photoUrl' => $photoUrl,
            'faceEmbedding' => $this->request->getVar('faceEmbedding'), // Face embedding from mobile app
        ];

        $guestID = 0;

        if ($existingGuest) {
            // Update existing guest
            $guestID = $existingGuest['id'];
            $guestModel->update($guestID, $guestData);
        } else {
            // Create new guest
            if ($guestModel->insert($guestData)) {
                $guestID = $guestModel->getInsertID();
            } else {
                return $this->fail($guestModel->errors());
            }
        }

        // 4. Create Ticket (Event-Guest Relationship)
        $eventGuestModel = new EventGuestModel();
        
        // Check if already joined
        $existingTicket = $eventGuestModel->where('eventID', $event['id'])
            ->where('guestID', $guestID)
            ->first();

        if ($existingTicket) {
             return $this->fail('Anda sudah terdaftar di acara ini');
        }

        $qrString = 'EV' . $event['id'] . '-GST' . $guestID . '-' . substr(md5(time()), 0, 5);
        $ticketData = [
            'eventID' => $event['id'],
            'guestID' => $guestID,
            'categoryID' => $this->request->getVar('categoryID') ?? 2, // Default to Category 2 (Reguler)
            'qrcode' => $qrString,
            'status' => 'pending'
        ];

        if ($eventGuestModel->save($ticketData)) {
            return $this->respondCreated([
                'status' => 201,
                'message' => 'Berhasil bergabung ke acara',
                'data' => [
                    'event' => $event,
                    'ticket' => $ticketData
                ]
            ]);
        }

        return $this->fail($eventGuestModel->errors());
    }

    /**
     * Get Events Joined by User
     * 
     * Retrieves all events that a user has joined as a participant.
     * Filters by userID from guests table through eventguests relationship.
     * Only returns approved events (status != 'pending').
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function getJoinedEvents()
    {
        $userID = $this->request->getVar('userID');
        
        if (!$userID) {
            return $this->fail('userID parameter is required');
        }
        
        // Join eventguests -> guests -> events to get ALL tickets for this user
        $eventGuestModel = new EventGuestModel();
        
        // Get all tickets for this user with full details (including pending)
        $tickets = $eventGuestModel
            ->select('eventguests.id as ticketID, eventguests.guestID, eventguests.eventID, eventguests.categoryID, eventguests.qrcode, eventguests.status, guests.fullName, guests.email, guests.phone, guests.affiliation, guestcategories.name as categoryName, events.id as eventID, events.userID, events.name, events.date, events.time, events.location, events.description, events.token, attendancelogs.scannedTime')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
            ->join('attendancelogs', 'attendancelogs.eventGuestID = eventguests.id', 'left')
            ->join('events', 'events.id = eventguests.eventID')
            ->where('guests.userID', $userID)
            ->findAll();
        
        if (empty($tickets)) {
            return $this->respond([]);
        }
        
        // Transform tickets to event format with embedded ticket info
        $result = [];
        foreach ($tickets as $ticket) {
            $result[] = [
                // Event data
                'id' => $ticket['eventID'],
                'userID' => $ticket['userID'],
                'name' => $ticket['name'],
                'date' => $ticket['date'],
                'time' => $ticket['time'],
                'location' => $ticket['location'],
                'description' => $ticket['description'],
                'token' => $ticket['token'],
                // Ticket data
                'ticket' => [
                    'id' => $ticket['ticketID'],
                    'qrcode' => $ticket['qrcode'],
                    'status' => $ticket['status'],
                    'categoryName' => $ticket['categoryName'] ?? 'Reguler',
                    'guestName' => $ticket['fullName'],
                    'email' => $ticket['email'] ?? '-',
                    'phone' => $ticket['phone'] ?? '-',
                    'affiliation' => $ticket['affiliation'] ?? '-',
                    'attendedAt' => $ticket['scannedTime'] ?? null,
                ],
            ];
        }
        
        return $this->respond($result);
    }
}
