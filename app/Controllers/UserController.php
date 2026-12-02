<?php

namespace App\Controllers;

use App\Models\UserModel;
use App\Models\ContentModel;
use App\Models\OtpModel;
use CodeIgniter\I18n\Time;

class UserController extends BaseController
{
    protected $contentModel;

    public function __construct()
    {
        $this->contentModel = new ContentModel();
    }

    public function index()
    {
        $userModel = new UserModel();
        $data['users'] = $userModel->getAllUsers();
        return view('admin/user/user_management', $data);
    }

    public function addForm()
    {
        return view('admin/user/addForm');
    }

    public function store()
    {
        $rules = [
            'name'     => 'required|min_length[2]|max_length[150]',
            'email'    => 'required|valid_email|is_unique[users.email]',
            'password' => 'required|min_length[6]',
            'role'     => 'permit_empty|in_list[admin,user]',
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $role = strtolower(trim((string) $this->request->getPost('role')));
        if (!in_array($role, ['admin', 'user'], true)) {
            $role = 'user';
        }

        $userModel = new UserModel();

        $data = [
            'name'          => trim((string) $this->request->getPost('name')),
            'email'         => trim((string) $this->request->getPost('email')),
            'phone'         => $this->request->getPost('phone'),
            'date_of_birth' => $this->request->getPost('date_of_birth'),
            'password'      => password_hash((string) $this->request->getPost('password'), PASSWORD_BCRYPT),
            'role'          => $role,
            'is_verified'   => $this->request->getPost('is_verified') ? 1 : 0,
        ];

        $userModel->save($data);

        return redirect()->to('/user_management')->with('success', 'User berhasil ditambahkan.');
    }

    public function delete($id)
    {
        if ((int) $id === (int) session()->get('id')) {
            return redirect()->to('/user_management')->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $userModel = new UserModel();

        // Pastikan user ada
        $user = $userModel->getUserById($id);
        if (!$user) {
            return redirect()->to('/user_management')->with('error', 'User tidak ditemukan');
        }

        // Hapus user
        $userModel->deleteUserById($id);

        // Redirect dengan pesan sukses
        return redirect()->to('/user_management')->with('success', 'User berhasil dihapus');
    }

    public function editForm($id)
    {
        $userModel = new UserModel();
        $user = $userModel->getUserById($id);

        if (!$user) {
            return redirect()->to('/user_management')->with('error', 'User tidak ditemukan');
        }

        return view('admin/user/editForm', ['user' => $user]);
    }

    // Proses update user
    public function update($id)
    {
        $userModel = new UserModel();

        $user = $userModel->getUserById($id);
        if (!$user) {
            return redirect()->to('/user_management')->with('error', 'User tidak ditemukan');
        }

        $idInt = (int) $id;
        $rules = [
            'name'     => 'required|min_length[2]|max_length[150]',
            'email'    => "required|valid_email|is_unique[users.email,id,{$idInt}]",
            'password' => 'permit_empty|min_length[6]',
            'role'     => 'permit_empty|in_list[admin,user]',
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $role = strtolower(trim((string) $this->request->getPost('role')));
        if (!in_array($role, ['admin', 'user'], true)) {
            $role = 'user';
        }

        $data = [
            'name'          => trim((string) $this->request->getPost('name')),
            'email'         => trim((string) $this->request->getPost('email')),
            'date_of_birth' => $this->request->getPost('date_of_birth'),
            'role'          => $role,
            'is_verified'   => $this->request->getPost('is_verified') ? 1 : 0,
        ];

        // Jika password diisi, update password
        $password = (string) $this->request->getPost('password');
        if ($password !== '') {
            $data['password'] = password_hash($password, PASSWORD_BCRYPT);
        }

        $userModel->updateUserById($id, $data);

        return redirect()->to('/user_management')->with('success', 'User berhasil diupdate');
    }

    public function dashboard()
    {
        $videos = $this->contentModel
            ->where('type', 'Video')
            ->where('status', 'Published')
            ->findAll();

        $audios = $this->contentModel
            ->where('type', 'Audio')
            ->where('status', 'Published')
            ->findAll();

        return view('user/dashboard_user', [
        'videos' => $videos,
        'audios' => $audios
    ]);
    }

    public function about()
    {
        return view('user/about', [
    ]);
    }

    public function artikel()
    {
        return view('user/artikel', [
    ]);
    }

}
