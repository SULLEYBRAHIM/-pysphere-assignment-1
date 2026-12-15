<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;

/** Document uploads stored outside the web root under storage/uploads. */
final class DocumentService extends Service
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public static function dir(): string
    {
        return AYU_ROOT . '/storage/uploads';
    }

    public function upload(string $title, string $category, ?array $file, int $userId): int
    {
        $this->actor($userId, 'documents.manage');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new DomainException('Choose a file to upload.');
        }
        if ($file['size'] > self::MAX_BYTES) {
            throw new DomainException('Files must be 10 MB or smaller.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = self::TYPES[$mime] ?? null;
        if ($ext === null) {
            throw new DomainException('Allowed file types: PDF, JPG, PNG, Word (.docx) and Excel (.xlsx).');
        }
        if (!is_dir(self::dir()) && !mkdir(self::dir(), 0770, true)) {
            throw new DomainException('The upload folder could not be created.');
        }
        $stored = bin2hex(random_bytes(20)) . '.' . $ext;
        $hash = hash_file('sha256', $file['tmp_name']);
        if (!move_uploaded_file($file['tmp_name'], self::dir() . '/' . $stored)) {
            throw new DomainException('The file could not be saved.');
        }
        $original = preg_replace('/[^\w .()-]/u', '_', basename((string) $file['name'])) ?: 'document.' . $ext;
        $id = $this->db->insert('documents', [
            'title' => $title, 'category' => $category, 'stored_name' => $stored,
            'original_name' => mb_substr($original, 0, 200), 'mime_type' => $mime,
            'size_bytes' => (int) $file['size'], 'sha256' => $hash, 'uploaded_by' => $userId,
        ]);
        $this->audit($userId, 'document.uploaded', 'document', $id, ['name' => $original]);
        return $id;
    }

    public function delete(int $id, int $userId): void
    {
        $this->actor($userId, 'documents.manage');
        $doc = $this->db->one('SELECT stored_name FROM documents WHERE id = ?', [$id]);
        if (!$doc) {
            throw new DomainException('Document not found.');
        }
        $this->db->run('DELETE FROM documents WHERE id = ?', [$id]);
        @unlink(self::dir() . '/' . basename($doc['stored_name']));
        $this->audit($userId, 'document.deleted', 'document', $id);
    }
}
