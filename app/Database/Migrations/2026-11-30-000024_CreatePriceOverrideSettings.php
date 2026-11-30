<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePriceOverrideSettings extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'SERIAL'],
            'mode' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false, 'default' => 'manual'],
            'manual_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'totp_secret' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => false],
            'totp_interval' => ['type' => 'INT', 'null' => false, 'default' => 60],
            'updated_by' => ['type' => 'INT', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('price_override_settings', true);
    }

    public function down()
    {
        $this->forge->dropTable('price_override_settings', true);
    }
}
