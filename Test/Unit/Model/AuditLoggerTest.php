<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use PHPUnit\Framework\TestCase;
use PriyankJivani\McpBridge\Model\AuditLogger;
use Psr\Log\LoggerInterface;

class AuditLoggerTest extends TestCase
{
    public function testRedactsSecretsAndMasksPiiInAuditLog(): void
    {
        $tmpDir = sys_get_temp_dir() . '/mcp_audit_test_' . uniqid();
        mkdir($tmpDir, 0750, true);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(true);

        $dirList = $this->createStub(DirectoryList::class);
        $dirList->method('getPath')->willReturn($tmpDir);

        $psrLogger = $this->createStub(LoggerInterface::class);

        $audit = new AuditLogger($scopeConfig, $dirList, $psrLogger);
        $audit->log(
            'magento_create_customer',
            'WRITE',
            '127.0.0.1',
            [
                'email' => 'alice@example.com',
                'api_secret' => 'super-secret-value',
                'nested' => ['password' => 'hunter2', 'sku' => 'TEST-1'],
            ],
            false,
            false,
            true,
            null,
            12.34
        );

        $logFile = $tmpDir . '/mcp_audit.log';
        $this->assertFileExists($logFile);
        $content = file_get_contents($logFile);
        $decoded = json_decode(trim((string)$content), true);

        $this->assertIsArray($decoded);
        $this->assertEquals('[REDACTED]', $decoded['params']['api_secret']);
        $this->assertEquals('[REDACTED]', $decoded['params']['nested']['password']);
        $this->assertEquals('TEST-1', $decoded['params']['nested']['sku']);
        $this->assertStringStartsWith('al', $decoded['params']['email']);
        $this->assertStringNotContainsString('alice@example.com', (string)$content);

        @unlink($logFile);
        @rmdir($tmpDir);
    }
}
