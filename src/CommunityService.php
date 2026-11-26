<?php
// src/CommunityService.php

class CommunityService {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function createMabarPost($userId, $title, $playDate, $playTime, $location, $slotsNeeded, $contact) {
        $title = trim($title ?? '');
        $location = trim($location ?? '');
        $contact = trim($contact ?? '');
        $slotsNeeded = (int) $slotsNeeded;

        if (empty($title) || empty($playDate) || empty($playTime) || empty($location) || $slotsNeeded <= 0 || empty($contact)) {
            return ['status' => 'error', 'message' => 'Semua kolom wajib diisi dengan benar.'];
        }

        $stmt = $this->pdo->prepare("INSERT INTO mabar_posts (user_id, title, play_date, play_time, location, slots_needed, contact) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $exec = $stmt->execute([$userId, $title, $playDate, $playTime, $location, $slotsNeeded, $contact]);

        if ($exec) {
            return ['status' => 'success', 'message' => 'Pengumuman mabar berhasil diposting!'];
        }
        return ['status' => 'error', 'message' => 'Gagal memposting pengumuman.'];
    }
}
