<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateMasterLogsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'BIGINT', 'auto_increment' => true],            // -> BIGSERIAL
            'entity_type'  => ['type' => 'VARCHAR', 'constraint' => 30],                 // unit, category, product, supplier, customer, purchase_order, goods_receipt, sales_order, delivery
            'entity_id'    => ['type' => 'INT'],                                         // BUKAN FK: log harus tetap ada walau data dihapus
            'entity_label' => ['type' => 'VARCHAR', 'constraint' => 150],                // snapshot kode/nama saat kejadian
            'action'       => ['type' => 'VARCHAR', 'constraint' => 10],                 // create | update | delete
            'old_values'   => ['type' => 'JSONB', 'null' => true],                       // null saat create
            'new_values'   => ['type' => 'JSONB', 'null' => true],                       // null saat delete
            'source'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'app'], // app | seeder
            'changed_by'   => ['type' => 'INT'],
            'created_at'   => ['type' => 'TIMESTAMPTZ', 'default' => new RawSql('now()')],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['entity_type', 'entity_id'], false, false, 'idx_master_logs_entity'); // riwayat satu data
        $this->forge->addKey('changed_by', false, false, 'idx_master_logs_changed_by');
        $this->forge->addKey('created_at', false, false, 'idx_master_logs_created_at');

        // RESTRICT: user yang pernah mengubah data tidak boleh dihapus (gunakan is_active untuk menonaktifkan)
        $this->forge->addForeignKey('changed_by', 'users', 'id', 'RESTRICT', 'RESTRICT', 'fk_master_logs_user');
        $this->forge->createTable('master_logs');

        $this->db->query("ALTER TABLE master_logs ADD CONSTRAINT chk_master_logs_action
            CHECK (action IN ('create','update','delete'))");

        // Isi old/new wajib sesuai jenis aksi
        $this->db->query("ALTER TABLE master_logs ADD CONSTRAINT chk_master_logs_values CHECK (
            (action = 'create' AND old_values IS NULL     AND new_values IS NOT NULL) OR
            (action = 'update' AND old_values IS NOT NULL AND new_values IS NOT NULL) OR
            (action = 'delete' AND old_values IS NOT NULL AND new_values IS NULL)
        )");
    }

    public function down()
    {
        $this->forge->dropTable('master_logs', true);
    }
}
