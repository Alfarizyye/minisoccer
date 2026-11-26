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
}
