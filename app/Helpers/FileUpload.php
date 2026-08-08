<?php

declare(strict_types=1);

namespace App\Helpers;

class FileUpload
{
    private const ALLOWED_TYPES = [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'image/png', 'image/jpeg', 'image/gif',
    ];

    private const ALLOWED_EXTENSIONS = ['pdf', 'docx', 'png', 'jpg', 'jpeg', 'gif'];

    /**
     * Validate and move an uploaded file ($_FILES[...] entry) into UPLOAD_PATH.
     * Renames to a UUID to avoid path traversal / overwrite / executable-name tricks.
     */
    public static function handle(array $file, string $subfolder = ''): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'Upload error code: ' . $file['error']];
        }
        if ($file['size'] > UPLOAD_MAX_SIZE) {
            return ['success' => false, 'error' => 'File exceeds maximum size of ' . (UPLOAD_MAX_SIZE / 1048576) . 'MB'];
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'error' => 'Invalid upload'];
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return ['success' => false, 'error' => 'File type not allowed'];
        }

        // Validate actual content type (not just the client-supplied name/extension).
        $finfo    = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if (!in_array($mimeType, self::ALLOWED_TYPES, true)) {
            return ['success' => false, 'error' => 'File content type not allowed'];
        }

        $safeSubfolder = preg_replace('/[^a-zA-Z0-9_\-]/', '', $subfolder);
        $destDir = UPLOAD_PATH . ($safeSubfolder ? '/' . $safeSubfolder : '');
        if (!is_dir($destDir) && !mkdir($destDir, 0750, true) && !is_dir($destDir)) {
            return ['success' => false, 'error' => 'Could not create upload directory'];
        }

        $newName  = \Ramsey\Uuid\Uuid::uuid4()->toString() . '.' . $ext;
        $destPath = $destDir . '/' . $newName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            return ['success' => false, 'error' => 'Could not save file'];
        }

        return [
            'success'   => true,
            'name'      => $file['name'],
            'path'      => ($safeSubfolder ? $safeSubfolder . '/' : '') . $newName,
            'size'      => $file['size'],
            'mime_type' => $mimeType,
        ];
    }
}
