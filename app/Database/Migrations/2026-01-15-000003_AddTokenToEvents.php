<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddTokenToEvents extends Migration
{
    public function up()
    {
        $fields = [
            'token' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'unique'     => true,
                'after'      => 'description', // Adjust position as needed
            ],
        ];

        $this->forge->addColumn('events', $fields);
    }

    public function down()
    {
        $this->forge->dropColumn('events', 'token');
    }
}
