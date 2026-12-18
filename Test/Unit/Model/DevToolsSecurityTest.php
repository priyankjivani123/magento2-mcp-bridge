<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Test\Unit\Model;

use Magento\Framework\App\Cache\Frontend\Pool as CacheFrontendPool;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Indexer\Model\Indexer\CollectionFactory as IndexerCollectionFactory;
use PHPUnit\Framework\TestCase;
use PriyankJivani\McpBridge\Model\Action\DevToolsHandler;

class DevToolsSecurityTest extends TestCase
{
    private function createHandler(string $logDir): DevToolsHandler
    {
        $dirList = $this->createStub(DirectoryList::class);
        $dirList->method('getPath')->willReturn($logDir);

        return new DevToolsHandler(
            $this->createStub(TypeListInterface::class),
            $this->createStub(CacheFrontendPool::class),
            $this->createStub(IndexerCollectionFactory::class),
            $this->createStub(ResourceConnection::class),
            $this->createStub(ModuleListInterface::class),
            $dirList,
            $this->createStub(ProductMetadataInterface::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(DeploymentConfig::class)
        );
    }

    public function testRejectsDisallowedLogFilePathTraversal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unsupported log file/');

        $handler = $this->createHandler(sys_get_temp_dir());
        $handler->getStoreErrors(['file' => '../../../../etc/passwd']);
    }

    public function testTailsLogFileAndRedactsBearerTokens(): void
    {
        $tmpDir = sys_get_temp_dir() . '/mcp_devtools_test_' . uniqid();
        mkdir($tmpDir, 0750, true);
        $logFile = $tmpDir . '/system.log';

        $lines = [];
        for ($i = 1; $i <= 50; $i++) {
            $lines[] = "[2026-12-18] line $i Authorization: Bearer secretTokenValue123";
        }
        file_put_contents($logFile, implode("\n", $lines) . "\n");

        $handler = $this->createHandler($tmpDir);
        $res = $handler->getStoreErrors(['file' => 'system.log', 'lines' => 5]);

        $this->assertEquals(5, $res['recent_lines_count']);
        $this->assertStringContainsString('line 50', $res['entries'][4]);
        $this->assertStringNotContainsString('secretTokenValue123', $res['entries'][4]);
        $this->assertStringContainsString('[REDACTED]', $res['entries'][4]);

        @unlink($logFile);
        @rmdir($tmpDir);
    }
}
