<?php

namespace App\Controllers;

use App\Libraries\DashboardStats;
use App\Models\ProductModel;
use App\Models\RoleModel;

/** UI-02 Beranda/dashboard. Isi widget dan pintasan mengikuti matriks hak akses role. */
class Dashboard extends BaseController
{
    public function index()
    {
        $user = auth_user();
        $cfg  = config('Auth');
        $role = $user['role_code'];

        // Pintasan = menu yang boleh diakses peran ini, dikelompokkan, tanpa Beranda itu sendiri
        $shortcuts = [];
        foreach (auth_menu() as $item) {
            if ($item['feature'] === null) {
                continue;
            }
            $shortcuts[$item['group']][] = $item;
        }

        // Deskripsi role diambil dari kolom roles.description (fallback ke Config\Auth)
        $roleRow  = (new RoleModel())->where('code', $role)->first();
        $roleDesc = trim((string) ($roleRow['description'] ?? ''));
        if ($roleDesc === '') {
            $roleDesc = $cfg->roleDescriptions[$role] ?? '';
        }

        // Seluruh widget dashboard kini 100% dikendalikan oleh pengaturan hak akses role
        $can = [
            'sales'     => $cfg->allows($role, 'dash_kpi_sales'),
            'purchase'  => $cfg->allows($role, 'dash_kpi_purchase'),
            'products'  => $cfg->allows($role, 'dash_kpi_products'),
            'customers' => $cfg->allows($role, 'dash_kpi_customers'),
            'suppliers' => $cfg->allows($role, 'dash_kpi_suppliers'),
            'users'     => $cfg->allows($role, 'dash_kpi_users'),
            'locked'    => $cfg->allows($role, 'dash_locked_users') && $cfg->allows($role, 'users', 'W'),
            'top'       => $cfg->allows($role, 'dash_top_products'),

            // Panel Laporan & Persetujuan
            'approve'      => $cfg->allows($role, 'dash_approve') && $cfg->allows($role, 'po_approve', 'W'),
            'rep_purchase' => $cfg->allows($role, 'dash_rep_purchase'),
            'rep_sales'    => $cfg->allows($role, 'dash_rep_sales'),
            'rep_stock'    => $cfg->allows($role, 'dash_rep_stock'),

            // Panel Gudang
            'wh_receipt'   => $cfg->allows($role, 'dash_wh_receipt'),
            'wh_delivery'  => $cfg->allows($role, 'dash_wh_delivery'),
            'wh_stock'     => $cfg->allows($role, 'dash_wh_stock'),
            'wh_move'      => $cfg->allows($role, 'dash_wh_move'),

            // Panel Sales
            'sl_create'    => $cfg->allows($role, 'sales_order', 'W'),
            'sl_delivery'  => $cfg->allows($role, 'dash_sl_delivery'),
            'sl_customer'  => $cfg->allows($role, 'dash_sl_customer'),
            'sl_stock'     => $cfg->allows($role, 'dash_sl_stock'),

            // Panel Purchasing
            'pu_create'    => $cfg->allows($role, 'purchase_order', 'W'),
            'pu_draft'     => $cfg->allows($role, 'dash_pu_draft'),
            'pu_receipt'   => $cfg->allows($role, 'dash_pu_receipt'),
            'pu_supplier'  => $cfg->allows($role, 'dash_pu_supplier'),
            'pu_stock'     => $cfg->allows($role, 'dash_pu_stock'),
        ];

        // Peringatan stok Purchasing (di bawah minimum / mendekati batas maksimum).
        $stockAlerts = ['nearMin' => [], 'nearMax' => []];
        if (! empty($can['pu_stock'])) {
            $products    = new ProductModel();
            $stockAlerts = [
                'nearMin' => $products->listNearMin(10),
                'nearMax' => $products->listNearMax(10),
            ];
        }

        // Filter periode: ?period=day|week|month|year|custom, plus opsional ?ref=YYYY-MM-DD atau ?start=...&end=...
        $period = (string) $this->request->getGet('period');
        $ref    = (string) $this->request->getGet('ref');
        $start  = (string) $this->request->getGet('start');
        $end    = (string) $this->request->getGet('end');

        // Query statistik hanya dijalankan untuk widget yang diizinkan.
        $stats = (new DashboardStats())->collect($can, [
            'topLimit' => ($role === 'manajer' || $cfg->allows($role, 'po_approve', 'W')) ? 10 : 5,
            'period'   => $period,
            'ref'      => $ref,
            'start'    => $start,
            'end'      => $end,
        ]);

        return view('dashboard/index', [
            'title'       => 'Beranda',
            'user'        => $user,
            'roleDesc'    => $roleDesc,
            'shortcuts'   => $shortcuts,
            'stockAlerts' => $stockAlerts,
            'can'         => $can,
        ] + $stats);
    }
}