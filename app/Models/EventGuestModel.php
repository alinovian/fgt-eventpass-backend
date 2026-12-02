<?php

namespace App\Models;

use CodeIgniter\Model;

class EventGuestModel extends Model
{
    protected $table            = 'eventguests';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['eventID', 'guestID', 'categoryID', 'qrcode', 'status'];

    public function getTicketDetail($qrcode)
    {
        try {
            return $this->select('eventguests.*, guests.fullName, guests.email, guests.affiliation, guestcategories.name as category, events.name as eventName')
                ->join('guests', 'guests.id = eventguests.guestID')
                ->join('guestcategories', 'guestcategories.id = eventguests.categoryID', 'left')
                ->join('events', 'events.id = eventguests.eventID', 'left')
                ->where('eventguests.qrcode', $qrcode)
                ->first();
        } catch (\Exception $e) {
            log_message('error', 'EventGuestModel getTicketDetail error: ' . $e->getMessage());
            return null;
        }
    }

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected array $casts = [];
    protected array $castHandlers = [];

    // Dates
    protected $useTimestamps = false;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    // Validation
    protected $validationRules      = [];
    protected $validationMessages   = [];
    protected $skipValidation       = false;
    protected $cleanValidationRules = true;

    // Callbacks
    protected $allowCallbacks = true;
    protected $beforeInsert   = [];
    protected $afterInsert    = [];
    protected $beforeUpdate   = [];
    protected $afterUpdate    = [];
    protected $beforeFind     = [];
    protected $afterFind      = [];
    protected $beforeDelete   = [];
    protected $afterDelete    = [];
}