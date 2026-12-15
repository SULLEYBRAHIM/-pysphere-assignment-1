<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Money;
use Ayu\Core\Request;
use Ayu\Core\Validator;

final class AssetController extends Controller
{
    public const CONDITIONS = ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor', 'disposed' => 'Disposed'];

    public function index(Request $req): string
    {
        $assets = $this->db->all('SELECT * FROM assets ORDER BY `condition` = \'disposed\', name');
        $total = $this->db->value("SELECT COALESCE(SUM(cost),0) FROM assets WHERE `condition` <> 'disposed'");
        $edit = $req->int('edit', true) ? $this->db->one('SELECT * FROM assets WHERE id = ?', [$req->int('edit', true)]) : null;
        return $this->view('assets/index', ['title' => 'Assets', 'conditions' => self::CONDITIONS] + compact('assets', 'total', 'edit'));
    }

    private function validated(Request $req): array
    {
        $d = (new Validator($req))
            ->optional('asset_tag', 'Asset tag', 40)
            ->required('name', 'Name', 180)
            ->text('description', 'Description')
            ->optional('location', 'Location', 180)
            ->optional('custodian', 'Custodian', 150)
            ->money('cost', 'Cost', true)
            ->date('acquired_on', 'Date acquired', false)
            ->in('condition', 'condition', array_keys(self::CONDITIONS))
            ->validate();
        $d['cost'] = Money::toDecimal($d['cost']);
        return $d;
    }

    public function store(Request $req): never
    {
        $id = $this->db->insert('assets', $this->validated($req) + ['created_by' => $this->userId()]);
        $this->audit('asset.created', 'asset', $id);
        $this->redirect('assets', [], 'Asset added to the register.');
    }

    public function update(Request $req): never
    {
        $id = $req->int('id');
        $this->findOr404('SELECT id FROM assets WHERE id = ?', [$id]);
        $this->db->update('assets', $this->validated($req), 'id = ?', [$id]);
        $this->audit('asset.updated', 'asset', $id);
        $this->redirect('assets', [], 'Asset updated.');
    }
}
