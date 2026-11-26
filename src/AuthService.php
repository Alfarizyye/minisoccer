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
}
