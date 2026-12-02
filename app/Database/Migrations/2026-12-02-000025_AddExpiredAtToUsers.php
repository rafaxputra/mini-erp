<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddExpiredAtToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'expired_at' => [
                'type' => 'DATE',
                'null' => true,
                'default' => null,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('users', 'expired_at');
    }
}
