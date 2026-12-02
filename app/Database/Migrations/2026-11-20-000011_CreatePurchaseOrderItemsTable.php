<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePurchaseOrderItemsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'auto_increment' => true],
            'purchase_order_id' => ['type' => 'INT'],
            'product_id'        => ['type' => 'INT'],
            'quantity'          => ['type' => 'INT'],
            'cancelled_qty'     => ['type' => 'INT', 'default' => 0],
            'unit_price'        => ['type' => 'NUMERIC', 'constraint' => '15,2'],
            'price_master'      => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'price_approved_by' => ['type' => 'INT', 'null' => true],
            'price_approved_at' => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'subtotal'          => ['type' => 'NUMERIC', 'constraint' => '15,2'],
            'cancel_reason'     => ['type' => 'TEXT', 'null' => true],
            'cancelled_by'      => ['type' => 'INT', 'null' => true],
            'cancelled_at'      => ['type' => 'TIMESTAMPTZ', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['purchase_order_id', 'product_id'], 'uq_po_items_po_product');
        $this->forge->addKey('product_id', false, false, 'idx_po_items_product_id');
        $this->forge->addForeignKey('purchase_order_id', 'purchase_orders', 'id', 'RESTRICT', 'RESTRICT', 'fk_po_items_po');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'RESTRICT', 'RESTRICT', 'fk_po_items_product');
        $this->forge->addForeignKey('cancelled_by', 'users', 'id', 'RESTRICT', 'RESTRICT', 'fk_po_items_cancelled_by');
        $this->forge->addForeignKey('price_approved_by', 'users', 'id', 'RESTRICT', 'RESTRICT', 'fk_po_items_price_approved_by');
        $this->forge->createTable('purchase_order_items');

        $this->db->query('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_qty CHECK (quantity > 0)');
        $this->db->query('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_cancelled_qty CHECK (cancelled_qty >= 0 AND cancelled_qty <= quantity)');
        $this->db->query('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_price CHECK (unit_price >= 0)');
        $this->db->query('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_subtotal CHECK (subtotal >= 0)');
        $this->db->query('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_po_items_cancel_meta CHECK (cancelled_qty = 0 OR (cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL))');
    }

    public function down()
    {
        $this->forge->dropTable('purchase_order_items', true);
    }
}