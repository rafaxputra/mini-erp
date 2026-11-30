<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAuditLogs extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'SERIAL'],
            'user_id' => ['type' => 'INT', 'null' => true],
            'user_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false, 'default' => 'Sistem'],
            'user_role' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'default' => '-'],
            'module' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'action' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'reference_code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'description' => ['type' => 'TEXT', 'null' => false],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->addKey('module');
        $this->forge->addKey('user_id');
        $this->forge->createTable('audit_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('audit_logs', true);
    }
}
