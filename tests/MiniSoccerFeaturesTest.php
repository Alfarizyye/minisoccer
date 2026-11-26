<?php
// tests/MiniSoccerFeaturesTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/BookingService.php';
require_once __DIR__ . '/../src/CommunityService.php';

class MiniSoccerFeaturesTest extends TestCase {

    // ==========================================
    // FITUR 1: LOGIN (Stub & Positive/Negative)
    // ==========================================
    public function testLoginSuccessWithValidCredentials() {
        // [ARRANGE] Stub statement database
        $hashedPassword = password_hash('password123', PASSWORD_DEFAULT);
        $userData = ['id' => 1, 'name' => 'Alfarizi', 'email' => 'user@test.com', 'password' => $hashedPassword, 'role' => 'user'];

        $stmtStub = $this->createMock(PDOStatement::class);
        $stmtStub->method('execute')->willReturn(true);
        $stmtStub->method('fetch')->willReturn($userData);

        $pdoStub = $this->createMock(PDO::class);
        $pdoStub->method('prepare')->willReturn($stmtStub);

        $auth = new AuthService($pdoStub);

        // [ACT]
        $result = $auth->login('user@test.com', 'password123');

        // [ASSERT]
        $this->assertEquals('success', $result['status']);
        $this->assertEquals('Alfarizi', $result['user']['name']);
        $this->assertEquals('../user/dashboard.php', $result['redirect']);
    }

    public function testLoginFailedWithWrongPassword() {
        // [ARRANGE]
        $hashedPassword = password_hash('correctpass', PASSWORD_DEFAULT);
        $userData = ['id' => 1, 'name' => 'Alfarizi', 'email' => 'user@test.com', 'password' => $hashedPassword, 'role' => 'user'];

        $stmtStub = $this->createMock(PDOStatement::class);
        $stmtStub->method('execute')->willReturn(true);
        $stmtStub->method('fetch')->willReturn($userData);

        $pdoStub = $this->createMock(PDO::class);
        $pdoStub->method('prepare')->willReturn($stmtStub);

        $auth = new AuthService($pdoStub);

        // [ACT]
        $result = $auth->login('user@test.com', 'wrongpass');

        // [ASSERT]
        $this->assertEquals('error', $result['status']);
        $this->assertEquals('Email atau password salah.', $result['message']);
    }

    // ==========================================
    // FITUR 2: REGISTER (Duplicate & Success)
    // ==========================================
    public function testRegisterEmailAlreadyExists() {
        // [ARRANGE]
        $stmtStub = $this->createMock(PDOStatement::class);
        $stmtStub->method('rowCount')->willReturn(1); // Email sudah terdaftar

        $pdoStub = $this->createMock(PDO::class);
        $pdoStub->method('prepare')->willReturn($stmtStub);

        $auth = new AuthService($pdoStub);

        // [ACT]
        $result = $auth->register('Budi', 'budi@test.com', 'rahasia', '08123456789');

        // [ASSERT]
        $this->assertEquals('error', $result['status']);
        $this->assertEquals('Email sudah terdaftar!', $result['message']);
    }

    public function testRegisterSuccessWithMockVerification() {
        // [ARRANGE] Mock untuk memastikan query INSERT dieksekusi 1 kali
        $stmtCheck = $this->createMock(PDOStatement::class);
        $stmtCheck->method('rowCount')->willReturn(0);

        $stmtInsert = $this->createMock(PDOStatement::class);
        $stmtInsert->expects($this->once())->method('execute')->willReturn(true);

        $pdoMock = $this->createMock(PDO::class);
        $pdoMock->method('prepare')->willReturnCallback(function($sql) use ($stmtCheck, $stmtInsert) {
            if (strpos($sql, 'SELECT id') !== false) return $stmtCheck;
            return $stmtInsert;
        });

        $auth = new AuthService($pdoMock);

        // [ACT]
        $result = $auth->register('New User', 'new@test.com', 'rahasia', '08123456789');

        // [ASSERT]
        $this->assertEquals('success', $result['status']);
        $this->assertEquals('Pendaftaran berhasil! Silakan login.', $result['message']);
    }

