<?php

namespace App\Controllers\Api;

use App\Models\EventModel;
use App\Models\EventGuestModel;
use App\Models\AttendanceLogModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Reports Controller
 * 
 * Handles attendance reports and statistics for events.
 * Provides various endpoints for:
 * - Event summaries with attendance statistics
 * - Detailed event reports
 * - Attendance logs
 * - Real-time attendance monitoring
 * 
 * @package App\Controllers\Api
 */
class Reports extends ResourceController
{
    /**
     * Response format for API responses
     * 
     * @var string
     */
    protected $format = 'json';

    /**
     * Get Event Reports Summary
     * 
     * Retrieves a summary of all events for the authenticated user.
     * Includes statistics for each event:
     * - Total registered guests
     * - Total present guests
     * - Attendance percentage
     * 
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function index()
    {
        // Get userID from JWT token using helper function
        $userID = get_current_user_id();
        
        // Validate user authentication
        if (!$userID) {
            return $this->failUnauthorized('User tidak terautentikasi');
        }

        // Execute raw SQL query for performance optimization
        $db = \Config\Database::connect();
        $sql = "SELECT e.id, e.name, e.date, e.time,
                (SELECT COUNT(*) FROM eventguests WHERE eventID = e.id) as total_guests,
                (SELECT COUNT(*) FROM eventguests WHERE eventID = e.id AND status = 'hadir') as total_present
                FROM events e
                WHERE e.userID = ?";

        $results = $db->query($sql, [$userID])->getResultArray();

        // Calculate attendance percentage for each event
        foreach ($results as &$row) {
            $row['percentage'] = $row['total_guests'] > 0
                ? round(($row['total_present'] / $row['total_guests']) * 100)
                : 0;
        }

        return $this->respond($results);
    }

    /**
     * Get Detailed Event Report
     * 
     * Retrieves comprehensive report for a specific event including:
     * - Event details
     * - Attendance statistics (total, present, absent, percentage)
     * - Complete attendance logs with guest information
     * 
     * @param int|null $id The event ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function show($id = null)
    {
        // Initialize models
        $eventModel = new EventModel();
        $ticketModel = new EventGuestModel();
        $logModel = new AttendanceLogModel();

        // Verify event exists
        $event = $eventModel->find($id);
        if (!$event) return $this->failNotFound('Event tidak ditemukan');

        // Calculate attendance statistics
        $totalGuests = $ticketModel->where('eventID', $id)->countAllResults();
        $totalPresent = $ticketModel->where('eventID', $id)->where('status', 'hadir')->countAllResults();

        // Retrieve attendance logs with guest details
        $attendanceLogs = $logModel->select('attendancelogs.id, attendancelogs.scannedTime, guests.fullName, guests.affiliation, guestcategories.name as category')
            ->join('eventguests', 'eventguests.id = attendancelogs.eventGuestID')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
            ->where('eventguests.eventID', $id)
            ->orderBy('attendancelogs.id', 'DESC')
            ->findAll();

        // Prepare comprehensive response
        $response = [
            'event' => $event,
            'statistics' => [
                'total_guests' => $totalGuests,
                'present' => $totalPresent,
                'absent' => $totalGuests - $totalPresent,
                'percentage' => $totalGuests > 0 ? round(($totalPresent / $totalGuests) * 100) : 0
            ],
            'attendance_logs' => $attendanceLogs
        ];

        return $this->respond($response);
    }

    /**
     * Get Attendance Logs
     * 
     * Retrieves all attendance logs for a specific event.
     * Logs are sorted in descending order (most recent first).
     * Includes guest name, affiliation, category, and scan time.
     * 
     * @param int|null $eventID The event ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function logs($eventID = null)
    {
        $logModel = new AttendanceLogModel();

        // Fetch attendance logs with guest and category details
        $data = $logModel->select('attendancelogs.id, attendancelogs.scannedTime, guests.fullName, guests.affiliation, guestcategories.name as category')
            ->join('eventguests', 'eventguests.id = attendancelogs.eventGuestID')
            ->join('guests', 'guests.id = eventguests.guestID')
            ->join('guestcategories', 'guestcategories.id = eventguests.categoryID')
            ->where('eventguests.eventID', $eventID)
            ->orderBy('attendancelogs.id', 'DESC')
            ->findAll();

        return $this->respond($data);
    }

    /**
     * Get Real-time Attendance Data
     * 
     * Retrieves real-time attendance monitoring data for an event.
     * Designed for live dashboards and monitoring screens.
     * Returns:
     * - Event information
     * - Current attendance counts
     * - Attendance rate percentage
     * - Last 10 attendees who checked in
     * - Last update timestamp
     * 
     * @param int|null $eventID The event ID
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    public function realtime($eventID = null)
    {
        try {
            // Initialize models
            $eventModel = new EventModel();
            $ticketModel = new EventGuestModel();

            // Verify event exists
            $event = $eventModel->find($eventID);
            if (!$event) {
                return $this->respond([
                    'status' => 404,
                    'message' => 'Event tidak ditemukan',
                    'data' => null
                ], 404);
            }

            // Get total registered guests
            $totalRegistered = $ticketModel->where('eventID', $eventID)->countAllResults();

            // Get total attended guests
            $totalAttended = $ticketModel->where('eventID', $eventID)->where('status', 'hadir')->countAllResults();

            // Get recent attendees (last 10) for real-time feed
            $logModel = new AttendanceLogModel();
            $recentAttendees = $logModel->select('attendancelogs.id, attendancelogs.scannedTime, guests.fullName, guests.affiliation, guestcategories.name as category')
                ->join('eventguests', 'eventguests.id = attendancelogs.eventGuestID')
                ->join('guests', 'guests.id = eventguests.guestID')
                ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
                ->where('eventguests.eventID', $eventID)
                ->orderBy('attendancelogs.id', 'DESC')
                ->limit(10)
                ->findAll();

            // Prepare real-time response data
            $response = [
                'status' => 200,
                'message' => 'Data attendance berhasil dimuat',
                'data' => [
                    'event' => $event,
                    'totalRegistered' => $totalRegistered,
                    'totalAttended' => $totalAttended,
                    'attendanceRate' => $totalRegistered > 0 ? round(($totalAttended / $totalRegistered) * 100, 1) : 0,
                    'recentAttendees' => $recentAttendees,
                    'lastUpdate' => date('Y-m-d H:i:s')
                ]
            ];

            // Log attendance data for monitoring
            log_message('info', "Realtime attendance for event {$eventID}: {$totalAttended}/{$totalRegistered}");

            return $this->respond($response);
        } catch (\Exception $e) {
            // Log error for debugging
            log_message('error', 'Realtime attendance error: ' . $e->getMessage());
            
            return $this->respond([
                'status' => 500,
                'message' => 'Error loading attendance data: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }
}
