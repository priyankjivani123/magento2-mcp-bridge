<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Test\Unit\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\HTTP\PhpEnvironment\Request as HttpRequest;
use PHPUnit\Framework\TestCase;
use PriyankJivani\McpBridge\Model\SecurityManager;

class SecurityManagerTest extends TestCase
{
    private function createManager(array $configValues = [], array $overrides = []): SecurityManager
    {
        $flags = $overrides['flags'] ?? [
            'mcp_bridge/general/enabled' => true,
            'mcp_bridge/general/allow_destructive' => false,
            'mcp_bridge/general/require_bridge_token' => false,
        ];

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn(string $path): bool => (bool)($flags[$path] ?? false)
        );
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn(string $path) => $configValues[$path] ?? null
        );

        $encryptor = $overrides['encryptor'] ?? $this->createStub(EncryptorInterface::class);
        if (!isset($overrides['encryptor'])) {
            $encryptor->method('decrypt')->willReturnCallback(static fn(string $v): string => $v === '1:3:enc' ? 'secret-token-123' : $v);
        }

        $authorization = $overrides['authorization'] ?? $this->createStub(AuthorizationInterface::class);
        if (!isset($overrides['authorization'])) {
            $authorization->method('isAllowed')->willReturn(true);
        }

        $remoteAddress = $overrides['remoteAddress'] ?? $this->createStub(RemoteAddress::class);
        if (!isset($overrides['remoteAddress'])) {
            $remoteAddress->method('getRemoteAddress')->willReturn('127.0.0.1');
        }

        $cache = $overrides['cache'] ?? $this->createStub(CacheInterface::class);
        if (!isset($overrides['cache'])) {
            $cache->method('load')->willReturn('0');
        }

        $httpRequest = $overrides['httpRequest'] ?? $this->createStub(HttpRequest::class);

        return new SecurityManager(
            $scopeConfig,
            $encryptor,
            $authorization,
            $remoteAddress,
            $cache,
            $httpRequest
        );
    }

    public function testActionLevels(): void
    {
        $mgr = $this->createManager();
        $this->assertEquals(SecurityManager::LEVEL_READ_ONLY, $mgr->getActionLevel('magento_list_products'));
        $this->assertEquals(SecurityManager::LEVEL_READ_ONLY, $mgr->getActionLevel('magento_list_tools'));
        $this->assertEquals(SecurityManager::LEVEL_WRITE, $mgr->getActionLevel('magento_update_product_price'));
        $this->assertEquals(SecurityManager::LEVEL_WRITE, $mgr->getActionLevel('magento_clean_cache'));
        $this->assertEquals(SecurityManager::LEVEL_DESTRUCTIVE, $mgr->getActionLevel('magento_delete_product'));
    }

    public function testReadOnlyValidationAllowsReadOnlyAction(): void
    {
        $mgr = $this->createManager(['mcp_bridge/general/mode' => 'read_only']);
        $mgr->validateExecution('magento_list_products', false, false);
        $this->assertTrue(true);
    }

    public function testReadOnlyValidationBlocksWriteAction(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/Store is set to READ-ONLY mode/');

        $mgr = $this->createManager(['mcp_bridge/general/mode' => 'read_only']);
        $mgr->validateExecution('magento_update_product_price', false, false);
    }

    public function testDestructiveActionBlockedWhenDisabledInConfig(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/Destructive operations are disabled/');

        $mgr = $this->createManager(['mcp_bridge/general/mode' => 'read_write']);
        $mgr->validateExecution('magento_delete_product', false, true);
    }

    public function testDestructiveActionRequiresConfirmationWhenEnabled(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/DESTRUCTIVE operation/');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_write'],
            ['flags' => ['mcp_bridge/general/enabled' => true, 'mcp_bridge/general/allow_destructive' => true]]
        );
        $mgr->validateExecution('magento_delete_product', false, false);
    }

    public function testDestructiveActionAllowedWithConfirmationWhenEnabled(): void
    {
        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_write'],
            ['flags' => ['mcp_bridge/general/enabled' => true, 'mcp_bridge/general/allow_destructive' => true]]
        );
        $mgr->validateExecution('magento_delete_product', false, true);
        $this->assertTrue(true);
    }

    public function testBridgeTokenEnforcedWhenSecretConfigured(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/X-MCP-Bridge-Token/');

        $httpRequest = $this->createStub(HttpRequest::class);
        $httpRequest->method('getHeader')->willReturn('wrong-token');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_only', 'mcp_bridge/general/api_secret' => '1:3:enc'],
            ['httpRequest' => $httpRequest]
        );
        $mgr->validateExecution('magento_list_products', false, false);
    }

    public function testBridgeTokenPassesWithValidSecret(): void
    {
        $httpRequest = $this->createStub(HttpRequest::class);
        $httpRequest->method('getHeader')->willReturn('secret-token-123');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_only', 'mcp_bridge/general/api_secret' => '1:3:enc'],
            ['httpRequest' => $httpRequest]
        );
        $mgr->validateExecution('magento_list_products', false, false);
        $this->assertTrue(true);
    }

    public function testRequireBridgeTokenFailsClosedWhenSecretEmpty(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/no Secret Bridge Token is configured/');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_only'],
            ['flags' => ['mcp_bridge/general/enabled' => true, 'mcp_bridge/general/require_bridge_token' => true]]
        );
        $mgr->validateExecution('magento_list_products', false, false);
    }

    public function testIpAllowlistBlocksUnauthorizedIp(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/not authorized/');

        $remoteAddress = $this->createStub(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.50');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_only', 'mcp_bridge/general/allowed_ips' => '10.0.0.0/8, 127.0.0.1'],
            ['remoteAddress' => $remoteAddress]
        );
        $mgr->validateExecution('magento_list_products', false, false);
    }

    public function testIpAllowlistAllowsMatchingCidr(): void
    {
        $remoteAddress = $this->createStub(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn('10.24.8.5');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_only', 'mcp_bridge/general/allowed_ips' => '10.0.0.0/8'],
            ['remoteAddress' => $remoteAddress]
        );
        $mgr->validateExecution('magento_list_products', false, false);
        $this->assertTrue(true);
    }

    public function testRateLimitBlocksExcessiveCalls(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/rate limit exceeded/');

        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn('5');

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_only', 'mcp_bridge/general/rate_limit_per_minute' => '5'],
            ['cache' => $cache]
        );
        $mgr->validateExecution('magento_list_products', false, false);
    }

    public function testGranularAclBlocksWriteForReadOnlyToken(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/PriyankJivani_McpBridge::write/');

        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturnCallback(
            static fn(string $resource): bool => $resource === SecurityManager::ACL_READ
        );

        $mgr = $this->createManager(
            ['mcp_bridge/general/mode' => 'read_write'],
            ['authorization' => $auth]
        );
        $mgr->validateExecution('magento_update_stock', false, false);
    }

    public function testUnsupportedActionRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unsupported MCP action/');

        $mgr = $this->createManager(['mcp_bridge/general/mode' => 'read_only']);
        $mgr->validateExecution('magento_nonexistent_tool', false, false);
    }
}
