<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateCategoriesTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'auto_increment' => true],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 10],   // awalan kode produk, mis. CPU
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255],
            'created_at'  => ['type' => 'TIMESTAMPTZ', 'default' => new RawSql('now()')],
            'updated_at'  => ['type' => 'TIMESTAMPTZ', 'default' => new RawSql('now()')],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code', 'uq_categories_code');
        $this->forge->addUniqueKey('name', 'uq_categories_name');
        $this->forge->addUniqueKey('description', 'uq_categories_description');
        $this->forge->createTable('categories');

        // Keunikan tanpa membedakan huruf besar/kecil + format kode (huruf kapital & angka saja)
        $this->db->query('CREATE UNIQUE INDEX uq_categories_code_lower ON categories (lower(code))');
        $this->db->query('CREATE UNIQUE INDEX uq_categories_name_lower ON categories (lower(name))');
        $this->db->query('CREATE UNIQUE INDEX uq_categories_description_lower ON categories (lower(description))');
        $this->db->query("ALTER TABLE categories ADD CONSTRAINT chk_categories_code_format CHECK (code ~ '^[A-Z0-9]+$')");
    }

    public function down()
    {
        $this->forge->dropTable('categories', true);
    }
}