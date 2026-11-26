<?php
// src/AuthService.php

class AuthService {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function login($email, $password) {
        $email = trim($email ?? '');
        if (empty($email) || empty($password)) {
            return ['status' => 'error', 'message' => 'Email dan password wajib diisi.'];
        }

        $stmt = $this->pdo->prepare("SELECT id, name, email, password, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $redirect = ($user['role'] === 'admin') ? '../admin/manage_schedule.php' : '../user/dashboard.php';
            return [
                'status' => 'success',
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ],
                'redirect' => $redirect
            ];
        }

        return ['status' => 'error', 'message' => 'Email atau password salah.'];
    }

    public function register($name, $email, $password, $phone = '') {
        $name = trim($name ?? '');
        $email = trim($email ?? '');

        if (empty($name) || empty($email) || empty($password)) {
            return ['status' => 'error', 'message' => 'Semua kolom wajib diisi.'];
        }

        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            return ['status' => 'error', 'message' => 'Email sudah terdaftar!'];
        }

        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $ins = $this->pdo->prepare("INSERT INTO users (name, email, password, phone) VALUES (?, ?, ?, ?)");
        $exec = $ins->execute([$name, $email, $hashed, $phone]);

        if ($exec) {
            return ['status' => 'success', 'message' => 'Pendaftaran berhasil! Silakan login.'];
        }
        return ['status' => 'error', 'message' => 'Terjadi kesalahan, coba lagi.'];
    }
}
