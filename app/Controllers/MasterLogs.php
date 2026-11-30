<?php

namespace App\Controllers;

use App\Models\MasterLogHistoryModel;

/**
 * Riwayat Data Master (hanya Admin, hanya lihat).
 * Hak akses dijaga filter route 'auth:master_log' (lihat Routes.php dan Config\Auth::$permissions).
 */
class MasterLogs extends BaseController
{
    private const PER_PAGE = 25;

    public function index()
    {
        $model = new MasterLogHistoryModel();
        $get   = $this->request->getGet() ?? [];

        [$filter, $errors] = $model->normalizeFilter($get);

        $rows    = [];
        $total   = 0;
        $byAction = ['create' => 0, 'update' => 0, 'delete' => 0];
        $page    = max(1, (int) ($get['page'] ?? 1));

        if ($errors === []) {
            $total     = $model->countSearch($filter);
            $byAction  = $model->countByAction($filter);
            $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
            $page      = min($page, $pageCount);
            $rows      = $model->search($filter, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        }

        return view('master_logs/index', [
            'title'      => 'Riwayat Data Master',
            'rows'       => $rows,
            'total'      => $total,
            'byAction'   => $byAction,
            'filter'     => $filter,
            'errors'     => $errors,
            'isFiltered' => $get !== [],
            'page'       => $page,
            'perPage'    => self::PER_PAGE,
            'pageCount'  => max(1, (int) ceil($total / self::PER_PAGE)),
            'entityTypes' => MasterLogHistoryModel::ENTITY_TYPES,
            'actions'    => MasterLogHistoryModel::ACTIONS,
            'sources'    => MasterLogHistoryModel::SOURCES,
            'changers'   => $model->changers(),
        ]);
    }
}