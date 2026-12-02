<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ModifyEmailUniqueConstraint extends Migration
{
    public function up()
    {
        // Drop existing unique index on email if it exists
        // Note: constraint name is usually 'email' or auto-generated. 
        // using dropKey to attempt to drop the index.
        $this->db->query("ALTER TABLE users DROP INDEX email");

        // Add compound unique key for (email, role)
        $this->db->query("ALTER TABLE users ADD UNIQUE KEY email_role (email, role)");
    }

    public function down()
    {
        // Revert: drop compound key and add back simple unique email
        $this->db->query("ALTER TABLE users DROP INDEX email_role");
        $this->db->query("ALTER TABLE users ADD UNIQUE KEY email (email)");
    }
}
