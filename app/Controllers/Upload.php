<?php

namespace App\Controllers;

use CodeIgniter\Controller;

class Upload extends Controller
{
    private const ALLOWED_EXTENSIONS = [
        'mp4', 'webm', 'mov', 'mkv', 'avi', 'wmv',
        'mp3', 'wav', 'ogg', 'm4a', 'aac',
    ];

    public function upload_chunk()
    {
        helper('filesystem');

        $tempDir  = WRITEPATH . 'uploads/temp/';
        $finalDir = FCPATH . 'uploads/video/';

        if (!is_dir($tempDir) && !mkdir($tempDir, 0755, true)) {
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Gagal membuat folder temp',
            ]);
        }

        if (!is_dir($finalDir) && !mkdir($finalDir, 0755, true)) {
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Gagal membuat folder final',
            ]);
        }

        $rawIdentifier       = (string) $this->request->getPost('resumableIdentifier');
        $resumableIdentifier = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawIdentifier);
        if ($resumableIdentifier === '') {
            return $this->response->setStatusCode(400)->setJSON([
                'success' => false,
                'message' => 'Identifier upload tidak valid',
            ]);
        }

        $rawFilename  = (string) $this->request->getPost('resumableFilename');
        $safeBaseName = basename(str_replace('\\', '/', $rawFilename));
        $ext          = strtolower(pathinfo($safeBaseName, PATHINFO_EXTENSION));
        if ($safeBaseName === '' || !in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'success' => false,
                'message' => 'Tipe file tidak diizinkan',
            ]);
        }

        $resumableChunkNumber = (int) $this->request->getPost('resumableChunkNumber');
        $totalChunks          = (int) $this->request->getPost('resumableTotalChunks');
        if ($resumableChunkNumber < 1 || $totalChunks < 1 || $resumableChunkNumber > $totalChunks || $totalChunks > 10000) {
            return $this->response->setStatusCode(400)->setJSON([
                'success' => false,
                'message' => 'Parameter chunk tidak valid',
            ]);
        }

        $file = $this->request->getFile('file');
        if (!$file || !$file->isValid()) {
            return $this->response->setStatusCode(400)->setJSON([
                'success' => false,
                'message' => 'File chunk tidak valid',
            ]);
        }

        try {
            $file->move($tempDir, $resumableIdentifier . '.' . $resumableChunkNumber, true);
        } catch (\Exception $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Gagal menyimpan chunk',
            ]);
        }

        $allChunksExist = true;
        for ($i = 1; $i <= $totalChunks; $i++) {
            if (!file_exists($tempDir . $resumableIdentifier . '.' . $i)) {
                $allChunksExist = false;
                break;
            }
        }

        if ($allChunksExist) {
            $safeStem = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($safeBaseName, PATHINFO_FILENAME));
            $safeStem = trim((string) $safeStem, '_');
            if ($safeStem === '') {
                $safeStem = 'media';
            }

            $newName       = bin2hex(random_bytes(8)) . '_' . $safeStem . '.' . $ext;
            $finalFilePath = $finalDir . $newName;
            $publicPath    = 'uploads/video/' . $newName;

            $finalFile = fopen($finalFilePath, 'wb');
            if (!$finalFile) {
                return $this->response->setStatusCode(500)->setJSON([
                    'success' => false,
                    'message' => 'Gagal membuat file final',
                ]);
            }

            for ($i = 1; $i <= $totalChunks; $i++) {
                $chunkPath = $tempDir . $resumableIdentifier . '.' . $i;
                $chunk     = fopen($chunkPath, 'rb');
                if ($chunk) {
                    stream_copy_to_stream($chunk, $finalFile);
                    fclose($chunk);
                }
                if (is_file($chunkPath)) {
                    unlink($chunkPath);
                }
            }
            fclose($finalFile);

            return $this->response->setJSON([
                'success'   => true,
                'file_path' => $publicPath,
            ]);
        }

        return $this->response->setJSON([
            'success'       => true,
            'chunkReceived' => $resumableChunkNumber,
        ]);
    }
}