    // ==========================================
    // FITUR 3: FORGOT PASSWORD
    // ==========================================
    public function testForgotPasswordGeneratesValidWhatsAppUrl() {
        // [ARRANGE]
        $auth = new AuthService($this->createMock(PDO::class));

        // [ACT]
        $url = $auth->generateForgotPasswordUrl('6281216109920');

        // [ASSERT]
        $this->assertStringStartsWith('https://wa.me/6281216109920?text=', $url);
        $this->assertStringContainsString('Admin%20MiniSoccer', $url);
    }

    // ==========================================
    // FITUR 4: BOOKING (Time Validation & Clashing)
    // ==========================================
    public function testBookingValidationFailsWhenStartTimeAfterEndTime() {
        // [ARRANGE]
        $bookingService = new BookingService($this->createMock(PDO::class));

        // [ACT]
        $result = $bookingService->processBooking(1, 1, '2026-12-01', '16:00', '14:00');

        // [ASSERT]
        $this->assertEquals('error', $result['status']);
        $this->assertEquals('Waktu selesai harus setelah waktu mulai.', $result['message']);
    }

    public function testBookingSuccessCalculatesTotalPrice() {
        // [ARRANGE]
        $stmtCheck = $this->createMock(PDOStatement::class);
        $stmtCheck->method('rowCount')->willReturn(0);

        $stmtField = $this->createMock(PDOStatement::class);
        $stmtField->method('fetch')->willReturn(['price_per_hour' => 150000]);

        $stmtInsert = $this->createMock(PDOStatement::class);
        $stmtInsert->expects($this->once())->method('execute')->willReturn(true);

        $pdoMock = $this->createMock(PDO::class);
        $pdoMock->method('prepare')->willReturnCallback(function($sql) use ($stmtCheck, $stmtField, $stmtInsert) {
            if (strpos($sql, 'bookings WHERE') !== false) return $stmtCheck;
            if (strpos($sql, 'fields WHERE') !== false) return $stmtField;
            return $stmtInsert;
        });

        $bookingService = new BookingService($pdoMock);

        // [ACT] Durasi 2 jam (08:00 - 10:00) x 150.000 = 300.000
        $result = $bookingService->processBooking(1, 1, '2026-12-01', '08:00', '10:00');

        // [ASSERT]
        $this->assertEquals('success', $result['status']);
        $this->assertEquals(300000, $result['total_price']);
    }

    // ==========================================
    // FITUR 5: PAYMENT (Invalid Ext & Upload Success)
    // ==========================================
    public function testPaymentRejectsInvalidFileExtension() {
        // [ARRANGE]
        $bookingService = new BookingService($this->createMock(PDO::class));

        // [ACT]
        $result = $bookingService->processPayment(1, 'malicious.pdf', '/tmp/php123');

        // [ASSERT]
        $this->assertEquals('error', $result['status']);
        $this->assertStringContainsString('Hanya format JPG, JPEG, dan PNG', $result['message']);
    }

    public function testPaymentSuccessUpdatesBookingStatus() {
        // [ARRANGE] Verifikasi query insert payment dan update booking
        $stmtPayment = $this->createMock(PDOStatement::class);
        $stmtPayment->expects($this->once())->method('execute')->willReturn(true);

        $stmtUpdate = $this->createMock(PDOStatement::class);
        $stmtUpdate->expects($this->once())->method('execute')->willReturn(true);

        $pdoMock = $this->createMock(PDO::class);
        $pdoMock->method('prepare')->willReturnCallback(function($sql) use ($stmtPayment, $stmtUpdate) {
            if (strpos($sql, 'INSERT INTO payments') !== false) return $stmtPayment;
            return $stmtUpdate;
        });

        $bookingService = new BookingService($pdoMock);

        // [ACT]
        $result = $bookingService->processPayment(5, 'struk_transfer.jpg', '/tmp/phpxyz', true);

        // [ASSERT]
        $this->assertEquals('success', $result['status']);
        $this->assertStringStartsWith('proof_5_', $result['filename']);
    }

