<?php
// src/BookingService.php

class BookingService {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Fitur 4: Booking Lapangan
     */
    public function processBooking($userId, $fieldId, $bookingDate, $startTime, $endTime) {
        // Validasi waktu
        if (strtotime($startTime) >= strtotime($endTime)) {
            return ["status" => "error", "message" => "Waktu selesai harus setelah waktu mulai."];
        }

        // Cek ketersediaan jadwal
        $check = $this->pdo->prepare("SELECT id FROM bookings WHERE field_id = ? AND booking_date = ? AND status != 'cancelled' AND ((start_time < ? AND end_time > ?) OR (start_time < ? AND end_time > ?))");
        $check->execute([$fieldId, $bookingDate, $endTime, $startTime, $endTime, $startTime]);

        if ($check->rowCount() > 0) {
            return ["status" => "error", "message" => "Maaf, lapangan sudah dipesan pada rentang waktu tersebut."];
        }

        // Query harga lapangan
        $stmt = $this->pdo->prepare("SELECT price_per_hour FROM fields WHERE id = ?");
        $stmt->execute([$fieldId]);
        $field = $stmt->fetch();

        $hours = (strtotime($endTime) - strtotime($startTime)) / 3600;
        $totalPrice = $hours * $field['price_per_hour'];

        // Simpan booking
        $insert = $this->pdo->prepare("INSERT INTO bookings (user_id, field_id, booking_date, start_time, end_time, total_price, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        $exec = $insert->execute([$userId, $fieldId, $bookingDate, $startTime, $endTime, $totalPrice]);

        if ($exec) {
            return ["status" => "success", "redirect" => "riwayat.php?msg=booked", "total_price" => $totalPrice];
        } else {
            return ["status" => "error", "message" => "Terjadi kesalahan saat memesan."];
        }
    }

    /**
     * Fitur 5: Payment (Upload Bukti Bayar)
     */
    public function processPayment($bookingId, $fileName, $tmpName, $isUploadSuccess = true) {
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedTypes = ['jpg', 'jpeg', 'png'];

        if (!in_array($fileExtension, $allowedTypes)) {
            return ['status' => 'error', 'message' => 'Hanya format JPG, JPEG, dan PNG yang diperbolehkan.'];
        }

        if (!$isUploadSuccess) {
            return ['status' => 'error', 'message' => 'Gagal mengunggah file bukti pembayaran.'];
        }

        $newFilename = "proof_" . $bookingId . "_" . time() . "." . $fileExtension;

        // Simpan ke tabel payments
        $stmtPayment = $this->pdo->prepare("INSERT INTO payments (booking_id, proof_image) VALUES (?, ?)");
        $stmtPayment->execute([$bookingId, $newFilename]);

        // Update status booking menjadi paid
        $stmtBooking = $this->pdo->prepare("UPDATE bookings SET status = 'paid' WHERE id = ?");
        $stmtBooking->execute([$bookingId]);

        return ['status' => 'success', 'filename' => $newFilename, 'message' => 'Bukti pembayaran berhasil diunggah!'];
    }

    /**
     * Fitur 6: Riwayat Booking
     */
    public function getBookingHistory($userId) {
        $stmt = $this->pdo->prepare("SELECT b.*, f.name as field_name FROM bookings b JOIN fields f ON b.field_id = f.id WHERE b.user_id = ? ORDER BY b.created_at DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
