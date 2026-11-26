<?php
// src/CommunityService.php

class CommunityService {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Fitur 7: Cari Teman (Mabar Post)
     */
    public function createMabarPost($userId, $title, $playDate, $playTime, $location, $slotNeeded, $contactInfo) {
        $title = trim($title ?? '');
        $location = trim($location ?? '');
        $contactInfo = trim($contactInfo ?? '');
        $slotNeeded = (int) $slotNeeded;

        if (empty($title) || empty($playDate) || empty($playTime) || empty($location) || $slotNeeded <= 0) {
            return ['status' => 'error', 'message' => 'Semua kolom wajib diisi dengan benar.'];
        }

        $stmt = $this->pdo->prepare("INSERT INTO mabar_posts (user_id, title, play_date, play_time, location, slot_needed, contact_info) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $exec = $stmt->execute([$userId, $title, $playDate, $playTime, $location, $slotNeeded, $contactInfo]);

        if ($exec) {
            return ['status' => 'success', 'message' => 'Pengumuman mabar berhasil diposting!'];
        }

        return ['status' => 'error', 'message' => 'Gagal memposting pengumuman.'];
    }

    /**
     * Fitur 8: Profil Pengguna (Update Profil & Bio)
     */
    public function updateProfile($userId, $bio, $position, $jerseyNumber, $preferredFoot, $address) {
        $jerseyNumber = ($jerseyNumber !== '' && $jerseyNumber !== null) ? (int)$jerseyNumber : null;

        // Cek apakah profil sudah ada
        $check = $this->pdo->prepare("SELECT id FROM user_profiles WHERE user_id = ?");
        $check->execute([$userId]);

        if ($check->rowCount() > 0) {
            $stmt = $this->pdo->prepare("UPDATE user_profiles SET bio = ?, position = ?, jersey_number = ?, preferred_foot = ?, address = ? WHERE user_id = ?");
            $exec = $stmt->execute([$bio, $position, $jerseyNumber, $preferredFoot, $address, $userId]);
        } else {
            $stmt = $this->pdo->prepare("INSERT INTO user_profiles (user_id, bio, position, jersey_number, preferred_foot, address) VALUES (?, ?, ?, ?, ?, ?)");
            $exec = $stmt->execute([$userId, $bio, $position, $jerseyNumber, $preferredFoot, $address]);
        }

        if ($exec) {
            return ['status' => 'success', 'message' => 'Profil berhasil diperbarui!'];
        }

        return ['status' => 'error', 'message' => 'Gagal memperbarui profil.'];
    }
}
