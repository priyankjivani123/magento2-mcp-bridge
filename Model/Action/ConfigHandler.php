<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class ConfigHandler
{
    private ScopeConfigInterface $scopeConfig;

    /**
     * Sensitive path prefixes that must never be exposed (including subtree queries).
     */
    private array $blockedPrefixes = [
        'payment',
        'oauth',
        'mcp_bridge',
        'admin',
        'crontab',
        'trans_email',
        'system/smtp',
        'system/full_page_cache/varnish',
        'twofactorauth',
        'vault',
        'stripe',
        'paypal',
        'klaviyo',
        'sendcloud',
        'shipperhq',
        'amasty',
        'aws',
        's3',
    ];

    /**
     * Patterns of configuration paths/keys that MUST NEVER be exposed.
     */
    private array $sensitiveKeywords = [
        'password', 'passphrase', 'secret', 'key', 'token', 'auth', 'private',
        'crypt', 'salt', 'cert', 'credential', 'bearer', 'pin', 'signature',
        'license', 'webhook', 'merchant', 'client_id', 'api_id', 'username',
        'user', 'dsn', 'connection', 'hash', 'iv',
    ];

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function getStoreConfig(array $params): array
    {
        $rawPath = trim((string)($params['path'] ?? ''));
        $path = trim($rawPath, '/');
        if ($path === '') {
            throw new \InvalidArgumentException('Config path is required.');
        }

        if ($this->isBlockedPath($path)) {
            return [
                'path' => $path,
                'value' => '******** (MASKED_SECURITY_PATH)',
                'is_masked' => true,
            ];
        }

        $scope = $this->resolveScope((string)($params['scope'] ?? 'stores'));
        $scopeCode = $params['scope_code'] ?? null;

        $val = $this->scopeConfig->getValue($path, $scope, $scopeCode);

        $wasMasked = false;
        $sanitized = $this->sanitizeValue($path, $val, $wasMasked);

        return [
            'path' => $path,
            'scope' => $scope,
            'value' => $sanitized,
            'is_masked' => $wasMasked,
        ];
    }

    private function resolveScope(string $scope): string
    {
        return match (strtolower(trim($scope))) {
            'default' => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
            'website', 'websites' => ScopeInterface::SCOPE_WEBSITE,
            'store', 'stores' => ScopeInterface::SCOPE_STORE,
            default => throw new \InvalidArgumentException("Unsupported config scope: $scope"),
        };
    }

    private function isBlockedPath(string $path): bool
    {
        $lower = strtolower($path);
        foreach ($this->blockedPrefixes as $prefix) {
            if ($lower === $prefix || str_starts_with($lower, $prefix . '/')) {
                return true;
            }
        }
        return $this->hasSensitiveKeyword($lower);
    }

    private function hasSensitiveKeyword(string $text): bool
    {
        foreach ($this->sensitiveKeywords as $kw) {
            if (stripos($text, $kw) !== false) {
                return true;
            }
        }
        return false;
    }

    private function sanitizeValue(string $path, mixed $val, bool &$wasMasked): mixed
    {
        if (is_array($val)) {
            $result = [];
            foreach ($val as $k => $subVal) {
                $childPath = $path . '/' . (string)$k;
                if ($this->isBlockedPath($childPath)) {
                    $result[$k] = '******** (MASKED_SECURITY_PATH)';
                    $wasMasked = true;
                } else {
                    $result[$k] = $this->sanitizeValue($childPath, $subVal, $wasMasked);
                }
            }
            return $result;
        }

        if (is_string($val) && preg_match('/^\d+:\d+:/', $val)) {
            $wasMasked = true;
            return '******** (MASKED_ENCRYPTED_VALUE)';
        }

        return $val;
    }
}
