<?php
// src/BookingService.php

class BookingService {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function processBooking($userId, $fieldId, $bookingDate, $startTime, $endTime) {
        if (strtotime($startTime) >= strtotime($endTime)) {
            return ['status' => 'error', 'message' => 'Waktu selesai harus setelah waktu mulai.'];
        }

        $check = $this->pdo->prepare("SELECT id FROM bookings WHERE field_id = ? AND booking_date = ? AND status != 'cancelled' AND ((start_time < ? AND end_time > ?) OR (start_time < ? AND end_time > ?))");
        $check->execute([$fieldId, $bookingDate, $endTime, $startTime, $endTime, $startTime]);

        if ($check->rowCount() > 0) {
            return ['status' => 'error', 'message' => 'Maaf, lapangan sudah dipesan pada rentang waktu tersebut.'];
        }

        $stmt = $this->pdo->prepare("SELECT price_per_hour FROM fields WHERE id = ?");
        $stmt->execute([$fieldId]);
        $field = $stmt->fetch();

        $hours = (strtotime($endTime) - strtotime($startTime)) / 3600;
        $totalPrice = $hours * $field['price_per_hour'];

        $ins = $this->pdo->prepare("INSERT INTO bookings (user_id, field_id, booking_date, start_time, end_time, total_price, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        $exec = $ins->execute([$userId, $fieldId, $bookingDate, $startTime, $endTime, $totalPrice]);

        if ($exec) {
            return ['status' => 'success', 'redirect' => 'riwayat.php?msg=booked', 'total_price' => $totalPrice];
        }
        return ['status' => 'error', 'message' => 'Terjadi kesalahan saat memesan.'];
    }

    public function processPayment($bookingId, $fileName, $tmpName, $isTesting = false) {
        $allowedExtensions = ['jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExtensions)) {
            return ['status' => 'error', 'message' => 'Hanya format JPG, JPEG, dan PNG yang diperbolehkan.'];
        }

        $newFilename = 'proof_' . $bookingId . '_' . time() . '.' . $ext;
        $uploadDir = __DIR__ . '/../assets/uploads/';
        $destPath = $uploadDir . $newFilename;

        if (!$isTesting) {
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            if (!move_uploaded_file($tmpName, $destPath)) {
                return ['status' => 'error', 'message' => 'Gagal mengunggah file bukti pembayaran.'];
            }
        }

        $stmtPay = $this->pdo->prepare("INSERT INTO payments (booking_id, proof_image, status) VALUES (?, ?, 'pending')");
        $stmtPay->execute([$bookingId, $newFilename]);

        $stmtBook = $this->pdo->prepare("UPDATE bookings SET status = 'paid' WHERE id = ?");
        $stmtBook->execute([$bookingId]);

        return [
            'status' => 'success',
            'filename' => $newFilename,
            'message' => 'Bukti pembayaran berhasil diunggah!'
        ];
    }
}
