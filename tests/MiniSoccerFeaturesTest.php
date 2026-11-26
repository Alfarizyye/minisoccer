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
}
