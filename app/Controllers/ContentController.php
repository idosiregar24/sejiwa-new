<?php

namespace App\Controllers;

use App\Models\ContentModel;
use App\Models\LikeModel;
use App\Models\CommentsModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;

class ContentController extends BaseController
{
    private const ALLOWED_IMAGE_EXTS  = ['png', 'jpg', 'jpeg', 'webp'];
    private const ALLOWED_IMAGE_MIMES = ['image/png', 'image/jpeg', 'image/webp'];
    private const ALLOWED_AUDIO_EXTS  = ['mp3', 'wav', 'ogg', 'm4a', 'aac'];
    private const ALLOWED_AUDIO_MIMES = [
        'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav',
        'audio/ogg', 'audio/mp4', 'audio/x-m4a', 'audio/aac',
    ];
    protected $contentModel;
    protected $commentModel;
    protected $likeModel;

    public function __construct()
    {
        $this->contentModel = new ContentModel();
        $this->likeModel = new LikeModel();
        $this->commentModel = new CommentsModel();
    }

    public function index()
    {
        $jenis = $this->request->getGet('jenis') ?? 'all';
        $status = $this->request->getGet('status') ?? 'all';
        $search = $this->request->getGet('search') ?? '';

        // Mulai query
        $query = $this->contentModel;

        // Filter jenis
        if ($jenis !== 'all') {
            $query = $query->where('type', ucfirst($jenis));
        }

        // Filter status
        if ($status !== 'all') {
            $query = $query->where('status', ucfirst($status));
        }

        // Filter pencarian
        if (!empty($search)) {
            $query = $query->like('title', $search)
                ->orLike('description', $search);
        }

        $contents = $query->findAll();

        $data = [
            'contents' => $contents,
            'stats' => $this->contentModel->getContentStats(),
            'jenis' => $jenis,
            'status' => $status,
            'search' => $search,
        ];

        return view('admin/content/content-management', $data);
    }

    public function create()
    {
        return view('admin/content/content_form');
    }

    public function store()
    {
        $type     = $this->request->getPost('type');
        $title    = $this->request->getPost('title');
        $category = $this->request->getPost('category');
        $body     = $this->request->getPost('body');
        $status   = $this->request->getPost('status');

        $filePath = null;

        // ===== 1. Video via Resumable.js =====
        $videoPath = $this->sanitizeResumablePath((string) $this->request->getPost('video_path'));
        if ($videoPath !== null) {
            $filePath = $videoPath;
            $type     = 'Video';
        }

        // ===== 2. Infografis / Audio =====
        if ($type === 'Infografis') {
            $infographicFile = $this->request->getFile('infographic');
            if ($infographicFile !== null && $infographicFile->getError() !== UPLOAD_ERR_NO_FILE) {
                $moved = $this->moveValidatedUpload(
                    $infographicFile,
                    'infografis',
                    self::ALLOWED_IMAGE_EXTS,
                    self::ALLOWED_IMAGE_MIMES
                );
                if ($moved === null) {
                    return redirect()->back()->withInput()->with('error', 'File infografis tidak valid atau format tidak diizinkan.');
                }
                $filePath = $moved;
            }
        } elseif ($type === 'Audio') {
            $audioPath = $this->sanitizeResumablePath((string) $this->request->getPost('audio_path'));
            if ($audioPath !== null) {
                $filePath = $audioPath;
            } else {
                $audioFile = $this->request->getFile('audio');
                if ($audioFile !== null && $audioFile->getError() !== UPLOAD_ERR_NO_FILE) {
                    $moved = $this->moveValidatedUpload(
                        $audioFile,
                        'audio',
                        self::ALLOWED_AUDIO_EXTS,
                        self::ALLOWED_AUDIO_MIMES
                    );
                    if ($moved === null) {
                        return redirect()->back()->withInput()->with('error', 'File audio tidak valid atau format tidak diizinkan.');
                    }
                    $filePath = $moved;
                }
            }
        }

        // ===== 3. Thumbnail (opsional) =====
        $thumbnailPath = null;
        $thumbFile     = $this->request->getFile('thumbnail');
        if ($thumbFile !== null && $thumbFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $movedThumb = $this->moveValidatedUpload(
                $thumbFile,
                'thumbnail',
                self::ALLOWED_IMAGE_EXTS,
                self::ALLOWED_IMAGE_MIMES
            );
            if ($movedThumb === null) {
                return redirect()->back()->withInput()->with('error', 'File thumbnail tidak valid atau format tidak diizinkan.');
            }
            $thumbnailPath = $movedThumb;
        }

        // ===== 4. Simpan satu record database =====
        $this->contentModel->insertContent([
            'title'     => $title,
            'type'      => $type,
            'category'  => $category,
            'body'      => $body,
            'status'    => $status,
            'file_path' => $filePath,
            'thumbnail' => $thumbnailPath,
        ]);

        return redirect()->to('content-management');
    }

