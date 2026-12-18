<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use PriyankJivani\McpBridge\Model\Action\ConfigHandler;

class ConfigHandlerTest extends TestCase
{
    private function createHandler(array $values): ConfigHandler
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn(string $path) => $values[$path] ?? null
        );
        return new ConfigHandler($scopeConfig);
    }

    public function testAllowsPublicStoreConfig(): void
    {
        $handler = $this->createHandler(['web/unsecure/base_url' => 'https://staging.evoli-shop.com/']);
        $res = $handler->getStoreConfig(['path' => 'web/unsecure/base_url']);

        $this->assertFalse($res['is_masked']);
        $this->assertEquals('https://staging.evoli-shop.com/', $res['value']);
    }

    public function testBlocksSensitiveSubtreeQueries(): void
    {
        $handler = $this->createHandler([
            'mcp_bridge/general' => ['enabled' => '1', 'api_secret' => '1:3:cipher'],
            'payment' => ['stripe' => ['live_sk' => 'sk_live_123']],
        ]);

        $res1 = $handler->getStoreConfig(['path' => 'mcp_bridge/general']);
        $res2 = $handler->getStoreConfig(['path' => 'payment']);

        $this->assertTrue($res1['is_masked']);
        $this->assertStringContainsString('MASKED', $res1['value']);
        $this->assertTrue($res2['is_masked']);
        $this->assertStringContainsString('MASKED', $res2['value']);
    }

    public function testRecursivelyMasksNestedArraysAndEncryptedValues(): void
    {
        $handler = $this->createHandler([
            'custom_module/general' => [
                'enabled' => '1',
                'api_token' => 'secret-xyz',
                'encrypted_field' => '1:3:AbCdEf==',
            ],
        ]);

        $res = $handler->getStoreConfig(['path' => 'custom_module/general']);
        $this->assertTrue($res['is_masked']);
        $this->assertEquals('1', $res['value']['enabled']);
        $this->assertStringContainsString('MASKED', $res['value']['api_token']);
        $this->assertStringContainsString('MASKED', $res['value']['encrypted_field']);
    }
}
