<?php
// tests/MiniSoccerFeaturesTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/AuthService.php';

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
}
