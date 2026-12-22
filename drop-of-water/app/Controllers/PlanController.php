<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Clock;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\PlanService;

final class PlanController
{
    public function index(): void
    {
        View::render('plans/index', ['title' => 'Contribution plans', 'plans' => PlanService::all()]);
    }

    public function store(): void
    {
        $in = (new Validator())->text('name', 'Plan name', 80, true, 2)->text('description', 'Description', 255, false)->money('daily_amount', 'Daily amount', 100, true, 1000000)->done();
        Session::flash('success', "Plan {$in['name']} is ready to assign.");
        Response::redirect('/plans/' . PlanService::create($in['name'], $in['description'], $in['daily_amount']));
    }

    public function show(string $id): void
    {
        $plan = null;
        foreach (PlanService::all() as $row) {
            $plan = (int) $row['id'] === (int) $id ? $row : $plan;
        }
        View::render('plans/show', ['title' => ($plan ?? PlanService::find((int) $id))['name'], 'plan' => $plan, 'rates' => PlanService::rates((int) $id)]);
    }

    public function update(string $id): void
    {
        $in = (new Validator())->text('name', 'Plan name', 80, true, 2)->text('description', 'Description', 255, false)->done();
        PlanService::update((int) $id, $in['name'], $in['description']);
        Session::flash('success', 'Plan saved.');
        Response::redirect("/plans/$id");
    }

    public function rate(string $id): void
    {
        $in = (new Validator())->money('daily_amount', 'Daily amount', 100, true, 1000000)->date('effective_from', 'Start date', Clock::today())->done();
        $count = PlanService::changeRate((int) $id, $in['daily_amount'], $in['effective_from']);
        Session::flash('success', 'New amount set from ' . fdate($in['effective_from']) . ' for ' . plural($count, 'member') . '. Days already paid keep their old rate.');
        Response::redirect("/plans/$id");
    }

    public function makeDefault(string $id): void
    {
        PlanService::setDefault((int) $id);
        Session::flash('success', 'New members start on this plan.');
        Response::redirect("/plans/$id");
    }

    public function status(string $id): void
    {
        $in = (new Validator())->choice('status', 'a status', ['active', 'archived'])->done();
        PlanService::setStatus((int) $id, $in['status']);
        Session::flash('success', $in['status'] === 'active' ? 'Plan restored.' : 'Plan archived. Members already on it are not affected.');
        Response::redirect("/plans/$id");
    }
}
