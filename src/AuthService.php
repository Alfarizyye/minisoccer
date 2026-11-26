<?php
// src/AuthService.php

class AuthService {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Fitur 1: Login
     */
    public function login($email, $password) {
        $email = trim($email ?? '');
        if (empty($email) || empty($password)) {
            return ['status' => 'error', 'message' => 'Email dan password wajib diisi.'];
        }

        $stmt = $this->pdo->prepare("SELECT id, name, email, password, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            return [
                'status' => 'success',
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'role' => $user['role']
                ],
                'redirect' => ($user['role'] === 'admin') ? '../admin/manage_schedule.php' : '../user/dashboard.php'
            ];
        }

        return ['status' => 'error', 'message' => 'Email atau password salah.'];
    }

    /**
     * Fitur 2: Register
     */
    public function register($name, $email, $password, $phone) {
        $name = trim($name ?? '');
        $email = trim($email ?? '');
        $phone = trim($phone ?? '');

        if (empty($name) || empty($email) || empty($password)) {
            return ['status' => 'error', 'message' => 'Semua kolom wajib diisi.'];
        }

        // Cek email terdaftar
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            return ['status' => 'error', 'message' => 'Email sudah terdaftar!'];
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $insert = $this->pdo->prepare("INSERT INTO users (name, email, password, phone) VALUES (?, ?, ?, ?)");
        $exec = $insert->execute([$name, $email, $hashedPassword, $phone]);

        if ($exec) {
            return ['status' => 'success', 'message' => 'Pendaftaran berhasil! Silakan login.'];
        }

        return ['status' => 'error', 'message' => 'Terjadi kesalahan, coba lagi.'];
    }

    /**
     * Fitur 3: Forgot Password (WhatsApp Admin Direct)
     */
    public function generateForgotPasswordUrl($adminPhone = '6281216109920') {
        $text = "Halo Admin MiniSoccer, saya ingin meminta password sementara karena lupa password akun saya. Mohon bantuannya.";
        return "https://wa.me/{$adminPhone}?text=" . rawurlencode($text);
    }
}
