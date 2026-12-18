<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\HTTP\PhpEnvironment\Request as HttpRequest;
use Magento\Store\Model\ScopeInterface;

class SecurityManager
{
    public const LEVEL_READ_ONLY = 'READ_ONLY';
    public const LEVEL_WRITE = 'WRITE';
    public const LEVEL_DESTRUCTIVE = 'DESTRUCTIVE';

    public const ACL_READ = 'PriyankJivani_McpBridge::read';
    public const ACL_WRITE = 'PriyankJivani_McpBridge::write';
    public const ACL_DESTRUCTIVE = 'PriyankJivani_McpBridge::destructive';
    public const ACL_DIAGNOSTICS = 'PriyankJivani_McpBridge::diagnostics';

    private ScopeConfigInterface $scopeConfig;
    private EncryptorInterface $encryptor;
    private AuthorizationInterface $authorization;
    private RemoteAddress $remoteAddress;
    private CacheInterface $cache;
    private HttpRequest $httpRequest;

    /**
     * Mapping of supported tool action to security classification.
     */
    private array $actionLevels = [
        // Bridge Self-Discovery
        'magento_list_tools' => self::LEVEL_READ_ONLY,

        // Product
        'magento_list_products' => self::LEVEL_READ_ONLY,
        'magento_get_product' => self::LEVEL_READ_ONLY,
        'magento_search_products' => self::LEVEL_READ_ONLY,
        'magento_create_product' => self::LEVEL_WRITE,
        'magento_update_product' => self::LEVEL_WRITE,
        'magento_update_product_price' => self::LEVEL_WRITE,
        'magento_delete_product' => self::LEVEL_DESTRUCTIVE,

        // Order
        'magento_list_orders' => self::LEVEL_READ_ONLY,
        'magento_get_order' => self::LEVEL_READ_ONLY,
        'magento_add_order_comment' => self::LEVEL_WRITE,

        // Customer
        'magento_list_customers' => self::LEVEL_READ_ONLY,
        'magento_get_customer' => self::LEVEL_READ_ONLY,
        'magento_create_customer' => self::LEVEL_WRITE,

        // Inventory
        'magento_get_stock' => self::LEVEL_READ_ONLY,
        'magento_update_stock' => self::LEVEL_WRITE,

        // Category
        'magento_get_category' => self::LEVEL_READ_ONLY,
        'magento_get_category_tree' => self::LEVEL_READ_ONLY,
        'magento_create_category' => self::LEVEL_WRITE,

        // CMS
        'magento_list_cms_pages' => self::LEVEL_READ_ONLY,
        'magento_get_cms_page' => self::LEVEL_READ_ONLY,
        'magento_list_cms_blocks' => self::LEVEL_READ_ONLY,
        'magento_get_cms_block' => self::LEVEL_READ_ONLY,

        // Store Configuration
        'magento_get_store_config' => self::LEVEL_READ_ONLY,

        // Developer Tools & Diagnostics
        'magento_get_version' => self::LEVEL_READ_ONLY,
        'magento_get_system_health' => self::LEVEL_READ_ONLY,
        'magento_get_php_information' => self::LEVEL_READ_ONLY,
        'magento_get_cache_status' => self::LEVEL_READ_ONLY,
        'magento_flush_cache' => self::LEVEL_WRITE,
        'magento_clean_cache' => self::LEVEL_WRITE,
        'magento_get_indexer_status' => self::LEVEL_READ_ONLY,
        'magento_get_cron_status' => self::LEVEL_READ_ONLY,
        'magento_get_database_health' => self::LEVEL_READ_ONLY,
        'magento_get_opensearch_health' => self::LEVEL_READ_ONLY,
        'magento_get_redis_health' => self::LEVEL_READ_ONLY,
        'magento_get_store_errors' => self::LEVEL_READ_ONLY,
        'magento_list_modules' => self::LEVEL_READ_ONLY,
        'magento_generate_store_report' => self::LEVEL_READ_ONLY,

        // Performance & SEO
        'magento_analyze_performance' => self::LEVEL_READ_ONLY,
        'magento_get_product_seo' => self::LEVEL_READ_ONLY,
        'magento_run_seo_audit' => self::LEVEL_READ_ONLY,
    ];