    // ==========================================
    // FITUR 6: RIWAYAT BOOKING
    // ==========================================
    public function testGetBookingHistoryReturnsUserBookings() {
        // [ARRANGE]
        $dummyBookings = [
            ['id' => 1, 'field_name' => 'Lapangan A', 'booking_date' => '2026-12-01', 'status' => 'paid'],
            ['id' => 2, 'field_name' => 'Lapangan B', 'booking_date' => '2026-12-05', 'status' => 'pending']
        ];

        $stmtStub = $this->createMock(PDOStatement::class);
        $stmtStub->method('execute')->willReturn(true);
        $stmtStub->method('fetchAll')->willReturn($dummyBookings);

        $pdoStub = $this->createMock(PDO::class);
        $pdoStub->method('prepare')->willReturn($stmtStub);

        $bookingService = new BookingService($pdoStub);

        // [ACT]
        $history = $bookingService->getBookingHistory(1);

        // [ASSERT]
        $this->assertCount(2, $history);
        $this->assertEquals('Lapangan A', $history[0]['field_name']);
    }

    // ==========================================
    // FITUR 7: CARI TEMAN (MABAR POST)
    // ==========================================
    public function testCreateMabarPostValidationFailsIfEmptyFields() {
        // [ARRANGE]
        $community = new CommunityService($this->createMock(PDO::class));

        // [ACT] Slot needed bernilai 0
        $result = $community->createMabarPost(1, '', '2026-12-01', '19:00', 'Lapangan B', 0, '08123');

        // [ASSERT]
        $this->assertEquals('error', $result['status']);
        $this->assertEquals('Semua kolom wajib diisi dengan benar.', $result['message']);
    }

    public function testCreateMabarPostSuccess() {
        // [ARRANGE]
        $stmtMock = $this->createMock(PDOStatement::class);
        $stmtMock->expects($this->once())->method('execute')->willReturn(true);

        $pdoMock = $this->createMock(PDO::class);
        $pdoMock->method('prepare')->willReturn($stmtMock);

        $community = new CommunityService($pdoMock);

        // [ACT]
        $result = $community->createMabarPost(1, 'Mabar Santai Malam Minggu', '2026-12-01', '20:00', 'Lapangan Sintetis A', 4, 'WA: 081216109920');

        // [ASSERT]
        $this->assertEquals('success', $result['status']);
        $this->assertEquals('Pengumuman mabar berhasil diposting!', $result['message']);
    }

    // ==========================================
    // FITUR 8: PROFILE (Update Profile User)
    // ==========================================
    public function testUpdateProfileExistingUserSuccess() {
        // [ARRANGE]
        $stmtCheck = $this->createMock(PDOStatement::class);
        $stmtCheck->method('rowCount')->willReturn(1); // Profil sudah ada

        $stmtUpdate = $this->createMock(PDOStatement::class);
        $stmtUpdate->expects($this->once())->method('execute')->willReturn(true);

        $pdoMock = $this->createMock(PDO::class);
        $pdoMock->method('prepare')->willReturnCallback(function($sql) use ($stmtCheck, $stmtUpdate) {
            if (strpos($sql, 'SELECT id') !== false) return $stmtCheck;
            return $stmtUpdate;
        });

        $community = new CommunityService($pdoMock);

        // [ACT]
        $result = $community->updateProfile(1, 'Striker lincah', 'Forward', 10, 'Right', 'Malang');

        // [ASSERT]
        $this->assertEquals('success', $result['status']);
        $this->assertEquals('Profil berhasil diperbarui!', $result['message']);
    }
}
