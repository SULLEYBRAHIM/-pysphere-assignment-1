<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\HttpException;
use Ayu\Core\Request;
use Ayu\Core\Validator;
use Ayu\Services\DocumentService;

final class DocumentController extends Controller
{
    public const CATEGORIES = ['minutes' => 'Minutes', 'constitution' => 'Constitution and rules', 'letter' => 'Letters', 'financial' => 'Financial records', 'other' => 'Other'];

    public function index(Request $req): string
    {
        $cat = $req->query('category');
        $where = isset(self::CATEGORIES[$cat]) ? 'WHERE d.category = ?' : '';
        $docs = $this->db->all("SELECT d.*, u.full_name uploader FROM documents d JOIN users u ON u.id = d.uploaded_by $where ORDER BY d.created_at DESC LIMIT 300", $where ? [$cat] : []);
        return $this->view('documents/index', ['title' => 'Documents', 'categories' => self::CATEGORIES, 'docs' => $docs, 'category' => $cat]);
    }

    public function store(Request $req): never
    {
        $d = (new Validator($req))->required('title', 'Title', 180)->in('category', 'category', array_keys(self::CATEGORIES))->validate();
        $this->app->service(DocumentService::class)->upload($d['title'], $d['category'], $req->file('file'), $this->userId());
        $this->redirect('documents', [], 'Document uploaded.');
    }

    public function download(Request $req): never
    {
        $doc = $this->db->one('SELECT * FROM documents WHERE id = ?', [$req->int('id', true)]);
        $path = $doc ? DocumentService::dir() . '/' . basename($doc['stored_name']) : null;
        if (!$doc || !is_file($path)) {
            throw new HttpException(404, 'The file is missing from storage.');
        }
        $this->audit('document.downloaded', 'document', (int) $doc['id']);
        $inline = in_array($doc['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true) && $req->query('download') !== '1';
        header_remove('Content-Security-Policy');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
        header('Content-Type: ' . $doc['mime_type']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $doc['original_name']) . '"');
        readfile($path);
        exit;
    }

    public function delete(Request $req): never
    {
        $this->app->service(DocumentService::class)->delete($req->int('id'), $this->userId());
        $this->redirect('documents', [], 'Document deleted.', 'info');
    }
}