    /**
     * Diagnostic/system actions gated by the diagnostics ACL resource.
     */
    private array $diagnosticActions = [
        'magento_get_store_config',
        'magento_get_system_health',
        'magento_get_php_information',
        'magento_get_cache_status',
        'magento_get_indexer_status',
        'magento_get_cron_status',
        'magento_get_database_health',
        'magento_get_opensearch_health',
        'magento_get_redis_health',
        'magento_get_store_errors',
        'magento_list_modules',
        'magento_generate_store_report',
        'magento_analyze_performance',
    ];

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        AuthorizationInterface $authorization,
        RemoteAddress $remoteAddress,
        CacheInterface $cache,
        HttpRequest $httpRequest
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
        $this->authorization = $authorization;
        $this->remoteAddress = $remoteAddress;
        $this->cache = $cache;
        $this->httpRequest = $httpRequest;
    }

    public function getActionLevel(string $action): string
    {
        return $this->actionLevels[$action] ?? self::LEVEL_WRITE;
    }

    public function getSupportedActions(): array
    {
        return $this->actionLevels;
    }

    public function isActionSupported(string $action): bool
    {
        return isset($this->actionLevels[$action]);
    }

    public function isReadOnlyMode(): bool
    {
        $mode = $this->scopeConfig->getValue('mcp_bridge/general/mode', ScopeInterface::SCOPE_STORE);
        return $mode === 'read_only';
    }

    public function isBridgeEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag('mcp_bridge/general/enabled', ScopeInterface::SCOPE_STORE);
    }

    public function isDestructiveAllowed(): bool
    {
        return $this->scopeConfig->isSetFlag('mcp_bridge/general/allow_destructive', ScopeInterface::SCOPE_STORE);
    }

    public function isPiiMaskingEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag('mcp_bridge/general/mask_customer_pii', ScopeInterface::SCOPE_STORE);
    }

    public function getClientIp(): string
    {
        $ip = $this->remoteAddress->getRemoteAddress();
        return is_string($ip) && $ip !== '' ? $ip : '127.0.0.1';
    }

    public function validateExecution(string $action, bool $isDryRun, bool $isConfirm): void
    {
        if (!$this->isBridgeEnabled()) {
            throw new LocalizedException(__('Magento MCP Bridge is currently disabled.'));
        }

        $clientIp = $this->getClientIp();
        $this->validateClientIp($clientIp);
        $this->validateBridgeToken();
        $this->enforceRateLimit($clientIp);

        if (!$this->isActionSupported($action)) {
            throw new \InvalidArgumentException("Unsupported MCP action: $action");
        }

        $level = $this->getActionLevel($action);
        $this->validateAcl($action, $level);

        if ($this->isReadOnlyMode() && $level !== self::LEVEL_READ_ONLY) {
            throw new LocalizedException(__('Action %1 is blocked: Store is set to READ-ONLY mode.', $action));
        }

        if ($level === self::LEVEL_DESTRUCTIVE && !$isDryRun) {
            if (!$this->isDestructiveAllowed()) {
                throw new LocalizedException(
                    __('Action %1 is blocked: Destructive operations are disabled in MCP Bridge configuration.', $action)
                );
            }
            if (!$isConfirm) {
                throw new LocalizedException(
                    __('Action %1 is a DESTRUCTIVE operation. Explicit confirmation is required (set confirm=true or dry_run=true).', $action)
                );
            }
        }
    }

    private function validateBridgeToken(): void
    {
        $requireToken = $this->scopeConfig->isSetFlag('mcp_bridge/general/require_bridge_token');
        $rawSecret = trim((string)$this->scopeConfig->getValue('mcp_bridge/general/api_secret'));

        if ($rawSecret === '') {
            if ($requireToken) {
                throw new AuthorizationException(
                    __('MCP Bridge token is required by policy but no Secret Bridge Token is configured.')
                );
            }
            return;
        }

        $expectedSecret = preg_match('/^\d+:\d+:/', $rawSecret)
            ? (string)$this->encryptor->decrypt($rawSecret)
            : $rawSecret;

        if ($expectedSecret === '') {
            throw new AuthorizationException(__('Configured Secret Bridge Token could not be verified.'));
        }

        $providedToken = $this->httpRequest->getHeader('X-MCP-Bridge-Token');
        $providedStr = is_string($providedToken) ? trim($providedToken) : '';

        if ($providedStr === '' || !hash_equals($expectedSecret, $providedStr)) {
            throw new AuthorizationException(__('Invalid or missing X-MCP-Bridge-Token header.'));
        }
    }

    private function validateClientIp(string $clientIp): void
    {
        $allowedRaw = trim((string)$this->scopeConfig->getValue('mcp_bridge/general/allowed_ips'));
        if ($allowedRaw === '') {
            return;
        }

        $entries = preg_split('/[\s,]+/', $allowedRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($entries as $entry) {
            if ($this->ipMatchesCidr($clientIp, trim($entry))) {
                return;
            }
        }

        throw new AuthorizationException(__('Client IP %1 is not authorized to access MCP Bridge.', $clientIp));
    }

    private function ipMatchesCidr(string $ip, string $cidr): bool
    {
        if (strpos($cidr, '/') === false) {
            $ipBin = @inet_pton($ip);
            $targetBin = @inet_pton($cidr);
            return $ipBin !== false && $targetBin !== false && $ipBin === $targetBin;
        }

        [$subnet, $prefixLenRaw] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        if (!ctype_digit($prefixLenRaw)) {
            return false;
        }
        $prefixLen = (int)$prefixLenRaw;
        if ($prefixLen < 0 || $prefixLen > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($prefixLen, 8);
        $remainingBits = $prefixLen % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }
        if ($remainingBits > 0) {
            $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                return false;
            }
        }

        return true;
    }

    private function enforceRateLimit(string $clientIp): void
    {
        $limit = (int)$this->scopeConfig->getValue('mcp_bridge/general/rate_limit_per_minute');
        if ($limit <= 0) {
            return;
        }

        $bucket = (string)floor(time() / 60);
        $cacheKey = 'mcp_bridge_rl_' . sha1($clientIp . '|' . $bucket);
        $rawCount = $this->cache->load($cacheKey);
        $count = is_string($rawCount) && ctype_digit($rawCount) ? (int)$rawCount : 0;
        $count++;

        if ($count > $limit) {
            throw new LocalizedException(
                __('MCP Bridge rate limit exceeded (%1 requests/minute). Please retry shortly.', $limit)
            );
        }

        $this->cache->save((string)$count, $cacheKey, ['MCP_BRIDGE_RATE_LIMIT'], 70);
    }

    private function validateAcl(string $action, string $level): void
    {
        if (!$this->authorization->isAllowed(self::ACL_READ)) {
            throw new AuthorizationException(__('Caller lacks %1 ACL permission.', self::ACL_READ));
        }

        if (in_array($action, $this->diagnosticActions, true) && !$this->authorization->isAllowed(self::ACL_DIAGNOSTICS)) {
            throw new AuthorizationException(
                __('Caller lacks %1 ACL permission for diagnostic action %2.', self::ACL_DIAGNOSTICS, $action)
            );
        }

        if ($level === self::LEVEL_WRITE && !$this->authorization->isAllowed(self::ACL_WRITE)) {
            throw new AuthorizationException(
                __('Caller lacks %1 ACL permission for write action %2.', self::ACL_WRITE, $action)
            );
        }

        if ($level === self::LEVEL_DESTRUCTIVE && !$this->authorization->isAllowed(self::ACL_DESTRUCTIVE)) {
            throw new AuthorizationException(
                __('Caller lacks %1 ACL permission for destructive action %2.', self::ACL_DESTRUCTIVE, $action)
            );
        }
    }
}
