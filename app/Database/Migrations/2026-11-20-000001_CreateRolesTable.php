<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRolesTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'auto_increment' => true], // -> SERIAL di PostgreSQL
            'code'        => ['type' => 'VARCHAR', 'constraint' => 30],   // admin, purchasing, gudang, sales, manajer
            'name'        => ['type' => 'VARCHAR', 'constraint' => 50],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code', 'uq_roles_code');
        $this->forge->createTable('roles');

        $this->db->query("ALTER TABLE roles ADD CONSTRAINT chk_roles_code CHECK (char_length(trim(code)) > 0)");
        $this->db->query("ALTER TABLE roles ADD CONSTRAINT chk_roles_name CHECK (char_length(trim(name)) > 0)");
        $this->db->query("CREATE UNIQUE INDEX uq_roles_name_lower ON roles (lower(name))");
    }

    public function down()
    {
        $this->forge->dropTable('roles', true);
    }
}