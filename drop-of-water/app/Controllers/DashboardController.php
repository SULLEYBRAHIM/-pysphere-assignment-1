<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use App\Core\View;
use App\Services\DashboardService;

final class DashboardController
{
    public function index(): void
    {
        if (Auth::isMember()) {
            Response::redirect('/my');
        }
        Auth::require('dashboard.view');
        View::render('dashboard/index', ['title' => 'Dashboard', 'd' => DashboardService::data()]);
    }
}