    /**
     * Validate extension and MIME type of an uploaded file and move it into public/uploads/<subdir>.
     *
     * @param list<string> $allowedExtensions
     * @param list<string> $allowedMimeTypes
     */
    private function moveValidatedUpload(
        UploadedFile $file,
        string $subDir,
        array $allowedExtensions,
        array $allowedMimeTypes
    ): ?string {
        if (!$file->isValid() || $file->hasMoved()) {
            return null;
        }

        $ext  = strtolower($file->getClientExtension());
        $mime = strtolower((string) $file->getMimeType());

        if (!in_array($ext, $allowedExtensions, true) || !in_array($mime, $allowedMimeTypes, true)) {
            return null;
        }

        $targetDir = FCPATH . 'uploads/' . $subDir . '/';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
            return null;
        }

        $newName = $file->getRandomName();
        $file->move($targetDir, $newName);

        return 'uploads/' . $subDir . '/' . $newName;
    }

    /**
     * Ensure chunked upload path stays within uploads/video/ without path traversal.
     */
    private function sanitizeResumablePath(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        if (!str_starts_with($path, 'uploads/video/')) {
            return null;
        }

        return $path;
    }

    public function edit($id)
    {
        $content = $this->contentModel->getContentById($id);
        if (!$content) {
            throw PageNotFoundException::forPageNotFound('Konten tidak ditemukan.');
        }

        return view('admin/content/edit-content', ['content' => $content]);
    }

    public function update($id)
    {
        $content = $this->contentModel->getContentById($id);
        if (!$content) {
            throw PageNotFoundException::forPageNotFound('Konten tidak ditemukan.');
        }

        $this->contentModel->updateContent($id, [
            'title'    => $this->request->getPost('title'),
            'type'     => $this->request->getPost('type'),
            'category' => $this->request->getPost('category'),
            'body'     => $this->request->getPost('body'),
            'status'   => $this->request->getPost('status'),
        ]);

        return redirect()->to('content-management');
    }

    public function delete($id)
    {
        if ($this->contentModel->delete($id)) {
            return redirect()->to(base_url('content-management'))
                ->with('success', 'Konten berhasil dihapus');
        } else {
            return redirect()->to(base_url('content-management'))
                ->with('error', 'Konten gagal dihapus');
        }
    }

    public function view($id)
    {
        $content = $this->contentModel->find($id);
        if (!$content) {
            throw PageNotFoundException::forPageNotFound('Konten tidak ditemukan.');
        }

        $comments = $this->commentModel->where('content_id', $id)->findAll();
        $related = $this->contentModel->where('id !=', $id)
            ->orderBy('created_at', 'DESC')
            ->limit(5)
            ->findAll();

        return view('user/content_detail', [
            'content' => $content,
            'comments' => $comments,
            'related' => $related
        ]);
    }

    public function daftarVideos()
    {
        if (!session()->get('isLoggedIn')) {
            return redirect()->to(base_url('login'))->with('error', 'Silakan login terlebih dahulu untuk mengakses video.');
        }

        $videoModel = new contentModel();
        $data['videos'] = $videoModel->findAll(); // ambil semua video dari database

        return view('user/daftar-video', $data);
    }

    public function comment($id)
    {
        $this->commentModel->save([
            'content_id' => $id,
            'user_id' => session()->get('id'),
            'comment' => $this->request->getPost('comment')
        ]);
        return redirect()->back();
    }

    public function like($id)
    {
        $userId = session()->get('id');

        // Cek apakah user sudah like konten
        $existing = $this->likeModel
            ->where('content_id', $id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            // Jika sudah like, hapus
            $this->likeModel->delete($existing['id']);
            return $this->response->setJSON(['success' => true, 'action' => 'unlike']);
        } else {
            // Jika belum like, tambah
            $this->likeModel->insert([
                'content_id' => $id,
                'user_id' => $userId
            ]);
            return $this->response->setJSON(['success' => true, 'action' => 'like']);
        }
    }
}
