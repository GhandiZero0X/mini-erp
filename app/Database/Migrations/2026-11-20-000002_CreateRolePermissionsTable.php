<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRolePermissionsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'      => ['type' => 'INT', 'auto_increment' => true], // -> SERIAL di PostgreSQL
            'role_id' => ['type' => 'INT'],
            'feature' => ['type' => 'VARCHAR', 'constraint' => 50],
            'level'   => ['type' => 'VARCHAR', 'constraint' => 1],  // 'R' = Lihat, 'W' = Kelola / Proses
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['role_id', 'feature'], 'uq_role_permissions_role_feature');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE', 'fk_role_permissions_role');
        $this->forge->createTable('role_permissions');

        $this->db->query("ALTER TABLE role_permissions ADD CONSTRAINT chk_role_permissions_level CHECK (level IN ('R', 'W'))");
    }

    public function down()
    {
        $this->forge->dropTable('role_permissions', true);
    }
}